<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ProfileService;
use Exception;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Illuminate\Support\Str;

class SocialController extends Controller
{
    /**
     * Redirect the user to the social provider authentication page.
     *
     * @param string $provider
     * @return \Illuminate\Http\Response
     */
    public function redirect($provider)
    {
        if (empty(setting('_api.enable_social_login')) || !in_array($provider, ['google', 'facebook', 'github'])) {
            abort(404);
        }

        return Socialite::driver($provider)->redirect();
    }

    /**
     * Obtain the user information from social provider.
     *
     * @param string $provider
     * @return \Illuminate\Http\Response
     */
    public function callback($provider)
    {
        if (empty(setting('_api.enable_social_login')) || !in_array($provider, ['google', 'facebook', 'github'])) {
            abort(404);
        }

        try {
            $socialUser = Socialite::driver($provider)->user();
        } catch (Exception $e) {
            return redirect()->route('login')->with('error', __('auth.social_login_error', ['platform' => ucfirst($provider)]));
        }

        $user = User::where('provider_id', $socialUser->getId())
            ->where('provider', $provider)
            ->first();



        if (!$user) {
            // Check if a user with the same email exists
            // Cuenta eliminada por el admin: no se recrea
            if (User::onlyTrashed()->where('email', $socialUser->getEmail())->exists()) {
                return redirect()->route('login')->with('error', 'Esta cuenta fue eliminada.');
            }

            $existingUser = User::where('email', $socialUser->getEmail())->first();

            if ($existingUser) {
                // Update existing user with provider details
                $existingUser->update([
                    'provider' => $provider,
                    'provider_id' => $socialUser->getId(),
                ]);
                $user = $existingUser;
            } else {
                // Create a new user
                $user = User::create([
                    'email' => $socialUser->getEmail(),
                    'provider' => $provider,
                    'provider_id' => $socialUser->getId(),
                    'password' => bcrypt(Str::random(20)),
                ]);

                $user->email_verified_at = now();
                $user->status = 0;
                $user->save();
            }
        }

        $profile = (new ProfileService($user->id))->getUserProfile();
        if (empty($profile)) {
            $socialRegisterRole = session('social_register_role');
            if ($socialRegisterRole) {
                $nameParts = explode(' ', $socialUser->getName(), 2);
                $firstName = $nameParts[0] ?? '';
                $lastName = $nameParts[1] ?? '';

                $data = [
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'phone_number' => '',
                    'user_role' => $socialRegisterRole,
                    'terms' => 'true',
                ];

                $user = (new \App\Services\RegisterService)->completeSocialProfile($user, $data);
                $user->status = 'active';
                $user->save();

                session()->forget(['social_register_role', 'social_register_terms']);
            } else {
                session([
                    'social_user_data' => [
                        'id' => $socialUser->getId(),
                        'email' => $socialUser->getEmail(),
                        'name' => $socialUser->getName(),
                        'provider' => $provider,
                    ]
                ]);
                return redirect()->route('login', ['show_google_register' => 1]);
            }
        }

        Auth::login($user, true);

        $intended = session()->pull('url.intended');
        if ($intended) {
            return redirect()->to($intended);
        }

        if ($user->roles()?->first()?->name == 'tutor') {
            return redirect()->route('tutor.dashboard');
        } else {
            return redirect()->route('student.bookings');
        }
    }
}
