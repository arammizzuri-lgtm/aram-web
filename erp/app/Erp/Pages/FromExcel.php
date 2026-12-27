<?php

namespace App\Erp\Pages;

use App\Erp\Page;
use App\Erp\Quick;
use App\Models\PriceListImport;
use App\Models\Supplier as SupplierRecord;
use App\Services\Import\PriceListFile;
use App\Services\Suppliers\PriceList;
use App\Services\Suppliers\PriceListWriter;
use App\Services\Suppliers\SheetGoods;
use App\Support\Money;
use Filament\Notifications\Notification;
use Filament\Panel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Number;
use Livewire\Attributes\Locked;
use OpenSpout\Writer\Common\Helper\CellHelper;

/** A supplier's Excel file: how it was read, what comes in, and only then it is saved. */
class FromExcel extends Page
{
    private const MANY = 50;

    /** What a line of the file would do. */
    public const STATES = ['new' => 'New', 'cost' => 'Another cost', 'same' => 'The same', 'look' => 'Look at these', 'out' => 'Left out'];

    public const CURRENCIES = ['CNY' => '¥', 'USD' => '$', 'IQD' => 'IQD'];

    protected string $view = 'erp.pages.from-excel';

    protected static ?string $title = 'From Excel';

    #[Locked]
    public int $supplierId;

    #[Locked]
    public ?string $file = null;

    /** The import whose photos are still coming. */
    #[Locked]
    public ?int $importId = null;

    public int $sheet = 0;

    /** The row with the titles, from 0; empty when there is none. */
    public string $head = '';

    /** @var list<string> what each column is: SheetGoods::KINDS */
    public array $columns = [];

    public string $currency = 'CNY';

    /** What a row with nothing but a name is: a group, a good, or nothing. */
    public string $alone = 'group';

    /** For all of them, when the file has none. */
    public string $group = '';

    /** @var list<int> rows of the file */
    public array $out = [];

    public string $show = 'new';

    public string $q = '';

    public int $many = self::MANY;

    public static function getRoutePath(Panel $panel): string
    {
        return '/price-lists/{supplier}/excel';
    }

    public function mount(SupplierRecord $supplier): void
    {
        $this->supplierId = $supplier->id;
    }

    public function back(): array
    {
        return ['label' => SupplierRecord::query()->whereKey($this->supplierId)->valueOrFail('name'), 'url' => $this->list()];
    }

    private function list(): string
    {
        return Goods::getUrl(['supplier' => $this->supplierId], panel: 'new');
    }

    /** The file has arrived. */
    public function read(string $file): void
    {
        if (PriceListFile::read($file) !== null) {
            $this->file = $file;
            $this->sheet = 0;
            $this->updatedSheet();
        }
    }

    public function updatedSheet(): void
    {
        $sheet = $this->sheet();
        $last = PriceListImport::query()->where('supplier_id', $this->supplierId)->whereNotNull('undo')->latest('id')->first()?->column_map;
        $this->take($guess = SheetGoods::guess($sheet, $last['titles'] ?? []));
        $this->head = (string) $guess['head'];
        $titles = array_map(mb_strtolower(...), SheetGoods::titles($sheet['rows'], $guess['head']));
        if (array_intersect($titles, array_keys($last['titles'] ?? []))) {
            $this->alone = $last['alone'];
        }
        $this->group = '';
    }

    public function updatedHead(): void
    {
        $this->take(SheetGoods::columns($this->sheet(), $this->head()));
    }

    /** @param  array{columns: list<string>, currency: ?string, alone: string}  $guess */
    private function take(array $guess): void
    {
        ['columns' => $this->columns, 'alone' => $this->alone] = $guess;
        $this->currency = $guess['currency'] ?? PriceList::currency($this->supplierId);
        $this->out = [];
        $this->updatedShow();
        // open where there is something to see
        $many = array_filter($this->count($this->goods()));
        $this->show = array_key_first(array_intersect_key($many, ['new' => 1, 'cost' => 1, 'look' => 1])) ?? array_key_first($many) ?? 'new';
    }

    public function updatedShow(): void
    {
        $this->many = self::MANY;
    }

    public function updatedQ(): void
    {
        $this->many = self::MANY;
    }

    public function more(): void
    {
        $this->many += self::MANY;
    }

    /** Leaves a line out, or takes it in again. */
    public function leave(int $row): void
    {
        $this->out = in_array($row, $this->out, true) ? array_values(array_diff($this->out, [$row])) : [...$this->out, $row];
    }

    public function another(): void
    {
        $this->file = null;
    }

    public function bring(): void
    {
        $file = $this->file === null || $this->importId !== null ? null : PriceListFile::read($this->file);
        if ($file === null) {
            if ($this->file !== null && $this->importId === null) {
                $this->file = null;
                Notification::make()->danger()->title('This file is no longer here. Choose it again')->seconds(10)->send();
            }

            return;
        }
        $sheet = $this->sheet();
        $titles = collect(SheetGoods::titles($sheet['rows'], $this->head()))->mapWithKeys(fn (string $title, int $column) => [mb_strtolower($title) => $this->kinds()[$column] ?? '']);
        $import = PriceListWriter::bring($this->supplierId, array_filter($this->said(), fn (array $good) => ! in_array($good['rows'][0], $this->out, true)), [
            'original_filename' => $file['name'], 'sheet_name' => $sheet['name'], 'header_row' => ($this->head() ?? -1) + 1, 'currency' => $this->money(),
            'column_map' => ['titles' => $titles->all(), 'alone' => $this->alone],
        ]);
        if ($import === null) {
            Notification::make()->warning()->title('There is nothing new to bring in')->send();

            return;
        }

        $this->importId = $import->id;
        $import->undo['waiting'] === [] && $this->done($import);
    }

    /** A few seconds of photos; the page asks for the next ones by itself. */
    public function photos(): void
    {
        $import = $this->importId === null ? null : PriceListImport::query()->where('supplier_id', $this->supplierId)->find($this->importId);
        if ($import !== null && ($this->file === null || PriceListFile::read($this->file) === null || PriceListWriter::photos($import, PriceListFile::book($this->file)) === 0)) {
            $this->done($import);
        }
    }

    private function done(PriceListImport $import): void
    {
        Notification::make()->success()->title(self::says($import) ?: 'Photos brought in')->seconds(15)->actions([Quick::undo('takeBack', ['import' => $import->id])])->send();
        $this->redirect($this->list(), navigate: true);
    }

    /** "124 new goods, 12 with another cost" */
    public static function says(PriceListImport $import): string
    {
        return implode(', ', array_filter([
            $import->rows_new ? number_format($import->rows_new).' new '.($import->rows_new === 1 ? 'good' : 'goods') : '',
            $import->rows_updated ? number_format($import->rows_updated).' with another cost' : '',
        ]));
    }

    // ------------------------------------------------------------------------------------------------ what is in it

    /** @return array{name: string, rows: list<list<string>>, more: bool, money: array<int, string>, photos: array<int, string>} */
    private function sheet(): array
    {
        $sheets = once(fn () => PriceListFile::read($this->file)['sheets'] ?? []);

        return $sheets[$this->sheet] ?? $sheets[0] ?? ['name' => '', 'rows' => [], 'more' => false, 'money' => [], 'photos' => []];
    }

    private function head(): ?int
    {
        return ctype_digit($this->head) && isset($this->sheet()['rows'][(int) $this->head]) ? (int) $this->head : null;
    }

    /** @return list<string> */
    private function kinds(): array
    {
        return array_map(fn (mixed $kind) => is_string($kind) && isset(SheetGoods::KINDS[$kind]) ? $kind : '', array_values($this->columns));
    }

    private function money(): string
    {
        return isset(self::CURRENCIES[$this->currency]) ? $this->currency : 'CNY';
    }

    /** What the file says. @return list<array<string, mixed>> */
    private function said(): array
    {
        ['rows' => $rows, 'photos' => $photos] = $this->sheet();
        $goods = SheetGoods::read($rows, ['head' => $this->head(), 'columns' => $this->kinds(), 'currency' => $this->money(), 'alone' => $this->alone, 'group' => trim($this->group)]);
        foreach ($goods as $at => $good) {
            foreach ($good['rows'] as $row) {
                $goods[$at]['photo'] ??= $photos[$row - 1] ?? null;
            }
        }

        return $goods;
    }

    /** Beside the list. @return list<array<string, mixed>> */
    private function goods(): array
    {
        $said = $this->said();
        $in = array_values(array_filter($said, fn (array $good) => ! in_array($good['rows'][0], $this->out, true)));
        $out = array_values(array_filter($said, fn (array $good) => in_array($good['rows'][0], $this->out, true)));

        return [...SheetGoods::compare($this->supplierId, $in), ...array_map(fn (array $good) => ['state' => 'out', 'why' => null, 'called' => null] + $good, $out)];
    }

    /** @return array<string, int> */
    private function count(array $goods): array
    {
        return array_merge(array_fill_keys(array_keys(self::STATES), 0), array_count_values(array_column($goods, 'state')));
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $file = PriceListFile::read($this->file);
        if ($file === null || $this->importId !== null) {
            $import = $this->importId === null ? null : PriceListImport::query()->find($this->importId);

            return [
                'name' => null, 'waiting' => $import === null ? null : count($import->undo['waiting']),
                'limit' => (int) UploadedFile::getMaxFilesize(), 'size' => Number::fileSize(UploadedFile::getMaxFilesize()),
                'before' => PriceListImport::query()->where('supplier_id', $this->supplierId)->whereNotNull('undo')->latest('id')->limit(10)->get()->map(fn (PriceListImport $import) => [
                    'key' => $import->id, 'date' => $import->committed_at->format('j M'), 'name' => $import->original_filename, 'amount' => '',
                    'says' => self::says($import).($import->status === 'reverted' ? (self::says($import) ? ', ' : '').'taken back' : ''),
                ] + ($import->status === 'reverted' ? [] : ['button' => 'Take back', 'opens' => ['takeBack', ['import' => $import->id]]]))->all(),
            ];
        }

        $sheet = $this->sheet();
        $goods = $this->goods();
        $many = $this->count($goods);
        $show = isset(self::STATES[$this->show]) ? $this->show : 'new';
        $words = mb_strtolower(trim($this->q));
        $found = array_filter($goods, fn (array $good) => $good['state'] === $show && ($words === '' || str_contains(mb_strtolower(implode(' ', [...$good['path'], $good['name']])), $words)));
        $titles = SheetGoods::titles($sheet['rows'], $this->head());
        $below = array_slice($sheet['rows'], ($this->head() ?? -1) + 1, 200);

        return [
            'name' => $file['name'], 'waiting' => null, 'more' => $sheet['more'], 'photos' => count($sheet['photos']), 'counts' => $many, 'on' => $show,
            'sheets' => array_column($file['sheets'], 'name'),
            'heads' => collect($sheet['rows'])->take(30)->filter()->map(fn (array $row, int $at) => 'Row '.($at + 1).': '.mb_strimwidth(implode(', ', array_filter($row, filled(...))), 0, 70, '…'))->all(),
            'kinds' => collect(array_keys($this->columns))->map(fn (int $column) => [
                'at' => $column, 'letter' => CellHelper::getColumnLettersFromColumnIndex($column), 'title' => $titles[$column] ?? '',
                'cells' => collect($below)->pluck($column)->filter(filled(...))->unique()->take(3)->map(fn (string $cell) => mb_strimwidth($cell, 0, 30, '…'))->implode(', '),
            ])->filter(fn (array $column) => $column['title'].$column['cells'] !== '')->all(),
            'grouped' => in_array('group', $this->kinds(), true), 'groups' => array_values(array_unique(PriceList::groups($this->supplierId))),
            'alones' => array_any($below, fn (array $row) => count(array_filter($row, filled(...))) === 1),
            'left' => max(0, count($found) - $this->many),
            'rows' => array_map(fn (array $good) => [
                'key' => $good['rows'][0], 'name' => $good['name'], 'why' => $good['why'],
                'says' => implode(', ', [...$good['path'], ...$good['called'] !== null && mb_strtolower($good['called']) !== mb_strtolower($good['name']) ? ["{$good['called']} in your list"] : []]),
                'costs' => array_map(fn (array $size) => trim("{$size['label']} ").($size['label'] === '' ? '' : ': ').($size['cost'] === null ? 'no cost' : Money::of($size['cost'], $size['currency'])->short())
                    .($size['changes'] ?? false ? (($size['was'] ?? null) !== null ? ', was '.Money::of($size['was'], $size['wasIn'])->short() : ($show === 'cost' && $size['key'] === null ? ', a new size' : '')) : ''), $good['sizes']) ?: ['no cost'],
            ], array_slice($found, 0, $this->many)),
            'come' => $many['new'] + $many['cost'],
        ];
    }
}
