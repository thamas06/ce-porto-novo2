<?php

namespace App\Services\Export;

/** Générateur PDF A4 minimal (texte, traits, aplats, logo), sans dépendance externe. */
class Pdf
{
    public const WIDTH = 595.28;

    public const HEIGHT = 841.89;

    public const MARGIN = 40;

    private static ?array $widths = null;

    private array $pages = [];

    private ?array $image = null;

    public float $y = self::MARGIN;

    public function __construct()
    {
        self::$widths ??= require __DIR__.'/font_widths.php';
        $this->addPage();
    }

    public function addPage(): void
    {
        $this->pages[] = '';
        $this->y = self::MARGIN;
    }

    /** @return bool vrai si une nouvelle page a été ouverte */
    public function need(float $height): bool
    {
        if ($this->y + $height <= self::HEIGHT - 50) {
            return false;
        }
        $this->addPage();

        return true;
    }

    private function encode(string $text): string
    {
        $text = str_replace(["\u{202F}", "\u{00A0}", "\u{2212}", "\u{2192}"], [' ', ' ', '-', '->'], $text);

        return mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
    }

    private function width(string $encoded, float $size, bool $bold): float
    {
        $w = self::$widths[$bold ? 'Helvetica-Bold' : 'Helvetica'];
        $sum = 0;
        foreach (unpack('C*', $encoded) as $c) {
            $sum += $w[$c];
        }

        return $sum * $size / 1000;
    }

    private function write(string $ops): void
    {
        $this->pages[array_key_last($this->pages)] .= $ops."\n";
    }

    private function color(string $hex): string
    {
        return vsprintf('%.3F %.3F %.3F', array_map(fn ($c) => hexdec($c) / 255, str_split(ltrim($hex, '#'), 2)));
    }

    /** Écrit une ligne ; le texte trop long pour $max est tronqué avec « … ». */
    public function text(float $x, float $y, string $text, float $size = 10, bool $bold = false, string $color = '#111827', string $align = 'left', ?float $max = null): void
    {
        $s = $this->encode($text);
        if ($max !== null && $this->width($s, $size, $bold) > $max) {
            while ($s !== '' && $this->width($s."\x85", $size, $bold) > $max) {
                $s = substr($s, 0, -1);
            }
            $s = rtrim($s)."\x85";
        }
        if ($align !== 'left') {
            $x -= $this->width($s, $size, $bold) / ($align === 'center' ? 2 : 1);
        }
        $this->write(sprintf('BT /%s %.2F Tf %s rg %.2F %.2F Td (%s) Tj ET', $bold ? 'F2' : 'F1', $size, $this->color($color), $x, self::HEIGHT - $y, addcslashes($s, '()\\')));
    }

    public function paragraph(string $text, float $size = 10, string $color = '#374151'): void
    {
        $max = self::WIDTH - 2 * self::MARGIN;
        foreach (explode("\n", $text) as $line) {
            $current = '';
            foreach (explode(' ', $line) as $word) {
                $try = ltrim($current.' '.$word);
                if ($current !== '' && $this->width($this->encode($try), $size, false) > $max) {
                    $this->need($size * 1.5);
                    $this->text(self::MARGIN, $this->y, $current, $size, false, $color);
                    $this->y += $size * 1.5;
                    $try = $word;
                }
                $current = $try;
            }
            $this->need($size * 1.5);
            $this->text(self::MARGIN, $this->y, $current, $size, false, $color, 'left', $max);
            $this->y += $size * 1.5;
        }
    }

    public function rect(float $x, float $y, float $w, float $h, string $color): void
    {
        $this->write(sprintf('%s rg %.2F %.2F %.2F %.2F re f', $this->color($color), $x, self::HEIGHT - $y - $h, $w, $h));
    }

    public function line(float $x1, float $y, float $x2, string $color = '#e5e7eb'): void
    {
        $this->write(sprintf('%s RG 0.6 w %.2F %.2F m %.2F %.2F l S', $this->color($color), $x1, self::HEIGHT - $y, $x2, self::HEIGHT - $y));
    }

    /** Place le logo dans un carré de $size points. Renvoie faux si l'image est illisible. */
    public function logo(string $path, float $x, float $y, float $size): bool
    {
        $source = is_file($path) && function_exists('imagecreatefromstring') ? @imagecreatefromstring((string) file_get_contents($path)) : false;
        if (! $source) {
            return false;
        }
        [$w, $h] = [imagesx($source), imagesy($source)];
        $scale = min(1, 300 / max($w, $h));
        [$tw, $th] = [max(1, (int) ($w * $scale)), max(1, (int) ($h * $scale))];
        $target = imagecreatetruecolor($tw, $th);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $tw, $th, $w, $h);
        ob_start();
        imagejpeg($target, null, 88);
        $this->image = ['data' => ob_get_clean(), 'w' => $tw, 'h' => $th];
        $fit = $size / max($tw, $th);
        $this->write(sprintf('q %.2F 0 0 %.2F %.2F %.2F cm /Logo Do Q', $tw * $fit, $th * $fit, $x, self::HEIGHT - $y - $th * $fit));

        return true;
    }

    /**
     * @param  array  $columns  [['label' =>, 'width' => part relative, 'align' => 'left'|'right']]
     * @param  array  $rows  lignes de textes déjà mis en forme
     */
    public function table(array $columns, array $rows): void
    {
        $total = array_sum(array_column($columns, 'width'));
        $full = self::WIDTH - 2 * self::MARGIN;
        $cells = function (array $values, bool $bold, string $color, float $size) use ($columns, $total, $full) {
            $x = self::MARGIN;
            foreach ($columns as $i => $c) {
                $w = $c['width'] / $total * $full;
                $right = ($c['align'] ?? 'left') === 'right';
                $this->text($right ? $x + $w - 5 : $x + 5, $this->y + 13, (string) ($values[$i] ?? ''), $size, $bold, $color, $right ? 'right' : 'left', $w - 10);
                $x += $w;
            }
            $this->y += 20;
        };
        $header = function () use ($cells, $columns, $full) {
            $this->rect(self::MARGIN, $this->y, $full, 20, '#1e3a8a');
            $cells(array_column($columns, 'label'), true, '#ffffff', 8);
        };

        $this->need(60);
        $header();
        foreach ($rows as $i => $row) {
            if ($this->need(20)) {
                $header();
            }
            if ($i % 2) {
                $this->rect(self::MARGIN, $this->y, $full, 20, '#f5f5fb');
            }
            $cells($row, false, '#111827', 8.5);
        }
    }

    public function output(string $footer = ''): string
    {
        $count = count($this->pages);
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R /Lang (fr) >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        $resources = '/Font << /F1 3 0 R /F2 4 0 R >>';
        if ($this->image) {
            $objects[5] = "<< /Type /XObject /Subtype /Image /Width {$this->image['w']} /Height {$this->image['h']} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ".strlen($this->image['data'])." >>\nstream\n{$this->image['data']}\nendstream";
            $resources .= ' /XObject << /Logo 5 0 R >>';
        }

        $kids = [];
        $id = 6;
        foreach (array_keys($this->pages) as $i) {
            $this->pages[$i] .= $this->footer($footer, $i + 1, $count);
            $stream = gzcompress($this->pages[$i]);
            $objects[$id] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.self::WIDTH.' '.self::HEIGHT."] /Resources << {$resources} >> /Contents ".($id + 1).' 0 R >>';
            $objects[$id + 1] = '<< /Filter /FlateDecode /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream";
            $kids[] = "{$id} 0 R";
            $id += 2;
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids)."] /Count {$count} >>";
        $objects[5] ??= 'null';
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $n => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= "{$n} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $size = count($objects) + 1;
        $pdf .= "xref\n0 {$size}\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size {$size} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    }

    private function footer(string $text, int $page, int $count): string
    {
        $line = fn (float $x, string $s) => sprintf("BT /F1 8 Tf 0.45 0.47 0.52 rg %.2F 28 Td (%s) Tj ET\n", $x, addcslashes($s, '()\\'));
        $right = "Page {$page} / {$count}";

        return $line(self::MARGIN, $this->encode($text)).$line(self::WIDTH - self::MARGIN - $this->width($right, 8, false), $right);
    }
}
