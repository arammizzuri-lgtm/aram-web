<?php

namespace App\Services\Deals;

use App\Models\Company;
use App\Models\CustomerInvoice;
use App\Models\CustomerInvoiceLine;
use App\Models\Quotation;
use App\Models\QuotationLine;
use App\Support\ItemPhoto;
use App\Support\Money;
use App\Support\PaperWords;
use App\Support\Typed;
use Closure;

/**
 * An invoice or a price offer as the client reads it.
 *
 * A fixed list of words, never a model: no cost, supplier, link, private note or
 * delivery time can get onto the paper, because nothing here asks for one.
 */
final class PaperSheet
{
    /** Units of a line that is an amount and no more: commission, a delivery, money back. (The ERP before this one wrote "shipment".) */
    private const ONLY_AN_AMOUNT = ['item', 'shipment'];

    public static function find(string $kind, int $id): CustomerInvoice|Quotation
    {
        return match ($kind) {
            'invoice' => CustomerInvoice::query()->whereHas('deal')->findOrFail($id),
            'offer' => Quotation::query()->whereHas('deal')->findOrFail($id),
            default => abort(404),
        };
    }

    public static function kind(CustomerInvoice|Quotation $paper): string
    {
        return $paper instanceof Quotation ? 'offer' : 'invoice';
    }

    /** Where it stands, for the owner. */
    public static function state(CustomerInvoice|Quotation $paper): string
    {
        return match (true) {
            $paper->status === 'cancelled' => 'withdrawn',
            $paper->status === 'approved' => $paper->approval_channel === 'page' ? 'accepted on their page' : 'accepted',
            $paper->status === 'rejected' => 'they said no',
            $paper->status === 'superseded' => 'replaced by a newer one',
            $paper->sent_at !== null => 'sent',
            $paper instanceof CustomerInvoice && $paper->version > 1 => 'updated, not sent yet',
            default => 'not sent yet',
        };
    }

    /**
     * @param  ?Closure(?string): ?string  $photo  the address of a photo, for somebody else than the owner
     * @return array<string, mixed>
     */
    public static function of(CustomerInvoice|Quotation $paper, ?int $version = null, ?Closure $photo = null): array
    {
        $photo ??= ItemPhoto::url(...);
        $paper = $version === null ? $paper : self::before($paper, $version);
        $offer = $paper instanceof Quotation;
        $deal = $paper->deal;
        $client = $offer ? $deal->customer : $paper->customer;
        $company = Company::current();

        $language = $paper->language === 'ckb' ? 'ckb' : 'en';
        $word = fn (string $word) => PaperWords::get($word, $language);
        $money = fn (mixed $amount) => PaperWords::money(Money::of($amount ?? 0, $paper->currency), $language);
        $title = $offer ? 'offer' : ($paper->type === 'shipping' ? 'delivery_invoice' : 'invoice');

        $rows = $paper->lines->loadMissing('dealLine')->map(function (CustomerInvoiceLine|QuotationLine $line) use ($language, $money, $photo): array {
            $counted = ! in_array($line->unit, self::ONLY_AN_AMOUNT, true);
            $item = $counted ? $line->dealLine : null;

            return [
                // a Kurdish name or a photo that was added to the item later is only an addition
                'name' => ($language === 'ckb' ? $line->description_ku ?: $item?->description_ku : null) ?: $line->description,
                'more' => $line->specification,
                'photo' => $photo($line->photo_path ?: $item?->photo_path),
                'quantity' => $counted ? Typed::shown($line->quantity).' '.PaperWords::unit($line->unit, $language) : null,
                'price' => $counted ? $money($line->unit_price) : null,
                'amount' => $money($line->line_total),
            ];
        });

        return [
            'language' => $language,
            // of the window and of the file, so it stays in English
            'name' => PaperWords::get($title)." {$paper->number}".($version === null ? '' : " (old {$version})"),
            'title' => $word($title),
            'number' => $paper->number,
            'date' => PaperWords::day($offer ? $paper->quotation_date : $paper->invoice_date, $language),
            'updated' => $offer || $version !== null ? null : PaperWords::day($paper->updated_on, $language),
            'stamp' => match (true) {
                $paper->status === 'cancelled' => $word('cancelled'),
                $version !== null || $paper->status === 'superseded' => $word('old'),
                default => null,
            },
            'from' => ['name' => $company->name ?? config('app.name'), 'lines' => array_filter([$company?->address, $company?->phone])],
            'for' => ['name' => ($language === 'ckb' ? $client?->name_ku : null) ?: $client?->name, 'lines' => array_filter([$client?->phone, $client?->billing_address])],
            'order' => $deal->number,
            'hasPhotos' => $has = $rows->contains(fn (array $row) => $row['photo'] !== null),
            'photos' => $has && ($paper->show_photos ?? true),
            'quantities' => $rows->contains(fn (array $row) => $row['quantity'] !== null),
            'rows' => $rows->values()->all(),
            ...self::sums($paper, $version === null, $money, $word),
            'notes' => $paper->notes ?: $deal->customer_notes,
        ];
    }

    /**
     * The small sums, and the one that matters: what is left, or the total while nothing is paid.
     *
     * @return array{sums: list<array{string, string}>, due: array{string, string}}
     */
    private static function sums(CustomerInvoice|Quotation $paper, bool $now, callable $money, callable $word): array
    {
        $total = Money::of($paper->total, $paper->currency);
        // what was paid at the time of an old one is written nowhere
        $left = $now && $paper instanceof CustomerInvoice && $paper->status !== 'cancelled' ? $paper->left() : $total;
        $paid = $total->minus($left);
        $sums = (float) $paper->discount ? [[$word('subtotal'), $money($paper->subtotal)], [$word('discount'), $money('-'.$paper->discount)]] : [];

        return match (true) {
            ! $paid->isPositive() => ['sums' => $sums, 'due' => [$word('total'), $money($total->amount)]],
            $left->isPositive() => ['sums' => [...$sums, [$word('total'), $money($total->amount)], [$word('paid'), $money($paid->amount)]], 'due' => [$word('left'), $money($left->amount)]],
            default => ['sums' => [...$sums, [$word('total'), $money($total->amount)]], 'due' => [$word('paid'), $money($total->amount)]],
        };
    }

    /** The invoice as the client had it before it was updated. */
    private static function before(CustomerInvoice|Quotation $paper, int $version): CustomerInvoice
    {
        abort_unless($paper instanceof CustomerInvoice, 404);
        $was = $paper->versions()->where('version', $version)->firstOrFail()->snapshot;

        return (new CustomerInvoice)->setRawAttributes($was['invoice'])
            ->setRelation('lines', CustomerInvoiceLine::hydrate($was['lines']))
            ->setRelation('customer', $paper->customer)->setRelation('deal', $paper->deal);
    }
}
