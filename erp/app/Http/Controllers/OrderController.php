<?php

namespace App\Http\Controllers;

use App\Erp\OrderSheet;
use App\Models\Deal;
use App\Models\DealLine;
use App\Models\Unit;
use App\Services\Deals\CatalogueLookup;
use App\Services\Deals\ItemSteps;
use App\Services\Deals\OrderWriter;
use App\Services\Suppliers\PriceList;
use App\Support\ItemPhoto;
use App\Support\Money;
use App\Support\Pricing;
use App\Support\Typed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * The door of the order page. A save carries the one box that was typed in, so
 * two devices never overwrite each other, and the answer is the whole page as it
 * is now: the page itself never adds up money. What can't be saved answers 422
 * with the box and the reason.
 */
class OrderController extends Controller
{
    private const ORDER = ['rmb_usd_rate', 'iqd_usd_rate', 'commission', 'commission_hidden', 'discount', 'internal_notes', 'customer_notes'];

    private const ITEM = ['description', 'description_ku', 'specification', 'quantity', 'unit', 'unit_cost', 'cost_currency',
        'markup_percent', 'unit_price', 'supplier', 'ready_days', 'source_url', 'contains_battery'];

    public function __construct(private readonly OrderWriter $orders, private readonly CatalogueLookup $lists) {}

    public function sheet(Deal $deal): array
    {
        return OrderSheet::of($deal);
    }

    public function update(Request $request, Deal $deal): JsonResponse
    {
        return $this->answer($request, $deal, fn () => $this->orders->save($deal, $request->only(self::ORDER)));
    }

    /** A new item: typed, a photo, one sold before ("again") or one of the price lists ("key"). */
    public function add(Request $request, Deal $deal): JsonResponse
    {
        // on a phone the answer can get lost after the item was saved; then the same one comes again
        $sent = 'erp-item-'.$request->input('token');
        if ($request->filled('token') && $added = Cache::get($sent)) {
            return response()->json(OrderSheet::of($deal) + ['added' => $added]);
        }

        return $this->answer($request, $deal, function () use ($request, $deal, $sent) {
            $typed = array_filter($request->only(self::ITEM), fn ($box) => filled(is_string($box) ? trim($box) : $box));
            if ($request->file('photo') !== null) {
                $typed['photo_path'] = ItemPhoto::store($request->file('photo'));
            }
            $known = match (true) {
                $request->filled('again') => self::soldBefore(DealLine::query()->with('deal')->findOrFail($request->integer('again')), $deal),
                $request->filled('key') => $this->listed($request->string('key'), $deal),
                default => [],
            };
            if (isset($typed['unit_price']) || isset($typed['markup_percent'])) {
                $known = Arr::except($known, ['unit_price', 'markup_percent']);
            }
            if (! array_intersect_key($typed + $known, ['description' => 1, 'photo_path' => 1])) {
                throw new InvalidArgumentException('Type a name or add a photo');
            }

            $added = $this->orders->add($deal, $typed + $known)->id;
            $request->filled('token') && Cache::put($sent, $added, 3600);

            return ['added' => $added];
        }, 'description');
    }

    public function updateItem(Request $request, DealLine $line): JsonResponse
    {
        // a photo comes in through its own door; here it can only be taken away
        $boxes = $request->only(self::ITEM) + ($request->has('photo_path') ? ['photo_path' => null] : []);

        return $this->answer($request, $line->deal()->firstOrFail(), fn () => $this->orders->saveItem($line, $boxes));
    }

    public function photo(Request $request, DealLine $line): JsonResponse
    {
        return $this->answer($request, $line->deal()->firstOrFail(), fn () => $this->orders->saveItem($line, [
            'photo_path' => ItemPhoto::store($request->file('photo') ?? throw new InvalidArgumentException('Choose a photo')),
        ]), 'photo');
    }

    public function remove(Request $request, DealLine $line): JsonResponse
    {
        return $this->answer($request, $line->deal()->firstOrFail(), fn () => $this->orders->remove($line));
    }

    public function back(Request $request, DealLine $line): JsonResponse
    {
        return $this->answer($request, $line->deal()->firstOrFail(), fn () => $this->orders->restore($line));
    }

    public function step(Request $request, DealLine $line): JsonResponse
    {
        return $this->answer($request, $line->deal()->firstOrFail(), fn () => isset(ItemSteps::for($line)[$to = (string) $request->input('to')])
            ? ItemSteps::move(collect([$line]), $to) : throw new InvalidArgumentException('Choose a step'));
    }

    /**
     * What was sold before under this name, the newest of each name and supplier, then the price lists.
     *
     * @return list<array<string, mixed>>
     */
    public function find(Request $request, Deal $deal): array
    {
        $typed = trim((string) $request->query('q'));
        if (mb_strlen($typed) < 2) {
            return [];
        }
        $before = DealLine::query()->with(['deal', 'supplier'])->whereHas('deal')->whereNull('resent_for_id')->whereNot('description', '')
            ->where(function ($line) use ($typed): void {
                foreach (preg_split('/\s+/u', $typed) as $word) {
                    $line->where(fn ($line) => $line->where('description', 'like', "%{$word}%")->orWhere('description_ku', 'like', "%{$word}%"));
                }
            })
            ->latest('id')->limit(200)->get()
            ->unique(fn (DealLine $line) => mb_strtolower($line->description).'|'.$line->supplier_id)->take(8);

        return [
            ...$before->map(fn (DealLine $line) => [
                'again' => $line->id, 'name' => $line->description, 'photo' => ItemPhoto::url($line->photo_path), 'supplier' => $line->supplier?->name,
                'cost' => (float) $line->unit_cost ? Money::of($line->unit_cost, $line->cost_currency)->short() : null,
                'price' => (float) $line->unit_price ? Money::of($line->unit_price, $line->deal->sell_currency ?: 'USD')->short() : null,
            ]),
            ...PriceList::items($typed)->take(8)->map(fn (array $item) => [
                'key' => $item['key'], 'name' => $item['name'], 'photo' => ItemPhoto::url($item['photo']), 'supplier' => $item['supplier'],
                'cost' => $item['cost'] === null ? null : Money::of($item['cost'], $item['currency'])->short(),
            ]),
        ];
    }

    /** @return array<string, mixed> the boxes of an item sold before, its price in this order's currency */
    private static function soldBefore(DealLine $line, Deal $deal): array
    {
        $same = $line->only(['description', 'description_ku', 'description_zh', 'specification', 'photo_path', 'unit', 'cost_currency', 'supplier_id', 'ready_days', 'source_url',
            'contains_battery', 'product_id', 'product_size_id', 'catalogue_item_id', 'crystal_product_id', 'crystal_size_id']);

        return array_filter($same) + ['unit_cost' => $line->unit_cost] + ($line->pricing_method === 'markup' && $line->markup_percent !== null
            ? ['markup_percent' => $line->markup_percent]
            : self::price($line->unit_price, $line->deal?->sell_currency, $deal));
    }

    /** @return array<string, mixed> the boxes of an item of the price lists, with the price of the client's group */
    private function listed(string $key, Deal $deal): array
    {
        // the third part is the size of a crystal; in the lists by quantity it is from how many this cost counts
        [$kind, , $many] = explode(':', $key) + ['', '', '1'];
        $found = $this->lists->resolve($key, $kind === 'item' ? (float) $many : 1, $deal->customer?->customer_type_id)
            ?? throw new InvalidArgumentException('This is no longer in the price lists');
        $found['unit'] = (new Unit(['code' => $found['unit']]))->short();

        return array_filter(Arr::except($found, ['list_price', 'list_price_currency']))
            + (filled($found['list_price']) ? self::price((string) $found['list_price'], $found['list_price_currency'], $deal) : []);
    }

    /** @return array{unit_price: string} */
    private static function price(string $price, ?string $currency, Deal $deal): array
    {
        $price = Money::of($price, $currency ?: 'USD');
        $to = $deal->sell_currency ?: 'USD';

        return ['unit_price' => ($price->currency === $to ? $price
            : Pricing::calculated($price->through($to, [$price->currency => $deal->rateFor($price->currency), $to => $deal->rateFor($to)])))->amount];
    }

    private function answer(Request $request, Deal $deal, callable $write, ?string $field = null): JsonResponse
    {
        try {
            $more = $write();
        } catch (InvalidArgumentException $refused) {
            return response()->json(['field' => $field ?? array_key_first($request->input()), 'message' => $refused->getMessage()], 422);
        }

        return response()->json(OrderSheet::of($deal) + (is_array($more) ? $more : []));
    }
}
