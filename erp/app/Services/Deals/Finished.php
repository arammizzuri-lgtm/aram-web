<?php

namespace App\Services\Deals;

use App\Models\CustomerInvoice;
use App\Models\Deal;
use App\Models\DealCharge;
use App\Services\Customers\CustomerAccount;
use App\Support\Pricing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;

/**
 * An order is finished when everything is handed over, billed and paid on both sides and nothing can
 * change its profit any more, or when the owner pressed "Finish". A cancelled order never is.
 */
final class Finished
{
    /** Load these first when asking about many orders. */
    public const WITH = [...Profit::WITH, 'customer', 'charges.consignment.lines', 'invoices.lines', 'payments.allocations'];

    /** What open() looks at beside the order itself, and beside what is paid: that is asked every time. */
    private const PARTS = [
        'lines', 'charges', 'adjustments', 'consignments', 'purchases', 'purchases.costs', 'purchases.payments', 'invoices', 'invoices.lines',
    ];

    /**
     * All finished orders. They pile up over the years and every list asks for them, so one that was
     * found finished is not worked out again for as long as nothing of it was written since.
     *
     * @return Collection<int, int>
     */
    public static function ids(): Collection
    {
        $pressed = Deal::query()->orders()->whereNot('status', 'cancelled')->whereNotNull('closed_at')->pluck('id');
        $looksDone = fn () => Deal::query()->whereNot('status', 'cancelled')->whereNull('closed_at')
            ->whereHas('lines')->whereDoesntHave('lines', fn ($line) => $line->whereNull('handed_over_at'))
            ->whereHas('invoices', fn ($invoice) => $invoice->where('type', 'goods')->whereNot('status', 'cancelled'))
            ->whereDoesntHave('invoices', fn ($invoice) => $invoice->notPaid());

        $known = self::unchanged($looksDone())->pluck('id');
        $new = $looksDone()->whereKeyNot($known)->with(self::WITH)->get()->filter(fn (Deal $deal) => self::open($deal) === [])->modelKeys();

        if ($new !== []) {
            // past the model: looking at an order is no change of it
            Deal::query()->whereKey($new)->toBase()->update(['finished_at' => now()]);
        }

        return $pressed->concat($known)->concat($new);
    }

    /** Written in the same second counts as written after it, and what was deleted counts too. */
    private static function unchanged(Builder $orders): Builder
    {
        $orders->whereColumn('deals.updated_at', '<', 'deals.finished_at');

        foreach (self::PARTS as $part) {
            $orders->whereDoesntHave($part, fn (Builder $any) => $any->withoutGlobalScope(SoftDeletingScope::class)
                ->where(fn (Builder $any) => $any->whereColumn($any->qualifyColumn('updated_at'), '>=', 'deals.finished_at')
                    ->when($part === 'consignments', fn (Builder $any) => $any->orWhereColumn('consignment_deal.updated_at', '>=', 'deals.finished_at'))));
        }

        return $orders;
    }

    /** @return list<string> what is still to do, in words */
    public static function open(Deal $deal): array
    {
        $deal->loadMissing(self::WITH);
        $invoices = $deal->invoices->where('status', '!=', 'cancelled')->each->setRelation('deal', $deal);
        $waiting = $deal->lines->whereNull('handed_over_at')->count();
        $owed = Pricing::byCurrency($invoices->map->left());

        return [
            ...Profit::whatIsOpen($deal),
            ...$deal->lines->isEmpty() ? ['It has no items yet'] : [],
            ...$waiting ? [$waiting === 1 ? '1 item is not handed over' : "{$waiting} items are not handed over"] : [],
            ...$invoices->contains('type', 'goods') ? [] : ['The goods have no invoice'],
            ...InvoiceWriter::unbilled($deal)->map(fn (DealCharge $charge) => $charge->name().' is not billed'),
            ...$invoices->filter(app(InvoiceWriter::class)->differs(...))->map(fn (CustomerInvoice $invoice) => "Invoice {$invoice->number} is older than the order"),
            ...$owed === [] ? [] : ["{$deal->customer?->name} has ".CustomerAccount::words($owed).' left to pay'],
        ];
    }
}
