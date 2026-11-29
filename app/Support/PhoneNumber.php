<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

class PhoneNumber
{
    public const UNAVAILABLE = 'This phone number is unavailable. Please use another number.';

    public static function normalizeAndCheck(string $phone, ?int $userId = null): string
    {
        if (str_starts_with($phone, '0')) {
            $phone = '+962'.substr($phone, 1);
        }

        // Include suspended and soft-deleted accounts.
        $query = User::withTrashed()->where('phone', $phone);
        if ($userId !== null) {
            $query->where('id', '!=', $userId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages(['phone' => self::UNAVAILABLE]);
        }

        return $phone;
    }

    public static function save(User $user): void
    {
        try {
            $user->save();
        } catch (UniqueConstraintViolationException $exception) {
            // Another request may have saved this number after our availability check.
            $message = $exception->errorInfo[2] ?? '';
            if (str_contains($message, "for key 'users_phone_unique'")
                || str_contains($message, "for key 'users.users_phone_unique'")) {
                throw ValidationException::withMessages(['phone' => self::UNAVAILABLE]);
            }

            throw $exception;
        }
    }
}
