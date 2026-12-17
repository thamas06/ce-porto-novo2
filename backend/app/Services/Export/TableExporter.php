<?php

namespace App\Services\Export;

use App\Support\Settings;
use ZipArchive;

/** Exporte un tableau en PDF ou en Excel. */
class TableExporter
{
    /** @param array<int,array{label:string,width:float}> $columns */
    public function pdf(string $title, string $subtitle, array $columns, array $rows): string
    {
        $pdf = new Pdf;
        $pdf->text(Pdf::MARGIN, 55, $title, 18, true);
        $pdf->text(Pdf::MARGIN, 73, $subtitle, 10, false, '#6b7280');
        $pdf->text(Pdf::WIDTH - Pdf::MARGIN, 55, Settings::get('church_name'), 11, true, '#1e3a8a', 'right', 220);
        $pdf->y = 92;
        $pdf->table($columns, $rows);

        return $pdf->output('Document confidentiel — '.Settings::get('church_name').' — '.now()->format('d/m/Y à H:i'));
    }

    public function xlsx(string $title, array $columns, array $rows): string
    {
        $escape = fn ($s) => htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $letter = fn (int $i) => ($i >= 26 ? chr(64 + intdiv($i, 26)) : '').chr(65 + $i % 26);
        $xml = '';
        foreach ([[$title], array_column($columns, 'label'), ...$rows] as $r => $row) {
            $n = $r + 1;
            $style = $r === 0 ? 1 : ($r === 1 ? 2 : 0);
            $xml .= "<row r=\"{$n}\">";
            foreach (array_values($row) as $c => $value) {
                // Toujours du texte ou un nombre, jamais une formule.
                $xml .= is_int($value)
                    ? "<c r=\"{$letter($c)}{$n}\" s=\"{$style}\"><v>{$value}</v></c>"
                    : "<c r=\"{$letter($c)}{$n}\" s=\"{$style}\" t=\"inlineStr\"><is><t xml:space=\"preserve\">{$escape($value)}</t></is></c>";
            }
            $xml .= '</row>';
        }
        $widths = implode('', array_map(fn ($c, $i) => '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.max(12, (int) ($c['width'] * 16)).'" customWidth="1"/>', $columns, array_keys($columns)));
        $last = $letter(count($columns) - 1).(count($rows) + 2);
        $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $pkg = 'http://schemas.openxmlformats.org/package/2006';
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml';

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ([
            '[Content_Types].xml' => "<Types xmlns=\"{$pkg}/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/><Override PartName=\"/xl/workbook.xml\" ContentType=\"{$type}.sheet.main+xml\"/><Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"{$type}.worksheet+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"{$type}.styles+xml\"/></Types>",
            '_rels/.rels' => "<Relationships xmlns=\"{$pkg}/relationships\"><Relationship Id=\"rId1\" Type=\"{$rel}/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>",
            'xl/workbook.xml' => "<workbook xmlns=\"{$ns}\" xmlns:r=\"{$rel}\"><sheets><sheet name=\"Liste\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>",
            'xl/_rels/workbook.xml.rels' => "<Relationships xmlns=\"{$pkg}/relationships\"><Relationship Id=\"rId1\" Type=\"{$rel}/worksheet\" Target=\"worksheets/sheet1.xml\"/><Relationship Id=\"rId2\" Type=\"{$rel}/styles\" Target=\"styles.xml\"/></Relationships>",
            'xl/styles.xml' => "<styleSheet xmlns=\"{$ns}\"><fonts count=\"3\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"16\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"11\"/><color rgb=\"FFFFFFFF\"/><name val=\"Calibri\"/></font></fonts><fills count=\"3\"><fill><patternFill patternType=\"none\"/></fill><fill><patternFill patternType=\"gray125\"/></fill><fill><patternFill patternType=\"solid\"><fgColor rgb=\"FF1E3A8A\"/></patternFill></fill></fills><borders count=\"1\"><border/></borders><cellStyleXfs count=\"1\"><xf/></cellStyleXfs><cellXfs count=\"3\"><xf/><xf fontId=\"1\" applyFont=\"1\"/><xf fontId=\"2\" fillId=\"2\" applyFont=\"1\" applyFill=\"1\"/></cellXfs></styleSheet>",
            'xl/worksheets/sheet1.xml' => "<worksheet xmlns=\"{$ns}\"><sheetViews><sheetView workbookViewId=\"0\"><pane ySplit=\"2\" topLeftCell=\"A3\" activePane=\"bottomLeft\" state=\"frozen\"/></sheetView></sheetViews><cols>{$widths}</cols><sheetData>{$xml}</sheetData><autoFilter ref=\"A2:{$last}\"/></worksheet>",
        ] as $name => $content) {
            $zip->addFromString($name, $head.$content);
        }
        $zip->close();
        $content = file_get_contents($path);
        unlink($path);

        return $content;
    }
}
