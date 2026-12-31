<?php

namespace App\Services\Auth;

use App\Enums\PlatformAppKind;
use App\Models\PlatformApp;
use App\Services\Outreach\GoogleMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * "Continue with Google" on the login and register screens. Same instance app
 * and same redirect URI as "Connect with Google" for mailboxes, so an operator
 * has nothing more to register on Google's console. Only the identity scopes
 * are asked for, which need no verification by Google.
 */
class GoogleSignIn
{
    public const SESSION_KEY = 'google_sign_in';

    public function __construct(private GoogleMail $google) {}

    public function app(): ?PlatformApp
    {
        return $this->google->app();
    }

    public function authorizationUrl(PlatformApp $app, string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $app->client_id,
            'redirect_uri' => PlatformAppKind::GoogleMail->redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'prompt' => 'select_account',
            'state' => $state,
        ]);
    }

    /**
     * Whether a callback answers a sign-in rather than a mailbox connection.
     * Decided on the state, not on the session key being there: a sign-in
     * abandoned halfway must not capture a later mailbox connection.
     */
    public function startedBy(Request $request): bool
    {
        $state = $request->session()->get(self::SESSION_KEY.'.state');

        return is_string($state) && hash_equals($state, (string) $request->query('state'));
    }

    /**
     * Trades the callback's code for who signed in.
     *
     * @return array{id: string, email: string, owns_email: bool, name: string}
     */
    public function identify(PlatformApp $app, string $code): array
    {
        $token = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => PlatformAppKind::GoogleMail->redirectUri(),
            'client_id' => $app->client_id,
            'client_secret' => $app->client_secret,
        ]);

        if (! $token->successful()) {
            throw new RuntimeException('Google did not confirm the sign-in. Try again.');
        }

        $identity = Http::withToken((string) $token->json('access_token'))
            ->get('https://openidconnect.googleapis.com/v1/userinfo');

        if (! $identity->successful() || ! is_string($identity->json('sub')) || ! is_string($identity->json('email'))) {
            throw new RuntimeException('Google did not say who signed in. Try again.');
        }

        $email = mb_strtolower($identity->json('email'));

        return [
            'id' => $identity->json('sub'),
            'email' => $email,
            // Google runs the mailbox only for Gmail and Workspace (`hd`). For
            // any other address, `email_verified` was true once and may have
            // outlived a change of owner.
            'owns_email' => filter_var($identity->json('email_verified'), FILTER_VALIDATE_BOOLEAN)
                && (str_ends_with($email, '@gmail.com') || filled($identity->json('hd'))),
            'name' => mb_substr((string) ($identity->json('name') ?: $email), 0, 200),
        ];
    }
}
