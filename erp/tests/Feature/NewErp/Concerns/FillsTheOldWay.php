<?php

namespace Tests\Feature\NewErp\Concerns;

use Illuminate\Support\Facades\DB;

/** A database as the old pages filled it, each kind of order once. Needs MakesOrders. */
trait FillsTheOldWay
{
    /** @var array<string, int> name => id */
    private array $id = [];

    protected function bringAlong(): void
    {
        (require database_path('migrations/2026_12_27_100100_bring_old_orders_along.php'))->up();
    }

    /** Only columns today's live ERP has. */
    private function old(string $table, array $row, string $made = '2026-06-01'): int
    {
        return DB::table($table)->insertGetId($row + ['created_at' => "{$made} 08:00:00", 'updated_at' => "{$made} 08:00:00"]);
    }

    private function oldClient(string $name, string $currency = 'USD', array $more = []): int
    {
        return $this->id[$name] = $this->old('customers', $more + ['code' => 'OLD-'.count($this->id), 'name' => $name, 'default_currency' => $currency]);
    }

    private function oldOrder(string $name, string $client, string $status, string $day, array $more = []): int
    {
        return $this->id[$name] = $this->old('deals', $more + ['number' => 'D-'.count($this->id), 'customer_id' => $this->id[$client], 'status' => $status,
            'deal_date' => $day, 'sell_currency' => 'USD', 'rmb_usd_rate' => 7.05, 'iqd_usd_rate' => 1480], $day);
    }

    /** One item with its own purchase. $cost in dollars, bought in yuan at 7.05. */
    private function oldItem(string $order, string $name, float $cost, float $price, ?string $purchase = null, array $more = [], array $morePurchase = []): int
    {
        $deal = DB::table('deals')->find($this->id[$order]);
        $rate = $deal->sell_currency === 'IQD' ? $deal->iqd_usd_rate : 1;
        $supplier = $this->supplier("Supplier of {$name}")->id;

        $this->id["purchase of {$name}"] = $purchase === null ? null : $this->old('deal_purchases', $morePurchase + ['deal_id' => $deal->id, 'supplier_id' => $supplier,
            'number' => 'PO-'.count($this->id), 'currency' => 'CNY', 'status' => $purchase], substr($deal->deal_date, 0, 10));

        return $this->id[$name] = $this->old('deal_lines', $more + ['deal_id' => $deal->id, 'supplier_id' => $supplier, 'deal_purchase_id' => $this->id["purchase of {$name}"],
            'description' => $name, 'quantity' => 100, 'unit' => 'pcs', 'unit_cost' => $cost * 7.05 / 100, 'cost_currency' => 'CNY', 'cost_total_base' => $cost,
            'unit_price' => $price * $rate / 100, 'sell_total_base' => $price, 'photo_path' => "deal-photos/{$name}.jpg"]);
    }

    private function oldPaymentToSupplier(string $item, float $dollars, ?float $really = null, array $more = []): int
    {
        return $this->old('supplier_payments', $more + ['supplier_id' => DB::table('deal_lines')->where('id', $this->id[$item])->value('supplier_id'),
            'deal_purchase_id' => $this->id["purchase of {$item}"], 'number' => 'SP-'.count($this->id).$item, 'amount' => $dollars * 7.05, 'currency' => 'CNY',
            'exchange_rate' => 7.05, 'base_amount' => $dollars, 'actual_cost_base' => $really, 'method' => 'exchange', 'paid_at' => '2026-06-03']);
    }

    private function oldDelivery(string $name, string $status, array $dealsAndParts, array $more = [], string $made = '2026-06-05'): int
    {
        $this->id[$name] = $this->old('consignments', $more + ['tracking_number' => $name, 'mode' => 'sea', 'status' => $status, 'freight_currency' => 'USD'], $made);

        foreach ($dealsAndParts as $order => $part) {
            $this->old('consignment_deal', ['consignment_id' => $this->id[$name], 'deal_id' => $this->id[$order], 'freight_share' => $part, 'freight_share_base' => $part, 'share_is_manual' => 0]);
        }

        return $this->id[$name];
    }

    /** What the old invoice button wrote: the items as they were, or one line for the shipping. */
    private function oldInvoice(string $name, string $order, float $total, string $day, string $type = 'goods', array $more = []): int
    {
        $deal = DB::table('deals')->find($this->id[$order]);
        $rate = $deal->sell_currency === 'IQD' ? $deal->iqd_usd_rate : 1;

        $this->id[$name] = $this->old('customer_invoices', $more + ['deal_id' => $deal->id, 'customer_id' => $deal->customer_id, 'number' => "INV-{$name}", 'type' => $type,
            'status' => 'issued', 'currency' => $deal->sell_currency, 'exchange_rate' => $rate, 'subtotal' => $total, 'total' => $total, 'total_base' => $total / $rate,
            'invoice_date' => $day, 'issued_at' => "{$day} 09:30:00"], $day);

        $lines = $type === 'goods'
            ? DB::table('deal_lines')->where('deal_id', $deal->id)->get()->map(fn ($line) => ['deal_line_id' => $line->id, 'description' => $line->description,
                'quantity' => $line->quantity, 'unit' => 'pcs', 'unit_price' => $line->unit_price, 'line_total' => $line->unit_price * $line->quantity])
            : [['description' => 'Shipping & delivery', 'description_ku' => 'گەیاندن', 'specification' => 'Tracking Sea-1', 'quantity' => 1, 'unit' => 'shipment', 'unit_price' => $total, 'line_total' => $total]];

        foreach ($lines as $line) {
            $this->old('customer_invoice_lines', ['customer_invoice_id' => $this->id[$name]] + $line, $day);
        }

        return $this->id[$name];
    }

    /** @param array<string, float> $matched invoice => dollars, the way the old ERP matched: always in dollars */
    private function oldPayment(string $name, string $client, float $amount, string $currency, ?float $rate, string $day, array $matched = [], bool $byHand = false): int
    {
        $this->id[$name] = $this->old('customer_payments', ['customer_id' => $this->id[$client], 'number' => "PAY-{$name}", 'amount' => $amount, 'currency' => $currency,
            'exchange_rate' => $rate, 'base_amount' => round($amount / ($rate ?: 1), 4), 'direction' => 'in', 'method' => 'cash', 'paid_at' => $day], $day);

        foreach ($matched as $invoice => $dollars) {
            $row = DB::table('customer_invoices')->where('id', $this->id[$invoice]);
            $paid = round($dollars * $row->value('exchange_rate'), 4);
            $this->old('customer_payment_allocations', ['customer_payment_id' => $this->id[$name], 'customer_invoice_id' => $this->id[$invoice],
                'amount' => $paid, 'base_amount' => $dollars, 'was_suggested' => ! $byHand], $day);
            $row->update(['amount_paid' => $paid, 'status' => $dollars >= $row->value('total_base') ? 'paid' : 'issued']);
        }

        return $this->id[$name];
    }

    protected function fillTheOldWay(): void
    {
        // the example of the design, finished: $1,500 − $966, which the old pages counted as $350
        $this->oldClient('Kawa');
        $this->oldOrder('example', 'Kawa', 'closed', '2026-06-01');
        $this->oldItem('example', 'Crystals', 500, 800, 'received', morePurchase: ['ordered_at' => '2026-06-02', 'updated_at' => '2026-06-09 12:00:00']);
        $this->oldItem('example', 'Fabric', 300, 500, 'paid');
        $this->oldPaymentToSupplier('Crystals', 500, 510);
        $this->oldPaymentToSupplier('Fabric', 300, 306);
        $this->oldDelivery('Sea-1', 'delivered', ['example' => 150], ['freight_amount' => 150, 'shipped_at' => '2026-06-12', 'arrived_at' => '2026-07-10', 'delivered_at' => '2026-07-15']);
        $this->oldInvoice('goods', 'example', 1300, '2026-06-04');
        $this->oldInvoice('shipping', 'example', 200, '2026-07-11', 'shipping');
        $this->oldPayment('all of it', 'Kawa', 1500, 'USD', null, '2026-07-12', ['goods' => 1300, 'shipping' => 200]);

        // paid in full in dinars, at another rate than the order's: the old pages say $6.76 is missing
        $this->oldClient('Dara', 'IQD');
        $this->oldOrder('dinars', 'Dara', 'purchasing', '2026-08-01', ['sell_currency' => 'IQD', 'iqd_usd_rate' => 1470]);
        $this->oldItem('dinars', 'Chairs', 500, 1000);
        $this->oldInvoice('in dinars', 'dinars', 1470000, '2026-08-02');
        $this->oldPayment('dinars for dinars', 'Dara', 1470000, 'IQD', 1480, '2026-08-20', ['in dinars' => 993.2432]);

        // two invoices; the money was matched by hand to the newer one, and some of it to none
        $this->oldClient('Hiwa', 'IQD');
        $this->oldOrder('older', 'Hiwa', 'delivered', '2026-08-03', ['sell_currency' => 'IQD', 'closed_at' => null]);
        $this->oldItem('older', 'Tables', 600, 1000);
        $this->oldDelivery('Sea-5', 'in_transfer', ['older' => 0]);
        $this->oldInvoice('older one', 'older', 1480000, '2026-08-03');
        $this->oldOrder('newer', 'Hiwa', 'purchasing', '2026-08-04', ['sell_currency' => 'IQD']);
        $this->oldItem('newer', 'Shelves', 300, 500);
        $this->oldInvoice('newer one', 'newer', 740000, '2026-08-04');
        $this->oldPayment('by hand', 'Hiwa', 1000000, 'IQD', 1480, '2026-08-21', ['newer one' => 500], byHand: true);

        // open, with two deliveries: only the owner knows which item is on which
        $this->oldOrder('two ways', 'Kawa', 'shipping', '2026-08-05');
        $this->oldItem('two ways', 'Lamps', 100, 200, 'ordered');
        $this->oldItem('two ways', 'Mirrors', 100, 200, 'cancelled');
        $this->oldDelivery('Sea-2', 'in_transfer', ['two ways' => 0], ['shipped_at' => '2026-08-20']);
        $this->oldDelivery('Air-3', 'awaiting', ['two ways' => 0], ['mode' => 'air_no_battery']);

        // open, one item waits at the warehouse for the only delivery, the other lost its supplier; the invoice is a draft
        $this->oldOrder('waiting', 'Kawa', 'purchasing', '2026-08-06');
        $this->oldItem('waiting', 'Vases', 40, 90, 'draft');
        $this->oldItem('waiting', 'Frames', 5, 10, 'cancelled');
        $this->oldDelivery('Sea-4', 'awaiting', ['waiting' => 0], made: '2026-08-15');
        $this->oldInvoice('draft', 'waiting', 100, '2026-08-07', more: ['status' => 'draft', 'issued_at' => null]);

        // an offer nobody answered, and an order that was cancelled after money was sent
        $this->oldOrder('offer', 'Kawa', 'quoted', '2026-09-01', ['deal_commission' => 50, 'deal_commission_currency' => 'USD']);
        $this->oldItem('offer', 'Carpets', 500, 950, 'draft');
        $this->oldOrder('cancelled', 'Kawa', 'cancelled', '2026-09-02');
        $this->oldItem('cancelled', 'Doors', 400, 700, 'cancelled');
        $this->oldPaymentToSupplier('Doors', 100, more: ['exchange_rate' => 7, 'base_amount' => 100.7143]);

        // dinars that came in without a rate, so they counted as dollars
        $this->oldClient('Soran', more: ['opening_balance' => 150]);
        $this->oldPayment('no rate', 'Soran', 148000, 'IQD', null, '2026-09-10');
    }
}
