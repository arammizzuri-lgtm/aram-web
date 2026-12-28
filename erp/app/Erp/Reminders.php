<?php

namespace App\Erp;

use App\Erp\Pages\Delivery as DeliveryPage;
use App\Erp\Pages\Order as OrderPage;
use App\Erp\Pages\Paper as PaperPage;
use App\Models\Consignment;
use App\Models\Deal;
use App\Models\DealCharge;
use App\Models\DealLine;
use App\Models\DealPurchase;
use App\Services\Deals\Finished;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\ItemSteps;
use App\Services\Deals\Profit;
use App\Services\Shipping\ConsignmentWriter;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\Pricing;
use Illuminate\Support\Collection;

/**
 * What waits for the owner: one line for each order and kind, not for each item, with the one button that solves it.
 *
 * Read from the orders every time and never stored, so a line goes away by itself when the thing is done elsewhere.
 */
final class Reminders
{
    /** How they stand under what is late: money first, then the rest. */
    private const KINDS = ['accepted', 'changed', 'unsent', 'unbilled', 'cost', 'divide', 'owed', 'loose', 'collect', 'to-buy', 'cargo'];

    /**
     * `opens` is the pop-up of the button, `leads` the page it goes to instead.
     *
     * @return Collection<int, array{key: string, what: string, says: string, about: string, button: string, opens: ?array, leads: ?string, url: string}>
     */
    public static function all(): Collection
    {
        $orders = Deal::query()->orders()->whereNot('status', 'cancelled')->whereKeyNot(Finished::ids())->with(Finished::WITH)->get()
            ->flatMap(fn (Deal $deal) => array_filter(self::ofOrder($deal)));
        $deliveries = Consignment::query()->whereNot('arranged_by', 'client')
            ->whereHas('deals', fn ($deal) => $deal->whereNot('status', 'cancelled')->whereNull('closed_at'))
            ->with('deals.customer')->get()
            ->flatMap(fn (Consignment $delivery) => array_filter(self::ofDelivery($delivery)));

        return $orders->concat($deliveries)
            ->sortBy(fn (array $line) => [-$line['days'], array_search($line['kind'], self::KINDS, true), $line['id']])->values();
    }

    /** @return list<?array<string, mixed>> */
    private static function ofOrder(Deal $deal): array
    {
        Profit::load($deal);
        $invoices = $deal->invoices->where('status', '!=', 'cancelled')->each->setRelation('deal', $deal);
        $steps = $deal->lines->groupBy(fn (DealLine $line) => ItemSteps::of($line));
        $order = [$deal->customer->name ?? 'Client deleted', $deal->number];

        return [
            self::lateFromSupplier($deal, $steps->get('bought') ?? collect(), $order),
            $deal->approved_at === null || $invoices->contains('type', 'goods') ? null
                : self::line('accepted', $deal, $order[0], 'accepted the offer', 'Make invoice', ['invoice', ['deal' => $deal->id]], [$deal->number, self::cash(Profit::of($deal)->clientPays)]),
            self::changed($deal, $invoices, $order),
            // that of a service is sent or left, as the owner likes
            ($unsent = $invoices->where('type', '!=', 'service')->firstWhere('sent_at', null)) === null ? null
                : self::line('unsent', $deal, "Invoice {$unsent->number}", 'not sent yet', 'Send', PaperPage::at($unsent), [...$order, self::cash(Money::of($unsent->total, $unsent->currency))]),
            self::unbilled($deal, $invoices, $order),
            self::owed($deal, $order),
            self::loose($deal, $steps->get('in_china') ?? collect(), $order),
            self::collect($deal, $steps, $order),
            self::toBuy($deal, $steps->get('to_buy') ?? collect(), $invoices->isNotEmpty(), $order),
        ];
    }

    /** @return list<?array<string, mixed>> */
    private static function ofDelivery(Consignment $delivery): array
    {
        $deals = $delivery->deals->where('status', '!=', 'cancelled');
        $clients = [self::few($deals->map(fn (Deal $deal) => $deal->customer->name ?? 'Client deleted'))];
        $late = $delivery->daysLate();
        $app = ['cargo', ['delivery' => $delivery->id]];
        $page = DeliveryPage::getUrl(['delivery' => $delivery->id]);
        $left = $delivery->deals->count() > 1 ? app(ConsignmentWriter::class)->leftToDivide($delivery) : Money::zero('USD');

        return [
            $late ? self::line('delivery-late', $delivery, $delivery->name(), self::days($late).' late', 'Update', $app, [...$clients, 'look in the cargo app'], $late)
                : self::fromTheApp($delivery, $app, $clients),
            $delivery->is_real_cost || ! in_array($delivery->status, ['arrived', 'delivered'], true) ? null
                : self::line('cost', $delivery, $delivery->name(), 'arrived, its cost is '.((float) $delivery->freight_amount ? 'still a guess' : 'not typed yet'), 'Type real cost',
                    $delivery->deals->count() > 1 ? $page : ['deliveryMoney', ['deal' => $deals->first()->id, 'delivery' => $delivery->id, 'real' => true]], $clients),
            Pricing::isCrumb($left) ? null : self::line('divide', $delivery, $delivery->name(),
                $left->isPositive() ? self::cash($left).' of the bill is not divided' : 'the parts are '.self::cash($left->absolute()).' more than the bill', 'Divide', $page, $clients),
        ];
    }

    /** On the way, but its batch number or its day is not known. Of old orders nobody marked as arrived it is not asked. */
    private static function fromTheApp(Consignment $delivery, array $app, array $clients): ?array
    {
        $missing = array_filter([$delivery->typedNumber() === null ? 'batch number' : null, $delivery->dueOn() === null ? 'arrival date' : null]);

        return $missing === [] || $delivery->status !== 'in_transfer' || $delivery->daysGone() === null || $delivery->daysGone() > 90 ? null
            : self::line('cargo', $delivery, $delivery->name(), 'has no '.implode(' or ', $missing).' yet', 'Type it', $app, $clients);
    }

    /** @param  Collection<int, DealLine>  $bought */
    private static function lateFromSupplier(Deal $deal, Collection $bought, array $order): ?array
    {
        $days = $bought->whereNotNull('ready_days')
            ->mapWithKeys(fn (DealLine $line) => [$line->id => (int) $line->bought_at->copy()->addDays($line->ready_days)->diffInDays(Kurdistan::today())])
            ->filter(fn (int $days) => $days > 0);
        if ($days->isEmpty()) {
            return null;
        }
        $late = $bought->whereIn('id', $days->keys());

        return self::line('late', $deal, self::items($late), ($days->unique()->count() > 1 ? 'up to ' : '').self::days($days->max()).' late',
            $late->count() > 1 ? "They're in China" : "It's in China", ['step', ['lines' => $late->modelKeys(), 'to' => 'in_china']],
            [self::few(self::suppliers($deal, $late)), ...$order], $days->max());
    }

    private static function changed(Deal $deal, Collection $invoices, array $order): ?array
    {
        $invoice = $invoices->first(app(InvoiceWriter::class)->differs(...));
        if ($invoice === null) {
            return null;
        }
        ['was' => $was, 'now' => $now] = OrderSheet::changed($invoice);

        return self::line('changed', $deal, "Invoice {$invoice->number}", $was === $now ? 'is not like the order any more' : "says {$was}, now it is {$now}",
            'Update invoice', ['updateInvoice', ['deal' => $deal->id, 'invoice' => $invoice->id]], $order);
    }

    /** A price for the delivery is typed. While nothing is billed and nothing has left, the order is only being prepared. */
    private static function unbilled(Deal $deal, Collection $invoices, array $order): ?array
    {
        $charges = InvoiceWriter::unbilled($deal);
        if ($charges->isEmpty() || $invoices->isEmpty() && ! $charges->contains(fn (DealCharge $charge) => ! in_array($charge->consignment?->status, [null, 'awaiting'], true))) {
            return null;
        }
        $sum = Money::sum(Money::zero($deal->sell_currency), ...$charges->map(fn (DealCharge $charge) => $charge->money($deal->sell_currency)));

        return self::line('unbilled', $deal, $charges->count() > 1 ? "{$charges->count()} things" : $charges->first()->name(), 'not billed yet, '.self::cash($sum),
            'Make invoice', ['invoice', ['deal' => $deal->id, 'charge' => 'all']], $order);
    }

    private static function owed(Deal $deal, array $order): ?array
    {
        $open = $deal->purchases->filter(fn (DealPurchase $purchase) => $purchase->supplier && $purchase->owed()->isPositive() && ! Pricing::isCrumb($purchase->owed()))->values();
        $more = $open->count() - 1;

        return $open->isEmpty() ? null : self::line('owed', $deal, $open[0]->supplier->name, 'still gets '.self::cash($open[0]->owed()), 'Pay',
            ['paid', ['deal' => $deal->id, 'purchase' => $open[0]->id]], [...$order, $more ? "{$more} more ".($more > 1 ? 'suppliers' : 'supplier') : null]);
    }

    /** @param  Collection<int, DealLine>  $inChina */
    private static function loose(Deal $deal, Collection $inChina, array $order): ?array
    {
        $loose = $inChina->whereNull('consignment');

        return $loose->isEmpty() ? null : self::line('loose', $deal, self::items($loose), 'in China without a delivery', 'Put on delivery',
            ['putOn', ['deal' => $deal->id, 'line' => $loose->modelKeys()]], $order);
    }

    /** Arrived here, or at the warehouse of the cargo company that the client chose: there the work ends. */
    private static function collect(Deal $deal, Collection $steps, array $order): ?array
    {
        $theirs = $steps->get('arrived') === null;
        $ready = $theirs ? ($steps->get('in_china') ?? collect())->where('consignment.arranged_by', 'client') : $steps->get('arrived');

        return $ready->isEmpty() ? null : self::line('collect', $deal, self::items($ready), $theirs ? 'in China for their cargo' : 'arrived', $theirs ? 'Given to cargo' : 'Handed over',
            ['step', ['lines' => $ready->modelKeys(), 'to' => 'handed_over']], [...$order, self::few($ready->map(fn (DealLine $line) => $line->consignment->name()))]);
    }

    /** One supplier after the other, as they are paid; last what has no supplier. @param Collection<int, DealLine> $toBuy */
    private static function toBuy(Deal $deal, Collection $toBuy, bool $billed, array $order): ?array
    {
        if ($toBuy->isEmpty() || ! ($billed || $deal->approved_at !== null || $deal->payments->isNotEmpty())) {
            return null;
        }
        $first = $toBuy->firstWhere('deal_purchase_id', '!=', null);
        $now = $toBuy->where('deal_purchase_id', $first?->deal_purchase_id);
        $more = $toBuy->count() - $now->count();

        return self::line('to-buy', $deal, self::items($now), 'to buy', 'Mark as bought',
            $first ? ['bought', ['deal' => $deal->id, 'line' => $now->modelKeys()]] : ['step', ['lines' => $now->modelKeys(), 'to' => 'bought']],
            [self::few(self::suppliers($deal, $now)), ...$order, $more ? "{$more} more ".($more > 1 ? 'items' : 'item').' to buy' : null]);
    }

    /**
     * @param  array{0: string, 1: array<string, mixed>}|string  $does  a pop-up, or the page where it is solved
     * @param  list<?string>  $about
     * @return array<string, mixed>
     */
    private static function line(string $kind, Deal|Consignment $of, string $what, string $says, string $button, array|string $does, array $about, int $days = 0): array
    {
        return [
            'key' => "{$kind}:{$of->id}", 'kind' => $kind, 'id' => $of->id, 'days' => $days,
            'what' => $what, 'says' => $says, 'about' => implode(', ', array_filter($about)), 'button' => $button,
            'opens' => is_array($does) ? $does : null, 'leads' => is_array($does) ? null : $does,
            'url' => $of instanceof Deal ? OrderPage::getUrl(['deal' => $of->id]) : DeliveryPage::getUrl(['delivery' => $of->id]),
        ];
    }

    /** @param  Collection<int, DealLine>  $lines */
    private static function items(Collection $lines): string
    {
        return self::few($lines->map->label(), ' and ');
    }

    private static function suppliers(Deal $deal, Collection $lines): Collection
    {
        return $deal->purchases->whereIn('id', $lines->pluck('deal_purchase_id'))->map(fn (DealPurchase $purchase) => $purchase->supplier?->name)->filter();
    }

    /** "Lamp, Chair and 5 more" */
    private static function few(Collection $names, string $last = ', '): string
    {
        $names = $names->unique()->values();

        return $names->count() > 3 ? "{$names[0]}, {$names[1]} and ".($names->count() - 2).' more' : $names->join(', ', $last);
    }

    private static function days(int $days): string
    {
        return $days === 1 ? '1 day' : "{$days} days";
    }

    private static function cash(Money $amount): string
    {
        return Pricing::cash($amount)->short();
    }
}
