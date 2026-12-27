<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Every word a client can read on a paper, in English and Sorani.
 *
 * In one list on purpose: the owner reads the Kurdish once, here, before any
 * client does.
 */
final class PaperWords
{
    private const WORDS = [
        'invoice' => ['Invoice', 'پسوڵە'],
        'delivery_invoice' => ['Delivery invoice', 'پسوڵەی گەیاندن'],
        'offer' => ['Price offer', 'پێشنیاری نرخ'],
        'updated' => ['Updated', 'نوێکرایەوە'],
        'cancelled' => ['Cancelled', 'هەڵوەشاوەتەوە'],
        'old' => ['Old version', 'وەشانی کۆن'],
        'for' => ['For', 'بۆ'],
        'order' => ['Order', 'داواکاری'],
        'item' => ['Item', 'کاڵا'],
        'quantity' => ['Quantity', 'ژمارە'],
        'price' => ['Price each', 'نرخی یەکە'],
        'amount' => ['Amount', 'کۆ'],
        'subtotal' => ['Subtotal', 'کۆی گشتی'],
        'discount' => ['Discount', 'داشکاندن'],
        'total' => ['Total', 'کۆی کۆتایی'],
        'paid' => ['Paid', 'دراوە'],
        'left' => ['Left to pay', 'ماوە'],
        'page' => ['Page {page} of {pages}', 'پەڕەی {page} لە {pages}'],
        'hello' => ['Hello,', 'سڵاو،'],

        'delivery' => ['Delivery', 'گەیاندن'],
        'delivery_sea' => ['Delivery by sea', 'گەیاندن بە دەریا'],
        'delivery_air' => ['Delivery by air', 'گەیاندن بە فڕۆکە'],
        'handling' => ['Handling', 'خزمەتگوزاری'],
        'commission' => ['Service & handling', 'کرێی خزمەتگوزاری'],
        'money_back' => ['Money back', 'گەڕاندنەوەی پارە'],
        'items' => ['items', 'کاڵا'],
    ];

    /** The units offered on the order page. Any other stays as it was typed. */
    private const UNITS = [
        'pcs' => 'دانە', 'set' => 'سێت', 'm' => 'مەتر', 'm²' => 'م²', 'm³' => 'م³', 'kg' => 'کیلۆ', 'box' => 'کارتۆن', 'roll' => 'ڕۆڵ', 'pair' => 'جووت',
    ];

    public static function get(string $word, ?string $language = 'en'): string
    {
        return self::WORDS[$word][$language === 'ckb' ? 1 : 0];
    }

    public static function unit(?string $unit, ?string $language = 'en'): string
    {
        $unit = strtr(trim((string) $unit), ['m2' => 'm²', 'm3' => 'm³']);

        return $language === 'ckb' ? self::UNITS[$unit] ?? $unit : $unit;
    }

    /** "$1,300.00", "$0.0525", "37,500 IQD". In Kurdish the number is tied together, or a minus would jump to its other side. */
    public static function money(Money $money, ?string $language = 'en'): string
    {
        $needed = strlen(rtrim(substr((string) strrchr($money->amount, '.'), 1), '0'));
        $number = $money->format(max($needed, $money->currency === 'IQD' ? 0 : 2), ['USD' => '$', 'CNY' => '¥'][$money->currency] ?? '');
        $number = $language === 'ckb' ? "\u{2066}{$number}\u{2069}" : $number;

        return $money->currency === 'IQD' ? $number.($language === 'ckb' ? ' دینار' : ' IQD') : $number;
    }

    public static function day(?CarbonInterface $day, ?string $language = 'en'): ?string
    {
        return $day?->format($language === 'ckb' ? 'd/m/Y' : 'j M Y');
    }
}
