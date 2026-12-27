<?php

use App\Models\Consignment;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerPayment;
use App\Models\Deal;
use App\Services\Currency\LastRate;
use App\Services\Customers\CustomerAccount;
use App\Services\Deals\DealWriter;
use App\Services\Deals\PaymentWriter;
use App\Services\Deals\Profit;
use App\Services\Shipping\ConsignmentWriter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Brings the orders of the old pages along to the new ones.
 *
 * First it writes down what the old pages said each order earned and each client
 * owed, then it fills the new fields with what the old rows imply, and last it
 * writes down the new numbers and why they differ. The page "What changed" shows
 * that list. Papers, payments, photos and prices stay as they are.
 *
 * All of it happens or none of it, and it happens once.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('old_numbers')) {
            Schema::create('old_numbers', function (Blueprint $table): void {
                $table->id();
                $table->string('kind', 10); // order: what it earned; client: what they owe
                $table->unsignedBigInteger('record_id');
                $table->decimal('was', 18, 4);
                $table->decimal('now', 18, 4)->default(0);
                $table->json('because')->nullable(); // reason => dollars
                $table->unique(['kind', 'record_id']);
            });
        }

        if (DB::table('old_numbers')->exists()) {
            return;
        }

        $this->keepACopy();

        DB::transaction(function (): void {
            $this->rememberOrders();
            $this->rememberClients();

            $this->whatHappenedToTheItems();
            $this->invoices();
            Deal::query()->withTrashed()->each(fn (Deal $deal) => app(DealWriter::class)->freezeMoneySent($deal));
            $withoutRate = $this->paymentsWithoutARate();
            $this->dinarsForDinars();

            $this->compareOrders();
            $this->compareClients($withoutRate);
        });
    }

    public function down(): void
    {
        // The facts stay: they were true. The copy made before the update has the rows as they were.
        Schema::dropIfExists('old_numbers');
    }

    /** The deploy makes a copy too, but throws it away ten deploys later. Without a copy nothing is changed. */
    private function keepACopy(): void
    {
        $copy = storage_path('app/private/backups/before-new-erp.sqlite');

        if (is_file($database = DB::getDatabaseName())) { // the tests keep theirs in memory
            File::ensureDirectoryExists(dirname($copy));
            File::copy($database, $copy) || throw new RuntimeException("No copy of the database could be made at {$copy}.");
        }
    }

    // ------------------------------------------------ the old arithmetic

    private function rememberOrders(): void
    {
        $sum = fn ($rows, string $what) => $rows->groupBy('deal_id')->selectRaw("deal_id, sum({$what}) as total")->pluck('total', 'deal_id');
        $live = fn (string $table) => DB::table($table)->whereNull("{$table}.deleted_at");

        $parts = [
            $sum($live('deal_lines'), 'sell_total_base - cost_total_base'),
            $sum($live('deal_purchases'), 'discount_base'),
            $sum($live('deal_purchases')->join('purchase_costs', 'deal_purchase_id', 'deal_purchases.id'), '-purchase_costs.base_amount'),
            $sum($live('consignments')->join('consignment_deal', 'consignment_id', 'consignments.id'), '-freight_share_base'),
            $sum($live('expenses'), '-base_amount'),
        ];

        foreach ($live('deals')->get() as $deal) {
            $rate = match ($deal->deal_commission_currency ?: $deal->sell_currency) {
                'IQD' => (float) $deal->iqd_usd_rate ?: 1,
                'CNY' => (float) $deal->rmb_usd_rate ?: 1,
                default => 1,
            };

            $this->remember('order', $deal->id, $deal->status === 'cancelled' ? 0 : array_sum(array_map(fn ($part) => $part[$deal->id] ?? 0, $parts))
                + max(0, $deal->deal_commission) / $rate + $deal->supplier_discount_base - $deal->customer_discount_base);
        }
    }

    private function rememberClients(): void
    {
        $billed = DB::table('customer_invoices')->whereNull('deleted_at')->whereNot('status', 'cancelled')->groupBy('customer_id')->selectRaw('customer_id, sum(total_base) as total')->pluck('total', 'customer_id');
        $paid = DB::table('customer_payments')->whereNull('deleted_at')->groupBy('customer_id')->selectRaw('customer_id, sum(base_amount) as total')->pluck('total', 'customer_id');

        foreach (DB::table('customers')->whereNull('deleted_at')->get(['id', 'opening_balance']) as $client) {
            $this->remember('client', $client->id, $client->opening_balance + ($billed[$client->id] ?? 0) - ($paid[$client->id] ?? 0));
        }
    }

    private function remember(string $kind, int $id, float $was): void
    {
        DB::table('old_numbers')->insert(['kind' => $kind, 'record_id' => $id, 'was' => round($was, 4)]);
    }

    // ------------------------------------------- the facts of the old rows

    private function whatHappenedToTheItems(): void
    {
        $fill = fn (string $of, int $id, string $fact, string $when) => DB::table('deal_lines')
            ->where($of, $id)->whereNull($fact)->update([$fact => substr($when, 0, 10).' 00:00:00']);

        $purchases = DB::table('deal_purchases')->whereNull('deleted_at')->get();

        foreach ($purchases->whereIn('status', ['ordered', 'paid_partial', 'paid', 'received']) as $purchase) {
            $fill('deal_purchase_id', $purchase->id, 'bought_at', $purchase->ordered_at ?? $purchase->created_at);

            if ($purchase->status === 'received') {
                $fill('deal_purchase_id', $purchase->id, 'in_china_at', $purchase->updated_at);
            }
        }

        // the old form asked for the cargo company's bill, so what is there is no guess
        DB::table('consignments')->whereNotNull('freight_amount')->update(['is_real_cost' => true]);

        $deliveries = DB::table('consignment_deal')
            ->join('consignments', 'consignments.id', 'consignment_id')
            ->whereNull('consignments.deleted_at')
            ->get(['deal_id', 'consignments.*'])
            ->groupBy('deal_id');

        // with two deliveries only the owner knows which item went on which
        foreach ($deliveries->filter(fn ($of) => $of->count() === 1) as $dealId => $only) {
            $delivery = $only->first();
            $items = DB::table('deal_lines')->where('deal_id', $dealId)
                ->where(fn ($query) => $query->whereNull('deal_purchase_id')->orWhereNotIn('deal_purchase_id', $purchases->where('status', 'cancelled')->pluck('id')))
                ->pluck('id');

            DB::table('deal_lines')->whereIn('id', $items)->update(['consignment_id' => $delivery->id]);

            foreach ($items as $item) {
                $fill('id', $item, 'bought_at', $delivery->created_at);
                $fill('id', $item, 'in_china_at', $delivery->created_at);

                if ($delivery->status === 'delivered') {
                    $fill('id', $item, 'handed_over_at', $delivery->delivered_at ?? $delivery->updated_at);
                }
            }
        }

        DB::table('deals')->where('status', 'closed')->whereNull('closed_at')->update(['closed_at' => DB::raw('updated_at')]);

        foreach (DB::table('deals')->whereIn('status', ['delivered', 'closed'])->get() as $deal) {
            $fill('deal_id', $deal->id, 'handed_over_at', ($deliveries[$deal->id] ?? collect())->max('delivered_at') ?? $deal->closed_at ?? $deal->updated_at);
        }

        // nobody waits for it any more, so it is delivered
        foreach (Consignment::query()->whereNot('status', 'delivered')->whereHas('lines')->withMax('lines', 'handed_over_at')->get() as $delivery) {
            $handedOver = $delivery->lines_max_handed_over_at;
            $handedOver === null || app(ConsignmentWriter::class)->settleHandedOver($delivery, Carbon::parse($handedOver));
        }
    }

    private function invoices(): void
    {
        DB::table('customer_invoices')->whereNotIn('status', ['cancelled', 'draft'])->update(['sent_at' => DB::raw('issued_at')]);
        DB::table('customer_invoices')->where('status', 'draft')->update(['status' => 'issued', 'issued_at' => DB::raw('created_at')]);

        $forDeliveries = DB::table('customer_invoices')->whereNot('customer_invoices.status', 'cancelled')->whereNull('customer_invoices.deleted_at')->whereNot('type', 'goods')
            ->join('deals', 'deals.id', 'deal_id')
            ->get(['customer_invoices.*', 'sell_currency', 'iqd_usd_rate']);

        foreach ($forDeliveries as $invoice) {
            $rate = $invoice->sell_currency === 'IQD' ? (float) $invoice->iqd_usd_rate ?: 1 : 1;
            $amount = $invoice->currency === $invoice->sell_currency ? $invoice->total : $invoice->total_base * $rate;
            $line = DB::table('customer_invoice_lines')->where('customer_invoice_id', $invoice->id)->orderBy('display_order')->first();
            $deliveries = DB::table('consignment_deal')->join('consignments', 'consignments.id', 'consignment_id')
                ->whereNull('consignments.deleted_at')->where('deal_id', $invoice->deal_id)->pluck('consignment_id');

            $charge = DB::table('deal_charges')->insertGetId([
                'deal_id' => $invoice->deal_id,
                'consignment_id' => $deliveries->count() === 1 ? $deliveries->first() : null,
                'kind' => $invoice->type === 'shipping' ? 'delivery' : 'other',
                'label' => $line?->description,
                'label_ku' => $line?->description_ku,
                'method' => 'typed',
                'amount' => round($amount, 4),
                'amount_base' => round($amount / $rate, 4),
                'created_at' => $invoice->created_at,
                'updated_at' => $invoice->updated_at,
            ]);

            DB::table('customer_invoice_lines')->where('customer_invoice_id', $invoice->id)->update(['deal_charge_id' => $charge]);
        }
    }

    /** @return array<int, float> what the client's balance goes up by, by client */
    private function paymentsWithoutARate(): array
    {
        $changed = [];

        foreach (CustomerPayment::query()->where('currency', 'IQD')->whereRaw('coalesce(exchange_rate, 0) <= 1')->get() as $payment) {
            $rate = $this->rateOn($payment->paid_at->toDateString());

            if ($rate !== null) {
                $was = (float) $payment->base_amount;
                $now = (float) app(PaymentWriter::class)->amend($payment, ['exchange_rate' => $rate])->base_amount;
                $changed[$payment->customer_id] = ($changed[$payment->customer_id] ?? 0) + $was - $now;
            }
        }

        return $changed;
    }

    /** The rate of the order nearest in time: the last one before that day, else the first one after. */
    private function rateOn(string $day): ?string
    {
        $orders = DB::table('deals')->where('iqd_usd_rate', '>', 1);

        return (clone $orders)->whereDate('deal_date', '<=', $day)->orderByDesc('deal_date')->orderByDesc('id')->value('iqd_usd_rate')
            ?? (clone $orders)->orderBy('deal_date')->orderBy('id')->value('iqd_usd_rate')
            ?? app(LastRate::class)->of('IQD');
    }

    /**
     * A dinar invoice is settled by dinars, whatever they were worth that day.
     *
     * The old pages matched the dollars instead, so a client who paid every dinar
     * still owed a little, or was owed a little.
     */
    private function dinarsForDinars(): void
    {
        $payments = app(PaymentWriter::class);

        $wrong = DB::table('customer_payment_allocations as matched')
            ->join('customer_payments as payment', 'payment.id', 'customer_payment_id')
            ->join('customer_invoices as invoice', 'invoice.id', 'customer_invoice_id')
            ->where(['payment.currency' => 'IQD', 'invoice.currency' => 'IQD'])
            ->whereRaw('abs(matched.amount - matched.base_amount * payment.exchange_rate) >= 1')
            ->distinct()
            ->pluck('payment.id');

        CustomerPayment::query()->orderBy('paid_at')->orderBy('id')->findMany($wrong)->each(fn (CustomerPayment $payment) => $payments->matchAgain($payment));

        // and what is left of any money pays the oldest invoice first
        CustomerInvoice::query()->whereNot('status', 'cancelled')->orderBy('invoice_date')->orderBy('id')->get()
            ->each(fn (CustomerInvoice $invoice) => $payments->rematch($invoice));
    }

    // ----------------------------------------------- the numbers of now

    private function compareOrders(): void
    {
        foreach (Deal::query()->with(Profit::WITH)->lazyById(100) as $deal) {
            $profit = Profit::of($deal);
            $now = $profit->counts ? $profit->profit->toFloat() : 0.0;

            $this->compare('order', $deal->id, $now, fn (float $was) => match (true) {
                $deal->status === 'cancelled' => ['cancelled' => $now],
                ! $profit->counts => ['nothing_yet' => -$was],
                default => [
                    'delivery' => $profit->charges->toFloat(),
                    'sending' => -$profit->sending->toFloat(),
                    'rate' => $profit->rateDifference->toFloat(),
                ],
            }, 'rounding');
        }
    }

    /** @param array<int, float> $withoutRate */
    private function compareClients(array $withoutRate): void
    {
        foreach (Customer::query()->get() as $client) {
            $this->compare('client', $client->id, app(CustomerAccount::class)->inDollars($client)->toFloat(),
                fn () => ['no_rate' => $withoutRate[$client->id] ?? 0.0], 'dinars');
        }
    }

    /** @param Closure(float): array<string, float> $reasons */
    private function compare(string $kind, int $id, float $now, Closure $reasons, string $rest): void
    {
        $row = DB::table('old_numbers')->where(['kind' => $kind, 'record_id' => $id]);
        $was = (float) $row->value('was');
        $because = $reasons($was);
        $because[$rest] = $now - $was - array_sum($because);

        $row->update([
            'now' => $now,
            'because' => json_encode(array_filter(array_map(fn (float $amount) => round($amount, 4), $because), fn (float $amount) => abs($amount) >= 0.005)),
        ]);
    }
};
