<?php

namespace App\Support;

final class TurkishPhone
{
    public const PATTERN = '(?:(?:\+90|0090|0)[ \x2D]?)?(?:\([2-589][0-9]{2}\)|[2-589][0-9]{2})(?:[ \x2D]?[0-9]){7}|444(?:[ \x2D]?[0-9]){4}';

    public const REGEX = '/\A(?:'.self::PATTERN.')\z/';

    public const RULE = 'regex:'.self::REGEX;

    public const MESSAGE = 'Alan koduyla birlikte 10 haneli bir Türkiye telefon numarası veya 444 ile başlayan 7 haneli bir hizmet numarası girin.';

    public static function forStorage(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/[^0-9]/', '', $phone);

        return strlen($digits) === 7 ? $digits : '+90'.substr($digits, -10);
    }

    public static function forInput(?string $phone): ?string
    {
        return $phone === null ? null : preg_replace('/\A\+90([0-9]{3})([0-9]{7})\z/', '($1)$2', $phone);
    }
}
