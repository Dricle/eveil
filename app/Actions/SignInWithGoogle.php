<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\Features;
use RuntimeException;

/**
 * Finds the account behind a Google identity, or creates it where sign-ups
 * are open.
 */
class SignInWithGoogle
{
    public function __construct(private CreateAccount $createAccount) {}

    /**
     * @param  array{id: string, email: string, owns_email: bool, name: string}  $identity
     */
    public function handle(array $identity): User
    {
        $user = User::query()->where('google_id', $identity['id'])->first();

        if ($user !== null) {
            return $user;
        }

        // Past this point the address alone decides whose account it is.
        if (! $identity['owns_email']) {
            throw new RuntimeException('Google sign-in works with Gmail and Google Workspace addresses. Use your email and a password instead.');
        }

        $user = User::query()->whereRaw('lower(email) = ?', [$identity['email']])->first();

        if ($user === null) {
            $user = DB::transaction(fn (): User => $this->register($identity));

            event(new Registered($user));

            return $user;
        }

        // Never confirmed, so whoever created this account may not own the
        // address, and still knows its password: linking it would let them
        // into the real owner's account.
        if ($user->email_verified_at === null) {
            throw new RuntimeException('An account with this email is waiting for confirmation. Log in with its password, or reset it, then confirm the address.');
        }

        if ($user->google_id !== null) {
            throw new RuntimeException('This account is linked to another Google account. Log in with your password.');
        }

        $user->forceFill(['google_id' => $identity['id']])->save();

        return $user;
    }

    /**
     * @param  array{id: string, email: string, owns_email: bool, name: string}  $identity
     */
    private function register(array $identity): User
    {
        if (! Features::enabled(Features::registration())) {
            throw new RuntimeException('No account uses this Google address, and sign-ups are closed.');
        }

        $user = $this->createAccount->handle([
            'name' => $identity['name'],
            'email' => $identity['email'],
            // Known to nobody: "Forgot it?" on the login screen sets a real one.
            'password' => Str::random(64),
            // Google names no organization. Renamed in the settings.
            'organization' => "{$identity['name']}'s organization",
        ]);

        $user->forceFill(['google_id' => $identity['id'], 'email_verified_at' => now()])->save();

        return $user;
    }
}
