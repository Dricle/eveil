<?php

namespace App\Services\Outreach;

use App\Enums\PlatformAppKind;
use App\Models\EmailAccount;
use App\Models\PlatformApp;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Connecting a Microsoft 365 or Outlook.com mailbox with Microsoft: the
 * consent, the tokens and their renewal. What the token is then used for is
 * `GraphMailbox`: unlike Gmail, the mail does not go over SMTP and IMAP,
 * because SMTP AUTH is off on a large share of tenants, OAuth or not.
 *
 * The app is the instance's (`platform_apps`, no organization), like Google's.
 */
class MicrosoftMail
{
    private const AUTHORITY = 'https://login.microsoftonline.com';

    private const MAIL_SCOPES = 'https://graph.microsoft.com/Mail.ReadWrite https://graph.microsoft.com/Mail.Send https://graph.microsoft.com/User.Read';

    /** `offline_access` is what makes Microsoft hand out a refresh token. */
    private const SCOPES = 'openid email profile offline_access '.self::MAIL_SCOPES;

    /** Renewed this long before it runs out, so a send never starts on a token about to die. */
    private const EARLY_REFRESH_SECONDS = 120;

    public function app(): ?PlatformApp
    {
        return PlatformApp::query()
            ->whereNull('organization_id')
            ->where('platform', PlatformAppKind::MicrosoftMail)
            ->first();
    }

    public function authorizationUrl(PlatformApp $app, string $state): string
    {
        return self::AUTHORITY.'/common/oauth2/v2.0/authorize?'.http_build_query([
            'client_id' => $app->client_id,
            'redirect_uri' => PlatformAppKind::MicrosoftMail->redirectUri(),
            'response_type' => 'code',
            'response_mode' => 'query',
            'scope' => self::SCOPES,
            // Never `consent`: it asks an employee to approve again what their
            // admin already approved for everyone, which they are not allowed
            // to do, and they are stuck.
            'prompt' => 'select_account',
            'state' => $state,
        ]);
    }

    /**
     * The page where a Microsoft 365 admin approves the app for their whole
     * organization. Microsoft's default policy does not let an employee allow
     * an app to read mail on their own, so this is the link they forward.
     * Null when the instance has no Microsoft app, hence nothing to connect.
     */
    public function adminConsentUrl(): ?string
    {
        $app = $this->app();

        return $app === null ? null : self::AUTHORITY.'/organizations/v2.0/adminconsent?'.http_build_query([
            'client_id' => $app->client_id,
            'redirect_uri' => PlatformAppKind::MicrosoftMail->redirectUri(),
            'scope' => self::MAIL_SCOPES,
        ]);
    }

    /**
     * Trades the callback's code for tokens, and asks who they belong to.
     *
     * @return array{email: string, name: string, refresh_token: string, access_token: string, expires_at: CarbonInterface}
     */
    public function exchange(PlatformApp $app, string $code): array
    {
        $token = Http::asForm()->post(self::AUTHORITY.'/common/oauth2/v2.0/token', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => PlatformAppKind::MicrosoftMail->redirectUri(),
            'client_id' => $app->client_id,
            'client_secret' => $app->client_secret,
            'scope' => self::SCOPES,
        ]);

        if (! $token->successful() || ! is_string($token->json('refresh_token'))) {
            throw new RuntimeException('Microsoft did not grant access. Try connecting again.');
        }

        $granted = mb_strtolower((string) $token->json('scope'));

        if (! str_contains($granted, 'mail.readwrite') || ! str_contains($granted, 'mail.send')) {
            throw new RuntimeException('Eveil needs access to send and read your mail. Connect again and accept every permission.');
        }

        $graph = Http::withToken((string) $token->json('access_token'));
        $identity = $graph->get('https://graph.microsoft.com/v1.0/me');

        // `mail` is empty on some personal accounts, whose sign-in name is the address.
        $email = $identity->json('mail') ?? $identity->json('userPrincipalName');

        if (! $identity->successful() || ! is_string($email)) {
            throw new RuntimeException('Microsoft did not say which address was connected. Try connecting again.');
        }

        // A Microsoft account is not always a mailbox: an unlicensed user, or
        // a personal account opened with an address hosted elsewhere.
        if (! $graph->get('https://graph.microsoft.com/v1.0/me/mailFolders/inbox')->successful()) {
            throw new RuntimeException("{$email} has no mailbox at Microsoft. Pick the account your mail is on.");
        }

        return [
            'email' => mb_strtolower($email),
            'name' => (string) ($identity->json('displayName') ?? $email),
            'refresh_token' => $token->json('refresh_token'),
            'access_token' => (string) $token->json('access_token'),
            'expires_at' => now()->addSeconds((int) $token->json('expires_in')),
        ];
    }

    /**
     * A token valid for the next couple of minutes, renewed and stored when the
     * current one is about to run out.
     *
     * The messages are worded for `SendFailure`: "authentication" sorts a
     * revoked access as a broken mailbox, anything else is retried.
     */
    public function accessToken(EmailAccount $account): string
    {
        if ($account->oauth_access_token !== null && $account->oauth_expires_at?->isAfter(now()->addSeconds(self::EARLY_REFRESH_SECONDS))) {
            return $account->oauth_access_token;
        }

        $app = $this->app();

        if ($app === null) {
            throw new RuntimeException('Microsoft authentication is not set up on this instance: the operator removed the Microsoft app.');
        }

        $token = Http::asForm()->post(self::AUTHORITY.'/common/oauth2/v2.0/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $account->oauth_refresh_token,
            'client_id' => $app->client_id,
            'client_secret' => $app->client_secret,
            'scope' => self::SCOPES,
        ]);

        // Revoked, a password change, or a tenant policy asking for a new
        // sign-in: only reconnecting fixes it.
        if (in_array($token->json('error'), ['invalid_grant', 'interaction_required', 'consent_required'], true)) {
            throw new RuntimeException('Microsoft authentication was revoked for this mailbox. Connect it with Microsoft again.');
        }

        // The instance's own secret, which Microsoft makes expire: no user can
        // fix it, and every mailbox works again once the operator renews it.
        if ($token->json('error') === 'invalid_client') {
            throw new RuntimeException('Microsoft refused the app secret of this instance, which has probably expired. The operator has to save a new one in App Settings.');
        }

        if (! $token->successful()) {
            throw new RuntimeException('Microsoft token refresh failed (HTTP '.$token->status().'). It will be retried.');
        }

        $account->update([
            'oauth_access_token' => (string) $token->json('access_token'),
            'oauth_expires_at' => now()->addSeconds((int) $token->json('expires_in')),
            // Microsoft rotates it: the old one stops working after a while.
            'oauth_refresh_token' => $token->json('refresh_token') ?? $account->oauth_refresh_token,
        ]);

        return (string) $account->oauth_access_token;
    }
}
