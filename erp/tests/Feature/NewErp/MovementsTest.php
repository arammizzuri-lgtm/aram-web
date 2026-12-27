<?php

namespace Tests\Feature\NewErp;

use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Services\Customers\CustomerAccount;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\PaymentWriter;
use App\Support\Money;
use App\Support\Pricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\TestCase;

/** Everything that happened between the owner and a client, line by line: the lines of a currency add up to what is left. */
class MovementsTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private int $made = 0;

    /** @param  string  $on  the day of the invoice */
    private function invoice(string $total, string $currency = 'USD', string $on = '2026-11-01', ?Customer $client = null): CustomerInvoice
    {
        $rate = $currency === 'IQD' ? 1480 : 1;

        return CustomerInvoice::create([
            'deal_id' => $this->order(['customer_id' => ($client ?? $this->client())->id])->id, 'customer_id' => ($client ?? $this->client())->id, 'number' => 'I-'.++$this->made, 'type' => 'goods', 'status' => 'issued', 'currency' => $currency,
            'exchange_rate' => $rate, 'subtotal' => $total, 'total' => $total, 'total_base' => (float) $total / $rate, 'invoice_date' => $on, 'issued_at' => $on,
        ])->fresh();
    }

    private function pays(string $amount, string $currency = 'USD', string $on = '2026-11-10', ?float $rate = null, bool $paysAll = false): void
    {
        app(PaymentWriter::class)->receive($this->client(), $amount, $currency, $rate, $on, settle: true, paysAll: $paysAll);
    }

    /**
     * The lines as words, after checking that they add up.
     *
     * @return list<string>
     */
    private function lines(?Customer $client = null, ?array $only = null): array
    {
        $client = ($client ?? $this->client())->fresh();
        $only = $only === null ? null : CustomerInvoice::query()->findMany(array_column($only, 'id'));
        $account = app(CustomerAccount::class);
        $lines = $account->movements($client, $only);
        $amounts = fn (array $sums) => array_map(fn (Money $sum) => $sum->amount, $sums);
        $this->assertSame($amounts($account->owes($client, $only)), $amounts(Pricing::byCurrency($lines->flatMap(fn (array $line) => array_values($line['counts'])))));

        return $lines->map(fn (array $line) => trim(implode(' ', [
            $line['date']?->format('j/n'), $line['kind'], $line['amount']->short(),
            collect($line['counts'])->map(fn (Money $money) => ($money->isPositive() ? '+' : '').$money->short())->implode(' '),
        ])))->all();
    }

    #[Test]
    public function an_invoice_makes_it_more_and_a_payment_less(): void
    {
        $this->assertSame([], $this->lines());

        $this->invoice('1300');
        $this->pays('1000');
        $this->assertSame(['1/11 invoice $1,300 +$1,300', '10/11 payment $1,000 −$1,000'], $this->lines());
        $this->assertSame('$300', CustomerAccount::words(app(CustomerAccount::class)->owes($this->client())));
    }

    #[Test]
    public function they_stand_in_the_order_they_happened(): void
    {
        $this->pays('100', on: '2026-10-05');
        $this->pays('50', on: '2026-11-03');
        $this->invoice('80', on: '2026-11-03');
        $this->invoice('300', on: '2026-10-20');

        // on the same day the invoice comes first
        $this->assertSame(['5/10 payment $100 −$100', '20/10 invoice $300 +$300', '3/11 invoice $80 +$80', '3/11 payment $50 −$50'], $this->lines());
    }

    #[Test]
    public function dinars_for_a_dollar_invoice_say_what_they_counted_for(): void
    {
        $this->invoice('500');
        $this->pays('148000', 'IQD', rate: 1480);

        $this->assertSame(['1/11 invoice $500 +$500', '10/11 payment 148,000 IQD −$100'], $this->lines());
    }

    #[Test]
    public function one_payment_can_count_in_two_currencies(): void
    {
        $this->invoice('100', on: '2026-11-01');
        $this->invoice('74000', 'IQD', on: '2026-11-02');
        $this->pays('200', rate: 1480);

        // $100 and $50 of it are used, $50 are left over
        $this->assertSame(['1/11 invoice $100 +$100', '2/11 invoice 74,000 IQD +74,000 IQD', '10/11 payment $200 −$150 −74,000 IQD'], $this->lines());
    }

    #[Test]
    public function this_pays_all_of_it_says_the_little_rest_too(): void
    {
        $this->invoice('1003');
        $this->pays('1000', paysAll: true);
        $this->assertSame(['1/11 invoice $1,003 +$1,003', '10/11 payment $1,000 −$1,000', '10/11 rounded $3 −$3'], $this->lines());
        $this->assertSame([], app(CustomerAccount::class)->owes($this->client()->fresh()));
    }

    #[Test]
    public function and_so_it_does_when_it_was_a_little_more(): void
    {
        $this->invoice('1000');
        $this->pays('1003', paysAll: true);
        $this->assertSame(['1/11 invoice $1,000 +$1,000', '10/11 payment $1,003 −$1,003', '10/11 rounded $3 +$3'], $this->lines());
    }

    #[Test]
    public function in_the_other_currency_the_rate_swallows_the_rest(): void
    {
        $this->invoice('100');
        $this->pays('147500', 'IQD', rate: 1480, paysAll: true);
        $this->assertSame(['1/11 invoice $100 +$100', '10/11 payment 147,500 IQD −$100'], $this->lines());
    }

    #[Test]
    public function money_back_counts_where_it_was_taken_from(): void
    {
        $this->pays('200');
        app(PaymentWriter::class)->refund($this->client(), '50', 'USD', paidAt: '2026-11-12');
        $this->assertSame(['10/11 payment $200 −$200', '12/11 back $50 +$50'], $this->lines());

        // dinars out of their dollars, and then more than they had
        app(PaymentWriter::class)->refund($this->client(), '148000', 'IQD', 1480, '2026-11-13');
        $this->assertSame('13/11 back 148,000 IQD +$100', $this->lines()[2]);
        app(PaymentWriter::class)->refund($this->client(), '80', 'USD', paidAt: '2026-11-14');
        $this->assertSame('14/11 back $80 +$80', $this->lines()[3]);
        $this->assertSame('$30', CustomerAccount::words(app(CustomerAccount::class)->owes($this->client()->fresh())));
    }

    #[Test]
    public function an_earlier_balance_comes_first_and_without_a_day(): void
    {
        $this->invoice('10');
        $this->client()->update(['opening_balance' => 25.5]);
        $this->assertSame(['earlier $25.50 +$25.50', '1/11 invoice $10 +$10'], $this->lines());
        $this->client()->update(['opening_balance' => -25.5]);
        $this->assertSame('earlier −$25.50 −$25.50', $this->lines()[0]);
    }

    #[Test]
    public function a_withdrawn_invoice_is_no_line_and_its_money_is_theirs(): void
    {
        $invoice = $this->invoice('300');
        $this->pays('300');
        app(InvoiceWriter::class)->withdraw($invoice);

        $this->assertSame(['10/11 payment $300 −$300'], $this->lines());
    }

    /** Old invoices have totals like 3207.8679. */
    #[Test]
    public function parts_of_a_cent_are_nobodys(): void
    {
        $this->invoice('3207.8679');
        $this->pays('3207.87');

        $this->assertCount(2, $this->lines());
        $this->assertSame([], app(CustomerAccount::class)->owes($this->client()->fresh()));
    }

    #[Test]
    public function money_on_an_invoice_they_have_not_got_is_still_theirs(): void
    {
        [$first, $second] = [$this->invoice('100', on: '2026-11-01'), $this->invoice('80', on: '2026-11-02')];
        $this->pays('150');

        $this->assertSame(['1/11 invoice $100 +$100', '10/11 payment $150 −$150'], $this->lines(only: [$first]));
        $this->assertSame(['10/11 payment $150 −$150'], $this->lines(only: []));
        $this->assertSame('$50 credit', CustomerAccount::words(app(CustomerAccount::class)->owes($this->client(), CustomerInvoice::query()->whereKey($first->id)->get())));
        // asking for a part of it changes nothing for the next one who asks
        $this->assertSame('$30', CustomerAccount::words(app(CustomerAccount::class)->owes($this->client())));
        $this->assertSame(100.0 + 80, (float) $this->client()->fresh()->invoices->sum('total'));
        $this->assertNotNull($second);
    }

    /** Whatever people do in whatever order, with any rate: the lines lead to the last one. */
    #[Test]
    public function they_add_up_in_forty_accounts_filled_by_chance(): void
    {
        mt_srand(20261228);
        $writer = app(PaymentWriter::class);
        $any = fn (string $currency) => $currency === 'IQD' ? (string) (mt_rand(4, 900) * 250) : number_format(mt_rand(100, 90000) / 100, 2, '.', '');

        for ($account = 0; $account < 40; $account++) {
            $client = $this->client("Client {$account}");
            mt_rand(0, 3) || $client->update(['opening_balance' => mt_rand(-5000, 5000) / 100]);

            for ($i = mt_rand(2, 9); $i > 0; $i--) {
                $currency = mt_rand(0, 2) ? 'USD' : 'IQD';
                [$on, $rate] = ['2026-11-'.mt_rand(10, 28), mt_rand(1400, 1560)];
                match (mt_rand(0, 6)) {
                    0, 1, 2 => $this->invoice(mt_rand(0, 3) ? $any($currency) : bcadd($any($currency), '0.0'.mt_rand(1, 99), 4), $currency, $on, $client),
                    3, 4 => $writer->receive($client, $any($currency), $currency, $rate, $on, settle: true, paysAll: (bool) mt_rand(0, 1)),
                    5 => $writer->refund($client, $any($currency), $currency, $rate, $on),
                    6 => ($one = $client->invoices()->whereNot('status', 'cancelled')->inRandomOrder(1)->first()) && mt_rand(0, 1) ? app(InvoiceWriter::class)->withdraw($one) : null,
                };
                $this->lines($client);
                $this->lines($client, $client->invoices()->whereRaw('id % 2 = 0')->get(['id'])->toArray());
            }
        }
    }
}
