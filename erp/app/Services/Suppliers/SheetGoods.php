<?php

namespace App\Services\Suppliers;

use App\Services\Import\Workbook;
use App\Support\Money;
use App\Support\Typed;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use OpenSpout\Writer\Common\Helper\CellHelper;

/**
 * What the rows of a supplier's sheet say: which column is what, the goods in them, and how these differ from the list
 * that is there. It only reads. What is not clear is never guessed, it comes with the reason ("why").
 */
final class SheetGoods
{
    /** What a column can be. */
    public const KINDS = [
        '' => 'Leave out', 'number' => 'Item number', 'name' => 'Name', 'group' => 'Group', 'size' => 'Size', 'cost' => 'Cost',
        'unit' => 'Sold by', 'name_ku' => 'Name in Kurdish', 'name_zh' => 'Name in Chinese',
    ];

    private const LENGTH = '(?:mm|cm|m|inch(?:es)?|in|ft|"|”|″|寸|英寸|毫米|厘米|公分|米|ml|l|w|g|kg)';

    /**
     * What suppliers write over a column; the first that fits is it. "sized" is a size as the title of its costs (10mm),
     * "step" a quantity as the title of its costs (1-99 pcs), "out" is known and not needed.
     */
    private const TITLES = [
        'out' => '~total|amount|总|金额|retail|零售|/ ?(?:ctn|carton|箱)~iu',
        'sized' => '~^(?:sizes?|dia(?:meter)?\.?|[φø]|直径|尺寸)?\s*\d+(?:[.,]\d+)?(?:\s*'.self::LENGTH.'?\s*[x×*]\s*\d+(?:[.,]\d+)?)*\s*'.self::LENGTH.'$|^ss\s*\d+$|^(?:xxs|xs|s|m|l|xl|xxl|\dxl)$~iu',
        'cost' => '~price|\bcosts?\b|\bfob\b|\bexw\b|\bcif\b|价|[¥￥$]|\b(?:usd|rmb|cny)\b|元~iu',
        'left' => '~moq|min\.? ?(?:order|qty)|起订|\bq\W?ty\b|quantity|数量|carton|\bctns?\b|pack|装箱|包装|外箱|箱规|\bcbm\b|volume|体积|weight|重量|净重|毛重|\b[ng]\.?w\b|remark|备注|\bnotes?\b|photo|picture|image|图|照片|序号|\bs/n\b|barcode|条码|\bhs\b|colou?r|颜色|material|材质|lead ?time|交期~iu',
        'step' => '~^\D{0,3}\d[\d\s,.\~–-]*\+?\s*(?:pcs?|pieces?|sets?|个|件|只|套|条|张|片)\.?$|^(?:[≥>＞]=?|over|above)\s*\d+|^\d+\s*(?:\+|以上|起)~iu',
        'name_zh' => '~chinese|中文~iu',
        'name_ku' => '~kurdish|کورد~iu',
        'unit' => '~^(?=.*\pL)(?:units?|uom|sold by)?\W*(?:计量)?(?:单位)?\W*$~iu',
        'number' => '~item ?(?:no\b|num|code|#|id\b)|\bart(?:icle|\.)? ?(?:no\b|num|code)|^art(?:icle)?\.?$|model|\bsku\b|\bref(?:erence)?\b|\bcode\b|style ?no\b|part ?no\b|product ?(?:no\b|num|code)|型号|货号|编号|款号|编码|代码|品号~iu',
        'size' => '~\bsizes?\b|dimension|\bspecs?\b|specification|measure|diameter|规格|尺寸|尺码|大小|直径~iu',
        'group' => '~categor|series|\bgroups?\b|collection|\bclass\b|\btype\b|family|系列|类别|分类|种类|类型|品类~iu',
        'name' => '~name|description|\bdesc\b|product|goods|commodity|\bitems?\b|品名|名称|产品|商品|描述|货品|ناو|کاڵا~iu',
        'none' => '~^\W*no\W*$|^#$~iu',
    ];

    private const UNITS = [
        'PCS' => 'pcs?|pieces?|each|ea|个|件|只|支|条|张|片|把|盏|台', 'SET' => 'sets?|套', 'M2' => 'sqm|m2|m²|㎡|平方米|平方|平米', 'M' => 'm|mtr|met(?:er|re)s?|米',
        'KG' => 'kgs?|kilos?|kilograms?|公斤|千克', 'ROLL' => 'rolls?|卷', 'CTN' => 'ctns?|cartons?|box(?:es)?|箱|盒',
    ];

    // ------------------------------------------------------------------------------------------------ which column is what

    /**
     * How a sheet is most likely to be read.
     *
     * @param  array{rows: list<list<string>>, money: array<int, string>}  $sheet
     * @param  array<string, string>  $last  title => kind, as it was chosen for the last file of this supplier
     * @return array{head: ?int, columns: list<string>, currency: ?string, alone: string}
     */
    public static function guess(array $sheet, array $last = []): array
    {
        $head = null;
        $most = 0;
        foreach (array_slice($sheet['rows'], 0, 30) as $at => $row) {
            if (($known = self::known($row, $sheet['rows'][$at - 1] ?? [], $last)) > $most) {
                [$head, $most] = [$at, $known];
            }
        }
        // the same titles in another language stand right below
        while ($head !== null && self::known($next = $sheet['rows'][$head + 1] ?? [], [], $last) > 1 && ! array_any($next, fn (string $cell) => preg_match('/\d/', $cell) === 1)) {
            $head++;
        }

        return ['head' => $head] + self::columns($sheet, $head, $last);
    }

    /**
     * What the columns are, when this row (or none) has the titles.
     *
     * @return array{columns: list<string>, currency: ?string, alone: string}
     */
    public static function columns(array $sheet, ?int $head, array $last = []): array
    {
        $rows = $sheet['rows'];
        $wide = max([0, ...array_map(count(...), $rows)]);
        $titles = self::titles($rows, $head);
        $below = collect(array_slice($rows, $head === null ? 0 : $head + 1, 300));
        $cells = fn (int $column): Collection => $below->pluck($column)->filter(fn (?string $cell) => filled($cell));
        $costly = fn (int $column): bool => $cells($column)->contains(fn (string $cell) => self::cost($cell)['cost'] !== null);

        $columns = array_fill(0, $wide, null);
        $guessed = [];
        foreach ($titles as $column => $title) {
            isset($last[mb_strtolower($title)]) ? $columns[$column] = $last[mb_strtolower($title)] : $guessed[$column] = self::kind($title);
        }
        $all = fn (string ...$kinds): array => array_keys(array_filter($guessed, fn (?string $kind) => in_array($kind, $kinds, true)));
        $take = function (string $kind, array $from) use (&$columns): void {
            in_array($kind, $columns, true) || $from === [] || $columns[array_values($from)[0]] = $kind;
        };

        $sized = array_filter($all('sized'), $costly);
        if (count($sized) > 1) {
            $columns = array_fill_keys($sized, 'cost') + $columns;
        }
        // of a price in yuan and one in dollars the yuan are what it costs there; of prices by quantity the first counts
        $yuan = fn (int $column): bool => (Workbook::moneyIn($titles[$column]) ?? $sheet['money'][$column] ?? null) === 'CNY';
        $prices = array_filter($all('cost', 'step', 'sized'), $costly) ?: $all('cost');
        $take('cost', [...array_filter($prices, $yuan), ...$prices]);

        // "Name" goes before "Description", and "Item" is the number when another column has the names
        $most = fn (int $column, string $is): bool => $cells($column)->filter(fn (string $cell) => preg_match($is, $cell) === 1)->count() * 2 > $cells($column)->count();
        $chinese = fn (int $column): bool => $most($column, '/\p{Han}/u');
        $names = $all('name');
        $names = [...array_filter($names, fn (int $column) => ! $chinese($column)), ...array_filter($names, $chinese)];
        $take('name', [...array_filter($names, fn (int $column) => preg_match('/name|品名|名称|ناو/iu', $titles[$column])), ...$names]);
        $take('number', [...$all('number'), ...array_filter($names, fn (int $column) => $columns[$column] === null && preg_match('/^items?$/i', $titles[$column]))]);
        $take('size', array_filter($all('size'), fn (int $column) => $cells($column)->avg(mb_strlen(...)) <= 40));
        array_map(fn (string $kind) => $take($kind, $all($kind)), ['group', 'unit', 'name_ku', 'name_zh']);
        $take('name_zh', array_filter($names, fn (int $column) => $columns[$column] === null && $chinese($column)));

        // columns nobody gave a title
        $open = array_values(array_filter(array_keys($columns), fn (int $column) => $columns[$column] === null && ($guessed[$column] ?? null) === null && $cells($column)->isNotEmpty()));
        $texts = array_filter($open, fn (int $column) => $cells($column)->filter(fn (string $cell) => preg_match('/\pL/u', $cell) && self::cost($cell)['cost'] === null)->count() * 2 > $cells($column)->count());
        if ($head === null) {
            $take('number', array_filter($texts, fn (int $column) => count($texts) > 1 && $cells($column)->every(fn (string $cell) => preg_match('/^\S*\d\S*$/u', $cell))));
        }
        $texts = array_filter($texts, fn (int $column) => $columns[$column] === null);
        usort($texts, fn (int $a, int $b) => $cells($b)->avg(mb_strlen(...)) <=> $cells($a)->avg(mb_strlen(...)));
        in_array('number', $columns, true) && $head !== null || $take('name', $texts);
        if (! array_intersect(['number', 'name', 'name_zh'], $columns)) {
            // "Size" over the names, because the sizes stand beside it, or "Colour"
            $under = array_find(array_keys($columns), fn (int $column) => ! in_array($columns[$column], ['cost', 'group', 'unit'], true) && $most($column, '/\pL{2}/u'));
            $under === null || $columns[$under] = 'name';
        }
        $numbers = array_filter($open, fn (int $column) => $columns[$column] === null && $costly($column) && ! in_array($column, $texts, true));
        $signed = array_filter($numbers, fn (int $column) => isset($sheet['money'][$column]) || $cells($column)->contains(fn (string $cell) => Workbook::moneyIn($cell) !== null));
        $take('cost', $signed ?: (count($numbers) === 1 ? $numbers : []));

        $columns = array_values(array_map(fn (int $column) => $columns[$column] ?? '', range(0, max(0, $wide - 1))));
        $costs = array_keys($columns, 'cost', true);
        $alone = $below->filter(fn (array $row) => self::alone($row, $columns) !== null)->count();

        return [
            'columns' => $columns,
            'currency' => collect($costs)->map(fn (int $column) => Workbook::moneyIn($titles[$column] ?? ''))->filter()->first()
                ?? collect($costs)->map(fn (int $column) => $sheet['money'][$column] ?? null)->filter()->first()
                // one cost in dollars among many without a sign says nothing about the others
                ?? collect($costs)->map(fn (int $column) => $cells($column)->map(Workbook::moneyIn(...))->countBy(fn (?string $money) => $money ?? '')->sortDesc()->keys()->first())->filter()->first()
                ?? collect($head === null ? [] : array_slice($rows, 0, $head))->flatten()->map(fn (string $cell) => Workbook::moneyIn($cell))->filter()->first(),
            // more names alone than goods with a cost: these are the goods
            'alone' => $alone > $below->filter(fn (array $row) => collect($costs)->contains(fn (int $column) => self::cost($row[$column] ?? '')['cost'] !== null))->count() ? 'good' : 'group',
        ];
    }

    /**
     * The titles of the columns. Where one title stands over several ("Price" over the sizes), those beside it stand a line higher.
     *
     * @return array<int, string>
     */
    public static function titles(array $rows, ?int $head): array
    {
        if ($head === null) {
            return [];
        }
        $above = $rows[$head - 1] ?? [];

        return array_filter($rows[$head], fn (string $title) => $title !== '')
            + (count(array_filter($above, fn (string $title) => self::kind($title) !== null)) > 1 ? array_filter($above, fn (string $title) => $title !== '') : []);
    }

    /** How many titles of columns a row has; 0 when it is none. */
    private static function known(array $row, array $above, array $last): int
    {
        $kinds = array_map(fn (string $cell) => isset($last[mb_strtolower($cell)]) ? 'last' : self::kind($cell), array_filter($row, fn (string $cell) => $cell !== ''));
        $many = count(array_filter($kinds));
        if (array_any($row, fn (string $cell) => preg_match('/^\W*\d[\d.,]*\W*$/u', $cell) === 1)) {
            // numbers stand in the rows below the titles; and there "30 cm" is no title
            $many -= count(array_keys($kinds, 'sized', true));
        } elseif (in_array('sized', $kinds, true)) {
            $many += count(array_filter(array_diff_key($above, $kinds), fn (string $title) => self::kind($title) !== null));
        }

        return $many > 1 || $many === 1 && count($kinds) > 1 && in_array('cost', $kinds, true) ? $many : 0;
    }

    private static function kind(string $title): ?string
    {
        // a sentence, "Tel: 0750", or a cost: no title
        if ($title === '' || mb_strlen($title) > 40 || preg_match('/[:：]\s*\S/u', $title) || (self::cost($title)['cost'] !== null && ! preg_match('/\pL{3}|[价个件只套]/u', $title) && self::size($title) === null)) {
            return null;
        }
        $kind = self::size($title) !== null ? 'sized' : array_find_key(self::TITLES, fn (string $is) => preg_match($is, $title) === 1);

        return in_array($kind, ['left', 'none'], true) ? 'out' : $kind;
    }

    /** "10mm" of "Price 10mm (RMB)"; null when it is no size. */
    private static function size(string $title): ?string
    {
        $bare = Str::squish(preg_replace('~price|unit|\bcosts?\b|\bfob\b|\bexw\b|usd|rmb|cny|单价|价格|价|元|[¥￥$()（）:：/]~iu', ' ', $title));

        return preg_match(self::TITLES['sized'], $bare) ? $bare : null;
    }

    // ------------------------------------------------------------------------------------------------ what the rows say

    /**
     * The goods, in the order of the file.
     *
     * @param  list<list<string>>  $rows
     * @param  array{head?: ?int, columns: list<string>, currency: string, alone?: string, group?: ?string}  $as  "alone" is what a row with nothing but a name is: group, good, or nothing; "group" the one for all of them, when the file has none
     * @return list<array{rows: list<int>, name: string, number: string, path: list<string>, unit: ?string, name_ku: string, name_zh: string, sizes: list<array{label: string, cost: ?string, currency: ?string}>, why: ?string}>
     */
    public static function read(array $rows, array $as): array
    {
        $head = $as['head'] ?? null;
        $titles = self::titles($rows, $head);
        $columns = $as['columns'];
        $costs = array_keys($columns, 'cost', true);
        $label = fn (int $column): string => count($costs) < 2 ? '' : self::size($titles[$column] ?? '') ?? $titles[$column] ?? CellHelper::getColumnLettersFromColumnIndex($column);

        [$goods, $there, $group, $on] = [[], [], null, null];
        foreach (array_slice($rows, $head === null ? 0 : $head + 1, preserve_keys: true) as $at => $row) {
            $filled = array_filter($row, fn (string $cell) => $cell !== '');
            $in = fn (string $kind): array => array_values(array_intersect_key($filled, array_flip(array_keys($columns, $kind, true))));
            // an empty row, the titles again on the next page, or the sum of the page
            if (array_diff_assoc($filled, $titles) === [] || preg_match('/^(?:(?:sub|grand)[ -]?)?total\b|^(?:合计|总计|小计)/iu', reset($filled))) {
                continue;
            }
            $alone = self::alone($filled, $columns);
            if ($alone !== null && ($as['alone'] ?? 'group') !== 'good') {
                [$group, $on] = [($as['alone'] ?? 'group') === 'group' ? $alone : $group, null];

                continue;
            }

            [$size, $sizes, $why, $per] = [implode(' ', $in('size')), [], null, null];
            foreach ($costs as $column) {
                $cost = self::cost($row[$column] ?? '');
                $why ??= $cost['why'];
                $per ??= self::per($row[$column] ?? '') ?? self::per($titles[$column] ?? '');
                // of several costs the empty ones are sizes it is not sold in
                if ($cost['cost'] !== null) {
                    $sizes[] = ['label' => trim("{$size} {$label($column)}"), 'cost' => $cost['cost'], 'currency' => $cost['currency'] ?? $as['currency']];
                }
            }
            $sizes = $sizes ?: ($size === '' ? [] : [['label' => $size, 'cost' => null, 'currency' => null]]);

            $name = $alone ?? self::called($number = implode(' ', $in('number')), implode(' ', $in('name')) ?: implode(' ', $in('name_zh')));
            $path = $in('group') ?: array_values(array_filter([$group ?? $as['group'] ?? null], filled(...)));
            if ($name !== '') {
                $on = $there[$is = self::bare(implode('|', $path)."|{$name}")] ?? null;
            } elseif ($why === null && ($sizes === [] || $on === null && $sizes[0]['cost'] === null)) {
                continue; // "(cm)" below the title "Size" too
            }
            if ($on === null) {
                $on = $there[$is ?? ''] = count($goods);
                $goods[] = [
                    'rows' => [], 'name' => self::cut($name ?: 'Row '.($at + 1)), 'number' => $number ?? '', 'path' => array_map(self::cut(...), $path),
                    'unit' => self::unit(implode(' ', $in('unit'))) ?? $per, 'name_ku' => self::cut(implode(' ', $in('name_ku'))), 'name_zh' => self::cut(implode(' ', $in('name_zh'))),
                    'sizes' => [], 'why' => $name === '' ? 'It has no name' : null,
                ];
            }
            $goods[$on]['rows'][] = $at + 1;
            $goods[$on]['why'] ??= $why;
            foreach ($sizes as $size) {
                self::add($goods[$on], $size);
            }
        }

        return $goods;
    }

    /**
     * What stands in a row that has nothing but a name: a heading, or a good without a cost.
     *
     * @param  array<int, string>  $filled
     * @param  list<string>  $columns
     */
    private static function alone(array $filled, array $columns): ?string
    {
        // "一" or "A." before a heading only counts the headings
        $filled = count($filled) === 2 && preg_match('/^(?:[一二三四五六七八九十]+|[IVX]+|[A-Z])[、.．)）]?$/u', reset($filled)) ? array_slice($filled, 1, preserve_keys: true) : $filled;
        $cell = (string) reset($filled);
        $kind = $columns[key($filled)] ?? '';

        return count($filled) === 1 && preg_match('/\pL/u', $cell) && ! in_array($kind, ['cost', 'size', 'unit'], true)
            // an item number alone is an item nobody wrote a cost to
            && ! ($kind === 'number' && preg_match('/^\S*\d\S*$/u', $cell) && self::size($cell) === null) ? $cell : null;
    }

    /**
     * One number is the cost, whatever words stand beside it. A range, "¥3.50/10pcs", "30 cm" or a code is not guessed.
     *
     * @return array{cost: ?string, currency: ?string, why: ?string}
     */
    private static function cost(string $cell): array
    {
        // "RMB3.5" is no code, and the 2 of "m2" no number
        $bare = preg_replace(['/RMB|CNY|USD|US\s?\$|IQD|[¥￥$]/iu', '/(?<![\pL\d])[ckm]?m[23]\b/iu'], ' ', Typed::digits($cell));
        $cost = null;
        if (($many = preg_match_all('/\d[\d.,٫٬]*/u', $bare)) === 1 && preg_match('~(?<![\pL\d.,٫٬–−-])\d[\d.,٫٬]*+(?!\s*(?:%|٪|'.self::LENGTH.'(?!\pL)))~iu', $bare, $number)) {
            try {
                $cost = rtrim(rtrim(Money::of(Typed::number(rtrim($number[0], '.,')), 'CNY')->amount, '0'), '.');
            } catch (InvalidArgumentException) {
                // 1.2.3
            }
        }

        return ['cost' => $cost === '0' ? null : $cost, 'currency' => Workbook::moneyIn($cell), 'why' => $many === 0 || $cost !== null ? null : 'Its cost is not clear: '.Str::limit($cell, 60, '…')];
    }

    /** "3.5元/pc" or "Price per m²" says what it is sold by. */
    private static function per(string $text): ?string
    {
        return preg_match('~(?:/|\bper\b|每)\s*([\pL\d²]+)~iu', $text, $by) ? self::unit($by[1]) : null;
    }

    private static function unit(string $text): ?string
    {
        foreach (preg_split('~[\s/()（）.,]+~u', $text, flags: PREG_SPLIT_NO_EMPTY) as $word) {
            if ($unit = array_find_key(self::UNITS, fn (string $is) => preg_match("~^(?:{$is})$~iu", $word) === 1)) {
                return $unit;
            }
        }

        return null;
    }

    /** "P56 Crystal AB": the number is what a supplier is asked for, the name what one knows it by. */
    private static function called(string $number, string $name): string
    {
        return $number === '' || preg_match('/(?<![\pL\d])'.preg_quote($number, '/').'(?![\pL\d])/iu', $name) ? $name : trim("{$number} {$name}");
    }

    /** Whatever the capitals and the spaces. */
    private static function bare(string $text): string
    {
        return mb_strtolower(preg_replace('/\s+/u', '', $text));
    }

    private static function cut(string $text): string
    {
        return mb_substr($text, 0, 255);
    }

    /** @param  array{label: string, cost: ?string, currency: ?string}  $size */
    private static function add(array &$good, array $size): void
    {
        $at = array_find_key($good['sizes'], fn (array $there) => self::bare($there['label']) === self::bare($size['label']));
        if ($at === null) {
            $good['sizes'] === [] || ($good['sizes'][0]['label'] === '') === ($size['label'] === '') || $good['why'] ??= 'In one row it has a size, in another one it has none';
            $good['sizes'][] = ['label' => self::cut($size['label'])] + $size;
        } elseif ($good['sizes'][$at]['cost'] === null) {
            $good['sizes'][$at] = $size;
        } elseif ($size['cost'] !== null && [$size['cost'], $size['currency']] !== [$good['sizes'][$at]['cost'], $good['sizes'][$at]['currency']]) {
            $good['why'] ??= 'Twice in the file, with '.self::money($good['sizes'][$at]).' and '.self::money($size);
        }
    }

    private static function money(array $size): string
    {
        return Money::of($size['cost'], $size['currency'])->short();
    }

    // ------------------------------------------------------------------------------------------------ beside the list that is there

    /**
     * The same goods with what bringing them in would do: "new", "cost" (another cost, or a size that is not there yet),
     * "same", or "look" with the reason in "why". Each size has the box of the list it belongs to, and what it was.
     *
     * @param  list<array<string, mixed>>  $goods  as read() gives them
     * @return list<array{state: string, key: ?string, called: ?string, sizes: list<array{label: string, cost: ?string, currency: ?string, key: ?string, was: ?string, wasIn: ?string, changes: bool}>}>
     */
    public static function compare(int $supplier, array $goods): array
    {
        $list = PriceList::goods($supplier);
        $groups = $list->pluck('path', 'group')->all();
        [$named, $begins] = [[], []];
        foreach ($list as $at => $good) {
            $words = explode(' ', Str::squish($good['name']));
            foreach (['', $good['group']] as $where) {
                $named["{$where}|".self::bare($good['name'])][] = $at;
                foreach (array_keys($words) as $many) {
                    $begins["{$where}|".self::bare(implode(' ', array_slice($words, 0, $many + 1)))][] = $at;
                }
            }
        }

        $fits = $by = [];
        foreach ($goods as $n => $good) {
            $group = $good['path'] === [] ? [''] : self::group($groups, $good['path']);
            count($group) > 1 && $goods[$n]['why'] ??= 'Two groups in your list are called '.end($good['path']);
            $goods[$n]['path'] = count($group) === 1 && $group !== [''] ? $groups[$group[0]] : $good['path'];
            $number = $good['number'] ?: (preg_match('/^\S*\d\S*$/u', $good['name']) ? $good['name'] : '');
            // what has no group in the list can be the same good
            foreach ($group === [''] ? [''] : [...$group, 'shelf-0'] as $where) {
                foreach (['name' => $named["{$where}|".self::bare($good['name'])] ?? [], 'number' => $number === '' ? [] : $begins["{$where}|".self::bare($number)] ?? []] as $how => $found) {
                    if ($found !== []) {
                        $fits[$n] = [$how, $found, $number];
                        count($found) === 1 && $by[$found[0]][$how] = ($by[$found[0]][$how] ?? 0) + 1;

                        continue 3;
                    }
                }
            }
        }

        foreach ($goods as $n => $good) {
            [$how, $found, $number] = $fits[$n] ?? ['', [], ''];
            $one = count($found) === 1 ? $list[$found[0]] : null;
            $why = $good['why'] ?? match (true) {
                count($found) > 1 => $how === 'name' ? 'Two goods in your list have this name' : "Two goods in your list begin with {$number}",
                // the row with the whole name is it, the others are something else
                $one !== null && ($how === 'name' ? $by[$found[0]]['name'] : array_sum($by[$found[0]])) > 1 => "Two rows of the file fit {$one['name']} in your list",
                default => null,
            };
            [$sizes, $odd] = $one === null || $why !== null ? [$good['sizes'], null] : self::beside($good['sizes'], $one);
            $why ??= $odd;
            $sizes = array_map(fn (array $size) => ['changes' => $why === null && ($size['changes'] ?? true)] + $size + ['key' => null, 'was' => null, 'wasIn' => null], $sizes);

            $goods[$n] = ['sizes' => $sizes, 'why' => $why, 'key' => $one['key'] ?? null, 'called' => $one['name'] ?? null, 'state' => match (true) {
                $why !== null => 'look',
                $one === null => 'new',
                default => in_array(true, array_column($sizes, 'changes'), true) ? 'cost' : 'same',
            }] + $good;
        }

        return $goods;
    }

    /**
     * The groups of the list a group of the file can be: by its whole name, else by the last part of it.
     *
     * @param  array<string, list<string>>  $groups
     * @return list<string>
     */
    private static function group(array $groups, array $path): array
    {
        $is = fn (array $names): string => self::bare(implode('|', $names));

        return array_keys(array_filter($groups, fn (array $there) => $is($there) === $is($path)))
            ?: array_keys(array_filter($groups, fn (array $there) => count($path) === 1 && $there !== [] && $is([end($there)]) === $is($path)));
    }

    /**
     * Each size with its box in the list. One cost beside one cost is the same thing: a size then only says how big it is.
     *
     * @return array{0: list<array<string, mixed>>, 1: ?string} and why it can't be told
     */
    private static function beside(array $sizes, array $good): array
    {
        $boxes = $good['prices'];
        $grows = str_starts_with($good['key'], 'good-');
        $plain = array_column($boxes, 'label') === [''];
        $one = count($boxes) === 1 && count($sizes) === 1 && ($sizes[0]['label'] === '' || $plain && ($boxes[0]['cost'] !== null || ! $grows));
        foreach ($sizes as $at => $size) {
            $box = $one ? $boxes[0] : array_find($boxes, fn (array $box) => self::bare($box['label']) === self::bare($size['label']));
            if ($box === null && ($why = match (true) {
                $size['label'] === '' => 'Sizes in your list, one cost in the file',
                $plain && $boxes[0]['cost'] !== null => 'One cost in your list, sizes in the file',
                ! $grows => 'It is in an older list, where no size can be added',
                default => null,
            })) {
                return [$sizes, $why];
            }
            $sizes[$at] += ['key' => $box['key'] ?? null, 'was' => $box['cost'] ?? null, 'wasIn' => $box['currency'] ?? null, 'changes' => $box === null
                || $size['cost'] !== null && ((float) $size['cost'] !== (float) $box['cost'] || $size['currency'] !== $box['currency'])];
        }

        return [$sizes, null];
    }
}
