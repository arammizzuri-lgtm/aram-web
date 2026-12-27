<?php

namespace Tests\Feature\NewErp;

use App\Erp\Pages\FromExcel;
use App\Erp\Pages\Goods;
use App\Models\PriceListImport;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\Import\PriceListFile;
use App\Services\Suppliers\PriceList;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\Feature\NewErp\Concerns\MakesPriceLists;
use Tests\Feature\NewErp\Concerns\MakesSheets;
use Tests\Feature\NewErp\Concerns\PressesPopUps;
use Tests\TestCase;

/** A supplier's Excel file: chosen, looked at, brought in and taken back. */
class FromExcelPageTest extends TestCase
{
    use MakesOrders, MakesPriceLists, MakesSheets, PressesPopUps, RefreshDatabase;

    private const LAMPS = [['Our lamps'], ['Item No.', 'Name', 'Price', 'Old price'], ['T1', 'Table lamp', '3.5', '3'], ['T2', 'Floor lamp', '9', '8'], ['T3', 'Paper lamp', '1-2', '1']];

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
        Filament::setCurrentPanel('new');
        Storage::fake('local');
        $this->supplier = $this->supplier();
    }

    private function upload(string $path, string $name = 'lamps.xlsx')
    {
        return $this->post("/erp/new/price-lists/{$this->supplier->id}/file", ['file' => new UploadedFile($path, $name, test: true)], ['Accept' => 'application/json']);
    }

    private function page(array|string|null $sheets = null): Testable
    {
        $page = Livewire::test(FromExcel::class, ['supplier' => $this->supplier->id]);

        return $sheets === null ? $page : $page->call('read', $this->upload(is_string($sheets) ? $sheets : $this->xlsx($sheets))->assertOk()->json('file'));
    }

    private function names(Testable $page): array
    {
        return array_column($page->viewData('rows'), 'name');
    }

    #[Test]
    public function a_file_is_chosen_looked_at_and_brought_in(): void
    {
        $this->good('T1 Table lamp', sizes: ['' => 3]);
        $page = $this->page(['Lamps' => self::LAMPS]);

        $this->assertSame(['new' => 1, 'cost' => 1, 'same' => 0, 'look' => 1, 'out' => 0], $page->viewData('counts'));
        $this->assertSame(['T2 Floor lamp'], $this->names($page));
        $this->assertSame(['number', 'name', 'cost', ''], $page->get('columns'));
        $page->assertSee('Bring in 2 goods')->set('show', 'cost')->assertSee('¥3.50, was ¥3')->set('show', 'look')->assertSee('Its cost is not clear: 1-2');
        $this->assertSame(1, PriceList::goods($this->supplier->id)->count(), 'nothing is saved before one has seen it');

        $page->call('bring')->assertNotified('1 new good, 1 with another cost')->assertRedirect(Goods::getUrl(['supplier' => $this->supplier->id], panel: 'new'));
        $this->assertSame(['T1 Table lamp' => 3.5, 'T2 Floor lamp' => 9.0], PriceList::goods($this->supplier->id)->mapWithKeys(fn (array $good) => [$good['name'] => (float) $good['prices'][0]['cost']])->all());

        $this->page()->assertSee('lamps.xlsx');
        $this->press('takeBack', ['back' => true, 'import' => PriceListImport::query()->value('id')]);
        $this->assertSame(['T1 Table lamp'], PriceList::goods($this->supplier->id)->pluck('name')->all());
        $this->page()->assertSee('taken back')->assertDontSee('Take back');
    }

    #[Test]
    public function what_was_guessed_can_be_changed(): void
    {
        $page = $this->page(['Lamps' => self::LAMPS, 'Mirrors' => [['Name', 'Price'], ['Mirror', '$5']]]);

        $page->set('columns.2', '')->set('columns.3', 'cost')->set('currency', 'USD')->assertSee('$8')
            ->set('group', 'Lamps 2026')->assertSee('Lamps 2026')
            ->set('head', '')->assertSee('Our lamps');
        $page->set('sheet', 1);
        $this->assertSame([['Mirror'], '0', 'USD', ''], [$this->names($page), $page->get('head'), $page->get('currency'), $page->get('group')]);
        $page->set('columns.0', 'nonsense')->set('currency', 'XXX')->set('show', 'nonsense')->set('sheet', 99)->assertOk();
    }

    #[Test]
    public function a_line_can_be_left_out_and_taken_in_again(): void
    {
        $page = $this->page(['Lamps' => self::LAMPS])->call('leave', 3);
        $this->assertSame(['T2 Floor lamp'], $this->names($page));
        $page->set('show', 'out');
        $this->assertSame(['T1 Table lamp'], $this->names($page));
        $page->call('leave', 3)->set('show', 'new');
        $this->assertSame(['T1 Table lamp', 'T2 Floor lamp'], $this->names($page));

        $page->call('leave', 4)->call('bring');
        $this->assertSame(['T1 Table lamp'], PriceList::goods($this->supplier->id)->pluck('name')->all());
    }

    #[Test]
    public function the_next_file_is_read_like_the_last_one(): void
    {
        $this->page(['Lamps' => self::LAMPS])->set('columns.2', '')->set('columns.3', 'cost')->call('bring');

        $page = $this->page(['Lamps' => self::LAMPS]);

        $this->assertSame(['number', 'name', '', 'cost'], $page->get('columns'));
        $this->assertSame(3, $page->viewData('counts')['same']);
        $page->assertDontSee('Bring in 3')->call('bring')->assertNoRedirect();
        $this->assertSame(1, PriceListImport::query()->count());
    }

    #[Test]
    public function the_photos_come_after_the_goods(): void
    {
        $page = $this->page($this->xlsx(['A' => ['rows' => [['Name', 'Price'], ['Lamp', '3'], ['Mirror', '4']], 'photos' => [['row' => 2, 'png' => $this->png()]]]]));
        $page->assertSee('1 photo')->call('bring')->assertNoRedirect()->assertSee('1 photo to go');

        $page->call('photos')->assertRedirect(Goods::getUrl(['supplier' => $this->supplier->id], panel: 'new'));
        $this->assertNotNull(Product::query()->where('name', 'Lamp')->value('photo_path'));
    }

    #[Test]
    public function what_can_not_be_read_is_refused_in_words(): void
    {
        $this->upload($this->file('%PDF-1.7'), 'list.pdf')->assertStatus(422)->assertJson(['message' => 'A PDF can’t be read here. Ask the supplier for the Excel file']);
        $this->post("/erp/new/price-lists/{$this->supplier->id}/file", [], ['Accept' => 'application/json'])->assertStatus(422)->assertJson(['message' => 'Choose a file']);
        $this->assertSame([], Storage::disk('local')->allFiles(PriceListFile::FOLDER));

        $page = $this->page()->call('read', '../../.env');
        $this->assertNull($page->get('file'));
    }

    #[Test]
    public function a_file_is_kept_for_a_day_only_and_then_asked_for_again(): void
    {
        $page = $this->page(['Lamps' => self::LAMPS]);
        foreach (Storage::disk('local')->allFiles(PriceListFile::FOLDER) as $old) {
            touch(Storage::disk('local')->path($old), time() - 90000);
        }
        $this->upload($this->file("Name,Price\nLamp,3"), 'lamps.csv')->assertOk();

        $page->call('bring')->assertNotified('This file is no longer here. Choose it again');
        $this->assertNull($page->get('file'));
    }

    #[Test]
    public function it_is_opened_from_the_lists(): void
    {
        $url = FromExcel::getUrl(['supplier' => $this->supplier->id], panel: 'new');
        $this->get(Goods::getUrl(['supplier' => $this->supplier->id], panel: 'new'))->assertOk()->assertSee($url);
        $this->get($url)->assertOk()->assertSee('An Excel file');
        $this->press('excel', [], ['supplier' => 'new:Supplier Z'])->assertRedirect(FromExcel::getUrl(['supplier' => Supplier::query()->firstWhere('name', 'Supplier Z')->id], panel: 'new'));
        $this->get('/erp/new/price-lists/999/excel')->assertNotFound();

        auth()->forgetGuards();
        $this->flushSession();
        $this->upload($this->file('a,b'))->assertUnauthorized();
    }

    #[Test]
    public function names_with_signs_in_them_are_only_text(): void
    {
        $this->page(['A' => [['Name', 'Price'], ['<b>Lamp</b> {{ 1+1 }}', '3']]])->assertSeeHtml('&lt;b&gt;Lamp&lt;/b&gt; {{ 1+1 }}')->assertDontSeeHtml('<b>Lamp</b>');
    }
}
