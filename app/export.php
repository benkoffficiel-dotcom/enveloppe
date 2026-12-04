<?php
declare(strict_types=1);

/* ---------- Excel (.xlsx) sans bibliothèque externe ---------- */

function xlsx_col(int $i): string
{
    $s = '';
    for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
        $s = chr(65 + ($i - 1) % 26) . $s;
    }
    return $s;
}

/** @param array<string, array<int, array>> $sheets nom => lignes (la première ligne est l'en-tête) */
function xlsx_build(array $sheets): string
{
    $x = fn($s) => htmlspecialchars((string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::OVERWRITE);
    $n = count($sheets);
    $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
    for ($i = 1; $i <= $n; $i++) {
        $ct .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
    }
    $zip->addFromString('[Content_Types].xml', $ct . '</Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
    $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    $i = 0;
    foreach ($sheets as $name => $rows) {
        $i++;
        $wb .= '<sheet name="' . $x(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', '', $name), 0, 31)) . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
        $rels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        $widths = [];
        foreach ($rows as $row) {
            foreach (array_values($row) as $c => $v) {
                $widths[$c] = min(60, max($widths[$c] ?? 8, mb_strlen((string) $v) + 2));
            }
        }
        $sx = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>';
        foreach ($widths as $c => $w) {
            $sx .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . $w . '" customWidth="1"/>';
        }
        $sx .= '</cols><sheetData>';
        foreach (array_values($rows) as $r => $row) {
            $sx .= '<row r="' . ($r + 1) . '">';
            foreach (array_values($row) as $c => $v) {
                $ref = xlsx_col($c) . ($r + 1);
                if ($r > 0 && (is_int($v) || is_float($v))) {
                    $sx .= '<c r="' . $ref . '" s="2"><v>' . $v . '</v></c>';
                } else {
                    $sx .= '<c r="' . $ref . '" t="inlineStr"' . ($r === 0 ? ' s="1"' : '') . '><is><t xml:space="preserve">' . $x($v) . '</t></is></c>';
                }
            }
            $sx .= '</row>';
        }
        $zip->addFromString('xl/worksheets/sheet' . $i . '.xml', $sx . '</sheetData></worksheet>');
    }
    $zip->addFromString('xl/workbook.xml', $wb . '</sheets></workbook>');
    $rels .= '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
    $zip->addFromString('xl/_rels/workbook.xml.rels', $rels);
    $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.##"/></numFmts>'
        . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
        . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF047857"/></patternFill></fill></fills>'
        . '<borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs>'
        . '<cellXfs count="3"><xf/><xf fontId="1" fillId="2" applyFont="1" applyFill="1"/><xf numFmtId="164" applyNumberFormat="1"/></cellXfs></styleSheet>');
    $zip->close();
    $data = (string) file_get_contents($tmp);
    @unlink($tmp);
    return $data;
}

/* ---------- PDF simple (texte et tableaux) sans bibliothèque externe ---------- */

final class SimplePdf
{
    private array $pages = [];
    private string $cur = '';
    public float $w = 595.28;
    public float $h = 841.89;
    public float $y = 0;
    private const WIDTHS = [' ' => 278, ',' => 278, '.' => 278, '-' => 333, '/' => 278, ':' => 278, '(' => 333, ')' => 333, '$' => 556, 'F' => 611, 'C' => 722, 'U' => 722, 'S' => 667, 'D' => 722, 'i' => 222, 'l' => 222, 'I' => 278, 'j' => 222, 't' => 278, 'f' => 278, 'r' => 333, 'm' => 833, 'w' => 722, 'W' => 944, 'M' => 833];

    public function addPage(): void
    {
        if ($this->cur !== '') {
            $this->pages[] = $this->cur;
        }
        $this->cur = '';
        $this->y = $this->h - 50;
    }

    public static function enc(string $s): string
    {
        $s = str_replace(["\u{202F}", "\u{00A0}", '−', '→', '’', '«', '»'], [' ', ' ', '-', '->', "'", '"', '"'], $s);
        $s = (string) @iconv('UTF-8', 'CP1252//TRANSLIT//IGNORE', $s);
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    }

    public function width(string $s, float $size, bool $bold = false): float
    {
        $s = str_replace(["\u{202F}", "\u{00A0}"], ' ', $s);
        $w = 0;
        foreach (mb_str_split($s) as $ch) {
            $w += self::WIDTHS[$ch] ?? (ctype_digit($ch) ? 556 : (ctype_upper($ch) ? 667 : 520));
        }
        return $w * $size / 1000 * ($bold ? 1.05 : 1);
    }

    public function text(float $x, float $y, string $s, float $size = 10, bool $bold = false, string $color = '0 0 0', string $align = 'L', ?float $maxW = null): void
    {
        if ($maxW !== null) {
            while ($s !== '' && $this->width($s, $size, $bold) > $maxW) {
                $s = mb_substr($s, 0, -2) . '…';
                if (mb_strlen($s) < 3) break;
            }
        }
        if ($align === 'C') {
            $x -= $this->width($s, $size, $bold) / 2;
        } elseif ($align === 'R') {
            $x -= $this->width($s, $size, $bold);
        }
        $this->cur .= sprintf("BT %s rg /%s %.1F Tf %.2F %.2F Td (%s) Tj ET\n", $color, $bold ? 'F2' : 'F1', $size, $x, $y, self::enc($s));
    }

    public function rect(float $x, float $y, float $w, float $h, string $color): void
    {
        $this->cur .= sprintf("%s rg %.2F %.2F %.2F %.2F re f\n", $color, $x, $y, $w, $h);
    }

    /** Cercle de répartition : $slices = [[fraction 0-1, couleur « r g b »], …], creusé au centre. */
    public function donut(float $cx, float $cy, float $r, array $slices, float $hole = 0.6): void
    {
        $start = 90.0;   // départ en haut, sens des aiguilles d'une montre
        foreach ($slices as [$frac, $color]) {
            $sweep = max(0.0, min(1.0, $frac)) * 360;
            if ($sweep <= 0) continue;
            $path = sprintf('%.2F %.2F m ', $cx, $cy);
            $n = max(2, (int) ceil($sweep / 3));
            for ($i = 0; $i <= $n; $i++) {
                $t = deg2rad($start - $sweep * $i / $n);
                $path .= sprintf('%.2F %.2F l ', $cx + $r * cos($t), $cy + $r * sin($t));
            }
            $this->cur .= $color . ' rg ' . $path . "h f\n";
            $start -= $sweep;
        }
        $path = '';
        for ($a = 0; $a <= 360; $a += 6) {
            $t = deg2rad($a);
            $path .= sprintf('%.2F %.2F %s ', $cx + $r * $hole * cos($t), $cy + $r * $hole * sin($t), $a ? 'l' : 'm');
        }
        $this->cur .= '1 1 1 rg ' . $path . "h f\n";
    }

    public function line(float $x1, float $y1, float $x2, float $y2, string $color = '0.85 0.87 0.9'): void
    {
        $this->cur .= sprintf("%s RG 0.5 w %.2F %.2F m %.2F %.2F l S\n", $color, $x1, $y1, $x2, $y2);
    }

    /** Tableau : $cols = [[titre, largeur, 'L'|'R'], ...] */
    public function table(array $cols, array $rows, float $x = 40): void
    {
        $header = function () use ($cols, $x) {
            $this->rect($x, $this->y - 6, array_sum(array_column($cols, 1)), 20, '0.016 0.471 0.341');
            $cx = $x;
            foreach ($cols as [$title, $w, $al]) {
                $this->text($al === 'R' ? $cx + $w - 4 : $cx + 4, $this->y, $title, 8.5, true, '1 1 1', $al);
                $cx += $w;
            }
            $this->y -= 20;
        };
        $header();
        foreach ($rows as $row) {
            if ($this->y < 50) {
                $this->addPage();
                $header();
            }
            $cx = $x;
            foreach (array_values($row) as $i => $v) {
                [, $w, $al] = $cols[$i];
                $this->text($al === 'R' ? $cx + $w - 4 : $cx + 4, $this->y, (string) $v, 8.5, false, '0.1 0.1 0.15', $al, $w - 8);
                $cx += $w;
            }
            $this->line($x, $this->y - 5, $x + array_sum(array_column($cols, 1)), $this->y - 5);
            $this->y -= 16;
        }
        $this->y -= 10;
    }

    public function output(): string
    {
        if ($this->cur !== '') {
            $this->pages[] = $this->cur;
            $this->cur = '';
        }
        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $kids = [];
        $n = 5;
        $total = count($this->pages);
        foreach ($this->pages as $i => $content) {
            $content .= sprintf("BT 0.5 0.5 0.55 rg /F1 8 Tf %.2F 25 Td (%s) Tj ET\n", $this->w - 90, self::enc('Page ' . ($i + 1) . ' / ' . $total));
            $objs[$n] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "endstream";
            $objs[$n + 1] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', $this->w, $this->h, $n);
            $kids[] = ($n + 1) . ' 0 R';
            $n += 2;
        }
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objs);
        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $id => $obj) {
            $offsets[$id] = strlen($out);
            $out .= "$id 0 obj\n$obj\nendobj\n";
        }
        $xref = strlen($out);
        $out .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $off) {
            $out .= sprintf("%010d 00000 n \n", $off);
        }
        return $out . "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
    }
}
