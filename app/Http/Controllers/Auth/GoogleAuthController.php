<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\WelcomeNotification;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;

class GoogleAuthController extends Controller
{
    /**
     * Redirect the user to Google's OAuth page.
     */
    public function redirect(): RedirectResponse
    {
        return Socialite::driver('google')->redirect();
    }

    /**
     * Handle the callback from Google.
     */
    public function callback(): RedirectResponse
    {
        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (Exception $exception) {
            report($exception);

            return redirect()->route('login')->withErrors([
                'google' => 'Unable to sign in with Google. Please try again.',
            ]);
        }

        if ($googleUser->getEmail() === null) {
            return redirect()->route('login')->withErrors([
                'google' => 'Your Google account does not provide an email address.',
            ]);
        }

        $user = User::query()
            ->where('google_id', $googleUser->getId())
            ->orWhere('email', $googleUser->getEmail())
            ->first();

        if ($user === null) {
            $user = User::create([
                'name' => $googleUser->getName() ?: 'Google User',
                'login' => $this->uniqueLogin($googleUser),
                'email' => $googleUser->getEmail(),
                'google_id' => $googleUser->getId(),
                'password' => null,
            ]);

            /*
             * Google has already verified the email, so no verification step is
             * needed for OAuth sign-ups.
             */
            $user->forceFill(['email_verified_at' => now()])->save();

            $user->notify(new WelcomeNotification);
        } elseif ($user->google_id === null) {
            $user->update(['google_id' => $googleUser->getId()]);
        }

        Auth::login($user);

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Derive a unique login from the Google profile.
     */
    private function uniqueLogin(GoogleUser $googleUser): string
    {
        $base = Str::slug($googleUser->getNickname() ?? Str::before($googleUser->getEmail(), '@') ?? 'user');

        $login = $base;
        $suffix = 1;

        while (User::where('login', $login)->exists()) {
            $login = $base.'-'.++$suffix;
        }

        return $login;
    }
}
