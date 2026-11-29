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

        $email = Str::lower(trim($email));
        $hostedDomain = $user->getRaw()['hd'] ?? null;

        // Google is authoritative for Gmail and verified Google Workspace accounts.
        $emailAuthoritative = str_ends_with($email, '@gmail.com')
            || (is_string($hostedDomain) && $hostedDomain !== '');

        return [
            'google_id' => $googleId,
            'email' => $email,
            'email_authoritative' => $emailAuthoritative,
            'full_name' => Str::limit(
                $name ?: 'Baytak User',
                150,
                ''
            ),
        ];
    }
}