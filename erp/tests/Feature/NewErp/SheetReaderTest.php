<?php

namespace Tests\Feature\NewErp;

use App\Services\Import\SheetReader;
use App\Services\Import\Workbook;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesSheets;
use Tests\TestCase;

/** A file of a supplier becomes rows of text, whatever program wrote it. */
class SheetReaderTest extends TestCase
{
    use MakesSheets;

    /** @return list<array<string, mixed>> */
    private function sheets(string $path): array
    {
        return app(SheetReader::class)->sheets($path);
    }

    #[Test]
    public function every_cell_is_text_and_its_row_keeps_its_number(): void
    {
        [$sheet] = $this->sheets($this->xlsx(['Prices' => [
            ["  Guangzhou \u{00A0} Lamps\u{3000}Co. "],
            [],
            ['No.', 'Name', 'Price'],
            [1, "Table\nlamp", 3.2000000000000002],
            [2, "\u{200B}Floor lamp", 1200000],
            [3, null, 0.00005],
        ]]));

        $this->assertSame('Prices', $sheet['name']);
        $this->assertFalse($sheet['more']);
        $this->assertSame([
            ['Guangzhou Lamps Co.'],
            [],
            ['No.', 'Name', 'Price'],
            ['1', 'Table lamp', '3.2'],
            ['2', 'Floor lamp', '1200000'],
            ['3', '', '0.00005'],
        ], $sheet['rows']);
    }

    #[Test]
    public function a_formula_gives_its_result_and_a_date_is_a_date(): void
    {
        [$sheet] = $this->sheets($this->xlsx(['A' => [
            [['=' => 'B1*2', 'is' => 7.5], ['=' => 'CONCAT(A1)', 'is' => 'P56 AB'], new DateTimeImmutable('2026-12-27 UTC')],
        ]]));

        $this->assertSame([['7.5', 'P56 AB', '2026-12-27']], $sheet['rows']);
    }

    #[Test]
    public function what_is_merged_downwards_counts_for_every_row_and_sidewards_only_once(): void
    {
        [$sheet] = $this->sheets($this->xlsx(['A' => ['merged' => ['A1:C1', 'A2:A4', 'B2:C3'], 'rows' => [
            ['Lamps 2026'],
            ['Table lamp', 'brass', null, 3],
            [null, null, null, 4],
            [null, 'black', null, 5],
        ]]]));

        $this->assertSame([
            ['Lamps 2026'],
            ['Table lamp', 'brass', '', '3'],
            ['Table lamp', 'brass', '', '4'],
            ['Table lamp', 'black', '', '5'],
        ], $sheet['rows']);
    }

    #[Test]
    public function hidden_sheets_and_empty_ones_are_left_out(): void
    {
        $sheets = $this->sheets($this->xlsx([
            'Old prices' => ['hidden' => true, 'rows' => [['Lamp', 1]]],
            'Lamps' => [['Lamp', 3]],
            'Sheet3' => [],
            'Mirrors & more' => [['Mirror', 5]],
        ]));

        $this->assertSame(['Lamps', 'Mirrors & more'], array_column($sheets, 'name'));
    }

    #[Test]
    public function rows_without_anything_at_the_end_are_no_rows(): void
    {
        $rows = [['Lamp', 3], ...array_fill(0, 2000, [null, '']), ['Page 1 of 1']];

        [$sheet] = $this->sheets($this->xlsx(['A' => $rows]));

        $this->assertSame([['Lamp', '3']], $sheet['rows'], 'the list ends where hundreds of empty rows begin');
    }

    #[Test]
    public function of_a_very_long_sheet_the_first_5000_rows_are_read_and_it_says_so(): void
    {
        [$sheet] = $this->sheets($this->xlsx(['A' => array_map(fn (int $n) => ["P{$n}", $n], range(1, 5200))]));

        $this->assertCount(5000, $sheet['rows']);
        $this->assertTrue($sheet['more']);
        $this->assertSame(['P5000', '5000'], $sheet['rows'][4999]);
    }

    #[Test]
    public function the_money_a_column_is_shown_in_is_known(): void
    {
        [$sheet] = $this->sheets($this->xlsx(['A' => [
            'formats' => [1 => '"¥"#,##0.00', 2 => '[$$-409]#,##0.00', 3 => '[$-804]#,##0.00', 4 => '0.00"元"', 5 => '_("US$"* #,##0.00_)'],
            'rows' => [['Name', 'A', 'B', 'C', 'D', 'E'], ['Lamp', 3, 4, 5, 6, 7], ['Mirror', 3, 4, 5, 6, 7]],
        ]]));

        $this->assertSame([1 => 'CNY', 2 => 'USD', 4 => 'CNY', 5 => 'USD'], $sheet['money']);
    }

    #[Test]
    public function a_picture_that_wps_keeps_in_a_cell_is_no_text(): void
    {
        [$sheet] = $this->sheets($this->xlsx(['A' => [
            ['Lamp', ['=' => '_xlfn.DISPIMG("ID_A1B2",1)', 'is' => '=DISPIMG("ID_A1B2",1)'], 3],
            ['Mirror', null, 4],
        ]], ['ID_A1B2' => $this->png()]));

        $this->assertSame([['Lamp', '', '3'], ['Mirror', '', '4']], $sheet['rows']);
        $this->assertSame([0 => 'xl/media/cell0.png'], $sheet['photos']);
    }

    #[Test]
    public function a_photo_belongs_to_the_row_it_lies_on(): void
    {
        [$red, $green, $blue, $grey] = [$this->png(), $this->png(0, 200, 0), $this->png(0, 0, 200), $this->png(90, 90, 90)];
        $path = $this->xlsx([
            'Cover' => ['rows' => [['Our lamps']], 'photos' => [['row' => 1, 'png' => $grey]]],
            'Lamps' => [
                'rows' => [['Photo', 'Name'], [null, 'Table lamp'], [null, 'Floor lamp'], [null, 'Bedside lamp'], [null, 'Mirror']],
                'heights' => [2 => 80, 3 => 80, 4 => 80],
                'photos' => [
                    ['row' => 2, 'png' => $red, 'down' => .1],
                    ['row' => 2, 'png' => $green, 'down' => .95], // laid a little too high: it is the one of row 3
                    ['row' => 5, 'png' => $blue, 'down' => .3],
                ],
            ],
        ]);

        [, $sheet] = $this->sheets($path);

        $this->assertSame([1, 2, 4], array_keys($sheet['photos']));
        $this->assertSame([$red, $green, $blue], array_map((new Workbook($path))->picture(...), array_values($sheet['photos'])));
    }

    /** @return array<string, array{0: string}> */
    public static function texts(): array
    {
        $rows = fn (string $between) => implode("\r\n", [implode($between, ['名称', 'Size', 'Price']), implode($between, ['"水晶灯, 大"', '3,5 m; oval', '12.50']), implode($between, ['镜子', '', '7']), '']);

        return [
            'commas' => [str_replace('3,5 m; oval', '"3,5 m; oval"', $rows(','))],
            'semicolons' => [str_replace('3,5 m; oval', '"3,5 m; oval"', $rows(';'))],
            'tabs' => [$rows("\t")],
            'with a mark at the start' => ["\u{FEFF}".$rows("\t")],
            'from a Chinese Excel' => [mb_convert_encoding($rows("\t"), 'GB18030', 'UTF-8')],
            '"Unicode text" of Excel' => ["\xFF\xFE".mb_convert_encoding($rows("\t"), 'UTF-16LE', 'UTF-8')],
        ];
    }

    #[Test]
    #[DataProvider('texts')]
    public function a_text_file_is_read_in_the_way_it_was_written(string $content): void
    {
        [$sheet] = $this->sheets($this->file($content));

        $this->assertSame([['名称', 'Size', 'Price'], ['水晶灯, 大', '3,5 m; oval', '12.50'], ['镜子', '', '7']], $sheet['rows']);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function others(): array
    {
        $old = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 600);

        return [
            'an old Excel file' => [$old, 'This is an old Excel file (.xls). Open it in Excel, save it as .xlsx and choose that one'],
            'one with a password' => [$old.mb_convert_encoding('EncryptedPackage', 'UTF-16LE'), 'This file has a password. Open it in Excel, save it without the password and choose it again'],
            'a PDF' => ["%PDF-1.7\n%âãÏÓ", 'A PDF can’t be read here. Ask the supplier for the Excel file'],
            'a picture' => [base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='), 'A picture can’t be read here. Ask the supplier for the Excel file'],
            'a web page called .xls' => ["\n<html><body><table><tr><td>Lamp</td></tr></table>", 'This is no real Excel file. Open it in Excel, save it as .xlsx and choose that one'],
            'a file of another program' => ["PK\x03\x04".str_repeat("\1", 90), 'This is no real Excel file. Open it in Excel, save it as .xlsx and choose that one'],
            'a program' => ["MZ\x90\0\3\0\0\0", 'This is no real Excel file. Open it in Excel, save it as .xlsx and choose that one'],
            'nothing' => ['', 'This file is empty'],
            'only empty lines' => ["\r\n,,\r\n", 'This file is empty'],
        ];
    }

    #[Test]
    #[DataProvider('others')]
    public function what_is_no_sheet_is_refused_with_what_to_do_instead(string $content, string $words): void
    {
        $this->expectExceptionObject(new InvalidArgumentException($words));

        $this->sheets($this->file($content));
    }

    #[Test]
    public function a_damaged_file_is_refused_in_words_too(): void
    {
        $path = $this->xlsx(['A' => [['Lamp', 3]]]);
        $zip = new \ZipArchive;
        $zip->open($path);
        $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet><sheetData><row r="1"><c r="A1"><v>3</v></c></row><row');
        $zip->close();

        $this->expectExceptionObject(new InvalidArgumentException('This file is damaged. Open it in Excel, save it once more and choose that one'));

        $this->sheets($path);
    }
}
