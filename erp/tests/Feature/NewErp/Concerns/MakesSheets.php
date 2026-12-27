<?php

namespace Tests\Feature\NewErp\Concerns;

use DateTimeInterface;
use ZipArchive;

/** Files as suppliers send them, written part by part as Excel and WPS do. */
trait MakesSheets
{
    /** @var list<string> */
    private array $made = [];

    protected function tearDown(): void
    {
        array_map(fn (string $path) => @unlink($path), $this->made);
        parent::tearDown();
    }

    protected function file(string $content): string
    {
        file_put_contents($this->made[] = $path = tempnam(sys_get_temp_dir(), 'sheet'), $content);

        return $path;
    }

    /**
     * Name of the sheet => its rows, or these with more: rows, merged ("A2:A4"), hidden, heights (row => points),
     * photos ({row, png, down: how far down in that row it begins}), formats (column => number format).
     * A cell is text, a number, null, a date, or a formula: ['=' => 'B2*2', 'is' => 7].
     *
     * @param  array<string, array<mixed>>  $sheets
     * @param  array<string, string>  $inCells  pictures WPS keeps in the cells: ID => png
     */
    protected function xlsx(array $sheets, array $inCells = []): string
    {
        $zip = new ZipArchive;
        $zip->open($path = $this->file(''), ZipArchive::OVERWRITE);
        $e = fn (string $text) => htmlspecialchars($text, ENT_XML1 | ENT_QUOTES);
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $links = fn (array $to) => $xml.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .implode('', array_map(fn (string $id, array $one) => "<Relationship Id=\"{$id}\" Type=\"{$rel}/{$one[0]}\" Target=\"{$one[1]}\"/>", array_keys($to), $to)).'</Relationships>';

        $names = $books = $formats = [];
        foreach (array_keys($sheets) as $n => $name) {
            $about = isset($sheets[$name]['rows']) ? $sheets[$name] : ['rows' => $sheets[$name]];
            $n++;
            $names[] = '<sheet name="'.$e($name)."\" sheetId=\"{$n}\"".(($about['hidden'] ?? false) ? ' state="hidden"' : '')." r:id=\"rId{$n}\"/>";
            $books["rId{$n}"] = ['worksheet', "worksheets/sheet{$n}.xml"];

            $rows = '';
            foreach ($about['rows'] as $at => $cells) {
                $row = $at + 1;
                $high = isset($about['heights'][$row]) ? " ht=\"{$about['heights'][$row]}\" customHeight=\"1\"" : '';
                $rows .= "<row r=\"{$row}\"{$high}>";
                foreach ($cells as $column => $value) {
                    $style = isset($about['formats'][$column]) ? ' s="'.(2 + (array_search($about['formats'][$column], $formats, true) ?: 0)).'"' : '';
                    if ($style !== '' && ! in_array($about['formats'][$column], $formats, true)) {
                        $style = ' s="'.(2 + array_push($formats, $about['formats'][$column]) - 1).'"';
                    }
                    $cell = '<c r="'.chr(65 + $column).$row.'"'.$style;
                    $rows .= match (true) {
                        $value === null => '',
                        is_array($value) => $cell.(is_string($value['is']) ? ' t="str"' : '').'><f>'.$e($value['=']).'</f><v>'.$e((string) $value['is']).'</v></c>',
                        $value instanceof DateTimeInterface => $cell.' s="1"><v>'.intdiv($value->getTimestamp(), 86400) + 25569 .'</v></c>',
                        is_string($value) => $cell.' t="inlineStr"><is><t xml:space="preserve">'.$e($value).'</t></is></c>',
                        default => "{$cell}><v>{$value}</v></c>",
                    };
                }
                $rows .= '</row>';
            }
            $merged = array_map(fn (string $range) => "<mergeCell ref=\"{$range}\"/>", $about['merged'] ?? []);
            $photos = $about['photos'] ?? [];
            $zip->addFromString("xl/worksheets/sheet{$n}.xml", "{$xml}<worksheet xmlns=\"{$main}\" xmlns:r=\"{$rel}\"><sheetFormatPr defaultRowHeight=\"15\"/><sheetData>{$rows}</sheetData>"
                .($merged ? '<mergeCells>'.implode('', $merged).'</mergeCells>' : '').($photos ? '<drawing r:id="rId1"/>' : '').'</worksheet>');

            if ($photos) {
                $zip->addFromString("xl/worksheets/_rels/sheet{$n}.xml.rels", $links(['rId1' => ['drawing', "../drawings/drawing{$n}.xml"]]));
                $anchors = '';
                $media = [];
                foreach ($photos as $i => $photo) {
                    $zip->addFromString("xl/media/image{$n}_{$i}.png", $photo['png']);
                    $media["rId{$i}"] = ['image', "../media/image{$n}_{$i}.png"];
                    $down = (int) round(($photo['down'] ?? 0) * ($about['heights'][$photo['row']] ?? 15) * 12700);
                    $anchors .= '<xdr:twoCellAnchor><xdr:from><xdr:col>1</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>'.($photo['row'] - 1)."</xdr:row><xdr:rowOff>{$down}</xdr:rowOff></xdr:from>"
                        .'<xdr:to><xdr:col>2</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>'.$photo['row'].'</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:to>'
                        ."<xdr:pic><xdr:nvPicPr><xdr:cNvPr id=\"{$i}\" name=\"Picture {$i}\"/></xdr:nvPicPr><xdr:blipFill><a:blip r:embed=\"rId{$i}\"/></xdr:blipFill></xdr:pic><xdr:clientData/></xdr:twoCellAnchor>";
                }
                $zip->addFromString("xl/drawings/drawing{$n}.xml", $xml."<xdr:wsDr xmlns:xdr=\"http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing\" xmlns:a=\"http://schemas.openxmlformats.org/drawingml/2006/main\" xmlns:r=\"{$rel}\">{$anchors}</xdr:wsDr>");
                $zip->addFromString("xl/drawings/_rels/drawing{$n}.xml.rels", $links($media));
            }
        }

        if ($inCells) {
            $images = '';
            $media = [];
            foreach (array_keys($inCells) as $i => $id) {
                $zip->addFromString("xl/media/cell{$i}.png", $inCells[$id]);
                $media["rId{$i}"] = ['image', "media/cell{$i}.png"];
                $images .= "<etc:cellImage><xdr:pic><xdr:nvPicPr><xdr:cNvPr id=\"{$i}\" name=\"{$id}\"/></xdr:nvPicPr><xdr:blipFill><a:blip r:embed=\"rId{$i}\"/></xdr:blipFill></xdr:pic></etc:cellImage>";
            }
            $zip->addFromString('xl/cellimages.xml', $xml."<etc:cellImages xmlns:etc=\"http://www.wps.cn/officeDocument/2017/etCustomData\" xmlns:xdr=\"http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing\" xmlns:a=\"http://schemas.openxmlformats.org/drawingml/2006/main\" xmlns:r=\"{$rel}\">{$images}</etc:cellImages>");
            $zip->addFromString('xl/_rels/cellimages.xml.rels', $links($media));
        }

        $custom = implode('', array_map(fn (int $i, string $code) => '<numFmt numFmtId="'.(164 + $i).'" formatCode="'.$e($code).'"/>', array_keys($formats), $formats));
        $used = implode('', array_map(fn (int $i) => '<xf numFmtId="'.(164 + $i).'" applyNumberFormat="1"/>', array_keys($formats)));
        $zip->addFromString('xl/styles.xml', "{$xml}<styleSheet xmlns=\"{$main}\">".($custom ? '<numFmts>'.$custom.'</numFmts>' : '')."<cellXfs><xf numFmtId=\"0\"/><xf numFmtId=\"14\" applyNumberFormat=\"1\"/>{$used}</cellXfs></styleSheet>");
        $zip->addFromString('xl/workbook.xml', "{$xml}<workbook xmlns=\"{$main}\" xmlns:r=\"{$rel}\"><sheets>".implode('', $names).'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $links($books + ['rIdS' => ['styles', 'styles.xml']]));
        $zip->addFromString('_rels/.rels', $links(['rId1' => ['officeDocument', 'xl/workbook.xml']]));
        $zip->addFromString('[Content_Types].xml', $xml.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .implode('', array_map(fn (int $n) => "<Override PartName=\"/xl/worksheets/sheet{$n}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>", range(1, count($sheets)))).'</Types>');
        $zip->close();

        return $path;
    }

    /** A small picture of one colour. */
    protected function png(int $red = 200, int $green = 30, int $blue = 30): string
    {
        $image = imagecreatetruecolor(40, 30);
        imagefill($image, 0, 0, imagecolorallocate($image, $red, $green, $blue));
        ob_start();
        imagepng($image);

        return ob_get_clean();
    }
}
