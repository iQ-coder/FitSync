<?php

namespace App\Support;

/** Shop barcodes: EAN-13, EAN-8 and UPC-A (12 digits, the same as an EAN-13 starting with 0). */
class Barcode
{
    /** True when the text has the shape of a barcode, right or wrong. */
    public static function looksLike(string $raw): bool
    {
        return (bool) preg_match('/^(\d{8}|\d{12}|\d{13})$/', self::digits($raw));
    }

    /** The 8 or 13 digit code, or null when the check digit does not match. */
    public static function normalize(string $raw): ?string
    {
        if (! self::looksLike($raw)) {
            return null;
        }

        $code = self::digits($raw);
        $code = strlen($code) === 12 ? '0'.$code : $code;

        $sum = 0;
        foreach (array_reverse(str_split(substr($code, 0, -1))) as $i => $digit) {
            $sum += (int) $digit * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10 === (int) substr($code, -1) ? $code : null;
    }

    /** Numbers shops print themselves (weighed cheese, bakery...): every shop reuses them, so they identify nothing. */
    public static function isShopOwn(string $code): bool
    {
        return (bool) preg_match(strlen($code) === 8 ? '/^[02]/' : '/^(2|02|04)/', $code);
    }

    private static function digits(string $raw): string
    {
        return preg_replace('/[\s-]+/', '', $raw) ?? '';
    }
}
