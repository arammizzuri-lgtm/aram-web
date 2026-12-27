<?php

namespace Tests\Feature\NewErp;

use App\Erp\Pages\Deleted;
use App\Livewire\UndoDelete;
use App\Models\Consignment;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\DealAdjustment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\OrderWriter;
use App\Services\Deals\PaymentWriter;
use App\Services\Deals\ProblemWriter;
use App\Services\Deals\Profit;
use App\Services\Shipping\ConsignmentWriter;
use App\Services\Suppliers\PriceList;
use App\Services\Suppliers\PriceListWriter;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\Feature\NewErp\Concerns\MakesPriceLists;
use Tests\Feature\NewErp\Concerns\PressesPopUps;
use Tests\TestCase;

/** Settings, Deleted: all that was deleted in one list, each with a way back. */
class DeletedPageTest extends TestCase
{
    use MakesOrders, MakesPriceLists, PressesPopUps, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
        Filament::setCurrentPanel('new');
        $this->travelTo('2026-12-27 09:00:00');
        $this->supplier = $this->supplier();
    }

    /** @return list<array{0: string, 1: string, 2: string}> name, what it says, amount */
    private function rows(): array
    {
        return array_map(fn (array $row) => [$row['name'], $row['says'], $row['amount']], Livewire::test(Deleted::class)->viewData('rows'));
    }

    /** Presses "Bring back" on the line with this name. */
    private function bringBack(string $name): void
    {
        $row = collect(Livewire::test(Deleted::class)->viewData('rows'))->firstWhere('name', $name);
        $this->assertNotNull($row, "{$name} is not in the list");
        $this->assertSame('Bring back', $row['button']);
        $this->press(...$row['opens']);
    }

    private function refusesToBringBack(string $name, string $why): void
    {
        $row = collect(Livewire::test(Deleted::class)->viewData('rows'))->firstWhere('name', $name);
        $this->open(...$row['opens'])->assertNotDispatched('erp-changed')->assertNotified($why);
        $this->assertContains($name, array_column($this->rows(), 0), 'it is still there');
    }

    private function gone(callable $does): void
    {
        $does();
        $this->travel(1)->minutes();
    }

    // ------------------------------------------------------------- the list

    #[Test]
    public function all_that_can_be_deleted_stands_there_in_plain_words_the_newest_first(): void
    {
        $this->get('/erp/new/deleted')->assertOk()->assertSeeInOrder(['Settings', 'Deleted'])->assertSee('Nothing was deleted yet');

        $deal = $this->exampleOrder(['customer_id' => $this->client('Karwan')->id]);
        app(ProblemWriter::class)->clientGetsBack($deal, $deal->lines->first(), '20', false, '2 are broken');
        app(ProblemWriter::class)->supplierGives($deal->purchases()->first(), $deal->lines->first(), '50', 'CNY', false, 'too late');
        $deposit = app(PaymentWriter::class)->receive($this->client('Karwan'), '100', 'USD', paidAt: '2026-12-20', dealId: $deal->id);
        $rent = Expense::create(['expense_category_id' => ExpenseCategory::query()->where('code', 'OFFICE')->value('id'), 'description' => 'December', 'amount' => 300, 'currency' => 'USD', 'exchange_rate' => 1, 'expense_date' => '2026-12-01', 'status' => 'paid']);
        $other = $this->order(['customer_id' => $this->client('Shilan')->id]);
        $this->item($other, ['description' => 'Sofa', 'quantity' => 2, 'unit_price' => 150]);

        $this->gone(fn () => $other->delete());
        $this->gone(fn () => app(OrderWriter::class)->remove($deal->lines()->where('description', 'Fabric')->sole()));
        $this->gone(fn () => $this->client('Karwna')->delete());
        $this->gone(fn () => $this->supplier('Foshna')->delete());
        $this->gone(fn () => Consignment::query()->where('tracking_number', 'Air-2026-0012')->sole()->delete());
        $this->gone(fn () => $deposit->delete());
        $this->gone(fn () => SupplierPayment::query()->oldest('id')->first()->delete());
        $this->gone(fn () => $rent->delete());
        $this->gone(fn () => app(ProblemWriter::class)->remove(DealAdjustment::query()->where('side', 'client')->sole()));
        $this->gone(fn () => app(ProblemWriter::class)->remove(DealAdjustment::query()->where('side', 'supplier')->sole()));

        $this->assertSame([
            ['Money back from Supplier A', 'too late, T-0001', '¥50'],
            ['Money back to Karwan', '2 are broken, T-0001', '$20'],
            ['December', 'Expense, Office & Rent', '$300'],
            ['I paid Supplier A', 'Payment, Exchange office, T-0001, cost me $510', '−¥3,525'],
            ['Karwan paid me', 'Payment, Cash, T-0001', '+$100'],
            ['Air 12', 'Delivery, T-0001', ''],
            ['Foshna', 'Supplier', ''],
            ['Karwna', 'Client', ''],
            ['Fabric', 'Item of T-0001, Karwan', '$500'],
            ['Order T-0002', 'Shilan, 1 item', '$300'],
        ], $this->rows());
        $this->get('/erp/new/deleted')->assertSee('Bring back: Karwna')->assertSee('27 Dec');
    }

    /** They come back with the order, so they are no lines of their own. */
    #[Test]
    public function what_belongs_to_a_deleted_order_waits_until_the_order_is_back(): void
    {
        $deal = $this->exampleOrder();
        $this->gone(fn () => app(OrderWriter::class)->remove($deal->lines()->where('description', 'Fabric')->sole()));
        $this->gone(fn () => SupplierPayment::query()->oldest('id')->first()->delete());
        $this->gone(fn () => $deal->fresh()->delete());
        $this->assertSame(['Order T-0001'], array_column($this->rows(), 0));

        $this->bringBack('Order T-0001');
        $this->assertSame(['I paid Supplier A', 'Fabric'], array_column($this->rows(), 0));
        $this->assertSame(['Crystals'], $deal->fresh()->lines->pluck('description')->all());
    }

    /** A line that was added by mistake and taken off again was nothing. */
    #[Test]
    public function an_empty_line_of_an_order_is_not_worth_a_line_here(): void
    {
        $deal = $this->order();
        $this->item($deal, ['description' => ''])->delete();
        $this->item($deal, ['description' => '', 'photo_path' => 'deal-photos/x.jpg'])->delete();
        $this->item($deal, ['description' => '', 'unit_cost' => 3])->delete();

        $this->assertCount(2, $this->rows());
    }

    #[Test]
    public function fifty_show_at_once_and_more_with_a_press(): void
    {
        foreach (range(1, 52) as $n) {
            $this->client("Client {$n}")->delete();
        }

        $page = Livewire::test(Deleted::class)->assertSee('Show more');
        $this->assertCount(50, $page->viewData('rows'));
        $page->call('more')->assertDontSee('Show more');
        $this->assertCount(52, $page->viewData('rows'));
    }

    // ----------------------------------------------------- one by one, back

    #[Test]
    public function an_item_comes_back_on_its_delivery_and_with_its_supplier(): void
    {
        $deal = $this->exampleOrder();
        $before = Profit::of($deal)->profit->amount;
        $fabric = $deal->lines()->where('description', 'Fabric')->sole();
        app(OrderWriter::class)->remove($fabric);
        $this->assertNotSame($before, Profit::of($deal->fresh())->profit->amount);

        $this->bringBack('Fabric');
        $this->assertSame($before, Profit::of($deal->fresh())->profit->amount);
        $this->assertSame([], $this->rows());
    }

    #[Test]
    public function money_back_to_a_client_is_on_the_invoice_again(): void
    {
        $deal = $this->exampleOrder();
        app(ProblemWriter::class)->clientGetsBack($deal, null, '20', false, 'Scratched');
        $invoice = app(InvoiceWriter::class)->make($deal->fresh());
        app(ProblemWriter::class)->remove(DealAdjustment::query()->sole());
        $this->assertSame('1300.0000', $invoice->fresh()->total);

        $this->bringBack('Money back to Client A');
        $this->assertSame('1280.0000', $invoice->fresh()->total);
    }

    #[Test]
    public function pressed_twice_it_says_that_it_is_back(): void
    {
        $this->client('Karwan')->delete();
        [$name, $arguments] = Livewire::test(Deleted::class)->viewData('rows')[0]['opens'];
        $this->press($name, $arguments)->assertNotified('Karwan is back');

        $this->open($name, $arguments)->assertNotDispatched('erp-changed')->assertNotified('It is back already');
        $this->assertSame(1, Customer::query()->count());
    }

    /** The words come from the browser. */
    #[Test]
    public function only_what_stands_in_the_list_can_be_brought_back(): void
    {
        $helper = User::create(['name' => 'Helper', 'email' => 'helper@test.local', 'password' => 'password', 'is_active' => true]);
        $helper->delete();

        foreach ([['what' => 'user', 'id' => $helper->id], ['what' => User::class, 'id' => $helper->id], ['what' => 'order', 'id' => 999], [], ['what' => 'goods'], ['what' => ['order'], 'id' => [1]]] as $made) {
            $this->open('bringBack', $made)->assertNotDispatched('erp-changed');
        }
        $this->assertTrue($helper->fresh()->trashed());
    }

    // ------------------------------------------- when time has passed since

    #[Test]
    public function an_order_brings_its_client_back(): void
    {
        $deal = $this->order(['customer_id' => $this->client('Karwan')->id]);
        $deal->delete();
        $this->client('Karwan')->delete();
        $this->assertContains(['Order T-0001', 'Client deleted, no items', ''], $this->rows());

        $this->bringBack('Order T-0001');
        $this->assertSame('Karwan', $deal->fresh()->customer?->name);
        $this->assertSame([], $this->rows());
    }

    #[Test]
    public function there_are_no_two_clients_or_suppliers_with_one_name(): void
    {
        $this->client('Karwan')->delete();
        $this->client('karwan');
        $this->refusesToBringBack('Karwan', 'There is a client with this name already');

        $this->supplier('Foshan')->delete();
        $this->supplier('foshan');
        $this->refusesToBringBack('Foshan', 'There is a supplier with this name already');
    }

    /** The old ERP gives the code of a deleted client away. Nobody sees it here, so it is no reason to say no. */
    #[Test]
    public function a_code_that_was_given_away_is_no_obstacle(): void
    {
        $this->client('Karwan', ['code' => 'C-7'])->delete();
        $this->client('Shilan', ['code' => 'C-7']);

        $this->bringBack('Karwan');
        $this->assertSame(['Karwan', 'Shilan'], Customer::query()->orderBy('name')->pluck('name')->all());
        $this->assertCount(2, Customer::query()->pluck('code')->unique());
    }

    #[Test]
    public function a_number_from_the_cargo_company_stands_on_one_delivery_only(): void
    {
        app(ConsignmentWriter::class)->open(['mode' => 'sea', 'tracking_number' => 'COSU 123'])->delete();
        app(ConsignmentWriter::class)->open(['mode' => 'sea', 'tracking_number' => 'COSU 123']);

        $this->refusesToBringBack('Sea COSU 123', 'There is a delivery with this number already');
    }

    /** Its goods went on another delivery meanwhile: then its bill is not a cost of that order a second time. */
    #[Test]
    public function a_delivery_comes_back_without_the_goods_that_left_it(): void
    {
        $deal = $this->order();
        $lamp = $this->item($deal, ['unit_price' => 100]);
        $writer = app(ConsignmentWriter::class);
        $first = $writer->bill($writer->put($writer->open(['mode' => 'sea']), collect([$lamp])), '40');
        $this->assertSame('60.0000', Profit::of($deal->fresh())->profit->amount);

        $first->fresh()->delete();
        $second = $writer->bill($writer->put($writer->open(['mode' => 'air_no_battery']), collect([$lamp])), '30');
        $this->assertSame('70.0000', Profit::of($deal->fresh())->profit->amount);

        $this->bringBack($first->name());
        $this->assertSame('70.0000', Profit::of($deal->fresh())->profit->amount);
        $this->assertSame([[], [$deal->id]], [$first->fresh()->deals->modelKeys(), $second->fresh()->deals->modelKeys()]);
    }

    /** The invoice was paid by somebody else since. What comes back is then money the client has with me, not an invoice paid twice. */
    #[Test]
    public function a_payment_comes_back_without_paying_an_invoice_twice(): void
    {
        $deal = $this->exampleOrder();
        $invoice = app(InvoiceWriter::class)->make($deal->fresh());
        $payments = app(PaymentWriter::class);
        $first = $payments->receive($deal->customer, '1300', 'USD', paidAt: '2026-12-20', dealId: $deal->id, settle: true);
        $this->gone(fn () => $first->delete());
        $payments->receive($deal->customer, '1300', 'USD', paidAt: '2026-12-27', dealId: $deal->id, settle: true);

        $this->bringBack('Client A paid me');
        $this->assertSame(['1300.0000', 'paid'], [number_format((float) $invoice->fresh()->allocations->sum('amount'), 4, '.', ''), $invoice->fresh()->status]);
        $this->assertSame('1300.0000', CustomerPayment::query()->with('allocations')->get()->reduce(fn (string $sum, CustomerPayment $payment) => bcadd($sum, $payment->left()->amount, 4), '0'));
    }

    /** A deposit that was deleted before the invoice was made, and comes back after it. */
    #[Test]
    public function a_payment_that_comes_back_pays_what_is_open(): void
    {
        $deal = $this->exampleOrder();
        $deposit = app(PaymentWriter::class)->receive($deal->customer, '500', 'USD', paidAt: '2026-12-20', dealId: $deal->id, settle: true);
        $deposit->delete();
        $invoice = app(InvoiceWriter::class)->make($deal->fresh());

        $this->bringBack('Client A paid me');
        $this->assertSame('800.0000', $invoice->fresh()->left()->amount);
    }

    /** Only the old ERP deletes invoices. */
    #[Test]
    public function an_invoice_does_not_come_back_beside_the_one_that_took_its_place(): void
    {
        $deal = $this->exampleOrder();
        $writer = app(InvoiceWriter::class);
        $first = $writer->make($deal->fresh());
        $first->delete();
        $second = $writer->make($deal->fresh());
        $this->assertSame([["Invoice {$first->number}", 'Client A, T-0001', '$1,300']], $this->rows());
        $this->refusesToBringBack("Invoice {$first->number}", "Invoice {$second->number} has this now. Withdraw that one first");

        $writer->withdraw($second);
        $this->bringBack("Invoice {$first->number}");
        $this->assertSame([$first->id], $deal->invoices()->whereNot('status', 'cancelled')->pluck('id')->all());
    }

    /** The money that was on it paid something else while it was away. */
    #[Test]
    public function an_invoice_comes_back_with_the_money_the_client_has_now(): void
    {
        $deal = $this->exampleOrder();
        $writer = app(InvoiceWriter::class);
        $invoice = $writer->make($deal->fresh());
        $payment = app(PaymentWriter::class)->receive($deal->customer, '1300', 'USD', paidAt: '2026-12-20', settle: true);
        $invoice->delete();
        $this->item($later = $this->order(), ['unit_price' => 1000]);
        $other = $writer->make($later);
        $this->assertSame('0.0000', $other->fresh()->left()->amount);

        $this->bringBack("Invoice {$invoice->number}");
        $this->assertSame(['1000.0000', '0.0000', '0.0000'], [$invoice->fresh()->left()->amount, $other->fresh()->left()->amount, $payment->fresh()->left()->amount]);
    }

    /** What the owner tried a second ago has to work whatever else there is. */
    #[Test]
    public function undo_in_the_notice_does_the_same_but_never_asks_for_another_name(): void
    {
        $this->client('Karwan');
        $double = Customer::create(['name' => 'Karwan', 'code' => 'C-99', 'default_currency' => 'USD']);
        $double->delete();
        Livewire::test(UndoDelete::class)->dispatch('undo-delete', ['model' => Customer::class, 'key' => $double->id]);
        $this->assertSame(2, Customer::query()->count());

        $first = app(ConsignmentWriter::class)->open(['mode' => 'sea', 'tracking_number' => 'COSU 123']);
        $first->delete();
        app(ConsignmentWriter::class)->open(['mode' => 'sea', 'tracking_number' => 'COSU 123']);
        Livewire::test(UndoDelete::class)->dispatch('undo-delete', ['model' => Consignment::class, 'key' => $first->id])->assertNotified('There is a delivery with this number already');
        $this->assertTrue($first->fresh()->trashed());
    }

    // ------------------------------------------------------ goods of a list

    /** @return array<string, list<string>> the list as it is: group => goods */
    private function list(): array
    {
        return PriceList::goods($this->supplier->id)->groupBy('in')->map(fn ($goods) => $goods->pluck('name')->all())->all();
    }

    #[Test]
    public function goods_that_were_deleted_together_are_one_line_and_come_back_with_their_group(): void
    {
        $group = $this->good('Crystals');
        foreach (['P1', 'P2', 'P3', 'P4'] as $name) {
            $this->good($name, $group, ['10 mm' => 3]);
        }
        $lamp = $this->good('Lamp', sizes: ['' => 20]);
        $before = $this->list();

        $this->gone(fn () => PriceListWriter::remove($this->supplier->id, ["good-{$lamp->id}"]));
        $this->gone(fn () => PriceListWriter::removeGroup($this->supplier->id, "shelf-{$group->id}"));
        $this->assertSame([], $this->list());
        $this->assertSame([
            ['4 goods', 'Price list of Supplier A, P4, P3, P2 and 1 more', ''],
            ['Lamp', 'Price list of Supplier A', ''],
        ], $this->rows());

        $this->bringBack('4 goods');
        $this->bringBack('Lamp');
        $this->assertSame($before, $this->list());
        $this->assertSame('3.0000', $group->children()->first()->sizes()->sole()->cost_price);
        $this->assertSame([], $this->rows());
    }

    /** First one of the group went, much later the last one, and with it the group. */
    #[Test]
    public function a_good_finds_its_group_though_that_went_with_another(): void
    {
        $in = $this->good('Colours', $this->good('Crystals'));
        [$first, $last] = [$this->good('P1', $in), $this->good('P2', $in)];
        $this->gone(fn () => PriceListWriter::remove($this->supplier->id, ["good-{$first->id}"]));
        $this->gone(fn () => PriceListWriter::remove($this->supplier->id, ["good-{$last->id}"]));

        $this->bringBack('P1');
        $this->assertSame(['Crystals, Colours' => ['P1']], $this->list());
        $this->bringBack('P2');
        $this->assertSame(['Crystals, Colours' => ['P1', 'P2']], $this->list());
    }

    #[Test]
    public function what_was_typed_anew_since_stays_and_gets_no_double(): void
    {
        $group = $this->good('Crystals');
        [$one, $two] = [$this->good('P1', $group, ['10 mm' => 3]), $this->good('P2', $group, ['10 mm' => 4])];
        PriceListWriter::removeGroup($this->supplier->id, "shelf-{$group->id}");
        $new = $this->good('p1', $this->good('CRYSTALS'), ['10 mm' => 5]);

        $this->bringBack('2 goods');
        $this->assertSame(['CRYSTALS' => ['p1', 'P2']], $this->list());
        $this->assertSame([true, false], [$one->fresh()->trashed(), $two->fresh()->trashed()]);
        $this->assertSame([['P1', 'Price list of Supplier A', '']], $this->rows());
        $this->refusesToBringBack('P1', 'This is in the list already');
        $this->assertSame('5.0000', $new->sizes()->sole()->cost_price);
    }

    #[Test]
    public function goods_bring_their_supplier_back(): void
    {
        $lamp = $this->good('Lamp', sizes: ['' => 20]);
        PriceListWriter::remove($this->supplier->id, ["good-{$lamp->id}"]);
        $this->supplier->delete();

        $this->bringBack('Lamp');
        $this->assertSame(1, Supplier::query()->count());
        $this->assertSame(['' => ['Lamp']], $this->list());
    }

    /** The old ERP deletes a group alone: here its goods stand without one. */
    #[Test]
    public function a_group_that_went_alone_comes_back_too(): void
    {
        $group = $this->good('Crystals');
        $this->good('P1', $group);
        $group->delete();
        $this->assertSame(['' => ['P1']], $this->list());
        $this->assertSame([['Crystals', 'Group in the price list of Supplier A', '']], $this->rows());

        $this->bringBack('Crystals');
        $this->assertSame(['Crystals' => ['P1']], $this->list());
    }

    #[Test]
    public function two_thousand_goods_come_back_in_a_few_seconds(): void
    {
        $group = $this->good('Crystals');
        Product::insert(array_map(fn (int $n) => ['name' => "P{$n}", 'sku' => "X-{$n}", 'supplier_id' => $this->supplier->id, 'parent_id' => $group->id, 'is_active' => true, 'deleted_at' => now(), 'created_at' => now(), 'updated_at' => now()], range(1, 2000)));
        $group->delete();
        $this->assertSame(['2,000 goods'], array_column($this->rows(), 0));

        $start = microtime(true);
        $this->bringBack('2,000 goods');
        $this->assertLessThan(8, microtime(true) - $start);
        $this->assertCount(2000, $this->list()['Crystals']);
    }
}
