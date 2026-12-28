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

        // the statement
        'statement' => ['Statement', 'کەشف حساب'],
        'day' => ['Day', 'ڕۆژ'],
        'payment' => ['Payment', 'پارەدان'],
        'rounded' => ['Rounded', 'نزیککردنەوە'],
        'in_USD' => ['Dollars', 'دۆلار'],
        'in_IQD' => ['Dinars', 'دینار'],
        'in_CNY' => ['Yuan', 'یوان'],
        'no_movements' => ['No invoices and no payments yet', 'هێشتا هیچ پسوڵەیەک و هیچ پارەدانێک نییە'],

        // WhatsApp: the link to their private page, and its PIN in a message of its own
        'page_link' => ['This is your private page for your orders, invoices and payments:', 'ئەمە پەڕەی تایبەتی تۆیە بۆ داواکارییەکان، پسوڵەکان و پارەدانەکانت:'],
        'page_pin' => ['The PIN of your page', 'ژمارە نهێنیی پەڕەکەت'],

        // the door of their private page
        'pin_title' => ['Enter your PIN', 'ژمارە نهێنییەکەت بنووسە'],
        'pin_text' => ['We sent you a PIN of four digits. This phone will remember it for 90 days.', 'ژمارەیەکی نهێنیی ٤ ژمارەییمان بۆ ناردوویت. مۆبایلەکەت بۆ ماوەی ٩٠ ڕۆژ لەبیری دەکات.'],
        'pin_open' => ['Open my page', 'پەڕەکەم بکەرەوە'],
        'pin_wrong' => ['That PIN is not right. Please try again.', 'ئەو ژمارە نهێنییە دروست نییە. تکایە دووبارە هەوڵبدەرەوە.'],
        'pin_many' => ['Too many tries. Please wait 15 minutes, or ask us.', 'هەوڵی زۆر درا. تکایە ١٥ خولەک چاوەڕێ بکە، یان لێمان بپرسە.'],
        'closed' => ['This page is closed. Please ask us.', 'ئەم پەڕەیە داخراوە. تکایە پەیوەندیمان پێوە بکە.'],

        // their private page: where an item is
        'step_to_buy' => ['Will be ordered', 'داوا دەکرێت'],
        'step_bought' => ['Ordered', 'داواکراوە'],
        'step_in_china' => ['In China', 'لە چین'],
        'step_on_the_way' => ['On the way', 'لە ڕێگایە'],
        'step_arrived' => ['Arrived', 'گەیشتووە'],
        'step_handed_over' => ['Handed over', 'ڕادەست کراوە'],
        'step_to_cargo' => ['Given to your cargo', 'ڕادەستی کارگۆکەت کراوە'],
        'accepted' => ['Accepted', 'قبوڵکراوە'],
        'sent_again' => ['Sent again', 'دووبارە نێردراوە'],

        // and the rest of it
        'theme' => ['Light or dark', 'ڕووناک یان تاریک'],
        'whatsapp' => ['WhatsApp', 'واتسئاپ'],
        'nothing_yet' => ['Your orders will be here as soon as we send you the first price offer or invoice.', 'داواکارییەکانت لێرە دەبن هەر کە یەکەم پێشنیاری نرخ یان پسوڵەمان بۆ ناردیت.'],
        'nothing_left' => ['Nothing left to pay', 'هیچ پارەیەک نەماوە بیدەیت'],
        'credit' => ['Your money with us', 'پارەی تۆ لای ئێمە'],
        'before' => ['From before', 'لە پێشووەوە'],
        'waiting' => ['Waiting for you', 'چاوەڕێی تۆیە'],
        'see_it' => ['See it', 'سەیری بکە'],
        'accept' => ['I accept', 'قبوڵی دەکەم'],
        'accept_sure' => ['Do you accept this offer for {total}?', 'ئەم پێشنیارە بە {total} قبوڵ دەکەیت؟'],
        'accept_yes' => ['Yes, I accept', 'بەڵێ، قبوڵی دەکەم'],
        'accept_done' => ['Thank you. You accepted the offer.', 'سوپاس. پێشنیارەکەت قبوڵ کرد.'],
        'not_valid' => ['That is not valid any more. What counts now is on this page.', 'ئەوە چیتر کارپێکراو نییە. ئەوەی ئێستا دروستە لەم پەڕەیەدایە.'],
        'services' => ['Services', 'خزمەتگوزارییەکان'],
        'earlier_orders' => ['Earlier orders', 'داواکارییەکانی پێشوو'],
        'payments' => ['Payments', 'پارەدانەکان'],
        'counted' => ['counted as {amount}', 'بە {amount} هەژمارکرا'],
        'more' => ['{count} more', '{count}ی تر'],
        'back' => ['Back', 'گەڕانەوە'],
        'save_pdf' => ['Save the PDF', 'PDF پاشەکەوت بکە'],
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

    /** "$1,300.00", "$0.0525", "37,500 IQD"; short is "$1,300". In Kurdish the number is tied together, or a minus would jump to its other side. */
    public static function money(Money $money, ?string $language = 'en', bool $short = false): string
    {
        $needed = strlen(rtrim(substr((string) strrchr($money->amount, '.'), 1), '0'));
        $number = $money->format(max($needed, $money->currency === 'IQD' || $short && $needed === 0 ? 0 : 2), ['USD' => '$', 'CNY' => '¥'][$money->currency] ?? '');
        $number = $language === 'ckb' ? "\u{2066}{$number}\u{2069}" : $number;

        return $money->currency === 'IQD' ? $number.($language === 'ckb' ? ' دینار' : ' IQD') : $number;
    }

    public static function day(?CarbonInterface $day, ?string $language = 'en'): ?string
    {
        return $day?->format($language === 'ckb' ? 'd/m/Y' : 'j M Y');
    }
}
