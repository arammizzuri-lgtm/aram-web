<?php

namespace App\Services\Import;

use DateTimeInterface;
use Illuminate\Support\Str;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\ODS\Options as OdsOptions;
use OpenSpout\Reader\ODS\Reader as OdsReader;
use OpenSpout\Reader\ReaderInterface;
use OpenSpout\Reader\XLSX\Helper\CellHelper;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Reads a supplier price list into plain rows.
 *
 * Streams rather than loading the file into memory, because supplier catalogues
 * routinely run to tens of thousands of rows and PhpSpreadsheet-style full-tree
 * parsing falls over on them.
 */
class SheetReader
{
    /** Enough to let the operator pick the header row by eye without loading the file. */
    public const int PREVIEW_ROWS = 25;

    /** So many empty rows one after another are the end of a list: a sheet can be "full" down to row 1,048,576. */
    private const int EMPTY_ROWS = 300;

    private const int COLUMNS = 60;

    private const string NO_SHEET = 'This is no real Excel file. Open it in Excel, save it as .xlsx and choose that one';

    /**
     * Every sheet that is not hidden, for the new ERP. Row 1 is at 0, and what stands in a cell merged downwards
     * stands in each of its rows.
     *
     * @param  int  $most  so many rows of a sheet are read; "more" says that there are others
     * @return list<array{name: string, rows: list<list<string>>, more: bool, money: array<int, string>, photos: array<int, string>}> "money" is the currency a column is shown in, "photos" where the picture of a row is in the file (Workbook::picture)
     *
     * @throws InvalidArgumentException in plain words, when it is no sheet
     */
    public function sheets(string $path, int $most = 5000): array
    {
        $kind = $this->kind($path);

        try {
            $sheets = $kind === 'text' ? [$this->text($path, $most)] : $this->book($path, $kind, $most);
        } catch (Throwable $damaged) {
            report($damaged);

            throw new InvalidArgumentException('This file is damaged. Open it in Excel, save it once more and choose that one');
        }

        return array_values(array_filter($sheets, fn (array $sheet) => $sheet['rows'] !== []))
            ?: throw new InvalidArgumentException('This file is empty');
    }

    /** By what is in it: a web page is often called .xls. */
    private function kind(string $path): string
    {
        $start = (string) file_get_contents($path, length: 512);
        $zip = new ZipArchive;
        if (str_starts_with($start, 'PK') && $zip->open($path, ZipArchive::RDONLY) === true) {
            foreach (['xlsx' => 'xl/workbook.xml', 'ods' => 'content.xml'] as $kind => $part) {
                if ($zip->locateName($part) !== false) {
                    return $kind;
                }
            }
        }

        $refused = match (true) {
            trim($start) === '' => 'This file is empty',
            str_starts_with($start, "\xD0\xCF\x11\xE0") => str_contains(file_get_contents($path), mb_convert_encoding('EncryptedPackage', 'UTF-16LE'))
                ? 'This file has a password. Open it in Excel, save it without the password and choose it again'
                : 'This is an old Excel file (.xls). Open it in Excel, save it as .xlsx and choose that one',
            str_starts_with($start, '%PDF') => 'A PDF can’t be read here. Ask the supplier for the Excel file',
            @getimagesize($path) !== false => 'A picture can’t be read here. Ask the supplier for the Excel file',
            str_starts_with($start, "\xFF\xFE"), str_starts_with($start, "\xFE\xFF") => null,
            str_starts_with($start, 'PK'), str_contains($start, "\0"), preg_match('/^\s*<[!?]?[a-z]/i', $start) === 1 => self::NO_SHEET,
            default => null,
        };

        return $refused === null ? 'text' : throw new InvalidArgumentException($refused);
    }

    private function book(string $path, string $kind, int $most): array
    {
        $reader = $kind === 'ods' ? new OdsReader(tap(new OdsOptions, fn ($o) => $o->SHOULD_PRESERVE_EMPTY_ROWS = true))
            : new XlsxReader(tap(new XlsxOptions, fn ($o) => $o->SHOULD_PRESERVE_EMPTY_ROWS = true));
        $reader->open($path);
        $book = $kind === 'xlsx' ? new Workbook($path) : null;

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                if (! $sheet->isVisible()) {
                    continue;
                }
                $inCells = [];
                $rows = (function () use ($sheet, &$inCells) {
                    $at = 0;
                    foreach ($sheet->getRowIterator() as $row) {
                        $cells = array_slice($row->getCells(), 0, self::COLUMNS);
                        foreach ($cells as $column => $cell) {
                            // WPS has a formula of its own for a picture that is in a cell
                            if ($cell instanceof FormulaCell && preg_match('/DISPIMG\("([^"]+)"/i', $cell->getValue(), $id)) {
                                $inCells[$at] ??= $id[1];
                                $cells[$column] = Cell::fromValue('');
                            }
                        }
                        yield $at++ => array_map(fn (Cell $cell) => $this->written($cell instanceof FormulaCell ? $cell->getComputedValue() : $cell->getValue()), $cells);
                    }
                })();

                $sheets[] = $this->sheet($sheet->getName(), $rows, $most, $book?->merged($sheet->getName()) ?? [])
                    + ['money' => $book?->money($sheet->getName()) ?? [], 'photos' => $book?->photos($sheet->getName(), $inCells) ?? []];
            }
        } finally {
            $reader->close();
        }

        return $sheets ?? [];
    }

    /** A .csv or .txt, in the letters and with the sign between the columns it was written with. */
    private function text(string $path, int $most): array
    {
        $text = file_get_contents($path);
        $text = match (true) {
            str_starts_with($text, "\xFF\xFE") => mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16LE'),
            str_starts_with($text, "\xFE\xFF") => mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16BE'),
            mb_check_encoding($text, 'UTF-8') => preg_replace('/^\x{FEFF}/u', '', $text),
            default => mb_convert_encoding($text, 'UTF-8', mb_check_encoding($text, 'GB18030') ? 'GB18030' : 'Windows-1252'),
        };
        $lines = function (string $between) use ($text) {
            fwrite($stream = fopen('php://temp', 'r+b'), $text);
            rewind($stream);
            while (($cells = fgetcsv($stream, separator: $between, escape: '')) !== false) {
                yield array_map($this->written(...), array_slice($cells, 0, self::COLUMNS));
            }
        };
        $between = collect(["\t", ';', ','])->sortByDesc(function (string $between) use ($lines): int {
            // the right sign cuts most lines into the same number of columns
            $many = collect($lines($between))->take(50)->countBy(fn (array $cells) => count($cells))->except(1);

            return (int) $many->max();
        })->first();

        return $this->sheet('', $lines($between), $most) + ['money' => [], 'photos' => []];
    }

    /**
     * @param  iterable<list<string>>  $lines
     * @param  list<string>  $merged  like "A2:A4"
     * @return array{name: string, rows: list<list<string>>, more: bool}
     */
    private function sheet(string $name, iterable $lines, int $most, array $merged = []): array
    {
        [$rows, $more, $last] = [[], false, 0];
        foreach ($lines as $at => $cells) {
            while ($cells !== [] && end($cells) === '') {
                array_pop($cells);
            }
            $last = $cells === [] ? $last : $at + 1;
            $more = $last > $most;
            if ($more || $at + 1 - $last === self::EMPTY_ROWS) {
                break;
            }
            $rows[] = $cells;
        }
        $rows = array_slice($rows, 0, min($last, $most));

        $own = $rows;
        foreach ($merged as $range) {
            if (preg_match('/^([A-Z]+)(\d+):[A-Z]+(\d+)$/', $range, $at) && ($value = $own[$at[2] - 1][$column = CellHelper::getColumnIndexFromCellIndex("{$at[1]}1")] ?? '') !== '') {
                for ($row = (int) $at[2]; $row < min($at[3], count($rows)); $row++) {
                    if ($own[$row] !== []) { // else it only makes the row above higher
                        $rows[$row] = array_pad($rows[$row], $column + 1, '');
                        $rows[$row][$column] = $value;
                    }
                }
            }
        }

        return ['name' => $name, 'rows' => $rows, 'more' => $more];
    }

    private function written(mixed $value): string
    {
        return match (true) {
            is_string($value) => Str::squish(str_replace("\u{200B}", '', $value)),
            is_int($value) => (string) $value,
            is_float($value) => rtrim(rtrim(sprintf('%.6F', $value), '0'), '.'),
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            default => '', // nothing, an error, yes or no, a time
        };
    }

    /**
     * Read rows as zero-indexed column arrays.
     *
     * @return array<int, array<int, string>>
     */
    public function read(string $path, ?string $sheetName = null, int $limit = 0): array
    {
        if (! is_readable($path)) {
            throw new RuntimeException("Cannot read the uploaded file at {$path}.");
        }

        $reader = $this->readerFor($path);
        $reader->open($path);

        $rows = [];

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                if ($sheetName !== null && $sheet->getName() !== $sheetName) {
                    continue;
                }

                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = array_map(
                        fn ($cell) => trim((string) $cell->getValue()),
                        $row->getCells(),
                    );

                    if ($limit > 0 && count($rows) >= $limit) {
                        break 2;
                    }
                }

                break;
            }
        } finally {
            $reader->close();
        }

        return $rows;
    }

    /** @return array<int, array<int, string>> */
    public function preview(string $path, ?string $sheetName = null): array
    {
        return $this->read($path, $sheetName, self::PREVIEW_ROWS);
    }

    /**
     * Build a reader that keeps blank rows.
     *
     * OpenSpout drops empty rows by default, which would shift every index and
     * silently misalign the header row: the operator picks "row 4" from what
     * they see in Excel, and blank spacer rows above the table are extremely
     * common in supplier price lists. Preserving them keeps our row numbers and
     * the spreadsheet's row numbers the same thing.
     */
    private function readerFor(string $path): ReaderInterface
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($extension) {
            'csv', 'txt' => new CsvReader(tap(new CsvOptions, fn ($o) => $o->SHOULD_PRESERVE_EMPTY_ROWS = true)),
            'ods' => new OdsReader(tap(new OdsOptions, fn ($o) => $o->SHOULD_PRESERVE_EMPTY_ROWS = true)),
            default => new XlsxReader(tap(new XlsxOptions, fn ($o) => $o->SHOULD_PRESERVE_EMPTY_ROWS = true)),
        };
    }

    /** @return array<int, string> */
    public function sheetNames(string $path): array
    {
        $reader = $this->readerFor($path);
        $reader->open($path);

        $names = [];

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $names[] = $sheet->getName();
            }
        } finally {
            $reader->close();
        }

        return $names;
    }

    /**
     * Guess which of your fields each column holds.
     *
     * Chinese suppliers label columns in English, Chinese or both, so headers are
     * matched against a list of aliases rather than an exact string. A guess is
     * only ever a starting point — the operator confirms it before anything runs.
     *
     * @param  array<int, string>  $headerRow
     * @return array<string, int> field => column index
     */
    public function guessMapping(array $headerRow): array
    {
        $aliases = [
            'supplier_sku' => ['sku', 'item', 'item no', 'item code', 'model', 'model no', 'art no', 'article', 'code', '型号', '货号', '编号'],
            'name' => ['name', 'description', 'product', 'product name', 'desc', '品名', '名称', '产品名称'],
            'name_zh' => ['chinese', 'chinese name', '中文', '中文名'],
            'unit_price' => ['price', 'unit price', 'fob', 'fob price', 'usd', 'usd/pc', 'cost', '单价', '价格'],
            'moq' => ['moq', 'min order', 'minimum', 'min qty', '起订量'],
            'pack_size' => ['pack', 'pcs/ctn', 'qty/ctn', 'per carton', 'packing', '装箱数'],
            'volume_cbm' => ['cbm', 'volume', 'm3', 'meas', '体积'],
            'weight_kg' => ['kg', 'weight', 'gw', 'g.w.', 'gross weight', '毛重'],
        ];

        $mapping = [];

        foreach ($headerRow as $index => $header) {
            $normalised = mb_strtolower(trim($header));

            if ($normalised === '') {
                continue;
            }

            foreach ($aliases as $field => $candidates) {
                if (isset($mapping[$field])) {
                    continue;
                }

                foreach ($candidates as $candidate) {
                    if ($normalised === $candidate || str_contains($normalised, $candidate)) {
                        $mapping[$field] = $index;

                        continue 3;
                    }
                }
            }
        }

        return $mapping;
    }

    /**
     * Parse a number written the way a supplier wrote it.
     *
     * Handles currency symbols, thousands separators and the European comma
     * decimal, all of which turn up in real price lists.
     */
    public function parseNumber(?string $value, string $decimalSeparator = '.'): ?float
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $cleaned = preg_replace('/[^\d,.\-]/', '', $value) ?? '';

        if ($cleaned === '' || $cleaned === '-') {
            return null;
        }

        $cleaned = $decimalSeparator === ','
            ? str_replace(['.', ','], ['', '.'], $cleaned)
            : str_replace(',', '', $cleaned);

        return is_numeric($cleaned) ? (float) $cleaned : null;
    }
}
