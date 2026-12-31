<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Http\Responses\LogoutResponse;
use App\Models\User;
use App\Services\Auth\GoogleSignIn;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The default `redirect('/')` is a plain XHR redirect Inertia's
        // client tries to render as an Inertia page; `/` isn't one - see
        // `LogoutResponse`'s own docblock.
        $this->app->singleton(LogoutResponseContract::class, LogoutResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        // Laravel's own `guest` middleware (`RedirectIfAuthenticated`) bounces
        // an already-signed-in user off a page like `/app/login` by defaulting
        // to `route('dashboard')` with no parameters the moment that route
        // name exists - and `dashboard` sits behind `{project:slug}` now, so
        // the framework default throws `UrlGenerationException` instead of
        // redirecting. `app.home` is the one route that never needs a project
        // named up front.
        RedirectIfAuthenticated::redirectUsing(fn () => route('app.home'));

        $this->registerViews();
    }

    /**
     * Fortify only registers the routes; the screens are Inertia pages served
     * from the same `/app` prefix as the rest of the application.
     */
    protected function registerViews(): void
    {
        Fortify::loginView(function () {
            if (! User::query()->exists()) {
                return redirect()->route('setup');
            }

            return Inertia::render('auth/Login', [
                'status' => session('status'),
                'canSignInWithGoogle' => app(GoogleSignIn::class)->app() !== null,
            ]);
        });

        Fortify::registerView(fn (Request $request) => Inertia::render('auth/Register', [
            'action' => route('register.store'),
            'canSignInWithGoogle' => app(GoogleSignIn::class)->app() !== null,
            // Carried from the marketing homepage's "paste your URL" hero, so a
            // visitor who already gave their product's address is not asked for
            // it twice. Merely a display prefill: the value is re-validated
            // (reachability included) when the project is actually created.
            'url' => $request->string('url')->toString() ?: null,
        ]));

        Fortify::requestPasswordResetLinkView(fn () => Inertia::render('auth/ForgotPassword', [
            'status' => session('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->input('email'),
            'token' => $request->route('token'),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]));
    }
}
