<?php

namespace App\Erp;

use App\Models\CustomerPayment;
use App\Models\SupplierPayment;
use App\Services\Deals\PaymentWriter;
use App\Services\Deals\SupplierPaymentWriter;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\Pricing;
use Illuminate\Support\Collection;

/** A payment as one line of a list: the same on Payments and on the page of a client or a supplier. */
final class PaymentRow
{
    public const FROM_CLIENT = ['customer', 'deal'];

    public const TO_SUPPLIER = ['supplier', 'purchase.deal'];

    /**
     * @param  Collection<int, CustomerPayment|SupplierPayment>  $payments
     * @return list<array<string, mixed>> the newest first
     */
    public static function newest(Collection $payments, int $many): array
    {
        return $payments->sortBy([['paid_at', 'desc'], ['created_at', 'desc'], ['id', 'desc']])->take($many)
            ->map(fn (CustomerPayment|SupplierPayment $payment) => $payment instanceof CustomerPayment ? self::received($payment) : self::paid($payment))->values()->all();
    }

    private static function received(CustomerPayment $payment): array
    {
        $client = $payment->customer?->name ?? 'Client deleted';

        return self::row($payment, $payment->isRefund() ? "Money back to {$client}" : "{$client} paid me", Money::of($payment->amount, $payment->currency),
            [PaymentWriter::METHODS[PaymentWriter::method($payment->method)], $payment->deal?->number], ['received', ['payment' => $payment->id]]);
    }

    private static function paid(SupplierPayment $payment): array
    {
        $supplier = $payment->supplier?->name ?? 'Supplier deleted';
        $money = Money::of($payment->amount, $payment->currency)->negated();
        $cost = $payment->actual_cost_base === null || $money->isPositive() ? null : 'cost me '.Pricing::cash($payment->trueCostBase())->short();

        return self::row($payment, $money->isPositive() ? "Money back from {$supplier}" : "I paid {$supplier}", $money,
            [SupplierPaymentWriter::METHODS[$payment->method] ?? null, $payment->purchase?->deal?->number, $cost],
            // the old ERP could save money for a supplier without an order: nothing to change on it here
            $payment->deal_purchase_id === null ? null : ['paid', ['payment' => $payment->id]]);
    }

    private static function row(CustomerPayment|SupplierPayment $payment, string $name, Money $money, array $says, ?array $opens): array
    {
        return [
            'key' => class_basename($payment)."-{$payment->id}",
            'date' => Kurdistan::day($payment->paid_at),
            'name' => $name,
            'says' => implode(', ', array_filter([...$says, $payment->notes])),
            'amount' => ($money->isPositive() ? '+' : '').Pricing::cash($money)->short(),
            'in' => $money->isPositive(),
            'opens' => $opens,
        ];
    }
}
