<?php

namespace App\Erp\Pages;

use App\Erp\Page;
use App\Erp\Quick;
use App\Models\Supplier as SupplierRecord;
use App\Services\Suppliers\PriceList;
use App\Services\Suppliers\PriceListWriter;
use App\Support\ItemPhoto;
use App\Support\Typed;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Panel;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/** The price list of one supplier: the goods in their groups, each with a box for what it costs there. */
class Goods extends Page
{
    /** How many goods of a group show before "Show all". */
    private const FIRST = 20;

    protected string $view = 'erp.pages.goods';

    #[Locked]
    public int $supplierId;

    #[Url(except: '')]
    public string $q = '';

    /** Only what still needs a price. */
    #[Url(except: false)]
    public bool $open = false;

    /** @var list<string> the groups that show all of their goods */
    public array $whole = [];

    /** @var list<string> the goods that got a price since "Need a price" was pressed: they stay in sight */
    public array $typed = [];

    /** @var array<string, string> box => what is wrong with what was typed in it */
    public array $wrong = [];

    public static function getRoutePath(Panel $panel): string
    {
        return '/price-lists/{supplier}';
    }

    public function mount(SupplierRecord $supplier): void
    {
        $this->supplierId = $supplier->id;
    }

    public function back(): array
    {
        return ['label' => 'Price lists', 'url' => PriceLists::getUrl(panel: 'new')];
    }

    public function getTitle(): string
    {
        return SupplierRecord::query()->whereKey($this->supplierId)->valueOrFail('name');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('goods')->label('Add goods')->color('gray')->alpineClickHandler(Quick::opens('goods', ['supplier' => $this->supplierId])),
            Action::make('excel')->label('From Excel')->color('gray')->url(FromExcel::getUrl(['supplier' => $this->supplierId], panel: 'new')),
            Action::make('copy')->label('Copy from another supplier')->color('gray')->link()->alpineClickHandler(Quick::opens('copyList', ['supplier' => $this->supplierId])),
        ];
    }

    public function updatedOpen(): void
    {
        $this->typed = [];
    }

    public function whole(string $group): void
    {
        $this->whole[] = $group;
    }

    /** A box was left: its cost is saved at once. What is refused stays in the box, with the reason beside it. */
    public function save(string $box, string $typed): void
    {
        if ($this->open) {
            // the good, not its box: the box of a good without sizes gets another key with its first price
            $this->typed[] = PriceList::goods($this->supplierId)->first(fn (array $good) => in_array($box, array_column($good['prices'], 'key'), true))['key'] ?? '';
        }
        $this->write($box, $typed, fn (?string $cost) => PriceListWriter::price($this->supplierId, $box, $cost));
    }

    public function saveAll(string $group, string $size, string $typed): void
    {
        $this->write("{$group} {$size}", $typed, function (?string $cost) use ($group, $size): void {
            $was = PriceListWriter::priceAll($this->supplierId, $group, $size, $cost);

            Notification::make()->success()->title(count($was).($cost === null ? ' prices taken away' : ' prices saved'))->seconds(15)
                ->actions([Quick::undo('listBack', ['supplier' => $this->supplierId, 'was' => $was])])->send();
        });
    }

    /** @param  Closure(?string): mixed  $save */
    private function write(string $box, string $typed, Closure $save): void
    {
        unset($this->wrong[$box]);

        try {
            $cost = Typed::amount($typed);
        } catch (InvalidArgumentException $refused) {
            $this->wrong[$box] = $refused->getMessage();

            return;
        }

        try {
            $save($cost);
        } catch (InvalidArgumentException $gone) {
            // its box is no longer on the page, so nothing can stand beside it
            Quick::isForTheOwner($gone) || throw $gone;
            Notification::make()->danger()->title($gone->getMessage())->seconds(10)->send();
        }
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $all = PriceList::goods($this->supplierId);
        $goods = PriceList::find($all, $this->q)->when($this->open, fn (Collection $goods) => $goods
            ->filter(fn (array $good) => PriceList::needsPrice($good) || in_array($good['key'], $this->typed, true)));
        $picked = trim($this->q) !== '' || $this->open;
        $sign = self::sign(PriceList::currency($this->supplierId));

        return [
            'many' => $all->count(),
            'need' => $all->filter(PriceList::needsPrice(...))->count(),
            'groups' => $goods->groupBy('group')->map(function (Collection $rows, string $group) use ($all, $picked, $sign): array {
                $whole = $picked || in_array($group, $this->whole, true) || $rows->count() <= self::FIRST + 5;
                $prices = fn (array $good) => array_map(fn (array $price) => [
                    'key' => $price['key'], 'label' => $price['label'], 'value' => $price['cost'] === null ? '' : Typed::shown($price['cost']),
                    'sign' => $price['cost'] === null ? $sign : self::sign($price['currency']),
                ], $good['prices']);

                return [
                    'key' => $group,
                    'name' => $rows[0]['in'] ?: ($all->pluck('group')->unique()->count() > 1 ? 'Goods without a group' : 'Goods'),
                    'called' => $rows[0]['in'] !== '',
                    'many' => $rows->count(),
                    'all' => $picked ? [] : self::together($rows, $prices),
                    'more' => ! $whole,
                    'rows' => $rows->when(! $whole, fn (Collection $rows) => $rows->take(self::FIRST))->map(fn (array $good) => [
                        'key' => $good['key'], 'name' => $good['name'], 'says' => $good['says'], 'prices' => $prices($good),
                        // only a good of the newer kind can have one
                        'photo' => ItemPhoto::url($good['photo']), 'id' => str_starts_with($good['key'], 'good-') ? (int) substr($good['key'], 5) : null,
                    ])->all(),
                ];
            })->values()->all(),
        ];
    }

    /**
     * One box for each size, for all goods of a group at once: when there are a few, in the same sizes.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return list<array{label: string, value: string, sign: string, differs: bool}>
     */
    private static function together(Collection $rows, Closure $prices): array
    {
        $sizes = array_column($rows[0]['prices'], 'label');
        if ($rows->count() < 3 || $sizes === [''] || $rows->contains(fn (array $good) => array_column($good['prices'], 'label') !== $sizes)) {
            return [];
        }
        $boxes = $rows->flatMap($prices)->groupBy('label');

        return array_map(fn (string $size) => [
            'label' => $size, 'sign' => $boxes[$size][0]['sign'],
            'value' => ($same = $boxes[$size]->unique(fn (array $box) => $box['sign'].$box['value'])->count() === 1) ? $boxes[$size][0]['value'] : '',
            'differs' => ! $same,
        ], $sizes);
    }

    private static function sign(?string $currency): string
    {
        return ['USD' => '$', 'CNY' => '¥'][$currency] ?? (string) $currency;
    }
}
