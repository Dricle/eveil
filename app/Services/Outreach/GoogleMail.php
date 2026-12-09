<?php

namespace App\Services\Outreach;

use App\Enums\PlatformAppKind;
use App\Models\EmailAccount;
use App\Models\PlatformApp;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Connecting a Gmail or Workspace mailbox with Google instead of an app
 * password. The mail still goes over Google's own SMTP and IMAP servers: only
 * the login changes, to an access token Google renews from the refresh token.
 *
 * The app is the instance's (`platform_apps`, no organization): the Gmail
 * scope is restricted, and only the operator's verified app may hold it.
 */
class GoogleMail
{
    /** `https://mail.google.com/` is the only scope Google lets SMTP and IMAP use. */
    private const SCOPES = 'openid email profile https://mail.google.com/';

    /** Renewed this long before it runs out, so a send never starts on a token about to die. */
    private const EARLY_REFRESH_SECONDS = 120;

    public function app(): ?PlatformApp
    {
        return PlatformApp::query()
            ->whereNull('organization_id')
            ->where('platform', PlatformAppKind::GoogleMail)
            ->first();
    }

    public function authorizationUrl(PlatformApp $app, string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $app->client_id,
            'redirect_uri' => PlatformAppKind::GoogleMail->redirectUri(),
            'response_type' => 'code',
            'scope' => self::SCOPES,
            // Offline and consent, every time: Google only hands out a refresh
            // token on the first consent otherwise, and a reconnected mailbox
            // would come back without one.
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    /**
     * Trades the callback's code for tokens, and asks who they belong to.
     *
     * @return array{email: string, name: string, refresh_token: string, access_token: string, expires_at: CarbonInterface}
     */
    public function exchange(PlatformApp $app, string $code): array
    {
        $token = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => PlatformAppKind::GoogleMail->redirectUri(),
            'client_id' => $app->client_id,
            'client_secret' => $app->client_secret,
        ]);

        if (! $token->successful() || ! is_string($token->json('refresh_token'))) {
            throw new RuntimeException('Google did not grant access. Try connecting again.');
        }

        // Unchecked "Read, compose, send and delete" on the consent screen
        // leaves a token that logs in nowhere: better said now than at the
        // first send.
        if (! str_contains((string) $token->json('scope'), 'https://mail.google.com/')) {
            throw new RuntimeException('Eveil needs access to send and read your mail. Connect again and leave every box ticked.');
        }

        $identity = Http::withToken((string) $token->json('access_token'))
            ->get('https://openidconnect.googleapis.com/v1/userinfo');

        if (! $identity->successful() || ! is_string($identity->json('email'))) {
            throw new RuntimeException('Google did not say which address was connected. Try connecting again.');
        }

        return [
            'email' => mb_strtolower($identity->json('email')),
            'name' => (string) ($identity->json('name') ?? $identity->json('email')),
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
            throw new RuntimeException('Google authentication is not set up on this instance: the operator removed the Google app.');
        }

        $token = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $account->oauth_refresh_token,
            'client_id' => $app->client_id,
            'client_secret' => $app->client_secret,
        ]);

        // Revoked from the Google account, a password change on Workspace, or
        // an app still unverified past its limits: only reconnecting fixes it.
        if ($token->json('error') === 'invalid_grant') {
            throw new RuntimeException('Google authentication was revoked for this mailbox. Connect it with Google again.');
        }

        if (! $token->successful()) {
            throw new RuntimeException('Google token refresh failed (HTTP '.$token->status().'). It will be retried.');
        }

        $account->update([
            'oauth_access_token' => (string) $token->json('access_token'),
            'oauth_expires_at' => now()->addSeconds((int) $token->json('expires_in')),
        ]);

        return (string) $account->oauth_access_token;
    }
}
