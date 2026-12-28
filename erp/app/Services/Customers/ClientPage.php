<?php

namespace App\Services\Customers;

use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\Deal;
use App\Models\DealLine;
use App\Models\Quotation;
use App\Services\Deals\ItemSteps;
use App\Support\Money;
use App\Support\PaperWords;
use App\Support\Pricing;
use App\Support\Typed;
use Illuminate\Support\Collection;

/**
 * What a client sees on their private page.
 *
 * A fixed list of words, never a model, like PaperSheet: where their goods are but no date for it,
 * and no cost, supplier, link, note, name of a delivery or profit, because nothing here asks for one.
 * It starts from the papers that went out to them. What is on none of these is not said here.
 */
final class ClientPage
{
    /** Where the photo of an item is, for them. */
    public static function photo(Customer $client, ?string $path): ?string
    {
        return blank($path) ? null : route('client.photo', [$client->page_token, 'small', basename($path)], false);
    }

    /**
     * What went out to them and still stands: the offers without an invoice for the goods after them, and the invoices.
     *
     * @return array{offers: Collection<int, Quotation>, invoices: Collection<int, CustomerInvoice>}
     */
    public static function papers(Customer $client): array
    {
        $invoices = CustomerInvoice::query()->whereBelongsTo($client)->whereHas('deal')->whereNotIn('status', ['draft', 'cancelled'])
            // changed after it went out, it is "not sent" until it goes out again; they had it all the same
            // and a service is known to them from the moment it is charged: it is in their balance
            ->where(fn ($sent) => $sent->whereNotNull('sent_at')->orWhere('version', '>', 1)->orWhere('type', 'service'))
            ->with(['lines', 'allocations'])->oldest('id')->get();
        $offers = Quotation::query()->whereHas('deal', fn ($deal) => $deal->whereBelongsTo($client)->whereNot('status', 'cancelled'))
            ->whereIn('status', ['sent', 'approved'])->whereNotNull('sent_at')->with(['deal', 'lines'])->oldest('id')->get();
        $billed = $invoices->where('type', 'goods')->groupBy('deal_id')->map->max('created_at');

        return [
            'offers' => $offers->reject(fn (Quotation $offer) => $billed->get($offer->deal_id)?->gte($offer->created_at))->values(),
            'invoices' => $invoices,
        ];
    }

    /** What stands and did not go out, so it is not on the page: for the owner. @return Collection<int, CustomerInvoice|Quotation> */
    public static function unsent(Customer $client): Collection
    {
        $invoices = CustomerInvoice::query()->whereBelongsTo($client)->whereHas('deal')->whereNotIn('status', ['draft', 'cancelled'])
            ->whereNull('sent_at')->where('version', 1)->whereNot('type', 'service')->oldest('id')->get();
        $offers = Quotation::query()->where('status', 'draft')->whereHas('deal', fn ($deal) => $deal->whereBelongsTo($client)->whereNot('status', 'cancelled')
            ->whereDoesntHave('invoices', fn ($invoice) => $invoice->where('type', 'goods')->whereNot('status', 'cancelled')))->oldest('id')->get();

        return $invoices->toBase()->concat($offers);
    }

    /** @return array<string, mixed> */
    public static function of(Customer $client, string $language): array
    {
        $account = app(CustomerAccount::class);
        ['offers' => $offers, 'invoices' => $invoices] = self::papers($client);
        [$services, $ofOrders] = $invoices->partition('type', 'service');
        [$accepted, $open] = $offers->partition->isApproved();
        $movements = $account->movements($client, $invoices);
        [$left, $credit] = collect($account->owes($client, $invoices))->partition->isPositive();
        $say = fn (Money $money) => PaperWords::money(Pricing::cash($money), $language, short: true);

        [$earlier, $orders] = Deal::query()->whereKey($ofOrders->concat($accepted)->pluck('deal_id')->unique())->with('lines.consignment')
            ->latest('deal_date')->latest('id')->get()
            ->map(fn (Deal $deal) => self::order($client, $deal, $ofOrders->where('deal_id', $deal->id), $accepted->where('deal_id', $deal->id), $language, $say))
            ->partition(fn (array $order) => $order['done'] && ! $open->contains('deal_id', $order['id']));
        $shown = fn (Collection $orders) => $orders->map(fn (array $order) => array_diff_key($order, ['done' => 1, 'id' => 1]))->values()->all();

        return [
            'name' => ($language === 'ckb' ? $client->name_ku : null) ?: $client->name,
            'left' => $left->map($say)->values()->all(),
            'credit' => $credit->map(fn (Money $money) => $say($money->absolute()))->values()->all(),
            'before' => ($before = $movements->firstWhere('kind', 'earlier')) === null ? null : $say($before['amount']),
            'offers' => $open->map(fn (Quotation $offer) => [
                'id' => $offer->id,
                ...self::paper($client, 'offer', $offer, $language),
                'order' => $offer->deal->number,
                'date' => PaperWords::day($offer->quotation_date, $language),
                'total' => $say(Money::of($offer->total, $offer->currency)),
            ])->values()->all(),
            'orders' => $shown($orders),
            'earlier' => $shown($earlier),
            'services' => $services->reverse()->map(fn (CustomerInvoice $invoice) => ['name' => ($line = $invoice->lines->first()) === null ? PaperWords::get('invoice', $language)
                : (($language === 'ckb' ? $line->description_ku : null) ?: $line->description)] + self::row($client, 'invoice', $invoice, $language, $say, self::isLeft($invoice, $language, $say)))->values()->all(),
            'payments' => $movements->whereIn('kind', ['payment', 'back'])->reverse()->map(fn (array $line) => [
                'date' => PaperWords::day($line['date'], $language),
                'amount' => $say($line['amount']),
                // dinars for an invoice in dollars, and the other way round
                'counted' => array_keys($line['counts']) === [$line['amount']->currency] ? null
                    : collect($line['counts'])->map(fn (Money $money) => $say($money->absolute()))->implode(' + '),
                'back' => $line['kind'] === 'back',
            ])->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, CustomerInvoice>  $invoices
     * @param  Collection<int, Quotation>  $accepted
     * @return array<string, mixed>
     */
    private static function order(Customer $client, Deal $deal, Collection $invoices, Collection $accepted, string $language, callable $say): array
    {
        $cancelled = $deal->status === 'cancelled';
        $items = $cancelled ? collect() : self::items($deal, $invoices->concat($accepted)->flatMap->lines->pluck('deal_line_id')->filter()->unique());
        $word = fn (string $word) => PaperWords::get($word, $language);

        return [
            'id' => $deal->id,
            'done' => ($deal->closed_at !== null || $items->every(fn (DealLine $line) => $line->handed_over_at !== null)) && ! $invoices->contains(fn (CustomerInvoice $invoice) => $invoice->left()->isPositive()),
            'number' => $deal->number,
            'cancelled' => $cancelled,
            'items' => $items->map(fn (DealLine $line) => self::item($client, $line, $language))->values()->all(),
            'papers' => [
                ...$accepted->map(fn (Quotation $offer) => self::row($client, 'offer', $offer, $language, $say, $word('accepted'))),
                ...$invoices->map(fn (CustomerInvoice $invoice) => self::row($client, $invoice->type === 'shipping' ? 'delivery_invoice' : 'invoice', $invoice, $language, $say,
                    self::isLeft($invoice, $language, $say))),
            ],
        ];
    }

    /**
     * The items on these papers, all the parts of one that was split, and what was sent again for them.
     *
     * @param  Collection<int, int>  $onPaper
     * @return Collection<int, DealLine>
     */
    private static function items(Deal $deal, Collection $onPaper): Collection
    {
        // the part that is named on a paper may be deleted by now, the others still count
        $all = $deal->lines()->withTrashed()->get(['id', 'split_from_id', 'resent_for_id'])->keyBy('id');
        $item = function (DealLine $line) use ($all, &$item): int {
            $first = $line->resent_for_id === null ? null : $all->get($line->resent_for_id);

            return $first === null ? $line->root() : $item($first);
        };
        $shown = $all->only($onPaper->all())->map($item);

        return $deal->lines->filter(fn (DealLine $line) => $shown->contains($item($line)));
    }

    /** @return array<string, mixed> */
    private static function item(Customer $client, DealLine $line, string $language): array
    {
        $steps = array_keys(ItemSteps::for($line));
        $step = ItemSteps::of($line);
        $theirCargo = $step === 'handed_over' && ! in_array('arrived', $steps, true);

        return [
            'name' => ($language === 'ckb' ? $line->description_ku : null) ?: $line->description ?: PaperWords::get('item', $language).' '.($line->display_order + 1),
            'quantity' => Typed::shown($line->quantity).' '.PaperWords::unit($line->unit, $language),
            'photo' => self::photo($client, $line->photo_path),
            'again' => $line->resent_for_id !== null,
            'step' => PaperWords::get($theirCargo ? 'step_to_cargo' : "step_{$step}", $language),
            'at' => array_search($step, $steps, true),
            'of' => count($steps) - 1,
        ];
    }

    /** "Paid", or "Left to pay $80". */
    private static function isLeft(CustomerInvoice $invoice, string $language, callable $say): string
    {
        return $invoice->isPaid() ? PaperWords::get('paid', $language) : PaperWords::get('left', $language).' '.$say($invoice->left());
    }

    /** @return array<string, ?string> */
    private static function row(Customer $client, string $title, CustomerInvoice|Quotation $paper, string $language, callable $say, string $says): array
    {
        return [
            ...self::paper($client, $title, $paper, $language),
            'date' => PaperWords::day($paper->invoice_date ?? $paper->quotation_date, $language),
            'total' => $say(Money::of($paper->total, $paper->currency)),
            'says' => $says,
        ];
    }

    /** @return array{name: string, url: string} */
    private static function paper(Customer $client, string $title, CustomerInvoice|Quotation $paper, string $language): array
    {
        return [
            'name' => PaperWords::get($title, $language)." {$paper->number}",
            'url' => route('client.paper', [$client->page_token, $paper instanceof Quotation ? 'offer' : 'invoice', $paper->id], false),
        ];
    }
}
