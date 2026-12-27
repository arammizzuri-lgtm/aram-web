<?php

namespace App\Services\Deals;

use App\Models\Deal;
use App\Models\DealAdjustment;
use App\Models\DealLine;
use App\Models\DealPurchase;
use App\Services\Currency\LastRate;
use App\Support\Kurdistan;
use App\Support\Typed;

/**
 * Something is wrong with goods: the client gets money back, the supplier gives money, or it is sent again.
 *
 * What the client gets back is a minus line on the invoice, written in the same step. "Paid back" is
 * a payment beside that, or the client would seem to owe the money they were given.
 */
class ProblemWriter
{
    public function __construct(
        private readonly InvoiceWriter $invoices,
        private readonly OrderWriter $orders,
        private readonly PaymentWriter $payments,
        private readonly SupplierPaymentWriter $supplierPayments,
        private readonly LastRate $lastRate,
    ) {}

    public function clientGetsBack(Deal $deal, ?DealLine $line, string $amount, bool $paid, ?string $reason = null): void
    {
        $this->settle($deal->adjustments()->create(['side' => 'client', 'deal_line_id' => $line?->id, 'currency' => $deal->sell_currency] + self::boxes($amount, $reason)));

        if ($paid) {
            $rate = $deal->sell_currency === 'IQD' ? $deal->iqd_usd_rate : $this->lastRate->of('IQD');
            $this->payments->refund($deal->customer()->firstOrFail(), $amount, $deal->sell_currency, $rate === null ? null : (float) $rate,
                Kurdistan::today()->toDateString(), $reason, dealId: $deal->id);
        }
    }

    public function supplierGives(DealPurchase $purchase, ?DealLine $line, string $amount, string $currency, bool $paid, ?string $reason = null): void
    {
        $purchase->adjustments()->create(['deal_id' => $purchase->deal_id, 'side' => 'supplier', 'deal_line_id' => $line?->id, 'currency' => $currency] + self::boxes($amount, $reason));

        if ($paid) {
            $this->supplierPayments->record($purchase, "-{$amount}", $currency, paidAt: Kurdistan::today()->toDateString(), notes: $reason);
        }
    }

    /** The client doesn't pay for it a second time. It has its own cost, 0 when the supplier pays, and its own delivery. */
    public function sendAgain(DealLine $line, string $quantity, string $cost): DealLine
    {
        return $this->orders->add($line->deal()->firstOrFail(), [
            ...$line->only(['description', 'description_ku', 'description_zh', 'specification', 'photo_path', 'unit', 'cost_currency', 'supplier_id', 'contains_battery',
                'product_id', 'product_size_id', 'catalogue_item_id', 'crystal_product_id', 'crystal_size_id']),
            'quantity' => $quantity, 'unit_cost' => $cost, 'unit_price' => '0', 'resent_for_id' => $line->id,
        ]);
    }

    public function correct(DealAdjustment $problem, string $amount, ?string $reason): void
    {
        $problem->update(['amount' => $amount, 'reason' => $reason]);
        $this->settle($problem);
    }

    public function remove(DealAdjustment $problem): void
    {
        $problem->delete();
        $this->settle($problem);
    }

    public function restore(DealAdjustment $problem): void
    {
        $problem->restore();
        $this->settle($problem);
    }

    private function settle(DealAdjustment $problem): void
    {
        if ($problem->side === 'client') {
            Deal::findOrFail($problem->deal_id)->invoices()->where('type', 'goods')->whereNot('status', 'cancelled')->get()->each($this->invoices->update(...));
        }
    }

    private static function boxes(string $amount, ?string $reason): array
    {
        return ['amount' => Typed::number($amount), 'reason' => $reason, 'happened_on' => Kurdistan::today()];
    }
}
