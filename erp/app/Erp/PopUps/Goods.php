<?php

namespace App\Erp\PopUps;

use App\Erp\Pages\FromExcel;
use App\Erp\Pages\Goods as GoodsPage;
use App\Models\Deal;
use App\Models\PriceListImport;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Unit;
use App\Services\Suppliers\PriceList;
use App\Services\Suppliers\PriceListWriter;
use App\Support\Typed;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** The goods of a price list. What they cost is typed on the page itself. */
trait Goods
{
    /** {supplier?, good?: its key} */
    protected function goodsAction(): Action
    {
        $known = fn (array $about): ?Product => str_starts_with($about['good'] ?? '', 'good-')
            ? Product::query()->with('sizes')->where('supplier_id', $about['supplier'])->findOrFail(Str::after($about['good'], 'good-')) : null;
        $row = fn (array $about): ?array => isset($about['good']) ? PriceList::goods((int) $about['supplier'])->firstWhere('key', $about['good']) : null;
        // crystals and goods by quantity, from the older lists: they have their names from there
        $older = fn (array $about): bool => isset($about['good']) && ! str_starts_with($about['good'], 'good-');
        $oneCost = fn (?Product $good): bool => $good === null || $good->sizes->unique(fn ($size) => $size->cost_price.$size->currency)->count() < 2;

        return $this->popUp('goods', function (array $data, ?Deal $deal, array $arguments) use ($known, $row): string|Notification {
            if ($arguments['delete'] ?? false) {
                $called = $row($arguments)['name'] ?? 'Good';

                return self::goodsGone($called, $arguments['supplier'], PriceListWriter::remove((int) $arguments['supplier'], [$arguments['good']]));
            }

            $supplier = (int) ($arguments['supplier'] ?? Box::pickedSupplier($data['supplier'])->id);
            if (($good = $known($arguments)) !== null) {
                PriceListWriter::save($supplier, (($data['noPhoto'] ?? false) ? ['photo' => null] : []) + $data, $good);

                return 'Saved';
            }

            $names = array_filter(array_map(Str::squish(...), explode("\n", $data['names'])));
            foreach ($names as $name) {
                PriceListWriter::save($supplier, ['name' => $name] + $data);
            }
            isset($arguments['supplier']) || $this->redirect(GoodsPage::getUrl(['supplier' => $supplier], panel: 'new'), navigate: true);

            return count($names) === 1 ? 'Added' : count($names).' goods added';
        })
            ->modalHeading(fn (array $arguments) => $row($arguments)['name'] ?? 'Add goods')
            ->modalSubmitActionLabel(fn (array $arguments) => isset($arguments['good']) ? 'Save' : 'Add')
            ->modalSubmitAction(fn (Action $action, array $arguments) => $action->visible(! $older($arguments)))
            ->extraModalFooterActions(fn (Action $action, array $arguments) => self::deleteButton($action, isset($arguments['good'])))
            ->fillForm(function (array $arguments) use ($known): array {
                $good = $known($arguments);
                $size = $good?->sizes->first();

                return [
                    'name' => $good?->name, 'name_ku' => $good?->name_ku, 'group' => $good?->parent_id, 'unit' => $good?->unit_id, 'battery' => (bool) $good?->contains_battery,
                    'sizes' => $good?->sizes->sortBy('display_order')->pluck('label')->implode(', '),
                    'cost' => $size?->cost_price === null ? null : Typed::shown($size->cost_price),
                    'currency' => $size?->cost_price === null ? (isset($arguments['supplier']) ? PriceList::currency((int) $arguments['supplier']) : 'CNY') : $size->currency,
                ];
            })
            ->schema(fn (array $arguments) => $older($arguments) ? [Text::make(self::OLDER)] : [
                ...isset($arguments['supplier']) ? [] : [Box::supplier()->required()->markAsRequired(false)->live()],
                ...isset($arguments['good']) ? [
                    TextInput::make('name')->label('Name')->required()->markAsRequired(false)->maxLength(255)->autocomplete(false),
                    TextInput::make('name_ku')->label('Name in Kurdish')->placeholder('For the paper')->maxLength(255)->autocomplete(false)->extraInputAttributes(['dir' => 'rtl']),
                ] : [
                    Textarea::make('names')->label('Names')->helperText('One on each line.')->rows(3)->autosize()->required()->markAsRequired(false)->extraInputAttributes(['dir' => 'auto']),
                ],
                TextInput::make('sizes')->label('Sizes')->placeholder('10 mm, 12 mm, 16 mm')->autocomplete(false)
                    ->helperText($oneCost($known($arguments)) ? 'With a comma between them. Empty if there is only one.' : 'Each size has its own cost. You type those in the list.'),
                Box::money('cost', ['CNY' => '¥', 'USD' => '$', 'IQD' => 'IQD'], required: false)->label('Cost')->visible($oneCost($known($arguments))),
                Box::orNew(Select::make('group')->label('Group')->placeholder('None'), 'group',
                    fn (string $typed, Get $get) => array_filter(PriceList::groups((int) ($arguments['supplier'] ?? $get('supplier'))), fn (string $name) => $typed === '' || mb_stripos($name, $typed) !== false),
                    fn (mixed $value) => implode(', ', PriceList::path(Product::query()->get(['id', 'parent_id', 'name'])->keyBy('id'), (int) $value))),
                Select::make('unit')->label('Sold by')->native(false)->placeholder('pcs')
                    ->options(fn () => Unit::query()->whereNot('code', 'PCS')->orderBy('id')->get()->mapWithKeys(fn (Unit $unit) => [$unit->id => $unit->short()])->all()),
                Toggle::make('battery')->label('It has a battery'),
                ...$known($arguments)?->photo_path ? [Toggle::make('noPhoto')->label('Take its photo away')] : [],
            ]);
    }

    private const OLDER = 'This comes from an older price list. You can change what it costs in the list, or delete it.';

    /** A group: another name, or gone with all that is in it. {supplier, group} */
    protected function groupAction(): Action
    {
        $goods = fn (array $about): Collection => PriceList::goods((int) $about['supplier'])->where('group', $about['group']);
        $shelf = fn (array $about): ?Product => str_starts_with($about['group'], 'shelf-') ? Product::query()->where('supplier_id', $about['supplier'])->find(Str::after($about['group'], 'shelf-')) : null;

        return $this->popUp('group', function (array $data, ?Deal $deal, array $arguments) use ($goods): string|Notification {
            if ($arguments['delete'] ?? false) {
                $many = $goods($arguments)->count();

                return self::goodsGone($many === 1 ? '1 good' : "{$many} goods", $arguments['supplier'], PriceListWriter::removeGroup((int) $arguments['supplier'], $arguments['group']));
            }
            PriceListWriter::rename((int) $arguments['supplier'], $arguments['group'], $data['name']);

            return 'Saved';
        })
            ->modalHeading(fn (array $arguments) => $goods($arguments)->first()['in'] ?? 'Group')
            ->modalSubmitAction(fn (Action $action, array $arguments) => $action->visible($shelf($arguments) !== null))
            ->extraModalFooterActions(fn (Action $action, array $arguments) => [
                $action->makeModalSubmitAction('delete', ['delete' => true])->color('danger')->link()
                    ->label(($many = $goods($arguments)->count()) === 1 ? 'Delete its 1 good' : "Delete its {$many} goods"),
            ])
            ->fillForm(fn (array $arguments) => ['name' => $shelf($arguments)?->name])
            ->schema(fn (array $arguments) => [
                Text::make(self::OLDER)->visible($shelf($arguments) === null),
                TextInput::make('name')->label('Name')->required()->markAsRequired(false)->maxLength(255)->autocomplete(false)->visible($shelf($arguments) !== null),
            ]);
    }

    /** Whose Excel file it is; the rest is on a page of its own. */
    protected function excelAction(): Action
    {
        return $this->popUp('excel', function (array $data): null {
            $this->redirect(FromExcel::getUrl(['supplier' => Box::pickedSupplier($data['supplier'])->id], panel: 'new'), navigate: true);

            return null;
        })
            ->modalHeading('Goods from Excel')->modalDescription('Whose price list is it?')->modalSubmitActionLabel('Next')
            ->schema([Box::supplier()->required()->markAsRequired(false)]);
    }

    /** Everything a file brought goes again. {import} */
    protected function takeBackAction(): Action
    {
        return $this->popUp('takeBack', function (array $data, ?Deal $deal, array $arguments): string {
            PriceListWriter::takeBack(PriceListImport::query()->findOrFail($arguments['import']));

            return 'Taken back';
        })
            ->modalHidden(fn (array $arguments) => $arguments['back'] ?? false)
            ->modalHeading(fn (array $arguments) => 'Take back '.(PriceListImport::query()->find($arguments['import'])->original_filename ?? 'this file').'?')
            ->modalDescription('Goods and sizes it brought go out of the list, and costs are as before. What you changed by hand since stays, except in goods that go.')
            ->modalSubmitActionLabel('Take back');
    }

    /** The goods of another supplier, without what they cost there. {supplier} */
    protected function copyListAction(): Action
    {
        return $this->popUp('copyList', function (array $data, ?Deal $deal, array $arguments): Notification {
            $last = (int) Product::withTrashed()->max('id');
            $new = PriceListWriter::copy((int) $data['from'], (int) $arguments['supplier']);
            $new === [] && throw new InvalidArgumentException('All of these goods are in the list already');

            return Notification::make()->success()->title((count($new) === 1 ? '1 good' : count($new).' goods').' copied. Now type what '.(count($new) === 1 ? 'it costs' : 'they cost'))
                ->actions([self::undo('listBack', ['supplier' => $arguments['supplier'], 'new' => $new, 'stays' => $last])]);
        })
            ->modalHeading('Copy the goods of another supplier')
            ->modalDescription('Groups, names, sizes and photos come along. The costs stay empty: this supplier has their own.')
            ->modalSubmitActionLabel('Copy')
            ->schema(fn (array $arguments) => [
                Select::make('from')->label('Copy from')->required()->markAsRequired(false)->native(false)->placeholder('Choose a supplier')->options(function () use ($arguments): array {
                    $many = PriceList::goods()->countBy('supplier')->except($arguments['supplier']);

                    return Supplier::query()->findMany($many->keys())->sortBy(fn (Supplier $supplier) => mb_strtolower($supplier->name))
                        ->mapWithKeys(fn (Supplier $supplier) => [$supplier->id => "{$supplier->name}, {$many[$supplier->id]} ".($many[$supplier->id] === 1 ? 'good' : 'goods')])->all();
                }),
            ]);
    }

    /** Undo in a price list. {supplier, and what it puts right: "gone" goods, "new" ones ("stays": the last id before them), or costs as they "was"} */
    protected function listBackAction(): Action
    {
        return $this->popUp('listBack', function (array $data, ?Deal $deal, array $arguments): string {
            $supplier = (int) $arguments['supplier'];
            PriceListWriter::back($supplier, $arguments['gone'] ?? []);
            PriceListWriter::remove($supplier, $arguments['new'] ?? [], $arguments['stays'] ?? 0);
            foreach ($arguments['was'] ?? [] as $box => $before) {
                PriceListWriter::price($supplier, $box, ...$before);
            }

            return 'As it was before';
        })->modalHidden();
    }

    /** @param  list<string>  $gone */
    private static function goodsGone(string $called, int|string $supplier, array $gone): Notification
    {
        return Notification::make()->success()->title("{$called} deleted")->actions([self::undo('listBack', ['supplier' => $supplier, 'gone' => $gone])]);
    }
}
