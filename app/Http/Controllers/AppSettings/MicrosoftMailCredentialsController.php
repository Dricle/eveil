<?php

namespace App\Http\Controllers\AppSettings;

use App\Enums\PlatformAppKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\AppSettings\LinkedinCredentialsRequest;
use App\Models\PlatformApp;
use App\Services\Outreach\MicrosoftMail;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The instance's own Microsoft OAuth app, behind "Connect with Microsoft" on the
 * mailbox form. The secret never travels back to the browser, same as the
 * LinkedIn and AI provider key screens.
 */
class MicrosoftMailCredentialsController extends Controller
{
    public function edit(MicrosoftMail $microsoft): Response
    {
        return Inertia::render('app-settings/Microsoft', [
            'clientId' => $microsoft->app()?->client_id,
            // Registered by hand on the Azure portal, so shown for copying.
            'redirectUri' => PlatformAppKind::MicrosoftMail->redirectUri(),
        ]);
    }

    /**
     * Same two fields as the LinkedIn app, so the same validation.
     */
    public function update(LinkedinCredentialsRequest $request): RedirectResponse
    {
        PlatformApp::query()->updateOrCreate(
            ['organization_id' => null, 'platform' => PlatformAppKind::MicrosoftMail],
            ['client_id' => $request->string('client_id')->value(), 'client_secret' => $request->string('client_secret')->value()],
        );

        return to_route('app-settings.microsoft.edit')->with('status', 'Microsoft app credentials saved.');
    }

    /**
     * Mailboxes already connected keep their tokens but can no longer renew
     * them: they stop within the hour and show why.
     */
    public function destroy(MicrosoftMail $microsoft): RedirectResponse
    {
        $microsoft->app()?->delete();

        return to_route('app-settings.microsoft.edit')->with('status', 'Microsoft app credentials removed.');
    }
}
