<?php

namespace App\Support;

use InvalidArgumentException;

/** A number the way people type it: 1,300 · ١٣٠٠ · ¥35.25 · 3,5. */
final class Typed
{
    /** The number as digits with a point, null for an empty box. What is no number is refused, never read as 0. */
    public static function number(mixed $typed): ?string
    {
        $text = strtr(self::digits((string) $typed), ['٫' => '.', '٬' => ',', '،' => ',', '−' => '-', '٪' => '%']);
        $text = preg_replace('/[\s\x{200B}-\x{200F}\x{202A}-\x{202E}]+|[$¥￥%]|USD|CNY|RMB|IQD|د\.ع/iu', '', $text);

        if ($text === '' && trim((string) $typed) === '') {
            return null;
        }

        [$comma, $point] = [strrpos($text, ','), strrpos($text, '.')];
        $text = match (true) {
            // both are there: the last one is the decimal sign
            $comma !== false && $point !== false => $comma > $point ? strtr(str_replace('.', '', $text), ',', '.') : str_replace(',', '', $text),
            // 3,5 and 35,25 are decimals; 1,300 and 1,470,000 are thousands
            (bool) preg_match('/^-?\d+,\d{1,2}$/', $text) => strtr($text, ',', '.'),
            (bool) preg_match('/^-?\d{1,3}(,\d{3})+$/', $text), (bool) preg_match('/^-?\d{1,3}(\.\d{3}){2,}$/', $text) => str_replace([',', '.'], '', $text),
            default => $text,
        };

        if (! preg_match('/^(-?)(\d*)(\.\d*)?$/', $text, $part) || ! preg_match('/\d/', $text)) {
            throw new InvalidArgumentException('Type a number, like 35.25');
        }

        return $part[1].($part[2] === '' ? '0' : $part[2]).(strlen($part[3] ?? '') > 1 ? $part[3] : '');
    }

    /** The digits of a Kurdish, Arabic or Persian keyboard as 0 to 9. */
    public static function digits(string $typed): string
    {
        return strtr($typed, [
            '٠' => 0, '١' => 1, '٢' => 2, '٣' => 3, '٤' => 4, '٥' => 5, '٦' => 6, '٧' => 7, '٨' => 8, '٩' => 9,
            '۰' => 0, '۱' => 1, '۲' => 2, '۳' => 3, '۴' => 4, '۵' => 5, '۶' => 6, '۷' => 7, '۸' => 8, '۹' => 9,
        ]);
    }

    /** An amount: a number without a minus. */
    public static function amount(mixed $typed): ?string
    {
        $number = self::number($typed);

        return (float) $number < 0 ? throw new InvalidArgumentException('Type it without a minus') : $number;
    }

    /** A phone number as a WhatsApp link wants it: digits only, with the country. Of several numbers the first, and 07… is in Iraq. */
    public static function international(?string $phone): string
    {
        $first = preg_split('~[/,;،]~u', self::digits((string) $phone))[0];
        $digits = preg_replace(['/\(0\)|\D+/', '/^00/'], '', $first);

        return preg_replace('/^(9640?|0)?(?=7\d{9}$)/', '964', $digits);
    }

    /** The other way: 1300.0000 as 1,300 and 35.2500 as 35.25. */
    public static function shown(string|int|float|null $number): string
    {
        [$whole, $rest] = explode('.', (string) ($number ?? 0)) + [1 => ''];
        $rest = rtrim($rest, '0');

        return preg_replace('/\B(?=(\d{3})+$)/', ',', $whole).($rest === '' ? '' : ".{$rest}");
    }
}
