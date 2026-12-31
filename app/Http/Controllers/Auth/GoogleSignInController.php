<?php

namespace App\Http\Controllers\Auth;

use App\Actions\SignInWithGoogle;
use App\Http\Controllers\Controller;
use App\Services\Auth\GoogleSignIn;
use App\Support\Url;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use RuntimeException;

class GoogleSignInController extends Controller
{
    public function redirect(Request $request, GoogleSignIn $google): RedirectResponse
    {
        $app = $google->app();

        if ($app === null) {
            return to_route('login')->withErrors(['google' => 'Signing in with Google is not set up on this instance.']);
        }

        $state = Str::random(40);
        $request->session()->put(GoogleSignIn::SESSION_KEY, [
            'state' => $state,
            // From the marketing homepage's form, through the register page.
            'url' => Url::validFromInput($request->query('url')),
        ]);

        return redirect()->away($google->authorizationUrl($app, $state));
    }

    /**
     * Reached through `GoogleMailOAuthController::callback()`, which owns the
     * one redirect URI registered with Google and has checked the state.
     */
    public function callback(Request $request, GoogleSignIn $google, SignInWithGoogle $signIn): RedirectResponse
    {
        $session = (array) $request->session()->pull(GoogleSignIn::SESSION_KEY, []);
        $app = $google->app();

        if ($app === null || ! $request->filled('code')) {
            return to_route('login')->withErrors(['google' => 'Google sign-in was cancelled.']);
        }

        try {
            $user = $signIn->handle($google->identify($app, (string) $request->query('code')));
        } catch (RuntimeException $e) {
            return to_route('login')->withErrors(['google' => $e->getMessage()]);
        }

        if ($user->wasRecentlyCreated && isset($session['url'])) {
            $request->session()->put('pending_project_url', $session['url']);
        }

        // Google replaces the password, not the second factor: same challenge
        // as Fortify's own login.
        if ($user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => false]);
            TwoFactorAuthenticationChallenged::dispatch($user);

            return to_route('two-factor.login');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('app.home'));
    }
}
