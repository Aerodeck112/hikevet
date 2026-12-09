<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Seriile cardurilor fizice: HKV-C-000001 (cadou) si HKV-A-000001 (abonament), tiparite si in codul de bare (Code 128).
 * Cititorul de coduri tasteaza seria ca de la tastatura; o normalizam ca sa gasim cardul si daca
 * lipsesc cratimele sau difera literele mari/mici.
 */
class CardSerial
{
    public const GIFT_PREFIX = 'HKV-C-';

    public const SUBSCRIPTION_PREFIX = 'HKV-A-';

    public static function normalize(string $input): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($input))) ?? '';
    }

    public static function make(string $prefix, int $number): string
    {
        return $prefix.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
    }

    public static function whereLike(Builder $query, string $search): Builder
    {
        $needle = self::normalize($search);

        return $needle === ''
            ? $query->whereRaw('1 = 0')
            : $query->whereRaw("REPLACE(serial, '-', '') LIKE ?", ['%'.$needle.'%']);
    }

    public static function whereExact(Builder $query, string $search): Builder
    {
        return $query->whereRaw("REPLACE(serial, '-', '') = ?", [self::normalize($search)]);
    }
}
