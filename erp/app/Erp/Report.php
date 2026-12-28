<?php

namespace App\Erp;

use App\Erp\Pages\Client;
use App\Erp\Pages\Order;
use App\Erp\Pages\Orders;
use App\Erp\Pages\Reports;
use App\Erp\Pages\Supplier;
use App\Models\Consignment;
use App\Models\Deal;
use App\Models\DealCharge;
use App\Models\DealLine;
use App\Models\DealPurchase;
use App\Models\Expense;
use App\Models\SupplierPayment;
use App\Services\Deals\Profit;
use App\Services\Deals\SupplierPaymentWriter;
use App\Services\Reporting\BusinessMetrics;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\Pricing;
use App\Support\Typed;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * The orders of a time, by the day of the order, from eight sides.
 *
 * Each order brings the profit of its own page. What belongs to no single item or supplier stands in a
 * last row, so every table of the profit adds up to the sum on top.
 */
final class Report
{
    /** table => [its name, what one row of it is] */
    public const TABLES = [
        'months' => ['Months', 'Month'],
        'orders' => ['Orders', 'Client'],
        'clients' => ['Clients', 'Client'],
        'suppliers' => ['Suppliers', 'Supplier'],
        'items' => ['Items', 'Item'],
        'deliveries' => ['Deliveries', 'Delivery'],
        'sending' => ['Sending money', 'Sent by'],
        'expenses' => ['Expenses', 'Kind'],
    ];

    /** The tables that can stand by the most profit or by the lowest %. */
    public const SORTED = ['orders', 'clients', 'suppliers', 'items'];

    private const EARNED = ['pays' => 'Clients pay', 'costs' => 'It costs me', 'profit' => 'My profit', 'percent' => '%'];

    /**
     * @param  Collection<int, Profit>  $orders  by the id of the order
     * @param  Collection<int, Expense>  $general  what the business itself cost
     */
    private function __construct(
        private readonly Carbon $from,
        private readonly Carbon $to,
        private readonly Collection $orders,
        private readonly Collection $general,
    ) {}

    /** @return array{Carbon, Carbon} from the first order or expense to the last one, and today at least */
    public static function always(): array
    {
        $today = Carbon::instance(Kurdistan::today());

        return [
            Carbon::parse(min(array_filter([Deal::min('deal_date'), Expense::min('expense_date'), $today])))->startOfDay(),
            Carbon::parse(max(Deal::max('deal_date'), Expense::max('expense_date'), $today))->endOfDay(),
        ];
    }

    public static function of(Carbon $from, Carbon $to): self
    {
        $metrics = app(BusinessMetrics::class);
        $orders = $metrics->orders($from, $to);
        Models::make($orders->map(fn (Profit $order) => $order->deal))->loadMissing('expenses.category');

        return new self($from, $to, $orders, $metrics->generalExpenses($from, $to)->with('category')->get());
    }

    /** The same for a part of its time, without reading it again. */
    public function within(Carbon $from, Carbon $to): self
    {
        return new self($from, $to, $this->orders->filter(fn (Profit $order) => $order->deal->deal_date->betweenIncluded($from, $to)),
            $this->general->filter(fn (Expense $cost) => $cost->expense_date->betweenIncluded($from, $to)));
    }

    /** @return array<string, float> what is left for the owner of each day on which something counts, the first day first */
    public function byDay(): array
    {
        $days = [];
        foreach ($this->orders as $order) {
            $days[$day = $order->deal->deal_date->toDateString()] = ($days[$day] ?? 0) + $order->profit->toFloat();
        }
        foreach ($this->general as $cost) {
            $days[$day = $cost->expense_date->toDateString()] = ($days[$day] ?? 0) - (float) $cost->base_amount;
        }
        ksort($days);

        return $days;
    }

    /** @return array{orders: int, open: int, expected: Money, general: Money, left: Money, pays: Money, costs: Money, profit: Money, percent: ?float, parts: array{pays: array<string, Money>, costs: array<string, Money>}} */
    public function sum(): array
    {
        $parts = ['pays' => [], 'costs' => []];
        foreach ($this->orders as $order) {
            foreach (OrderSheet::parts($order) as $side => $of) {
                foreach ($of as $name => $money) {
                    $parts[$side][$name] = ($parts[$side][$name] ?? Money::zero('USD'))->plus($money);
                }
            }
        }
        $open = $this->orders->reject(fn (Profit $order) => $order->isFinal());

        return self::month($this->orders, $this->general) + ['open' => $open->count(), 'expected' => self::added($open->map(fn (Profit $order) => $order->profit)), 'parts' => $parts];
    }

    /**
     * One table with its numbers as they are, for the screen and for Excel.
     *
     * @return array{columns: array<string, string>, rows: list<array{key: string, name: string, facts: array<string, mixed>, url: ?string, cells: array<string, mixed>}>, total: array{cells: array<string, mixed>}}
     */
    public function table(string $table, string $sort = 'profit'): array
    {
        return match ($table) {
            'orders' => $this->orders($sort),
            'clients' => $this->clients($sort),
            'suppliers' => $this->suppliers($sort),
            'items' => $this->items($sort),
            'deliveries' => $this->deliveries(),
            'sending' => $this->sending(),
            'expenses' => $this->expenses(),
            default => $this->months(),
        };
    }

    /** @return array<string, mixed> */
    private function months(): array
    {
        $orders = $this->orders->groupBy(fn (Profit $order) => $order->deal->deal_date->format('Y-m'));
        $general = $this->general->groupBy(fn (Expense $cost) => $cost->expense_date->format('Y-m'));

        return [
            'columns' => ['orders' => 'Orders'] + self::EARNED + ['general' => 'General expenses', 'left' => 'Left for me'],
            'rows' => $orders->keys()->merge($general->keys())->unique()->sortDesc()->map(fn (string $month) => [
                'key' => $month,
                'name' => ($first = Carbon::parse("{$month}-01"))->format('F Y'),
                'facts' => [],
                'url' => Reports::getUrl(['period' => 'days', 'from' => $first->max($this->from)->toDateString(), 'to' => $first->copy()->endOfMonth()->min($this->to)->toDateString(), 'table' => 'orders'], panel: 'new'),
                'cells' => self::month($orders->get($month, collect()), $general->get($month, collect())),
            ])->values()->all(),
            'total' => ['cells' => self::month($this->orders, $this->general)],
        ];
    }

    /** @return array<string, mixed> */
    private function orders(string $sort): array
    {
        return $this->earned(self::EARNED, $sort, $this->whole(fn (Deal $deal) => $deal->id), fn (Deal $deal) => [
            'name' => self::client($deal),
            'facts' => ['Order' => $deal->number, 'Date' => $deal->deal_date, 'State' => match (true) {
                (bool) $deal->is_service => lcfirst($deal->charges->first()?->name() ?? 'service'),
                $deal->status === 'cancelled' => 'cancelled',
                $this->orders[$deal->id]->isFinal() => null,
                default => 'expected',
            }],
            'url' => Order::getUrl(['deal' => $deal->id], panel: 'new'),
        ]);
    }

    /** @return array<string, mixed> */
    private function clients(string $sort): array
    {
        return $this->earned(['orders' => 'Orders'] + self::EARNED, $sort, $this->whole(fn (Deal $deal) => $deal->customer_id), fn (Deal $deal) => [
            'name' => self::client($deal),
            'facts' => [],
            'url' => $deal->customer ? Client::getUrl(['customer' => $deal->customer_id], panel: 'new') : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function suppliers(string $sort): array
    {
        $parts = [];
        foreach ($this->live() as $id => $order) {
            $purchases = $order->deal->purchases->keyBy('id');
            $shares = $order->shares();
            foreach ($order->deal->lines as $line) {
                $purchase = $purchases->get($line->deal_purchase_id);
                $parts[] = ['key' => $purchase?->supplier_id, 'of' => $purchase, 'order' => $id] + $shares[$line->id];
            }
            foreach ($purchases as $purchase) {
                $beside = $order->besideItems($purchase);
                $beside->isZero() || $parts[] = ['key' => $purchase->supplier_id, 'of' => $purchase, 'order' => $id, 'pays' => Money::zero('USD'), 'costs' => $beside];
            }
        }

        return $this->earned(['orders' => 'Orders'] + self::EARNED, $sort, collect($parts), fn (?DealPurchase $purchase) => [
            'name' => $purchase === null ? 'No supplier yet' : $purchase->supplier->name ?? 'Supplier deleted',
            'facts' => [],
            'url' => $purchase?->supplier ? Supplier::getUrl(['supplier' => $purchase->supplier_id], panel: 'new') : null,
        ], 'Not of one supplier');
    }

    /** @return array<string, mixed> */
    private function items(string $sort): array
    {
        $parts = [];
        foreach ($this->live() as $id => $order) {
            $shares = $order->shares();
            foreach ($order->deal->lines as $line) {
                $parts[] = ['key' => mb_strtolower(trim($line->description)), 'of' => $line, 'order' => $id] + $shares[$line->id];
            }
        }
        // what was sent again is not sold twice
        $sold = collect($parts)->groupBy('key')->map(fn (Collection $of) => $of->pluck('of')->whereNull('resent_for_id')->groupBy(fn (DealLine $line) => trim((string) $line->unit))
            ->map(fn (Collection $lines, string $unit) => trim(Typed::shown($lines->sum(fn (DealLine $line) => (float) $line->quantity)).' '.$unit))->implode(', '));

        return $this->earned(['orders' => 'Orders'] + self::EARNED, $sort, collect($parts), fn (DealLine $line, string $key) => [
            'name' => trim($line->description) ?: 'Without a name',
            'facts' => ['Quantity' => $sold[$key]],
            'url' => $key === '' ? null : Orders::getUrl(['show' => 'all', 'q' => trim($line->description)], panel: 'new'),
        ], 'Not of one item');
    }

    /** @return array<string, mixed> the deliveries of these orders: how many, how long, and what they bring and cost */
    private function deliveries(): array
    {
        $names = Consignment::WAYS + ['client' => "The client's own cargo", '' => 'Without a delivery'];
        $parts = $this->orders->flatMap(function (Profit $order): array {
            $deal = $order->deal;
            $live = $deal->status !== 'cancelled';
            $nothing = Money::zero('USD');
            $loose = $deal->charges->where('kind', 'delivery')->whereNotIn('consignment_id', $deal->consignments->modelKeys());

            return [
                ...$deal->consignments->map(fn (Consignment $delivery) => [
                    'key' => $delivery->arranged_by === 'client' ? 'client' : $delivery->mode, 'of' => $delivery, 'pays' => $live ? $order->charged($delivery) : $nothing, 'costs' => Profit::deliveryCost($delivery),
                ]),
                ...($live ? $loose->map(fn (DealCharge $charge) => ['key' => '', 'of' => null, 'pays' => $deal->toBase($charge->money($deal->sell_currency)), 'costs' => $nothing]) : []),
            ];
        });
        $cells = function (Collection $parts): array {
            $deliveries = $parts->pluck('of')->filter()->unique('id');

            return ['number' => $deliveries->count() ?: null, 'days' => self::days($deliveries)] + self::cells(0, $parts->pluck('pays'), $parts->pluck('costs'));
        };
        $rows = $parts->groupBy('key');

        return [
            'columns' => ['number' => 'Deliveries', 'days' => 'Days', 'pays' => 'Clients pay', 'costs' => 'It costs me', 'profit' => 'My profit'],
            'rows' => collect($names)->intersectByKeys($rows)->map(fn (string $name, string $way) => ['key' => $way, 'name' => $name, 'facts' => [], 'url' => null, 'cells' => $cells($rows[$way])])->values()->all(),
            'total' => ['cells' => $cells($parts)],
        ];
    }

    /** @return array<string, mixed> what sending money to China costs, by the way it went */
    private function sending(): array
    {
        $parts = $this->orders->flatMap(fn (Profit $order) => $order->deal->purchases->flatMap->payments->map(fn (SupplierPayment $payment) => [
            'way' => SupplierPaymentWriter::METHODS[$payment->method] ?? 'Another way',
            'sent' => $order->deal->toBase(Money::of($payment->amount, $payment->currency)),
            'costs' => Profit::sendingCost($order->deal, $payment),
        ]));
        $cells = function (Collection $parts): array {
            $known = $parts->whereNotNull('costs');
            [$sent, $costs] = [self::added($known->pluck('sent')), self::added($known->pluck('costs'))];

            return ['number' => $parts->count(), 'sent' => self::added($parts->pluck('sent')), 'costs' => $known->isEmpty() ? null : $costs,
                'share' => $sent->isPositive() ? round($costs->toFloat() / $sent->toFloat() * 100, 1) : null];
        };

        return [
            'columns' => ['number' => 'Payments', 'sent' => 'Arrived', 'costs' => 'Sending cost', 'share' => '%'],
            'rows' => $parts->groupBy('way')->map(fn (Collection $of, string $way) => [
                'key' => $way, 'name' => $way, 'url' => null, 'cells' => $cells($of),
                'facts' => ['Note' => ($open = $of->whereNull('costs')->count()) ? "{$open} without ".($open === 1 ? 'its' : 'their').' real cost' : null],
            ])->sortByDesc(fn (array $row) => $row['cells']['sent']->toFloat())->values()->all(),
            'total' => ['cells' => $cells($parts)],
        ];
    }

    /** @return array<string, mixed> */
    private function expenses(): array
    {
        $all = $this->orders->flatMap(fn (Profit $order) => $order->deal->expenses)->concat($this->general);
        $cells = fn (Collection $costs): array => [
            'orders' => ($of = $costs->whereNotNull('deal_id'))->isEmpty() ? null : self::spent($of),
            'business' => ($of = $costs->whereNull('deal_id'))->isEmpty() ? null : self::spent($of),
            'both' => self::spent($costs),
        ];

        return [
            'columns' => ['orders' => 'Of orders', 'business' => 'Of the business', 'both' => 'Together'],
            'rows' => $all->groupBy(fn (Expense $cost) => $cost->category?->called() ?? 'No kind')
                ->map(fn (Collection $costs, string $kind) => ['key' => $kind, 'name' => $kind, 'facts' => [], 'url' => null, 'cells' => $cells($costs)])
                ->sortByDesc(fn (array $row) => $row['cells']['both']->toFloat())->values()->all(),
            'total' => ['cells' => $cells($all)],
        ];
    }

    /** All tables in one Excel file, a sheet for each. A text stays a text there, also one that begins with "=". */
    public function save(string $file): void
    {
        $plain = new Style;
        [$bold, $money, $date] = [(new Style)->setFontBold(), (new Style)->setFormat('$#,##0.00'), (new Style)->setFormat('d mmm yyyy')];
        $cell = fn (mixed $value): Cell => match (true) {
            $value instanceof Money => Cell::fromValue(round($value->toFloat(), 2), $money),
            $value instanceof DateTimeInterface => Cell::fromValue($value, $date),
            is_string($value) => new StringCell($value, $plain),
            default => Cell::fromValue($value, $plain),
        };
        $writer = new Writer;
        $writer->openToFile($file);

        foreach (self::TABLES as $key => [$name, $of]) {
            ['columns' => $columns, 'rows' => $rows, 'total' => $total] = $this->table($key);
            $facts = array_keys($rows[0]['facts'] ?? []);
            $sheet = $key === array_key_first(self::TABLES) ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName($name);
            $sheet->setColumnWidth(34, 1);
            $sheet->setColumnWidthForRange(17, 2, 1 + count($facts) + count($columns));
            $row = fn (string $name, array $facts, array $cells) => array_map($cell, [$name, ...array_values($facts), ...array_map(fn (string $column) => $cells[$column] ?? null, array_keys($columns))]);

            $writer->addRow(new Row(array_map($cell, [$of, ...$facts, ...array_values($columns)]), $bold));
            foreach ($rows as $line) {
                $writer->addRow(new Row($row($line['name'], $line['facts'] ?: array_fill_keys($facts, null), $line['cells'])));
            }
            $writer->addRow(new Row($row('Together', array_fill_keys($facts, null), $total['cells']), $bold));
        }
        $writer->close();
    }

    /**
     * A table of the profit: the parts with the same key are one row, and what is in no part is the last one.
     *
     * @param  array<string, string>  $columns
     * @param  Collection<int, array{key: mixed, of: mixed, order: int, pays: Money, costs: Money}>  $parts
     * @param  Closure(mixed, string): array{name: string, facts: array<string, mixed>, url: ?string}  $about
     * @return array<string, mixed>
     */
    private function earned(array $columns, string $sort, Collection $parts, Closure $about, ?string $rest = null): array
    {
        $by = $sort === 'percent' ? fn (array $row) => $row['cells']['percent'] ?? -INF : fn (array $row) => -$row['cells']['profit']->toFloat();
        $rows = $parts->groupBy('key')->map(fn (Collection $of, int|string $key) => $about($of->last()['of'], (string) $key) + [
            'key' => (string) $key,
            'cells' => self::cells($of->pluck('order')->unique()->reject(fn (int $id) => self::isService($this->orders[$id]))->count(), $of->pluck('pays'), $of->pluck('costs')),
        ])->sortBy($by)->values();
        $total = self::month($this->orders, $this->general);
        $left = self::cells(0, [$total['pays'], self::added($parts->pluck('pays'))->negated()], [$total['costs'], self::added($parts->pluck('costs'))->negated()]);

        if ($rest !== null && ! (Pricing::isCrumb($left['pays']) && Pricing::isCrumb($left['costs']))) {
            $rows->push(['key' => 'rest', 'name' => $rest, 'facts' => array_map(fn () => null, $rows[0]['facts'] ?? []), 'url' => null, 'cells' => [...$left, 'orders' => null, 'percent' => null]]);
        }

        return ['columns' => $columns, 'rows' => $rows->all(), 'total' => ['cells' => $total]];
    }

    /** @return Collection<int, array<string, mixed>> each order as one part */
    private function whole(Closure $key): Collection
    {
        return $this->orders->map(fn (Profit $order) => ['key' => $key($order->deal), 'of' => $order->deal, 'order' => $order->deal->id, 'pays' => $order->income, 'costs' => $order->cost])->values();
    }

    /** @return Collection<int, Profit> what is lost on a cancelled order is of no item */
    private function live(): Collection
    {
        return $this->orders->reject(fn (Profit $order) => $order->deal->status === 'cancelled');
    }

    /**
     * @param  iterable<Money>  $pays
     * @param  iterable<Money>  $costs
     * @return array{orders: int, pays: Money, costs: Money, profit: Money, percent: ?float}
     */
    private static function cells(int $orders, iterable $pays, iterable $costs): array
    {
        [$pays, $costs] = [self::added($pays), self::added($costs)];
        $profit = $pays->minus($costs);

        return ['orders' => $orders, 'pays' => $pays, 'costs' => $costs, 'profit' => $profit, 'percent' => $pays->isPositive() ? round($profit->toFloat() / $pays->toFloat() * 100, 1) : null];
    }

    /**
     * What the orders of a month bring, and what the business leaves of it.
     *
     * @param  Collection<int, Profit>  $orders
     * @param  Collection<int, Expense>  $general
     * @return array<string, mixed>
     */
    private static function month(Collection $orders, Collection $general): array
    {
        $cells = self::cells($orders->reject(self::isService(...))->count(), $orders->map(fn (Profit $order) => $order->income), $orders->map(fn (Profit $order) => $order->cost));

        return $cells + ['general' => $spent = self::spent($general), 'left' => $cells['profit']->minus($spent)];
    }

    /** @param  Collection<int, Expense>  $costs */
    private static function spent(Collection $costs): Money
    {
        return self::added($costs->map(fn (Expense $cost) => Money::of($cost->base_amount, 'USD')));
    }

    /** @param  iterable<Money>  $amounts */
    private static function added(iterable $amounts): Money
    {
        return Money::sum(Money::zero('USD'), ...collect($amounts)->values());
    }

    /**
     * How long they travelled, on average. Not on the way yet, or handed to the client's cargo, says nothing about it.
     *
     * @param  Collection<int, Consignment>  $deliveries
     */
    private static function days(Collection $deliveries): ?int
    {
        $days = $deliveries->filter(fn (Consignment $delivery) => $delivery->shipped_at && $delivery->arrived_at?->gt($delivery->shipped_at))
            ->avg(fn (Consignment $delivery) => $delivery->shipped_at->diffInDays($delivery->arrived_at));

        return $days === null ? null : (int) round($days);
    }

    /** Work without an order: it earns, and is no order. */
    private static function isService(Profit $order): bool
    {
        return (bool) $order->deal->is_service;
    }

    private static function client(Deal $deal): string
    {
        return $deal->customer->name ?? 'Client deleted';
    }
}
