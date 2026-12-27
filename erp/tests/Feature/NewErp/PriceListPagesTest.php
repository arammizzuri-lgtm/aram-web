<?php

namespace Tests\Feature\NewErp;

use App\Erp\Menu;
use App\Erp\Pages\Goods;
use App\Erp\Pages\PriceLists;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Unit;
use App\Services\Suppliers\PriceList;
use App\Support\ItemPhoto;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\Feature\NewErp\Concerns\MakesPriceLists;
use Tests\Feature\NewErp\Concerns\PressesPopUps;
use Tests\TestCase;

/** Lists, Price lists: every supplier with goods, one supplier's goods with their costs, and their pop-ups. */
class PriceListPagesTest extends TestCase
{
    use MakesOrders, MakesPriceLists, PressesPopUps, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
        Filament::setCurrentPanel('new');
        $this->travelTo('2026-12-27 09:00:00');
        Storage::fake('local');
        $this->supplier = $this->supplier();
    }

    /** @param  iterable<array<string, mixed>>  $rows */
    private static function of(iterable $rows, array $fields): array
    {
        return collect($rows)->map(fn (array $row) => array_map(fn (string $field) => data_get($row, $field), $fields))->values()->all();
    }

    private function list(?Supplier $of = null): Testable
    {
        return Livewire::test(Goods::class, ['supplier' => ($of ?? $this->supplier)->id]);
    }

    /** @return array<string, array<string, array<string, string>>> group => good => size => what stands in its box */
    private static function boxes(Testable $page): array
    {
        return collect($page->viewData('groups'))->mapWithKeys(fn (array $group) => [$group['name'] => collect($group['rows'])
            ->mapWithKeys(fn (array $row) => [$row['name'] => array_column($row['prices'], 'value', 'label')])->all()])->all();
    }

    // ----------------------------------------------------------- the overview

    #[Test]
    public function the_overview_says_who_has_goods_and_what_still_needs_a_price(): void
    {
        $this->supplier('Nobody bought here');
        $this->good('P1', $flat = $this->good('Flat Crystal'), ['10 mm' => 0.9, '12 mm' => 1]);
        $this->good('P2', $flat, ['10 mm' => 0.9, '12 mm' => null]);
        $this->good('Table lamp');
        $a = $this->supplier;
        $this->supplier = $this->supplier('Supplier B');
        $this->good('Chair', null, ['' => 40]);

        $page = Livewire::test(PriceLists::class);
        $this->assertSame([['Supplier A', '3 goods, 2 need a price'], ['Supplier B', '1 good']], self::of($page->viewData('rows'), ['name', 'says']));
        $this->get('/erp/new/price-lists')->assertOk()->assertSee("/erp/new/price-lists/{$a->id}", false)->assertSeeText(['Supplier A', '3 goods, 2 need a price']);
    }

    #[Test]
    public function the_overview_finds_a_good_in_every_list(): void
    {
        $this->good('P1', $this->good('Flat Crystal'), ['10 mm' => 0.9, '12 mm' => 1.2]);
        $this->supplier = $this->supplier('Supplier B');
        $this->good('Flat chair', null, ['' => 40]);
        $this->good('Flat table');

        $page = Livewire::test(PriceLists::class)->set('q', 'flat');
        $this->assertSame([['Flat chair', 'Supplier B', '¥40'], ['Flat table', 'Supplier B', 'no price yet'], ['P1', 'Supplier A, Flat Crystal', '¥0.90 to ¥1.20']],
            self::of($page->viewData('rows'), ['name', 'says', 'amount']));
        $this->assertStringEndsWith("/erp/new/price-lists/{$this->supplier->id}?q=Flat%20chair", $page->viewData('rows')[0]['url']);

        $this->assertSame(['P1'], array_column($page->set('q', '12 supplier a')->viewData('rows'), 'name'), 'by size and by supplier');
        $page->set('q', 'zebra')->assertSee('Nothing found for “zebra”.');
    }

    #[Test]
    public function without_any_list_it_says_what_one_is_good_for(): void
    {
        Livewire::test(PriceLists::class)->assertSee('No price lists yet')->assertSee('Add goods');
    }

    // --------------------------------------------------------------- one list

    #[Test]
    public function a_list_shows_its_groups_with_a_box_for_every_cost(): void
    {
        $this->good('P1', $flat = $this->good('Flat Crystal', $this->good('Crystal')), ['10 mm' => 0.9, '12 mm' => null], ['name_ku' => 'کریستاڵ', 'unit_id' => Unit::where('code', 'M')->value('id')]);
        $this->good('Table lamp', null, ['' => 36.5]);
        $this->crystal();

        $page = $this->list();
        $this->assertSame([
            'Goods without a group' => ['Table lamp' => ['' => '36.5']],
            'Crystal, Flat Crystal' => ['P1' => ['10 mm' => '0.9', '12 mm' => '']],
            'AB colours' => ['P56 Crystal AB' => ['10 mm' => '', '20 mm' => '']],
        ], self::boxes($page));
        $this->assertSame([["shelf-{$flat->id}", 1, 'کریستاڵ, per m', '¥']], self::of([$page->viewData('groups')[1]], ['key', 'many', 'rows.0.says', 'rows.0.prices.1.sign']));

        $this->get("/erp/new/price-lists/{$this->supplier->id}")->assertOk()->assertSee(['Supplier A', 'Crystal, Flat Crystal', 'Table lamp', 'P56 Crystal AB']);
        $this->get('/erp/new/price-lists/999')->assertNotFound();
        $this->list($this->supplier('Supplier B'))->assertSee('Nothing in this list yet')->assertSee('Copy from another supplier');
    }

    #[Test]
    public function a_cost_is_saved_as_soon_as_its_box_is_left(): void
    {
        $size = $this->good('P1', null, ['10 mm' => 0.9, '12 mm' => null])->sizes()->where('label', '12 mm')->sole();

        $page = $this->list()->call('save', "size-{$size->id}", '1,25');
        $this->assertSame(['P1' => ['10 mm' => '0.9', '12 mm' => '1.25']], self::boxes($page)['Goods']);

        foreach (['12 apples' => 'Type a number, like 35.25', '-3' => 'Type it without a minus'] as $typed => $why) {
            $page->call('save', "size-{$size->id}", $typed)->assertSee($why);
            $this->assertSame([["size-{$size->id}" => $why], '1.2500'], [$page->get('wrong'), $size->fresh()->cost_price]);
        }
        $page->call('save', "size-{$size->id}", '٢')->assertDontSee('Type it without a minus');
        $this->assertSame([[], '2.0000'], [$page->get('wrong'), $size->fresh()->cost_price]);

        $page->call('save', "size-{$size->id}", '');
        $this->assertNull($size->fresh()->cost_price);
    }

    #[Test]
    public function a_box_that_is_gone_meanwhile_says_so_and_the_page_goes_on(): void
    {
        $good = $this->good('P1', null, ['10 mm' => 0.9]);
        $page = $this->list();
        $key = "size-{$good->sizes()->sole()->id}";
        $good->delete();

        $page->call('save', $key, '5')->assertOk()->assertNotified('This is no longer in the list');
        $this->assertSame([], $page->viewData('groups'));
    }

    #[Test]
    public function one_cost_goes_to_all_goods_of_a_group_and_undo_takes_it_back(): void
    {
        $flat = $this->good('Flat Crystal');
        foreach (['P1' => 0.9, 'P2' => 1, 'P3' => null] as $name => $cost) {
            $this->good($name, $flat, ['10 mm' => $cost, '12 mm' => 2]);
        }
        $this->good('Lamp', $lamps = $this->good('Lamps'), ['' => 5]);
        $this->good('Big lamp', $lamps, ['' => 6]);
        $this->good('Small lamp', $lamps, ['' => 4]);

        $page = $this->list();
        $this->assertSame([['10 mm', '', true], ['12 mm', '2', false]], self::of($page->viewData('groups')[0]['all'], ['label', 'value', 'differs']));
        $this->assertSame([], $page->viewData('groups')[1]['all'], 'three lamps without sizes are three different things');

        $page->call('saveAll', "shelf-{$flat->id}", '10 mm', 'a lot')->assertSee('Type a number, like 35.25');
        $page->call('saveAll', "shelf-{$flat->id}", '10 mm', '1.20')->assertDontSee('Type a number');
        $this->assertSame(['1.2', '1.2', '1.2'], array_column(self::boxes($page)['Flat Crystal'], '10 mm'));

        $this->pressUndo('3 prices saved');
        $this->assertSame(['0.9', '1', ''], array_column(self::boxes($page->dispatch('erp-changed'))['Flat Crystal'], '10 mm'));
        $this->assertSame([], $page->set('q', 'p1')->viewData('groups')[0]['all'], 'not while only some of them are in sight');
    }

    #[Test]
    public function a_long_group_opens_on_a_press_and_a_search_shows_all_it_finds(): void
    {
        $flat = $this->good('Flat Crystal');
        foreach (range(1, 30) as $n) {
            $this->good("P{$n}", $flat, ['10 mm' => 1]);
        }

        $page = $this->list();
        $this->assertSame([30, 20, true], [$page->viewData('groups')[0]['many'], count($page->viewData('groups')[0]['rows']), $page->viewData('groups')[0]['more']]);
        $this->assertCount(30, $page->call('whole', "shelf-{$flat->id}")->viewData('groups')[0]['rows']);

        $this->assertCount(30, $this->list()->set('q', 'flat')->viewData('groups')[0]['rows']);
        $this->list()->set('q', 'zebra')->assertSee('Nothing found for “zebra”.');
    }

    /** What was just priced stays in sight, so a slip can still be corrected. */
    #[Test]
    public function one_can_look_only_at_what_needs_a_price(): void
    {
        $this->good('Priced', null, ['' => 5]);
        $lamp = $this->good('Lamp');
        $this->good('Table');

        $page = $this->list()->set('open', true);
        $this->assertSame([['Lamp', 'Table'], 2], [array_keys(self::boxes($page)['Goods']), $page->viewData('need')]);
        $page->call('save', "good-{$lamp->id}", '12');
        $this->assertSame([['Lamp', 'Table'], 1], [array_keys(self::boxes($page)['Goods']), $page->viewData('need')]);
        $this->assertSame(['Table'], array_keys(self::boxes($page->set('open', false)->set('open', true))['Goods']));

        $page->call('save', 'good-'.Product::where('name', 'Table')->value('id'), '9')->set('open', false)->set('open', true)->assertSee('Everything has a price.');
    }

    // ---------------------------------------------------------------- photos

    #[Test]
    public function a_photo_is_put_on_a_good_and_taken_away(): void
    {
        $lamp = $this->good('Lamp');
        $send = fn (?UploadedFile $file) => $this->post("/erp/new/goods/{$lamp->id}/photo", ['photo' => $file], ['Accept' => 'application/json']);

        $send(UploadedFile::fake()->createWithContent('list.jpg', 'no picture'))->assertUnprocessable()->assertExactJson(['message' => 'This is not a photo. Use JPG, PNG or WebP']);
        $send(null)->assertUnprocessable()->assertExactJson(['message' => 'Choose a photo']);
        $send(UploadedFile::fake()->image('a.png', 2400, 1200))->assertOk();
        $this->assertSame(ItemPhoto::url($lamp->fresh()->photo_path), $this->list()->viewData('groups')[0]['rows'][0]['photo']);
        $this->get(ItemPhoto::url($lamp->fresh()->photo_path))->assertOk();

        $this->press('goods', ['supplier' => $this->supplier->id, 'good' => "good-{$lamp->id}"], ['noPhoto' => true]);
        $this->assertNull($lamp->fresh()->photo_path);
        $this->open('goods', ['supplier' => $this->supplier->id, 'good' => "good-{$lamp->id}"])->assertMountedActionModalDontSee('photo');

        auth()->forgetUser();
        $this->post("/erp/new/goods/{$lamp->id}/photo", [], ['Accept' => 'application/json'])->assertUnauthorized();
    }

    // --------------------------------------------------------------- pop-ups

    #[Test]
    public function goods_are_added_a_name_on_each_line(): void
    {
        $about = ['supplier' => $this->supplier->id];
        $this->open('goods', $about)->assertMountedActionModalDontSee('Supplier')->callMountedAction()->assertHasFormErrors(['names' => 'required']);

        $this->press('goods', $about, ['names' => "P13\n\n P14 \nP15", 'sizes' => '10 mm, 12 mm', 'cost' => '0,9', 'currency' => 'CNY', 'group' => 'new:Flat Crystal']);
        $this->assertSame(['Flat Crystal' => ['P13' => ['10 mm' => '0.9', '12 mm' => '0.9'], 'P14' => ['10 mm' => '0.9', '12 mm' => '0.9'], 'P15' => ['10 mm' => '0.9', '12 mm' => '0.9']]], self::boxes($this->list()));

        // all or none, and the pop-up stays open with what was typed
        $this->assertRefused($this->open('goods', $about)->fillForm(['names' => "P16\np13", 'group' => Product::where('name', 'Flat Crystal')->value('id')]), 'There is a “P13” in this group already');
        $this->assertCount(3, PriceList::goods($this->supplier->id));

        $this->press('goods', $about, ['names' => 'Table lamp']);
        $this->assertSame(['Table lamp' => ['' => '']], self::boxes($this->list())['Goods without a group'], 'a name is enough');
    }

    #[Test]
    public function from_the_overview_the_supplier_is_picked_or_typed_and_their_list_opens(): void
    {
        $page = $this->open('goods')->assertMountedActionModalSee('Supplier')->fillForm(['supplier' => 'new:Lamp City', 'names' => 'Table lamp', 'cost' => '36', 'currency' => 'CNY'])->callMountedAction();

        $new = Supplier::query()->where('name', 'Lamp City')->sole();
        $page->assertRedirect("/erp/new/price-lists/{$new->id}");
        $this->assertSame(['Goods' => ['Table lamp' => ['' => '36']]], self::boxes($this->list($new)));
    }

    #[Test]
    public function a_good_is_changed_with_what_it_has_in_the_boxes(): void
    {
        $flat = $this->good('Flat Crystal');
        $this->good('Else', $flat);
        $good = $this->good('P13', $flat, ['10mm' => 0.9, '12mm' => 0.9], ['name_ku' => 'کریستاڵ']);
        $about = ['supplier' => $this->supplier->id, 'good' => "good-{$good->id}"];

        $this->open('goods', $about)->assertSchemaStateSet(['name' => 'P13', 'name_ku' => 'کریستاڵ', 'sizes' => '10mm, 12mm', 'cost' => '0.9', 'currency' => 'CNY', 'group' => $flat->id, 'contains_battery' => false]);
        $this->press('goods', $about, ['name' => 'P13 clear', 'sizes' => '10 mm, 12 mm, 16 mm', 'group' => null, 'battery' => true]);
        $this->assertSame(['P13 clear' => ['10 mm' => '0.9', '12 mm' => '0.9', '16 mm' => '0.9']], self::boxes($this->list())['Goods without a group']);
        $this->assertTrue($good->fresh()->contains_battery);

        // sizes that cost different things keep their costs: those are typed in the list
        $good->sizes()->where('label', '16 mm')->update(['cost_price' => 2]);
        $this->open('goods', $about)->assertMountedActionModalSee('Each size has its own cost')->assertSchemaComponentHidden('cost');
        $this->press('goods', $about, ['name' => 'P13']);
        $this->assertSame(['10 mm' => '0.9', '12 mm' => '0.9', '16 mm' => '2'], self::boxes($this->list())['Goods without a group']['P13']);
    }

    #[Test]
    public function a_good_or_a_whole_group_is_deleted_and_comes_back(): void
    {
        $flat = $this->good('Flat Crystal');
        $p1 = $this->good('P1', $flat, ['10 mm' => 0.9]);
        $this->good('P2', $flat, ['10 mm' => 0.9]);
        $this->crystal();
        $all = self::boxes($this->list());

        $this->open('goods', ['supplier' => $this->supplier->id, 'good' => "good-{$p1->id}"])->callMountedAction(['delete' => true]);
        $this->assertSame(['P2'], array_keys(self::boxes($this->list())['Flat Crystal']));
        $this->pressUndo('P1 deleted');

        $this->open('group', ['supplier' => $this->supplier->id, 'group' => "shelf-{$flat->id}"])->assertMountedActionModalSee('Delete its 2 goods')->callMountedAction(['delete' => true]);
        $this->assertSame(['AB colours'], array_keys(self::boxes($this->list())));
        $this->pressUndo('2 goods deleted');
        $this->assertSame($all, self::boxes($this->list()));

        // the older kinds have no other name to type
        $this->open('group', ['supplier' => $this->supplier->id, 'group' => 'finish-ab'])->assertSchemaComponentHidden('name')->callMountedAction(['delete' => true]);
        $this->pressUndo('1 good deleted');
        $this->open('goods', ['supplier' => $this->supplier->id, 'good' => 'crystal-1'])->assertMountedActionModalSee('P56 Crystal AB')->callMountedAction(['delete' => true]);
        $this->pressUndo('P56 Crystal AB deleted');
        $this->assertSame($all, self::boxes($this->list()));
    }

    #[Test]
    public function a_group_gets_another_name(): void
    {
        $this->good('P1', $flat = $this->good('Flat Crystal'), ['10 mm' => 0.9]);

        $this->open('group', $about = ['supplier' => $this->supplier->id, 'group' => "shelf-{$flat->id}"])->assertSchemaStateSet(['name' => 'Flat Crystal']);
        $this->press('group', $about, ['name' => 'Flat back']);
        $this->assertSame(['Flat back'], array_keys(self::boxes($this->list())));
    }

    #[Test]
    public function a_list_starts_as_a_copy_of_another_one(): void
    {
        $this->good('P1', $this->good('Flat Crystal'), ['10 mm' => 0.9, '12 mm' => 1]);
        $a = $this->supplier;
        $b = $this->supplier('Supplier B');

        $this->open('copyList', ['supplier' => $b->id])->assertMountedActionModalSee('Supplier A, 1 good')->assertMountedActionModalDontSee('Supplier B, ');
        $this->press('copyList', ['supplier' => $b->id], ['from' => $a->id]);
        $this->assertSame(['Flat Crystal' => ['P1' => ['10 mm' => '', '12 mm' => '']]], self::boxes($this->list($b)));
        $this->pressUndo('1 good copied. Now type what it costs');
        $this->assertSame([], self::boxes($this->list($b)));

        $this->press('copyList', ['supplier' => $b->id], ['from' => $a->id]);
        $this->assertRefused($this->open('copyList', ['supplier' => $b->id])->fillForm(['from' => $a->id]), 'All of these goods are in the list already');
    }

    #[Test]
    public function undo_of_a_copy_leaves_what_was_in_the_list_before(): void
    {
        $this->good('P1', $this->good('Flat Crystal', $this->good('Crystal')), ['10 mm' => 0.9]);
        $from = $this->supplier->id;
        $this->supplier = $this->supplier('Supplier B');
        $this->good('Crystal');   // typed, they did not say a price yet
        $before = self::boxes($this->list());

        $this->press('copyList', ['supplier' => $this->supplier->id], ['from' => $from]);
        $this->assertSame(['Crystal, Flat Crystal'], array_keys(self::boxes($this->list())));
        $this->pressUndo('1 good copied. Now type what it costs');
        $this->assertSame($before, self::boxes($this->list()));
        $this->assertSame(['Crystal'], Product::where('supplier_id', $this->supplier->id)->pluck('name')->all(), 'the new group is gone');
    }

    // ------------------------------------------------------- what leads there

    #[Test]
    public function a_supplier_leads_to_their_list_and_can_be_deleted_after_it(): void
    {
        $lamp = $this->good('Lamp');
        $this->get("/erp/new/suppliers/{$this->supplier->id}")->assertOk()->assertSee("/erp/new/price-lists/{$this->supplier->id}", false);

        $delete = fn () => $this->open('supplier', ['supplier' => $this->supplier->id])->callMountedAction(['delete' => true]);
        $delete()->assertNotified('Supplier A has a price list. Delete its goods first');
        $this->assertNotNull($this->supplier->fresh());

        $this->open('goods', ['supplier' => $this->supplier->id, 'good' => "good-{$lamp->id}"])->callMountedAction(['delete' => true])->assertNotified('Lamp deleted');
        $delete()->assertNotified('Supplier A deleted');
        $this->assertTrue($this->supplier->fresh()->trashed());
    }

    #[Test]
    public function the_menu_leads_to_the_new_page(): void
    {
        $this->assertSame([PriceLists::class => 'Price lists'], array_slice(Menu::places()['Lists'][1], 2));
        $this->assertSame(['Price lists'], array_column(Menu::find('catalogue'), 'label'));
        $this->get('/erp/new/clients')->assertSee('/erp/new/price-lists', false)->assertDontSee('product-price-list', false);
    }
}
