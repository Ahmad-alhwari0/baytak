<?php
namespace App\Support;
use InvalidArgumentException;
class Money
{
    public const MAX = 999999999999;
    public static function fils(string|int|float $value): int
    {
        $value=(string)$value;
        if (!preg_match('/^([0-9]{1,9})(?:\.([0-9]{1,3}))?$/D',$value,$parts)) throw new InvalidArgumentException('Invalid JOD amount.');
        return ((int)$parts[1])*1000+(int)str_pad($parts[2] ?? '',3,'0');
    }
    public static function jod(int $fils): string
    {
        if ($fils<0 || $fils>self::MAX) throw new InvalidArgumentException('JOD amount out of range.');
        return intdiv($fils,1000).'.'.str_pad((string)($fils%1000),3,'0',STR_PAD_LEFT);
    }
    public static function percent(int $fils,string $rate): int
    {
        // Rate uses at most three decimal digits. Round half up to one fils.
        return intdiv($fils*self::fils($rate)+50000,100000);
    }
}
