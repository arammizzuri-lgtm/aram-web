<?php

namespace App\Services\Import;

use OpenSpout\Reader\XLSX\Helper\CellHelper;
use SimpleXMLElement;
use XMLReader;
use ZipArchive;

/** What the sheet library leaves out of an .xlsx: the money a column is shown in, and the photos. */
final class Workbook
{
    private readonly ZipArchive $zip;

    public function __construct(private readonly string $path)
    {
        $this->zip = new ZipArchive;
        $this->zip->open($path, ZipArchive::RDONLY);
    }

    /** "¥", "$", "USD" or "元" in a text or a number format; a "$" also stands before the language in there: [$-804] */
    public static function moneyIn(string $text): ?string
    {
        $text = preg_replace(['/\[\$-[^\]]*\]/', '/\[\$([^\]-]*)[^\]]*\]/'], ['', '$1'], $text);

        return match (true) {
            (bool) preg_match('/[¥￥元圆]|\bRMB|\bCNY|人民币/iu', $text) => 'CNY',
            (bool) preg_match('/\$|\bUSD|\bUS\s?D|美[元金]/iu', $text) => 'USD',
            (bool) preg_match('/\bIQD|دينار|د\.ع/iu', $text) => 'IQD',
            default => null,
        };
    }

    /** @return array<int, string> column => currency, where its numbers are shown with a sign the value itself hasn't */
    public function money(string $sheet): array
    {
        $styles = $this->xml('xl/styles.xml');
        $formats = [];
        foreach ($styles?->xpath('//*[local-name()="numFmt"]') ?? [] as $format) {
            $formats[(int) $format['numFmtId']] = self::moneyIn((string) $format['formatCode']);
        }
        $signs = array_map(fn (SimpleXMLElement $style) => $formats[(int) $style['numFmtId']] ?? null, $styles?->xpath('//*[local-name()="cellXfs"]/*[local-name()="xf"]') ?? []);
        if (array_filter($signs) === [] || ($stream = $this->zip->getStream($this->part($sheet))) === false) {
            return [];
        }

        // the first few hundred rows say enough
        preg_match_all('~<(?:\w+:)?c ([^>]*[^>/])>\s*<(?:\w+:)?[fv]\b~', stream_get_contents($stream, 1_000_000), $cells);
        $found = [];
        foreach ($cells[1] as $about) {
            if (preg_match('/\br="([A-Z]+)\d+"/', $about, $at) && preg_match('/\bs="(\d+)"/', $about, $style) && ! preg_match('/\bt="(?!n")/', $about) && isset($signs[(int) $style[1]])) {
                $found[CellHelper::getColumnIndexFromCellIndex("{$at[1]}1")][] = $signs[(int) $style[1]];
            }
        }
        ksort($found);

        return array_map(fn (array $signs) => collect($signs)->countBy()->sortDesc()->keys()->first(), $found);
    }

    /**
     * Read as text: the reader of the library goes through every cell for it, half a minute in a sheet that is "full" to the last row.
     *
     * @return list<string> like "A2:A4"
     */
    public function merged(string $sheet): array
    {
        $found = [];
        $stream = $this->zip->getStream($this->part($sheet));
        for ($text = ''; $stream !== false && ! feof($stream);) {
            $text = substr($text, -200).stream_get_contents($stream, 1_000_000);
            preg_match_all('~<(?:\w+:)?mergeCell\b[^>]*\bref="([^"]+)"~', $text, $here);
            $found = [...$found, ...$here[1]];
        }

        return array_values(array_unique($found));
    }

    /**
     * The first picture of each row, from the left.
     *
     * @param  array<int, string>  $inCells  row => the name WPS gave the picture in its cell
     * @return array<int, string> row, from 0 => where the picture is in the file
     */
    public function photos(string $sheet, array $inCells = []): array
    {
        $laid = [];
        $part = $this->part($sheet);
        foreach (preg_grep('~/drawings/[^/]+\.xml$~', $this->links($part)) as $drawing) {
            $media = $this->links($drawing);
            foreach ($this->xml($drawing)?->xpath('/*/*[*[local-name()="from"]]') ?? [] as $anchor) {
                $at = fn (string $what): int => (int) ($anchor->xpath("*[local-name()='from']/*[local-name()='{$what}']")[0] ?? 0);
                $picture = $media[(string) ($anchor->xpath('.//*[local-name()="blip"]/@*[local-name()="embed"]')[0] ?? '')] ?? null;
                $picture === null || $laid[] = ['row' => $at('row'), 'down' => $at('rowOff') / 12700, 'column' => $at('col'), 'picture' => $picture];
            }
        }
        $high = $laid === [] ? fn () => 15.0 : $this->heights($part, max(array_column($laid, 'row')));
        $rows = collect($laid)
            // one that begins near the bottom of a row is that of the next one, laid down a little too high
            ->map(fn (array $photo) => ['row' => $photo['row'] + ($photo['down'] > $high($photo['row']) * .6 ? 1 : 0)] + $photo)
            ->sortBy('column')->unique('row')->pluck('picture', 'row')->all();

        if ($inCells !== []) {
            $media = $this->links('xl/cellimages.xml');
            $names = [];
            foreach ($this->xml('xl/cellimages.xml')?->xpath('//*[local-name()="cellImage"]') ?? [] as $image) {
                $names[(string) ($image->xpath('.//*[local-name()="cNvPr"]/@name')[0] ?? '')] = $media[(string) ($image->xpath('.//*[local-name()="blip"]/@*[local-name()="embed"]')[0] ?? '')] ?? null;
            }
            $rows += array_filter(array_map(fn (string $name) => $names[$name] ?? null, $inCells));
        }
        ksort($rows);

        return $rows;
    }

    /** The file of a picture that photos() found. */
    public function picture(string $part): ?string
    {
        return $this->zip->getFromName($part) ?: null;
    }

    /** @return callable(int): float the height of a row in points */
    private function heights(string $part, int $last): callable
    {
        $xml = new XMLReader;
        $xml->open("zip://{$this->path}#{$part}", flags: LIBXML_NONET);
        [$high, $usual, $row] = [[], 15.0, -1];
        for ($on = $xml->read(); $on && $row < $last; $on = $xml->localName === 'row' && $xml->nodeType === XMLReader::ELEMENT ? $xml->next() : $xml->read()) {
            if ($xml->nodeType !== XMLReader::ELEMENT) {
                continue;
            }
            if ($xml->localName === 'sheetFormatPr') {
                $usual = (float) $xml->getAttribute('defaultRowHeight') ?: $usual;
            } elseif ($xml->localName === 'row') {
                $row = $xml->getAttribute('r') === null ? $row + 1 : $xml->getAttribute('r') - 1;
                $high[$row] = (float) $xml->getAttribute('ht');
            }
        }
        $xml->close();

        return fn (int $row): float => ($high[$row] ?? 0) ?: $usual;
    }

    /** Where the sheet of this name is in the file. */
    private function part(string $sheet): string
    {
        foreach ($this->xml('xl/workbook.xml')?->xpath('//*[local-name()="sheet"]') ?? [] as $one) {
            if ((string) $one['name'] === $sheet) {
                return $this->links('xl/workbook.xml')[(string) ($one->xpath('@*[local-name()="id"]')[0] ?? '')] ?? '';
            }
        }

        return '';
    }

    /** @return array<string, string> what a part of the file points to: id => the whole path in the file */
    private function links(string $part): array
    {
        $links = [];
        foreach ($this->xml(dirname($part).'/_rels/'.basename($part).'.rels')?->xpath('//*[local-name()="Relationship"]') ?? [] as $link) {
            $to = (string) $link['Target'];
            $path = [];
            foreach (explode('/', str_starts_with($to, '/') ? substr($to, 1) : dirname($part)."/{$to}") as $step) {
                $step === '..' ? array_pop($path) : $path[] = $step;
            }
            $links[(string) $link['Id']] = implode('/', $path);
        }

        return $links;
    }

    private function xml(string $part): ?SimpleXMLElement
    {
        $text = $this->zip->getFromName($part);
        $xml = $text === false ? false : @simplexml_load_string($text, options: LIBXML_NONET);

        // not "?:" - a part whose children all have a prefix counts as empty
        return $xml === false ? null : $xml;
    }
}
