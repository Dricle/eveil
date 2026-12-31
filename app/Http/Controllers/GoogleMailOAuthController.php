<?php

namespace App\Http\Controllers;

use App\Actions\ConnectOAuthMailbox;
use App\Http\Controllers\Auth\GoogleSignInController;
use App\Models\Project;
use App\Services\Auth\GoogleSignIn;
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
 * and only its login is a token.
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

    /**
     * Reachable signed out: "Continue with Google" on the login screen comes
     * back to this same address, the only one registered with Google.
     */
    public function callback(Request $request, GoogleMail $google, ConnectOAuthMailbox $connect, GoogleSignIn $signIn): RedirectResponse
    {
        if ($signIn->startedBy($request)) {
            return app()->call([app(GoogleSignInController::class), 'callback']);
        }

        if ($request->user() === null) {
            return to_route('login')->withErrors(['google' => 'Google sign-in failed: the request could not be verified. Try again.']);
        }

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
            $mailbox = $connect->handle($project, 'google', $google->exchange($app, (string) $request->query('code')));
        } catch (Throwable $e) {
            return to_route($back, ['project' => $project])->with('status', "Google connection failed: {$e->getMessage()}");
        }

        return to_route($back, ['project' => $project])->with('status', "Connected {$mailbox->from_email} with Google.");
    }
}
