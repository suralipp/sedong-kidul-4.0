<?php
declare(strict_types=1);

/**
 * Pure-PHP minimalist PDF 1.4 table report generator (Landscape A4).
 * Uses standard Type1 Helvetica / Helvetica-Bold fonts so zero external libraries are needed.
 */
class SimplePdfWriter
{
    private float $pageW = 841.89; // A4 Landscape pt
    private float $pageH = 595.28;
    private float $marginX = 28.0;
    private float $marginTop = 32.0;
    private float $marginBottom = 30.0;

    /** @var array<int, string> */
    private array $pages = [];
    private int $currentPage = -1;
    private float $y = 0.0;

    private string $title;
    private string $subtitle;
    private array $metaLines;

    public function __construct(string $title, string $subtitle, array $metaLines = [])
    {
        $this->title = $title;
        $this->subtitle = $subtitle;
        $this->metaLines = $metaLines;
    }

    private function esc(string $text): string
    {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if ($converted === false) {
            $converted = preg_replace('/[^\x20-\x7E]/', ' ', $text) ?? '';
        }
        $converted = preg_replace('/[\r\n\t]+/', ' ', $converted) ?? '';
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $converted);
    }

    private function fitText(string $text, float $maxWidthPt, float $fontSize): string
    {
        // Average Helvetica glyph width ~ 0.50 * fontSize
        $avgCharW = $fontSize * 0.50;
        $maxChars = max(1, (int)floor(($maxWidthPt - 6) / $avgCharW));
        $clean = trim($text);
        if (mb_strlen($clean, 'UTF-8') > $maxChars) {
            return mb_substr($clean, 0, max(1, $maxChars - 1), 'UTF-8') . '...';
        }
        return $clean;
    }

    private function addPage(bool $withTitle = false): void
    {
        $this->pages[] = '';
        $this->currentPage = count($this->pages) - 1;
        $this->y = $this->pageH - $this->marginTop;

        if ($withTitle) {
            $this->drawText($this->marginX, $this->y, $this->title, 13, true, '0.06 0.46 0.43');
            $this->y -= 15;
            $this->drawText($this->marginX, $this->y, $this->subtitle, 8.5, false, '0.28 0.33 0.41');
            $this->y -= 12;
            foreach ($this->metaLines as $line) {
                $this->drawText($this->marginX, $this->y, $line, 7.5, false, '0.20 0.25 0.33');
                $this->y -= 10;
            }
            $this->drawLine($this->marginX, $this->y + 3, $this->pageW - $this->marginX, $this->y + 3, '0.06 0.46 0.43', 1.2);
            $this->y -= 8;
        }
    }

    private function append(string $cmd): void
    {
        $this->pages[$this->currentPage] .= $cmd . "\n";
    }

    private function drawText(float $x, float $y, string $text, float $size = 8, bool $bold = false, string $rgb = '0.06 0.09 0.16'): void
    {
        $font = $bold ? '/F2' : '/F1';
        $this->append(sprintf(
            "BT %s rg %s %.2f Tf %.2f %.2f Td (%s) Tj ET",
            $rgb,
            $font,
            $size,
            $x,
            $y,
            $this->esc($text)
        ));
    }

    private function drawRect(float $x, float $y, float $w, float $h, string $fillRgb): void
    {
        $this->append(sprintf("q %s rg %.2f %.2f %.2f %.2f re f Q", $fillRgb, $x, $y, $w, $h));
    }

    private function drawLine(float $x1, float $y1, float $x2, float $y2, string $strokeRgb = '0.80 0.84 0.88', float $lw = 0.5): void
    {
        $this->append(sprintf("q %s RG %.2f w %.2f %.2f m %.2f %.2f l S Q", $strokeRgb, $lw, $x1, $y1, $x2, $y2));
    }

    /**
     * @param array<int, string> $headers
     * @param array<int, float> $colWidths (sum should fit ~785pt)
     * @param array<int, array<int, string>> $rows
     * @param array<int, string> $aligns ('L'|'C'|'R')
     */
    public function addTable(array $headers, array $colWidths, array $rows, array $aligns = [], float $fontSize = 6.8): void
    {
        $totalW = array_sum($colWidths);
        $usableW = $this->pageW - ($this->marginX * 2);
        if ($totalW > 0 && abs($totalW - $usableW) > 1) {
            $scale = $usableW / $totalW;
            foreach ($colWidths as $i => $w) {
                $colWidths[$i] = $w * $scale;
            }
        }

        if ($this->currentPage < 0) {
            $this->addPage(true);
        }

        $headerH = 18.0;
        $rowH = 13.5;

        $drawHeader = function () use ($headers, $colWidths, $usableW, $headerH, $fontSize): void {
            $this->drawRect($this->marginX, $this->y - $headerH, $usableW, $headerH, '0.06 0.46 0.43');
            $x = $this->marginX;
            foreach ($headers as $i => $hText) {
                $w = $colWidths[$i];
                $label = $this->fitText((string)$hText, $w, $fontSize);
                $this->drawText($x + 3, $this->y - 12, $label, $fontSize, true, '1 1 1');
                $x += $w;
            }
            $this->y -= $headerH;
        };

        if ($this->y - $headerH - $rowH < $this->marginBottom) {
            $this->addPage(false);
        }
        $drawHeader();

        foreach ($rows as $rIdx => $row) {
            if ($this->y - $rowH < $this->marginBottom) {
                $this->addPage(false);
                $drawHeader();
            }
            if ($rIdx % 2 === 1) {
                $this->drawRect($this->marginX, $this->y - $rowH, $usableW, $rowH, '0.96 0.98 0.98');
            }
            $x = $this->marginX;
            foreach ($colWidths as $i => $w) {
                $val = $this->fitText((string)($row[$i] ?? ''), $w, $fontSize);
                $align = $aligns[$i] ?? 'L';
                $tx = $x + 3;
                if ($align === 'R') {
                    $estW = strlen($val) * $fontSize * 0.50;
                    $tx = max($x + 2, $x + $w - $estW - 4);
                } elseif ($align === 'C') {
                    $estW = strlen($val) * $fontSize * 0.50;
                    $tx = max($x + 2, $x + ($w - $estW) / 2);
                }
                $this->drawText($tx, $this->y - 9.8, $val, $fontSize, false, '0.08 0.11 0.17');
                $x += $w;
            }
            $this->drawLine($this->marginX, $this->y - $rowH, $this->marginX + $usableW, $this->y - $rowH, '0.88 0.91 0.94', 0.35);
            $this->y -= $rowH;
        }
    }

    public function output(string $filename): void
    {
        if (empty($this->pages)) {
            $this->addPage(true);
        }

        $totalPages = count($this->pages);
        foreach ($this->pages as $i => $_) {
            $this->currentPage = $i;
            $footer = 'Halaman ' . ($i + 1) . ' / ' . $totalPages . '   |   Dicetak: ' . date('d/m/Y H:i') . ' WIB';
            $this->drawLine($this->marginX, 24, $this->pageW - $this->marginX, 24, '0.80 0.84 0.88', 0.4);
            $this->drawText($this->marginX, 14, $footer, 7, false, '0.39 0.45 0.55');
        }

        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        $kids = [];
        $nextId = 5;
        foreach ($this->pages as $stream) {
            $pageId = $nextId++;
            $contentId = $nextId++;
            $kids[] = "$pageId 0 R";
            $len = strlen($stream);
            $objects[$contentId] = "<< /Length $len >>\nstream\n$stream\nendstream";
            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                $this->pageW,
                $this->pageH,
                $contentId
            );
        }

        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$body\nendobj\n";
        }
        $xrefPos = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 $count\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size $count /Root 1 0 R >>\nstartxref\n$xrefPos\n%%EOF";

        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) ?: 'export.pdf';
        if (!str_ends_with(strtolower($safeName), '.pdf')) {
            $safeName .= '.pdf';
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Content-Length: ' . strlen($pdf));
        header('Cache-Control: max-age=0');
        echo $pdf;
        exit;
    }
}
