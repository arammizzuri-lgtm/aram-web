<?php

namespace App\Erp\Pages;

use App\Erp\Page;
use App\Erp\Quick;
use App\Models\Consignment;
use App\Models\CustomerInvoice;
use App\Models\Deal;
use App\Models\DealCharge;
use App\Models\DealLine;
use App\Services\Deals\ItemSteps;
use App\Services\Shipping\ConsignmentWriter;
use App\Support\ItemPhoto;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\Pricing;
use App\Support\Typed;
use Filament\Actions\Action;
use Filament\Panel;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use RuntimeException;

/** One delivery: its bill, each client's part of it and what they pay, and the goods that are on it. */
class Delivery extends Page
{
    protected string $view = 'erp.pages.delivery';

    #[Locked]
    public int $deliveryId;

    /** @var array<string, string> box => what is wrong with what was typed in it */
    public array $wrong = [];

    public static function getRoutePath(Panel $panel): string
    {
        return '/deliveries/{delivery}';
    }

    public function mount(Consignment $delivery): void
    {
        $this->deliveryId = $delivery->id;
    }

    public function back(): array
    {
        return ['label' => 'Deliveries', 'url' => Deliveries::getUrl(panel: 'new')];
    }

    public function getTitle(): string
    {
        return $this->delivery()->name();
    }

    protected function facts(): array
    {
        $delivery = $this->delivery();
        $on = fn (string $what, ?string $day) => $day === null ? null : "{$what} {$day}";

        return ['opens' => 'delivery', 'with' => ['delivery' => $delivery->id], 'title' => 'Change its batch number, its date or how it goes', 'says' => array_filter($delivery->arranged_by === 'client' ? [
            "The client's own cargo", $on('given', Kurdistan::day($delivery->delivered_at)), $delivery->notes,
        ] : [
            ['sea' => 'By sea', 'air_battery' => 'By air with battery'][$delivery->mode] ?? 'By air',
            $on('left China', Kurdistan::day($delivery->shipped_at)),
            $on('arrived', Kurdistan::day($delivery->arrived_at)),
            $delivery->days() ?? match (true) {
                $delivery->arrived_at !== null => null,
                $delivery->due_at !== null => $on('arrives', Kurdistan::day($delivery->due_at)),
                default => $delivery->expected_days ? "{$delivery->expected_days} days" : 'days not typed',
            },
            $delivery->notes,
        ])];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('cargo')->label('Update')->tooltip('What the cargo app says: batch number, where it is, its date')->color('gray')
                ->visible(fn () => $this->delivery()->arranged_by !== 'client' && in_array($this->delivery()->status, ['awaiting', 'in_transfer'], true))
                ->alpineClickHandler(Quick::opens('cargo', ['delivery' => $this->deliveryId, 'here' => true])),
            Action::make('goods')->label('Add goods')->color('gray')->alpineClickHandler(Quick::opens('addGoods', ['delivery' => $this->deliveryId])),
        ];
    }

    private function delivery(): Consignment
    {
        return Consignment::query()->findOrFail($this->deliveryId);
    }

    /** A box was left: its number is saved at once. What is refused stays in the box, with the reason beside it. */
    public function save(string $box, string $typed, ?int $order = null): void
    {
        $writer = app(ConsignmentWriter::class);
        $delivery = $this->delivery();
        $currency = $delivery->freight_currency ?: 'USD';
        $deal = function () use ($delivery, $order): Deal {
            $deal = Deal::locked($order);

            return $delivery->deals()->whereKey($order)->exists() ? $deal : throw new InvalidArgumentException('This order is no longer on the delivery');
        };
        $key = $order === null ? $box : "{$box}-{$order}";
        unset($this->wrong[$key]);

        try {
            DB::transaction(fn () => match ($box) {
                'bill' => $writer->bill($delivery, Typed::amount($typed), $currency, (bool) $delivery->is_real_cost),
                'currency' => $writer->bill($delivery, $delivery->freight_amount, in_array($typed, ['USD', 'CNY', 'IQD'], true) ? $typed : 'USD', (bool) $delivery->is_real_cost),
                'real' => $writer->bill($delivery, $delivery->freight_amount ?? self::parts($delivery), $currency, $typed === 'real'),
                'cost' => $writer->part($delivery, $deal(), Typed::amount($typed)),
                'price' => $writer->charge($deal(), $delivery, $delivery->arranged_by === 'client' ? 'handling' : 'delivery', 'typed', Typed::amount($typed)),
                'cartons', 'kg', 'cbm' => $writer->size($delivery, $deal(), $box, Typed::amount($typed)),
                'divide' => $writer->divide($delivery, $typed === 'kg' ? 'kg' : 'cbm'),
                default => abort(404),
            });
        } catch (InvalidArgumentException|RuntimeException $refused) {
            Quick::isForTheOwner($refused) || throw $refused;
            $this->wrong[$key] = $refused->getMessage();
        }
    }

    /** Nobody typed the whole bill, but every part of it. */
    private static function parts(Consignment $delivery): string
    {
        $sum = $delivery->deals()->sum('consignment_deal.freight_share');

        return (float) $sum ? (string) $sum : throw new InvalidArgumentException('Type the bill first');
    }

    public function inChina(int $item, bool $there): void
    {
        $line = $this->delivery()->lines()->find($item) ?? abort(404);

        ItemSteps::move(collect([$line]), $there ? 'in_china' : 'bought');
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $delivery = Consignment::query()->with(['deals.customer', 'deals.invoices', 'lines.supplier', 'lines.consignment', 'charges.invoiceLines.invoice'])->findOrFail($this->deliveryId);
        $own = $delivery->arranged_by === 'client';
        $deals = $delivery->deals->sortBy('id')->values();
        $left = app(ConsignmentWriter::class)->leftToDivide($delivery);
        $cost = $delivery->costBase();
        $pays = Money::sum(Money::zero('USD'), ...$delivery->charges->map(fn (DealCharge $charge) => Money::of($charge->amount_base ?? 0, 'USD')));

        return [
            'id' => $delivery->id,
            'own' => $own,
            'status' => $delivery->step(),
            'steps' => $own ? ['awaiting' => 'Collecting in China', 'delivered' => 'Given to their cargo']
                : Consignment::STEPS,
            'press' => collect(Consignment::STEPS)->map(fn (string $name, string $step) => Quick::moves($delivery, $step, here: true))->all(),
            'late' => $delivery->daysLate() ?: null,
            'size' => self::size($delivery),
            'divides' => $own || $deals->count() < 2 || $delivery->freight_amount === null ? [] : ($delivery->isAir() ? ['kg' => 'kg', 'cbm' => 'CBM'] : ['cbm' => 'CBM', 'kg' => 'kg']),
            'battery' => Consignment::batteries($delivery->mode, $delivery->lines),
            'shared' => $deals->count() > 1,
            'bill' => [
                'amount' => $delivery->freight_amount === null ? '' : Typed::shown($delivery->freight_amount),
                'currency' => $delivery->freight_currency ?: 'USD',
                'real' => (bool) $delivery->is_real_cost,
            ],
            'left' => $deals->count() > 1 && $left->isPositive() ? self::cash($left) : null,
            'over' => $deals->count() > 1 && $left->isNegative() ? self::cash($left->absolute()) : null,
            'pays' => $pays->isZero() ? null : self::cash($pays),
            // only when every part of the cost is known
            'earns' => $own || $pays->isZero() || $delivery->freight_amount === null || $left->isPositive() ? null : self::cash($pays->minus($cost)),
            'orders' => $deals->map(fn (Deal $deal) => self::order($deal, $delivery))->all(),
        ];
    }

    /** "59 cartons, 1,867 kg, 7.14 CBM": the same sum as in the app of the cargo company. */
    private static function size(Consignment $delivery): string
    {
        return collect(['cartons' => 'cartons', 'kg' => 'kg', 'cbm' => 'CBM'])
            ->map(fn (string $unit, string $of) => ($sum = round($delivery->deals->sum(fn (Deal $deal) => (float) $deal->pivot->$of), 4)) > 0 ? Typed::shown($sum)." {$unit}" : null)
            ->filter()->implode(', ');
    }

    /** @return array<string, mixed> one order on this delivery */
    private static function order(Deal $deal, Consignment $delivery): array
    {
        $charge = $delivery->charges->firstWhere('deal_id', $deal->id);
        $lines = $delivery->lines->where('deal_id', $deal->id);
        $billed = $charge?->invoiceLines->pluck('invoice')->filter(fn (?CustomerInvoice $invoice) => $invoice && $invoice->status !== 'cancelled')->first()?->number;
        $collecting = $delivery->status === 'awaiting';
        $waiting = $lines->whereNull('handed_over_at');

        return [
            'id' => $deal->id,
            'url' => Order::getUrl(['deal' => $deal->id]),
            'client' => $deal->customer->name ?? 'Client deleted',
            'number' => $deal->number,
            'items' => $lines->count() > 3 ? $lines->count().' items' : $lines->map->label()->implode(', '),
            'cost' => $deal->pivot->share_is_manual || (float) $deal->pivot->freight_share ? Typed::shown($deal->pivot->freight_share) : '',
            ...collect(['cartons', 'kg', 'cbm'])->mapWithKeys(fn (string $of) => [$of => $deal->pivot->$of === null ? '' : Typed::shown($deal->pivot->$of)])->all(),
            'sign' => $deal->sell_currency === 'IQD' ? 'IQD' : '$',
            'price' => $charge ? Typed::shown($charge->amount) : '',
            'how' => self::how($charge, $deal->sell_currency ?: 'USD'),
            'charge' => $charge?->id,
            'billed' => $billed,
            'canBill' => $billed === null && (float) $charge?->amount && $deal->invoices->where('type', 'goods')->contains('status', '!=', 'cancelled'),
            'lines' => $lines->map(fn (DealLine $line) => self::line($line, $collecting))->values()->all(),
            'notInChina' => $collecting ? $waiting->whereNull('in_china_at')->pluck('id')->values()->all() : [],
            'waiting' => $delivery->status === 'arrived' ? $waiting->pluck('id')->values()->all() : [],
        ];
    }

    /** @return array<string, mixed> */
    private static function line(DealLine $line, bool $collecting): array
    {
        $ready = $collecting && $line->in_china_at === null && $line->bought_at && $line->ready_days ? $line->bought_at->addDays($line->ready_days) : null;

        return [
            'id' => $line->id,
            'name' => $line->label(),
            'photo' => ItemPhoto::url($line->photo_path),
            'says' => implode(', ', array_filter([Typed::shown($line->quantity).' '.$line->unit, $line->supplier?->name])),
            'state' => match (true) {
                $ready !== null => 'ready about '.$ready->format('j M'),
                $collecting && $line->bought_at === null && $line->in_china_at === null => 'not bought yet',
                $line->handed_over_at !== null => lcfirst(ItemSteps::name($line)).' '.$line->handed_over_at->format('j M'),
                default => null,
            },
            'late' => (bool) $ready?->lessThan(Kurdistan::today()),
            'tick' => $collecting && $line->handed_over_at === null,
            'there' => $line->in_china_at !== null,
        ];
    }

    /** How the price is counted, when it was not simply typed. */
    private static function how(?DealCharge $charge, string $currency): ?string
    {
        $value = $charge?->method_value;
        $money = fn (): string => self::cash(Money::of($value, $currency));

        return match ($charge?->method) {
            'cost_plus_percent' => 'my cost + '.Typed::shown($value).'%',
            'cost_plus_amount' => "my cost + {$money()}",
            'per_kg' => Typed::shown($charge->method_quantity)." kg at {$money()}",
            'per_cbm' => Typed::shown($charge->method_quantity)." CBM at {$money()}",
            'exact' => 'my cost',
            default => null,
        };
    }

    private static function cash(Money $amount): string
    {
        return Pricing::cash($amount)->short();
    }
}
