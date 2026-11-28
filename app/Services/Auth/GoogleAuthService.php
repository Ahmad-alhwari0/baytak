<?php

namespace App\Services\Auth;

use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use UnexpectedValueException;

class GoogleAuthService
{
    public function identity(): array
    {
        $user = Socialite::driver('google')->user();

        if (!$user instanceof GoogleUser) {
            throw new UnexpectedValueException('Invalid Google identity.');
        }

        $googleId = $user->getId();
        $email = $user->getEmail();
        $name = $user->getName();

        if (
            !is_string($googleId)
            || $googleId === ''
            || strlen($googleId) > 255
            || !is_string($email)
            || strlen($email) > 254
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || ($user->getRaw()['email_verified'] ?? false) !== true
        ) {
            throw new UnexpectedValueException('Invalid Google identity.');
        }

        return [
            'google_id' => $googleId,
            'email' => Str::lower(trim($email)),
            'full_name' => Str::limit(
                $name ?: 'Baytak User',
                150,
                ''
            ),
        ];
    }
}