<?php

namespace App\Support;

use Closure;

class PasswordRules
{
    public static function newPassword(): array
    {
        return ['bail', 'required', 'string', 'min:15', self::bcryptInput(), 'confirmed'];
    }

    public static function existingPassword(): array
    {
        return ['bail', 'required', 'string', self::bcryptInput()];
    }

    private static function bcryptInput(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (strlen($value) > 72 || str_contains($value, "\0")) {
                $fail('The password exceeds the supported length or contains invalid characters.');
            }
        };
    }
}
