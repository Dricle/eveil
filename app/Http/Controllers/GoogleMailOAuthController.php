<?php

namespace App\Http\Controllers;

use App\Enums\EmailAccountStatus;
use App\Models\EmailAccount;
use App\Models\Project;
use App\Services\Outreach\GoogleMail;
use App\Support\CurrentProject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/**
 * "Connect with Google": a Gmail or Workspace mailbox without an app password.
 *
 * The mailbox it creates is an ordinary one on Google's SMTP and IMAP servers,
 * owned by the organization and granted to the project it was connected from;
 * only its login is a token. Connecting an address the organization already
 * has switches that mailbox over to Google instead of making a second one, so
 * its history, limits and ramp-up carry on.
 */
class GoogleMailOAuthController extends Controller
{
    public function redirect(Request $request, CurrentProject $currentProject, GoogleMail $google): RedirectResponse
    {
        $app = $google->app();

        if ($app === null) {
            return to_route('settings.mailboxes.index')->with('status', 'Connecting with Google is not set up on this instance.');
        }

        $state = Str::random(40);
        $request->session()->put('google_mail_oauth', [
            'state' => $state,
            'project_id' => $currentProject->getOrFail()->id,
            // Connected from the onboarding, the run continues there.
            'onboarding' => $request->boolean('onboarding'),
        ]);

        return redirect()->away($google->authorizationUrl($app, $state));
    }

    public function callback(Request $request, GoogleMail $google): RedirectResponse
    {
        $session = (array) $request->session()->pull('google_mail_oauth', []);
        $project = isset($session['project_id']) ? Project::query()->find((int) $session['project_id']) : null;

        if ($project === null || ! $request->user()->can('view', $project)) {
            return to_route('app.home')->with('status', 'Google connection failed: the request could not be verified.');
        }

        $back = ($session['onboarding'] ?? false) ? 'onboarding' : 'settings.mailboxes.index';
        $app = $google->app();

        if ($app === null || ! hash_equals((string) ($session['state'] ?? ''), (string) $request->query('state')) || ! $request->filled('code')) {
            // Refused on Google's consent screen, or a stale tab.
            return to_route($back, ['project' => $project])->with('status', 'Google connection failed: the request could not be verified.');
        }

        try {
            $granted = $google->exchange($app, (string) $request->query('code'));
        } catch (Throwable $e) {
            return to_route($back, ['project' => $project])->with('status', "Google connection failed: {$e->getMessage()}");
        }

        $mailbox = EmailAccount::query()->firstOrNew([
            'organization_id' => $project->organization_id,
            'from_email' => $granted['email'],
        ]);

        if (! $mailbox->exists) {
            $mailbox->fill([
                'name' => $granted['email'],
                'from_name' => $granted['name'],
                // Ramped from the day it is connected, like any new mailbox.
                'ramp_up_started_at' => now(),
            ]);
        }

        $mailbox->fill([
            'smtp_host' => 'smtp.gmail.com',
            'smtp_port' => 587,
            'smtp_encryption' => 'starttls',
            'smtp_username' => $granted['email'],
            'smtp_password' => null,
            'imap_host' => 'imap.gmail.com',
            'imap_port' => 993,
            'imap_encryption' => 'tls',
            'imap_username' => $granted['email'],
            'imap_password' => null,
            'oauth_provider' => 'google',
            'oauth_refresh_token' => $granted['refresh_token'],
            'oauth_access_token' => $granted['access_token'],
            'oauth_expires_at' => $granted['expires_at'],
        ]);

        // A mailbox stopped by a refused login is what reconnecting fixes. One
        // paused by the bounce breaker stays paused: a new token says nothing
        // about the addresses it was bouncing on.
        if ($mailbox->status === EmailAccountStatus::Error) {
            $mailbox->fill(['status' => EmailAccountStatus::Active, 'last_error' => null, 'imap_failures' => 0]);
        }

        $mailbox->save();
        $mailbox->projects()->syncWithoutDetaching([$project->id]);

        return to_route($back, ['project' => $project])->with('status', "Connected {$granted['email']} with Google.");
    }
}
