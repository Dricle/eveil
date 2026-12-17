<?php

namespace App\Http\Controllers;

use App\Actions\ConnectOAuthMailbox;
use App\Models\Project;
use App\Services\Outreach\MicrosoftMail;
use App\Support\CurrentProject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/**
 * "Connect with Microsoft": a Microsoft 365 or Outlook.com mailbox, which
 * mostly cannot connect with a password at all any more.
 */
class MicrosoftMailOAuthController extends Controller
{
    public function redirect(Request $request, CurrentProject $currentProject, MicrosoftMail $microsoft): RedirectResponse
    {
        $app = $microsoft->app();

        if ($app === null) {
            return to_route('settings.mailboxes.index')->with('status', 'Connecting with Microsoft is not set up on this instance.');
        }

        $state = Str::random(40);
        $request->session()->put('microsoft_mail_oauth', [
            'state' => $state,
            'project_id' => $currentProject->getOrFail()->id,
            // Connected from the onboarding, the run continues there.
            'onboarding' => $request->boolean('onboarding'),
        ]);

        return redirect()->away($microsoft->authorizationUrl($app, $state));
    }

    /**
     * Reachable signed out: the admin who approves Eveil for an organization
     * comes back here too, and usually has no account.
     */
    public function callback(Request $request, MicrosoftMail $microsoft, ConnectOAuthMailbox $connect): RedirectResponse
    {
        if ($request->has('admin_consent')) {
            return to_route($request->user() === null ? 'login' : 'app.home')->with('status', $request->filled('error')
                ? 'Eveil was not approved for your organization.'
                : 'Eveil is approved for your organization. Anyone in it can now connect their mailbox with Microsoft.');
        }

        $session = (array) $request->session()->pull('microsoft_mail_oauth', []);
        $project = isset($session['project_id']) ? Project::query()->find((int) $session['project_id']) : null;

        if ($project === null || ! $request->user()?->can('view', $project)) {
            return to_route('app.home')->with('status', 'Microsoft connection failed: the request could not be verified.');
        }

        $back = ($session['onboarding'] ?? false) ? 'onboarding' : 'settings.mailboxes.index';
        $app = $microsoft->app();

        if ($app === null || ! hash_equals((string) ($session['state'] ?? ''), (string) $request->query('state'))) {
            return to_route($back, ['project' => $project])->with('status', 'Microsoft connection failed: the request could not be verified.');
        }

        // Refused on Microsoft's screen, or stopped there for want of an admin.
        if (! $request->filled('code')) {
            return to_route($back, ['project' => $project])->with('status', 'Microsoft did not grant access. On a company account, your Microsoft 365 admin has to approve Eveil first: send them the approval link shown under "Connect with Microsoft".');
        }

        try {
            $mailbox = $connect->handle($project, 'microsoft', $microsoft->exchange($app, (string) $request->query('code')));
        } catch (Throwable $e) {
            return to_route($back, ['project' => $project])->with('status', "Microsoft connection failed: {$e->getMessage()}");
        }

        return to_route($back, ['project' => $project])->with('status', "Connected {$mailbox->from_email} with Microsoft.");
    }
}
