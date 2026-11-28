<?php

namespace App\Support;

use InvalidArgumentException;

class Money
{
    public const MAX = 999999999999;

    // One Jordanian dinar is 1,000 fils. Use integers during calculations.
    public static function fils(string|int|float $value): int
    {
        $value = (string) $value;
        if (!preg_match('/^([0-9]{1,9})(?:\.([0-9]{1,3}))?$/D', $value, $parts)) {
            throw new InvalidArgumentException('Invalid JOD amount.');
        }
        $dinars = (int) $parts[1];
        $fils = (int) str_pad($parts[2] ?? '', 3, '0');

        return $dinars * 1000 + $fils;
    }

    public static function jod(int $fils): string
    {
        if ($fils < 0 || $fils > self::MAX) {
            throw new InvalidArgumentException('JOD amount out of range.');
        }
        return intdiv($fils, 1000).'.'.str_pad((string) ($fils % 1000), 3, '0', STR_PAD_LEFT);
    }

    public static function percent(int $fils, string $rate): int
    {
        // Scale the percentage to three decimals, then round to the nearest fils.
        $scaledRate = self::fils($rate);
        $divisor = 100 * 1000;

        return intdiv($fils * $scaledRate + intdiv($divisor, 2), $divisor);
    }
}
