<?php

namespace App\Exports\Sheets;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;  
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;         
use App\Support\SafeValueBinder; 

/**
 * Sheet Excel "Perhitungan {jenis}" untuk laporan perhitungan indeks
 * per pertanyaan (IKM, IPKP, atau IPAK).
 *
 * Menampilkan distribusi jumlah pemilih per skala untuk tiap pertanyaan
 * (skala 4/3/2/1 untuk IKM; skala 6/5/4/3/2/1 untuk IPKP/IPAK), total
 * pemilih, Σ(skala × pemilih), serta indeks rata-rata (skala 4 untuk
 * IKM; skala 6 dan skala 4 untuk IPKP/IPAK). Di bagian akhir sheet
 * ditampilkan baris RATA-RATA INDEKS dan MUTU PELAYANAN.
 *
 * Mengimplementasikan FromArray, WithStyles, WithTitle, dan
 * WithCustomValueBinder (agar teks pertanyaan dari admin dinetralkan
 * terhadap formula injection lewat SafeValueBinder).
 */

class PerhitunganPerJenisSheet implements FromArray, WithStyles, WithTitle,  WithCustomValueBinder  
{
    private const HEAD  = 'D1D5DB';
    private const SOFT  = 'E5E7EB';
    private const ZEBRA = 'F9FAFB';
    private const BLACK = '000000';

    // /**
    //  * Menyimpan jenis survei, statistik per pertanyaan, dan indeks akhir.
    //  *
    //  * @param string $jenis     Salah satu "IKM", "IPKP", atau "IPAK".
    //  * @param array  $statistik Hasil SurveiService::distribusiPerPertanyaan().
    //  * @param array  $indeks    Hasil SurveiService::indeksAkhirPerJenis().
    //  */
    public function __construct(
        private string $jenis,
        private array $statistik,
        private array $indeks
    ) {}

    // /**
    //  * Mengembalikan nama/tab sheet sesuai jenis survei.
    //  *
    //  * @return string
    //  */
    public function title(): string
    {
        return 'Perhitungan ' . $this->jenis;
    }

    // /**
    //  * Menentukan apakah jenis survei adalah IKM (memakai skala 4).
    //  *
    //  * @return bool
    //  */
    private function isIkm(): bool
    {
        return strtoupper($this->jenis) === 'IKM';
    }

    // /**
    //  * Mengembalikan daftar skala untuk header distribusi: [4,3,2,1]
    //  * untuk IKM, atau [6,5,4,3,2,1] untuk IPKP/IPAK.
    //  *
    //  * @return array<int, int>
    //  */
    private function skalaKeys(): array
    {
        return $this->isIkm() ? [4, 3, 2, 1] : [6, 5, 4, 3, 2, 1];
    }

    // /**
    //  * Mengonversi nilai numerik menjadi float, atau mengembalikan nilai
    //  * aslinya jika bukan numerik (mis. string "-").
    //  *
    //  * @param  mixed $v
    //  * @return mixed
    //  */
    private function num($v)
    {
        return is_numeric($v) ? (float) $v : $v;
    }

    // /**
    //  * Menyusun baris data sheet: judul, dua baris header (dengan
    //  * kelompok skala, Total Pemilih, Σ(skala × pemilih), dan kolom
    //  * indeks rata-rata), baris per pertanyaan, serta baris RATA-RATA
    //  * INDEKS dan MUTU PELAYANAN di bagian bawah.
    //  *
    //  * Jumlah kolom data: 2 (No + Pertanyaan) + N skala + 2 (Total, Sum)
    //  * + (1 atau 2) kolom indeks rata-rata, bergantung IKM atau bukan.
    //  *
    //  * @return array<int, array<int, mixed>>
    //  */
    public function array(): array
    {
        $isIkm     = $this->isIkm();
        $skalaKeys = $this->skalaKeys();
        $count     = count($skalaKeys);
        $totalCols = 2 + $count + 2 + ($isIkm ? 1 : 2);

        $rows = [];
        $rows[] = array_merge(['PERHITUNGAN INDEKS ' . $this->jenis], array_fill(0, $totalCols - 1, ''));

        if ($isIkm) {
            $rows[] = ['No', 'Pertanyaan', 'Jumlah Pemilih per Skala', '', '', '', 'Total Pemilih', 'Σ (Skala × Pemilih)', 'Indeks Skala 4'];
            $rows[] = ['', '', 4, 3, 2, 1, '', '', ''];
        } else {
            $rows[] = ['No', 'Pertanyaan', 'Jumlah Pemilih per Skala', '', '', '', '', '', 'Total Pemilih', 'Σ (Skala × Pemilih)', 'Indeks Rata-rata', ''];
            $rows[] = ['', '', 6, 5, 4, 3, 2, 1, '', '', 'Skala 6', 'Skala 4'];
        }

        foreach ($this->statistik as $idx => $p) {
            $d = $p['distribusi'] ?? [];
            $row = [$idx + 1, $p['teks_pertanyaan']];

            foreach ($skalaKeys as $s) {
                $row[] = $d[$s] ?? 0;
            }

            $row[] = $p['total'];
            $row[] = $p['sum_axb'];

            if ($isIkm) {
                $row[] = $this->num($p['avg_skala_4']);
            } else {
                $row[] = $this->num($p['avg_skala_6']);
                $row[] = $this->num($p['avg_skala_4']);
            }

            $rows[] = $row;
        }

        $labelSpan = 2 + $count + 2;

        $avgRow = ['RATA-RATA INDEKS ' . $this->jenis];
        for ($i = 1; $i < $labelSpan; $i++) $avgRow[] = '';

        if ($isIkm) {
            $avgRow[] = $this->num($this->indeks['avg_skala_4']);
        } else {
            $avgRow[] = $this->num($this->indeks['avg_skala_6']);
            $avgRow[] = $this->num($this->indeks['avg_skala_4']);
        }
        $rows[] = $avgRow;

        $mutuRow = ['MUTU PELAYANAN'];
        for ($i = 1; $i < $labelSpan; $i++) $mutuRow[] = '';

        $mutuRow[] = $this->indeks['mutu']['huruf'] . ' - ' . $this->indeks['mutu']['label'];
        if (!$isIkm) $mutuRow[] = '';
        $rows[] = $mutuRow;

        return $rows;
    }

    // /**
    //  * Menerapkan styling pada sheet perhitungan.
    //  *
    //  * Layout baris: baris 1 judul, baris 2–3 header (dengan merge sel
    //  * untuk grup skala, Total Pemilih, Σ, dan kolom indeks rata-rata),
    //  * baris 4 s.d. (3 + n) berisi baris pertanyaan, lalu baris
    //  * RATA-RATA INDEKS dan MUTU PELAYANAN. Untuk baris pertanyaan
    //  * diterapkan zebra striping, alignment (No center, Pertanyaan kiri
    //  * wrap, kolom angka center), format angka bulat untuk kolom skala /
    //  * Total / Sum, serta format desimal (0.0000) dan tebal untuk kolom
    //  * indeks rata-rata. Tinggi baris pertanyaan menyesuaikan panjang
    //  * teks. Page setup A4 landscape fit-to-width dengan pengulangan
    //  * baris header 2–3 di setiap halaman, dan freeze pane di C4.
    //  *
    //  * @param  Worksheet $sheet
    //  * @return array|null
    //  */
    public function styles(Worksheet $sheet): ?array
    {
        $sheet->setShowGridlines(false);

        $isIkm     = $this->isIkm();
        $skalaKeys = $this->skalaKeys();
        $count     = count($skalaKeys);
        $totalCols = 2 + $count + 2 + ($isIkm ? 1 : 2);
        $lastCol   = Coordinate::stringFromColumnIndex($totalCols);

        $n       = count($this->statistik);
        $first   = 4;
        $last    = 3 + $n;
        $avgRow  = $last + 1;
        $mutuRow = $last + 2;

        $fill   = fn(string $rgb) => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $rgb]];
        $thin   = ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::BLACK]]]];
        $center = ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER];

        $sheet->getStyle("A1:{$lastCol}{$mutuRow}")->getFont()->setName('Times New Roman')->setSize(11);

        $sheet->getColumnDimension('A')->setWidth(6);
        $sheet->getColumnDimension('B')->setWidth(62);
        for ($i = 3; $i <= 2 + $count; $i++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setWidth(9);
        }
        $sheet->getColumnDimension(Coordinate::stringFromColumnIndex(3 + $count))->setWidth(14);
        $sheet->getColumnDimension(Coordinate::stringFromColumnIndex(4 + $count))->setWidth(18);
        for ($i = 5 + $count; $i <= $totalCols; $i++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setWidth(12);
        }

        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => self::BLACK]],
            'alignment' => $center,
        ]);
        $sheet->getRowDimension(1)->setRowHeight(30);

        $sheet->mergeCells('A2:A3');
        $sheet->mergeCells('B2:B3');

        $skalaStartCol = Coordinate::stringFromColumnIndex(3);
        $skalaEndCol   = Coordinate::stringFromColumnIndex(2 + $count);
        $sheet->mergeCells("{$skalaStartCol}2:{$skalaEndCol}2");

        $totalColLetter = Coordinate::stringFromColumnIndex(3 + $count);
        $sumColLetter   = Coordinate::stringFromColumnIndex(4 + $count);
        $sheet->mergeCells("{$totalColLetter}2:{$totalColLetter}3");
        $sheet->mergeCells("{$sumColLetter}2:{$sumColLetter}3");

        $avgStartColLetter = Coordinate::stringFromColumnIndex(5 + $count);
        if ($isIkm) {
            $sheet->mergeCells("{$avgStartColLetter}2:{$avgStartColLetter}3");
        } else {
            $avgEndColLetter = Coordinate::stringFromColumnIndex(6 + $count);
            $sheet->mergeCells("{$avgStartColLetter}2:{$avgEndColLetter}2");
        }

        $sheet->getStyle("A2:{$lastCol}3")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => self::BLACK]],
            'fill' => $fill(self::HEAD),
            'alignment' => $center + ['wrapText' => true],
        ]);
        $sheet->getStyle("{$skalaStartCol}3:{$skalaEndCol}3")->applyFromArray(['fill' => $fill(self::SOFT)]);
        if (!$isIkm) {
            $avgEndColLetter = Coordinate::stringFromColumnIndex(6 + $count);
            $sheet->getStyle("{$avgStartColLetter}3:{$avgEndColLetter}3")->applyFromArray(['fill' => $fill(self::SOFT)]);
        }
        $sheet->getStyle("A2:{$lastCol}3")->applyFromArray($thin);
        $sheet->getRowDimension(2)->setRowHeight(24);
        $sheet->getRowDimension(3)->setRowHeight(22);

        if ($n > 0) {
            $body = "A{$first}:{$lastCol}{$last}";
            $sheet->getStyle($body)->applyFromArray($thin);
            $sheet->getStyle($body)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

            $sheet->getStyle("A{$first}:A{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("B{$first}:B{$last}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_LEFT)->setWrapText(true)->setIndent(1);
            $sheet->getStyle("C{$first}:{$lastCol}{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $sheet->getStyle("C{$first}:{$sumColLetter}{$last}")
                ->getNumberFormat()->setFormatCode('#,##0;-#,##0;"-"');

            $sheet->getStyle("{$avgStartColLetter}{$first}:{$lastCol}{$last}")
                ->getNumberFormat()->setFormatCode('0.0000');
            $sheet->getStyle("{$avgStartColLetter}{$first}:{$lastCol}{$last}")->getFont()->setBold(true);

            for ($r = $first; $r <= $last; $r++) {
                if (($r - $first) % 2 === 1) {
                    $sheet->getStyle("A{$r}:{$lastCol}{$r}")->applyFromArray(['fill' => $fill(self::ZEBRA)]);
                }
                $text  = (string) $sheet->getCell("B{$r}")->getValue();
                $lines = (int) ceil(max(1, mb_strlen($text)) / 58);
                $sheet->getRowDimension($r)->setRowHeight(max(26, 16 * $lines + 8));
            }
        }

        $sheet->mergeCells("A{$avgRow}:{$sumColLetter}{$avgRow}");
        $sheet->getStyle("A{$avgRow}:{$lastCol}{$avgRow}")->applyFromArray($thin);
        $sheet->getStyle("A{$avgRow}:{$lastCol}{$avgRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => self::BLACK]],
            'fill' => $fill(self::SOFT),
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle("A{$avgRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
        $sheet->getStyle("{$avgStartColLetter}{$avgRow}:{$lastCol}{$avgRow}")->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("{$avgStartColLetter}{$avgRow}:{$lastCol}{$avgRow}")->getNumberFormat()->setFormatCode('0.0000');
        $sheet->getRowDimension($avgRow)->setRowHeight(26);

        $sheet->mergeCells("A{$mutuRow}:{$sumColLetter}{$mutuRow}");
        if ($avgStartColLetter !== $lastCol) {
            $sheet->mergeCells("{$avgStartColLetter}{$mutuRow}:{$lastCol}{$mutuRow}");
        }
        $sheet->getStyle("A{$mutuRow}:{$lastCol}{$mutuRow}")->applyFromArray($thin);
        $sheet->getStyle("A{$mutuRow}:{$lastCol}{$mutuRow}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => self::BLACK]],
            'fill' => $fill(self::SOFT),
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle("A{$mutuRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
        $sheet->getStyle("{$avgStartColLetter}{$mutuRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getRowDimension($mutuRow)->setRowHeight(30);

        $sheet->freezePane('C4');
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(2, 3);
        $sheet->getPageMargins()->setLeft(0.4)->setRight(0.4);

        return [];
    }

    // /**
    //  * Mencegah spreadsheet formula injection pada teks pertanyaan yang
    //  * diinput admin dengan mendelegasikan penulisan nilai ke
    //  * SafeValueBinder. Signature mengikuti IValueBinder
    //  * (PhpSpreadsheet 2.x/3.x).
    //  *
    //  * @param  Cell  $cell
    //  * @param  mixed $value
    //  * @return bool
    //  */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        return (new SafeValueBinder)->bindValue($cell, $value);
    }
}