<?php

namespace Tests\Feature\NewErp;

use App\Models\Consignment;
use App\Models\CrystalSize;
use App\Models\Deal;
use App\Models\DealLine;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\OrderWriter;
use App\Services\Deals\PaymentWriter;
use App\Services\Deals\QuotationWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\Feature\NewErp\Concerns\MakesPriceLists;
use Tests\TestCase;

/** The order page and the door its boxes save through: one box at a time, and every answer is the whole page. */
class OrderPageTest extends TestCase
{
    use MakesOrders, MakesPriceLists, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
        Storage::fake('local');
    }

    /** @param  list<string>  $keys */
    private static function of(array $rows, array $keys): array
    {
        return array_map(fn (array $row) => array_map(fn (string $key) => Arr::get($row, $key), $keys), $rows);
    }

    private function sheet(Deal $deal): array
    {
        return $this->getJson("/erp/new/orders/{$deal->id}/sheet")->assertOk()->json();
    }

    #[Test]
    public function the_page_shows_the_order_of_the_design(): void
    {
        $deal = $this->exampleOrder();
        [$air] = $deal->charges;
        app(InvoiceWriter::class)->sent(app(InvoiceWriter::class)->make($deal));
        app(InvoiceWriter::class)->makeForCharges($deal->fresh(), [$air->id]);
        app(PaymentWriter::class)->receive($deal->customer, '1000', 'USD', null, '2026-10-05', dealId: $deal->id);

        $sheet = $this->sheet($deal);

        $this->assertSame(['$1,500', '$966', '$534', '36%', false], [$sheet['pays'], $sheet['costs'], $sheet['profit'], $sheet['percent'], $sheet['final']]);
        $this->assertSame(['Sea 7: the cost is a guess'], $sheet['open']);
        $this->assertSame([['Goods', '$800'], ['Sending the money', '$16'], ['Delivery', '$150']], $sheet['costLines']);
        $this->assertSame([['Items', '$1,300'], ['Delivery', '$200']], $sheet['payLines']);

        $this->assertSame([
            ['Crystals', '100', 'pcs', '35.25', 'CNY', '8', 'Supplier A', '$800', '$310', 'Arrived'],
            ['Fabric', '100', 'm', '21.15', 'CNY', '5', 'Supplier B', '$500', '$224', 'On the way'],
        ], self::of($sheet['items'], ['boxes.description', 'boxes.quantity', 'boxes.unit', 'boxes.unit_cost', 'boxes.cost_currency', 'boxes.unit_price', 'boxes.supplier', 'total', 'profit', 'stepName']));

        $this->assertSame([['Air 12', 'Crystals', '$60', 'real cost', '$80'], ['Sea 7', 'Fabric', '$90', 'a guess', '$120']],
            self::of($sheet['deliveries'], ['name', 'items', 'cost', 'costIs', 'pays']));
        $this->assertStringEndsWith("/erp/new/deliveries/{$sheet['deliveries'][0]['id']}", $sheet['deliveries'][0]['url']);
        $this->assertStringEndsWith("/erp/new/clients/{$deal->customer_id}", $sheet['clientUrl']);
        $this->assertSame([['goods', 'sent', '$1,300'], ['delivery', 'not sent yet', '$80']], self::of($sheet['papers'], ['kind', 'state', 'amount']));
        $this->assertSame([['Invoice, goods', "/erp/new/orders/{$deal->id}/invoice/{$sheet['papers'][0]['id']}"], ['Invoice, delivery', "/erp/new/orders/{$deal->id}/invoice/{$sheet['papers'][1]['id']}"]],
            array_map(fn (array $paper) => [$paper['name'], parse_url($paper['url'], PHP_URL_PATH)], $sheet['papers']));
        $this->assertSame([['Delivery: Fabric', '$120']], self::of($sheet['unbilled'], ['name', 'amount']));
        $this->assertSame(['$1,000', '$380', []], [$sheet['paid'], $sheet['left'], $sheet['changed']]);
        $this->assertSame([['Supplier A', '¥3,525', 'paid', '$10'], ['Supplier B', '¥2,115', 'paid', '$6']], self::of($sheet['suppliers'], ['name', 'total', 'state', 'sending']));
    }

    #[Test]
    public function an_item_in_a_few_words(): void
    {
        $deal = $this->order();
        $lamp = $this->item($deal, ['quantity' => 12.5, 'unit' => 'm', 'unit_price' => 8, 'supplier_id' => $this->supplier()->id, 'ready_days' => 15, 'source_url' => 'https://example.com']);
        $this->item($deal, ['quantity' => 3, 'unit_price' => 0]);
        $this->item($deal, ['unit_price' => 0, 'ready_days' => 1, 'resent_for_id' => $lamp->id]);

        $this->assertSame([['12.5 m at $8', 'Supplier A, 15 days, link'], ['3 pcs, no price yet', 'Supplier, days, link…'], ['1 pcs, sent again', '1 day, sent again']],
            self::of($this->sheet($deal)['items'], ['says', 'under']));
    }

    #[Test]
    public function an_empty_order_opens_and_says_what_to_do(): void
    {
        $sheet = $this->sheet($deal = $this->order());

        $this->assertSame(['$0', '$0', '$0', null, ['No items yet'], []], [$sheet['pays'], $sheet['costs'], $sheet['profit'], $sheet['percent'], $sheet['open'], $sheet['items']]);
        $this->get("/erp/new/orders/{$deal->id}")->assertOk()->assertSee('Client A')->assertSee($deal->number);
        $this->get('/erp/new/orders/999')->assertNotFound();
        $deal->delete();
        $this->get("/erp/new/orders/{$deal->id}")->assertNotFound();
    }

    #[Test]
    public function one_box_is_saved_and_the_others_stay(): void
    {
        $line = $this->item($this->order(), ['quantity' => 5, 'unit_cost' => 10, 'unit_price' => 3]);

        $sheet = $this->postJson("/erp/new/items/{$line->id}", ['unit_price' => '4.5'])->assertOk()->json();

        $this->assertSame(['5', '10', '4.5', '$22.50'], Arr::flatten(self::of($sheet['items'], ['boxes.quantity', 'boxes.unit_cost', 'boxes.unit_price', 'total'])));
        $this->assertSame(['5.0000', '10.0000', '4.5000'], array_values($line->fresh()->only(['quantity', 'unit_cost', 'unit_price'])));
    }

    #[Test]
    #[DataProvider('typed')]
    public function numbers_are_read_as_people_type_them(string $typed, string $saved): void
    {
        $line = $this->item($this->order(), ['quantity' => 7]);

        $this->postJson("/erp/new/items/{$line->id}", ['quantity' => $typed])->assertOk()->assertJsonPath('items.0.boxes.quantity', $saved);
    }

    /** @return array<string, array{string, string}> */
    public static function typed(): array
    {
        return ['Arabic digits' => ['١٢', '12'], 'Kurdish digits' => ['۱۲۰۰', '1,200'], 'thousands' => ['1,300', '1,300'], 'half' => ['3,5', '3.5'], 'emptied' => ['', '1']];
    }

    #[Test]
    public function what_is_no_number_is_refused_and_the_old_value_stays(): void
    {
        $line = $this->item($deal = $this->order(), ['quantity' => 7]);

        $this->postJson("/erp/new/items/{$line->id}", ['quantity' => 'a lot'])->assertUnprocessable()
            ->assertExactJson(['field' => 'quantity', 'message' => 'Type a number, like 35.25']);
        $this->postJson("/erp/new/items/{$line->id}", ['quantity' => '-2'])->assertUnprocessable()->assertJsonPath('message', 'Type it without a minus');
        $this->postJson("/erp/new/orders/{$deal->id}", ['commission' => 'some'])->assertUnprocessable()->assertJsonPath('field', 'commission');
        $this->assertSame('7.0000', $line->fresh()->quantity);
    }

    #[Test]
    public function the_boxes_of_the_order_itself(): void
    {
        $this->item($deal = $this->order(), ['quantity' => 10, 'unit_price' => 10]);
        $save = fn (array $box) => $this->postJson("/erp/new/orders/{$deal->id}", $box)->assertOk()->json();

        $this->assertSame(['7.5%', '$107.50'], array_values(Arr::only($save(['commission' => '7.5%'])['boxes'] + ['pays' => $this->sheet($deal)['pays']], ['commission', 'pays'])));
        $this->assertSame('$97.50', $save(['discount' => '10%'])['pays']);
        $this->assertTrue($save(['commission_hidden' => true])['boxes']['commission_hidden']);
        $this->assertSame('call first', $save(['internal_notes' => 'call first'])['boxes']['internal_notes']);
        $this->assertSame(['', '10%'], array_values(Arr::only($save(['commission' => ''])['boxes'], ['commission', 'discount'])));
    }

    #[Test]
    public function an_item_needs_a_name_or_a_photo_and_takes_the_percent_of_the_one_before(): void
    {
        $deal = $this->order();
        $this->postJson("/erp/new/orders/{$deal->id}/items", ['description' => 'Lamps', 'quantity' => '12', 'unit_cost' => '35.25', 'markup_percent' => '60'])
            ->assertOk()->assertJsonPath('items.0.boxes.unit_price', '8')->assertJsonPath('added', $deal->lines()->first()->id);
        $this->postJson("/erp/new/orders/{$deal->id}/items", ['description' => 'Chairs', 'unit_cost' => '70.5'])->assertOk()
            ->assertJsonPath('items.1.boxes', fn (array $boxes) => [$boxes['quantity'], $boxes['markup_percent'], $boxes['unit_price']] === ['1', '60', '16']);

        $this->postJson("/erp/new/orders/{$deal->id}/items", ['description' => ' ', 'unit_cost' => '5'])->assertUnprocessable()
            ->assertExactJson(['field' => 'description', 'message' => 'Type a name or add a photo']);
        $this->assertSame(2, $deal->lines()->count());
    }

    #[Test]
    public function every_photo_becomes_an_item(): void
    {
        $deal = $this->order();
        foreach ([1, 2, 3] as $n) {
            $sheet = $this->post("/erp/new/orders/{$deal->id}/items", ['photo' => UploadedFile::fake()->image("{$n}.png", 2400, 1200)], ['Accept' => 'application/json'])->assertOk()->json();
        }

        $this->assertSame(['Item 1', 'Item 2', 'Item 3'], array_column($sheet['items'], 'label'));
        $path = $deal->lines()->first()->photo_path;
        $this->assertSame([1600, 800], array_slice(getimagesizefromstring(Storage::disk('local')->get($path)), 0, 2));

        $small = $this->get($sheet['items'][0]['photo'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame([320, 160], array_slice(getimagesizefromstring($small->streamedContent()), 0, 2));
        $this->assertSame($path, 'deal-photos/'.basename(parse_url($sheet['items'][0]['full'], PHP_URL_PATH)));
    }

    /** On a phone the answer can get lost after the photo was saved; then the same one is sent again. */
    #[Test]
    public function an_item_sent_twice_stays_one(): void
    {
        $deal = $this->order();
        $send = fn (string $token, string $name) => $this->postJson("/erp/new/orders/{$deal->id}/items", ['description' => $name, 'token' => $token]);

        $send('a', '')->assertUnprocessable();
        $send('a', 'Lamps')->assertOk();
        $send('a', 'Lamps')->assertOk()->assertJsonCount(1, 'items');
        $send('b', 'Lamps')->assertOk()->assertJsonCount(2, 'items');
    }

    #[Test]
    public function a_file_too_big_for_the_server_says_so(): void
    {
        $big = new UploadedFile(UploadedFile::fake()->image('a.jpg')->getPathname(), 'a.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);
        $this->post("/erp/new/orders/{$this->order()->id}/items", ['photo' => $big], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('message', 'This photo is too big');
    }

    #[Test]
    public function a_photo_is_changed_and_taken_away_and_a_file_that_is_none_is_refused(): void
    {
        $line = $this->item($this->order());
        $send = fn (UploadedFile $file) => $this->post("/erp/new/items/{$line->id}/photo", ['photo' => $file], ['Accept' => 'application/json']);

        $send(UploadedFile::fake()->createWithContent('list.jpg', 'no picture'))->assertUnprocessable()->assertExactJson(['field' => 'photo', 'message' => 'This is not a photo. Use JPG, PNG or WebP']);
        $this->assertNull($line->fresh()->photo_path);

        $this->assertNotNull($send(UploadedFile::fake()->image('a.jpg', 100, 100))->assertOk()->json('items.0.photo'));
        $this->postJson("/erp/new/items/{$line->id}", ['photo_path' => ''])->assertOk()->assertJsonPath('items.0.photo', null);
        $this->postJson("/erp/new/items/{$line->id}", ['photo_path' => 'deal-photos/of-another-order.jpg'])->assertOk()->assertJsonPath('items.0.photo', null);
    }

    #[Test]
    public function a_photo_the_phone_saved_on_its_side_stands_upright_in_the_lists(): void
    {
        Storage::fake('local');
        $photo = imagecreatetruecolor(60, 40);
        imagefilledrectangle($photo, 0, 0, 19, 19, 0xFF0000); // the corner the camera wrote first
        ob_start();
        imagejpeg($photo, null, 95);
        $jpeg = ob_get_clean();

        // where that corner belongs, by the number the phone writes into the file (EXIF Orientation)
        foreach ([1 => 'top left', 2 => 'top right', 3 => 'bottom right', 4 => 'bottom left', 5 => 'top left', 6 => 'top right', 7 => 'bottom right', 8 => 'bottom left'] as $turn => $corner) {
            $note = "\xFF\xE1".pack('n', 34)."Exif\0\0MM\0*".pack('NnnnNnnN', 8, 1, 0x0112, 3, 1, $turn, 0, 0);
            Storage::disk('local')->put("deal-photos/{$turn}.jpg", substr($jpeg, 0, 2).$note.substr($jpeg, 2));

            $small = imagecreatefromstring($this->get("/erp/new/photos/small/{$turn}.jpg")->assertOk()->streamedContent());
            [$wide, $high] = [imagesx($small), imagesy($small)];
            $this->assertSame($turn < 5 ? [60, 40] : [40, 60], [$wide, $high], "turn {$turn}");

            $red = imagecolorat($small, str_contains($corner, 'left') ? 8 : $wide - 8, str_contains($corner, 'top') ? 8 : $high - 8) >> 16;
            $this->assertGreaterThan(200, $red, "turn {$turn}: {$corner}");
        }
    }

    #[Test]
    public function photos_are_only_for_who_is_signed_in_and_only_from_their_folder(): void
    {
        Storage::disk('local')->put('deal-photos/a.jpg', UploadedFile::fake()->image('a.jpg')->getContent());
        Storage::disk('local')->put('secret.jpg', 'x');

        $this->get('/erp/new/photos/full/a.jpg')->assertOk();
        $this->get('/erp/new/photos/full/..%2Fsecret.jpg')->assertNotFound();
        $this->get('/erp/new/photos/full/none.jpg')->assertNotFound();
        auth()->forgetUser();
        $this->getJson('/erp/new/photos/full/a.jpg')->assertUnauthorized();
    }

    #[Test]
    public function an_item_sold_before_brings_its_photo_supplier_cost_and_price(): void
    {
        $before = $this->item($this->order(), ['description' => 'Crystal lamp', 'description_ku' => 'چرا', 'supplier_id' => $this->supplier()->id, 'photo_path' => 'deal-photos/a.jpg',
            'quantity' => 40, 'unit' => 'set', 'unit_cost' => 35.25, 'unit_price' => 9, 'ready_days' => 15, 'source_url' => 'https://example.com/lamp']);
        $deal = $this->order(['customer_id' => $this->client('Client B')->id]);

        $found = $this->getJson("/erp/new/orders/{$deal->id}/find?q=lamp")->assertOk()->json();
        $this->assertSame([[$before->id, 'Crystal lamp', 'Supplier A', '¥35.25', '$9']], self::of($found, ['again', 'name', 'supplier', 'cost', 'price']));
        $this->assertSame([], $this->getJson("/erp/new/orders/{$deal->id}/find?q=l")->json());

        $sheet = $this->postJson("/erp/new/orders/{$deal->id}/items", ['again' => $before->id, 'quantity' => '3'])->assertOk()->json();
        $this->assertSame([['Crystal lamp', 'چرا', 'Supplier A', '3', 'set', '35.25', '9', '15', 'https://example.com/lamp']],
            self::of($sheet['items'], array_map(fn (string $box) => "boxes.{$box}", ['description', 'description_ku', 'supplier', 'quantity', 'unit', 'unit_cost', 'unit_price', 'ready_days', 'source_url'])));
        $this->assertNotNull($sheet['items'][0]['photo']);
        $this->assertSame('To buy', $sheet['items'][0]['stepName']);
    }

    /** The newest of each name and supplier, and a price of an order in dollars in the dinars of this one. */
    #[Test]
    public function the_newest_price_counts_in_the_currency_of_this_order(): void
    {
        foreach ([8, 9] as $price) {
            $this->item($this->order(), ['description' => 'Lamp', 'supplier_id' => $this->supplier()->id, 'unit_cost' => 35.25, 'unit_price' => $price]);
        }
        $percent = $this->item($this->order(), ['description' => 'Lamp', 'supplier_id' => $this->supplier('Supplier B')->id, 'unit_cost' => 35.25, 'unit_price' => 8, 'markup_percent' => 60, 'pricing_method' => 'markup']);
        $deal = $this->order(['sell_currency' => 'IQD']);

        $found = $this->getJson("/erp/new/orders/{$deal->id}/find?q=lamp")->json();
        $this->assertSame([['Supplier B', '$8'], ['Supplier A', '$9']], self::of($found, ['supplier', 'price']));

        $add = fn (int $id) => $this->postJson("/erp/new/orders/{$deal->id}/items", ['again' => $id])->assertOk()->json('items');
        $this->assertSame(['', '13,500'], array_values(Arr::only(Arr::last($add($found[1]['again']))['boxes'], ['unit_price', 'markup_percent'])));
        $this->assertSame(['60', '12,000'], array_values(Arr::only(Arr::last($add($percent->id))['boxes'], ['unit_price', 'markup_percent'])));
    }

    #[Test]
    public function an_item_of_the_price_lists_is_found_too(): void
    {
        $product = Product::create(['name' => 'Wall lamp', 'sku' => 'WL-1', 'selling_price' => 12, 'selling_price_currency' => 'USD', 'is_active' => true]);
        $deal = $this->order();

        $found = $this->getJson("/erp/new/orders/{$deal->id}/find?q=wall")->assertOk()->json();
        $this->assertSame(["product:{$product->id}"], array_column($found, 'key'));

        $sheet = $this->postJson("/erp/new/orders/{$deal->id}/items", ['key' => $found[0]['key']])->assertOk()->json();
        $this->assertSame(['Wall lamp', '12'], array_values(Arr::only($sheet['items'][0]['boxes'], ['description', 'unit_price'])));
    }

    /** Each size is an item of its own, and everything the list knows comes along. */
    #[Test]
    public function a_size_of_a_price_list_is_found_by_any_of_its_words(): void
    {
        $this->supplier = $this->supplier();
        $this->good('P13', $this->good('Flat crystal', $this->good('Crystal')), ['10 mm' => 0.9, '20 mm' => 1.1],
            ['name_ku' => 'کریستاڵ', 'unit_id' => Unit::where('code', 'M')->value('id'), 'photo_path' => 'deal-photos/p13.jpg']);
        $this->good('Table lamp', $this->good('Lamps'), ['' => 36]);
        $deal = $this->order();

        $find = fn (string $typed) => self::of($this->getJson("/erp/new/orders/{$deal->id}/find?q=".rawurlencode($typed))->assertOk()->json(), ['name', 'supplier', 'cost']);
        [$ten, $twenty] = [['Crystal Flat crystal P13 · 10 mm', 'Supplier A, price list', '¥0.90'], ['Crystal Flat crystal P13 · 20 mm', 'Supplier A, price list', '¥1.10']];
        $this->assertSame([$ten, $twenty], $find('p13'));
        $this->assertSame([$twenty], $find('20 crystal'));
        $this->assertSame([$ten, $twenty], $find('کریستاڵ'));
        // a real name needs no group in front of it, and a group is no item
        $this->assertSame([['Table lamp', 'Supplier A, price list', '¥36']], $find('lamps'));

        $found = $this->getJson("/erp/new/orders/{$deal->id}/find?q=p13")->json();
        $this->assertStringEndsWith('/photos/small/p13.jpg', $found[1]['photo']);
        $sheet = $this->postJson("/erp/new/orders/{$deal->id}/items", ['key' => $found[1]['key'], 'quantity' => '40'])->assertOk()->json();
        $this->assertSame([['Crystal Flat crystal P13 · 20 mm', 'کریستاڵ · 20 mm', 'Supplier A', '40', 'm', '1.1', '']],
            self::of($sheet['items'], array_map(fn (string $box) => "boxes.{$box}", ['description', 'description_ku', 'supplier', 'quantity', 'unit', 'unit_cost', 'unit_price'])));
        $this->assertStringEndsWith('/photos/small/p13.jpg', $sheet['items'][0]['photo']);

        // sold once, it stands on top with its price, whatever the order of the words
        $this->postJson("/erp/new/items/{$sheet['items'][0]['id']}", ['unit_price' => '0.3'])->assertOk();
        $this->assertSame([['Crystal Flat crystal P13 · 20 mm', 'Supplier A', '¥1.10'], $twenty], $find('20 crystal'));
    }

    #[Test]
    public function crystals_and_goods_by_quantity_are_found_too_also_without_a_price(): void
    {
        $this->supplier = $this->supplier();
        $crystal = $this->crystal();
        $crystal->prices()->create(['supplier_id' => $this->supplier->id, 'crystal_size_id' => CrystalSize::where('size_mm', 20)->value('id'), 'price' => 0.42, 'currency' => 'CNY']);
        $this->byQuantity('T-100', 'Jacquard', [1 => 5, 500 => 4]);
        $deal = $this->order();
        $find = fn (string $typed) => $this->getJson("/erp/new/orders/{$deal->id}/find?q={$typed}")->assertOk()->json();
        $add = fn (array $row) => Arr::only(Arr::last($this->postJson("/erp/new/orders/{$deal->id}/items", ['key' => $row['key']])->assertOk()->json('items'))['boxes'], ['description', 'supplier', 'unit_cost']);

        $found = $find('p56');
        $this->assertSame([['P56 Crystal AB · 10 mm', 'Supplier A, price list', null], ['P56 Crystal AB · 20 mm', 'Supplier A, price list', '¥0.42']], self::of($found, ['name', 'supplier', 'cost']));
        $this->assertEquals(['description' => 'P56 Crystal AB · 10 mm', 'supplier' => 'Supplier A', 'unit_cost' => ''], $add($found[0]));
        $this->assertEquals(['description' => 'P56 Crystal AB · 20 mm', 'supplier' => 'Supplier A', 'unit_cost' => '0.42'], $add($found[1]));

        $found = $find('jacquard');
        $this->assertSame([['T-100 Jacquard', 'Supplier A, price list, from 1', '$5'], ['T-100 Jacquard', 'Supplier A, price list, from 500', '$4']], self::of($found, ['name', 'supplier', 'cost']));
        $this->assertEquals(['description' => 'T-100 Jacquard', 'supplier' => 'Supplier A', 'unit_cost' => '4'], $add($found[1]));
    }

    #[Test]
    public function what_is_no_longer_sold_is_not_offered(): void
    {
        $this->supplier = $this->supplier();
        $this->good('Old lamp', null, ['' => 3], ['is_active' => false]);
        $this->good('Lamp', null, ['small' => 3, 'big' => 4])->sizes()->where('label', 'big')->update(['is_active' => false]);
        $deal = $this->order();

        $find = fn () => array_column($this->getJson("/erp/new/orders/{$deal->id}/find?q=lamp")->assertOk()->json(), 'name');
        $this->assertSame(['Lamp · small'], $find());
        $this->supplier->delete();
        $this->assertSame([], $find());
    }

    #[Test]
    public function an_item_goes_away_and_comes_back(): void
    {
        $line = $this->item($deal = $this->order(), ['quantity' => 2, 'unit_price' => 10]);

        $this->postJson("/erp/new/items/{$line->id}/remove")->assertOk()->assertJsonPath('items', [])->assertJsonPath('pays', '$0');
        $this->postJson("/erp/new/items/{$line->id}/back")->assertOk()->assertJsonPath('pays', '$20');
        $this->assertSame(1, $deal->lines()->count());
    }

    #[Test]
    public function an_item_moves_on_and_back(): void
    {
        $line = $this->item($this->order(), ['description' => 'Lamps']);
        $step = fn (string $to) => $this->postJson("/erp/new/items/{$line->id}/step", ['to' => $to]);

        $step('in_china')->assertOk()->assertJsonPath('items.0.stepName', 'Collecting in China')->assertJsonPath('items.0.next', 'on_the_way');
        $step('to_buy')->assertOk()->assertJsonPath('items.0.stepName', 'To buy');
        $step('on_the_way')->assertOk()->assertJsonPath('deliveries.0.name', 'Sea 1')->assertJsonPath('items.0.delivery', 'Sea 1');
        $step('to the moon')->assertUnprocessable();
    }

    #[Test]
    public function a_changed_order_says_so_beside_its_invoice(): void
    {
        $line = $this->item($deal = $this->order(), ['quantity' => 10, 'unit_price' => 130]);
        $invoice = app(InvoiceWriter::class)->make($deal);
        $this->postJson("/erp/new/items/{$line->id}", ['unit_price' => '136']);

        $this->assertSame([['id' => $invoice->id, 'number' => $invoice->number, 'was' => '$1,300', 'now' => '$1,360', 'keep' => false]], $this->sheet($deal)['changed']);
    }

    #[Test]
    public function the_price_offer_stands_with_the_papers(): void
    {
        $this->item($deal = $this->order(), ['quantity' => 10, 'unit_price' => 64]);
        $offer = app(QuotationWriter::class)->build($deal);
        app(QuotationWriter::class)->markSent($offer);
        $this->assertSame([['offer', 'Price offer', 'sent', '$640']], self::of($this->sheet($deal)['papers'], ['kind', 'name', 'state', 'amount']));

        app(QuotationWriter::class)->approve($offer->fresh(), 'Client A', 'whatsapp');
        $this->assertSame([['offer', 'accepted', '$640']], self::of($this->sheet($deal)['papers'], ['kind', 'state', 'amount']));
    }

    #[Test]
    public function a_missing_rate_is_asked_for_and_a_typed_price_shows_its_percent(): void
    {
        $line = $this->item($deal = $this->order(['rmb_usd_rate' => null]), ['unit_cost' => 35.25, 'unit_price' => 8]);

        $sheet = $this->sheet($deal);
        $this->assertSame([['yuan', null], ['dinar', '1,480 IQD']], self::of($sheet['rates'], ['name', 'text']));
        $this->assertContains('The yuan rate is missing', $sheet['open']);
        $this->assertNull($sheet['items'][0]['percent']);

        $this->postJson("/erp/new/orders/{$deal->id}", ['rmb_usd_rate' => '7.05'])->assertOk()
            ->assertJsonPath('rates.0.text', '¥7.05')->assertJsonPath('items.0.percent', '60');
        $this->assertSame('', $this->sheet($deal)['items'][0]['boxes']['markup_percent']);
        $this->assertSame($line->id, $this->sheet($deal)['items'][0]['id']);
    }

    #[Test]
    public function an_item_offers_only_the_steps_it_can_take(): void
    {
        $cargo = Consignment::create(['tracking_number' => 'Cargo-1', 'mode' => 'sea', 'status' => 'awaiting', 'arranged_by' => 'client']);
        [$mine, $theirs] = [$this->item($deal = $this->order()), $this->item($deal, ['consignment_id' => $cargo->id])];

        $steps = array_column($this->sheet($deal)['items'], 'steps', 'id');
        $this->assertSame([null, 'Given to their cargo'], [$steps[$mine->id], $steps[$theirs->id]['handed_over']]);
        $this->postJson("/erp/new/items/{$theirs->id}/step", ['to' => 'on_the_way'])->assertStatus(422)->assertJsonPath('message', 'Choose a step');
        $this->assertSame('awaiting', $cargo->fresh()->status);
    }

    #[Test]
    public function finished_and_cancelled_orders_say_so(): void
    {
        $this->item($deal = $this->order());
        app(OrderWriter::class)->finish($deal);
        $this->assertSame('finished', $this->sheet($deal)['state']);
        app(OrderWriter::class)->reopen($deal);
        $this->assertNull($this->sheet($deal)['state']);
        $deal->charges()->create(['kind' => 'delivery', 'label' => 'Delivery', 'method' => 'typed', 'amount' => 40, 'amount_base' => 40]);
        $this->assertSame([['Delivery', '$40']], $this->sheet($deal)['payLines']);
        app(OrderWriter::class)->cancel($deal);
        $this->assertSame(['cancelled', '$0', []], [($sheet = $this->sheet($deal))['state'], $sheet['pays'], $sheet['payLines']]);
    }

    #[Test]
    public function an_order_that_finished_by_itself_says_so_until_something_is_added(): void
    {
        $deal = $this->doneOrder();
        $says = fn () => array_intersect_key($this->sheet($deal), ['state' => 1, 'done' => 1]);

        $this->assertSame(['state' => null, 'done' => true], $says());
        $this->get("/erp/new/orders/{$deal->id}")->assertSee('Everything is handed over, billed and paid.');

        $this->item($deal, ['description' => 'Chair']);
        $this->assertSame(['state' => null, 'done' => false], $says());
        app(OrderWriter::class)->finish($deal);
        $this->assertSame(['state' => 'finished', 'done' => false], $says());
    }

    #[Test]
    public function only_the_owner_gets_through_the_door(): void
    {
        $line = $this->item($deal = $this->order());
        $helper = User::create(['name' => 'Helper', 'email' => 'helper@test.local', 'password' => 'password', 'is_active' => true]);
        $helper->assignRole('assistant');

        $this->actingAs($helper)->getJson("/erp/new/orders/{$deal->id}/sheet")->assertForbidden();
        auth()->forgetUser();
        $this->getJson("/erp/new/orders/{$deal->id}/sheet")->assertUnauthorized();
        foreach (["orders/{$deal->id}", "orders/{$deal->id}/items", "items/{$line->id}", "items/{$line->id}/remove"] as $to) {
            $this->postJson("/erp/new/{$to}")->assertUnauthorized();
        }
        $this->assertNotSoftDeleted($line);
    }

    #[Test]
    public function a_hundred_items_answer_fast(): void
    {
        $deal = $this->order();
        foreach (range(1, 100) as $n) {
            DealLine::create(['deal_id' => $deal->id, 'description' => "Item {$n}", 'quantity' => 2, 'unit_cost' => 10, 'cost_currency' => 'CNY', 'unit_price' => 3,
                'pricing_method' => 'manual', 'supplier_id' => $this->supplier('Supplier '.$n % 7)->id, 'display_order' => $n, 'photo_path' => "deal-photos/{$n}.jpg"]);
        }
        $this->sync($deal);
        app(InvoiceWriter::class)->make($deal->fresh());
        $line = $deal->lines()->first();

        DB::enableQueryLog();
        $start = microtime(true);
        $this->getJson("/erp/new/orders/{$deal->id}/sheet")->assertOk()->assertJsonCount(100, 'items');
        $this->assertLessThan(1, microtime(true) - $start);
        $this->assertLessThanOrEqual(40, count(DB::getQueryLog()));

        $start = microtime(true);
        $this->postJson("/erp/new/items/{$line->id}", ['unit_price' => '4'])->assertOk();
        $this->assertLessThan(1, microtime(true) - $start);
    }
}
