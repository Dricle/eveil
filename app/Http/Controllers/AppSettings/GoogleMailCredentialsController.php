<?php

namespace App\Http\Controllers\AppSettings;

use App\Enums\PlatformAppKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\AppSettings\LinkedinCredentialsRequest;
use App\Models\PlatformApp;
use App\Services\Outreach\GoogleMail;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The instance's own Google OAuth app, behind "Connect with Google" on the
 * mailbox form. The secret never travels back to the browser, same as the
 * LinkedIn and AI provider key screens.
 */
class GoogleMailCredentialsController extends Controller
{
    public function edit(GoogleMail $google): Response
    {
        return Inertia::render('app-settings/Google', [
            'clientId' => $google->app()?->client_id,
            // Registered by hand on Google's console, so shown for copying.
            'redirectUri' => PlatformAppKind::GoogleMail->redirectUri(),
        ]);
    }

    /**
     * Same two fields as the LinkedIn app, so the same validation.
     */
    public function update(LinkedinCredentialsRequest $request): RedirectResponse
    {
        PlatformApp::query()->updateOrCreate(
            ['organization_id' => null, 'platform' => PlatformAppKind::GoogleMail],
            ['client_id' => $request->string('client_id')->value(), 'client_secret' => $request->string('client_secret')->value()],
        );

        return to_route('app-settings.google.edit')->with('status', 'Google app credentials saved.');
    }

    /**
     * Mailboxes already connected keep their tokens but can no longer renew
     * them: they stop within the hour and show why.
     */
    public function destroy(GoogleMail $google): RedirectResponse
    {
        $google->app()?->delete();

        return to_route('app-settings.google.edit')->with('status', 'Google app credentials removed.');
    }
}
