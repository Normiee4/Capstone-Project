<?php

namespace App\Modules\OrderTracking\Services;

class TextSanitizer
{
    public static function sanitize(string $text): string
    {
        $text = str_replace("\u{00A0}", ' ', $text);
        $text = preg_replace('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u', '', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    public static function equals(string $left, string $right): bool
    {
        $left = mb_strtolower(static::sanitize($left), 'UTF-8');
        $right = mb_strtolower(static::sanitize($right), 'UTF-8');

        return $left === $right;
    }
}
