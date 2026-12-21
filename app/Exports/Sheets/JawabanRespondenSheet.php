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
 * Sheet Excel "Responden {jenis}" untuk laporan jawaban responden survei.
 *
 * Menampilkan identitas responden, jawaban per pertanyaan (P1..Pn),
 * dan saran. Kolom identitas mengikuti urutan form submit, yaitu
 * ditambahkan Pekerjaan, Tanggal Terima Layanan, Disabilitas, dan
 * Jenis Disabilitas di antara Pendidikan dan Waktu Submit. Untuk jenis
 * IKM, nilai jawaban sudah dikonversi dari skala 6 ke skala 4 dengan
 * pembulatan (dicatat pada baris catatan sheet).
 *
 * Mengimplementasikan FromArray, WithStyles, WithTitle, dan
 * WithCustomValueBinder (agar nilai string berpotensi formula
 * dinetralkan lewat SafeValueBinder).
 */

class JawabanRespondenSheet implements FromArray, WithStyles, WithTitle,  WithCustomValueBinder  
{
    private const HEAD  = 'D1D5DB';
    private const ZEBRA = 'F9FAFB';
    private const BLACK = '000000';
    private const NOTE  = 'FEF3C7';

    // /**
    //  * Menyimpan jenis survei dan data responden untuk sheet ini.
    //  *
    //  * @param string $jenis Salah satu "IKM", "IPKP", atau "IPAK".
    //  * @param array  $data  Memuat `pertanyaan` dan `responden`.
    //  */
    public function __construct(
        private string $jenis,
        private array $data
    ) {}

    // /**
    //  * Mengembalikan nama/tab sheet sesuai jenis survei.
    //  *
    //  * @return string
    //  */
    public function title(): string
    {
        return 'Responden ' . $this->jenis;
    }

    // /**
    //  * Menentukan apakah jenis survei adalah IKM (yang memakai skala 4).
    //  *
    //  * @return bool
    //  */
    private function isIkm(): bool
    {
        return strtoupper($this->jenis) === 'IKM';
    }

    // /**
    //  * Menyusun baris data sheet: judul, subjudul (total jawaban),
    //  * catatan skala, header kolom identitas diikuti P1..Pn dan Saran,
    //  * lalu satu baris per responden. Kolom identitas mengikuti urutan
    //  * form submit: No, Nama, No HP, JK, Umur, Pendidikan, Pekerjaan,
    //  * Jenis Layanan, Tgl Terima Layanan, Disabilitas, Jenis Disabilitas,
    //  * Waktu Submit.
    //  *
    //  * @return array<int, array<int, mixed>>
    //  */
    public function array(): array
    {
        $isIkm      = $this->isIkm();
        $pertanyaan = $this->data['pertanyaan'];
        $responden  = $this->data['responden'];

        $rows = [];
        $rows[] = ['LAPORAN JAWABAN RESPONDEN ' . $this->jenis];
        $rows[] = ['Total Jawaban: ' . count($responden)];

        if ($isIkm) {
            $rows[] = ['Catatan: Nilai P1-Pn sudah dikonversi dari skala 6 ke skala 4 dengan pembulatan.'];
        } else {
            $rows[] = ['Nilai P1-Pn dalam skala 6.'];
        }

        $header = [
            'No', 'Nama', 'No HP', 'JK', 'Umur', 'Pendidikan',
            'Pekerjaan', 'Jenis Layanan', 'Tgl Terima Layanan',
            'Disabilitas', 'Jenis Disabilitas', 'Waktu Submit',
        ];
        $no = 1;
        foreach ($pertanyaan as $p) {
            $header[] = 'P' . $no++;
        }
        $header[] = 'Saran';
        $rows[] = $header;

        foreach ($responden as $r) {
            $row = [
                $r['no'],
                $r['nama'],
                $r['no_hp'] ?? '-', 
                $r['jenis_kelamin'],
                $r['umur'],
                $r['pendidikan'],
                $r['pekerjaan'] ?? '-',
                $r['jenis_layanan'],
                $r['tanggal_menerima_layanan'] ?? '-',
                !empty($r['is_disabilitas']) ? 'Ya' : 'Tidak',
                !empty($r['jenis_disabilitas']) ? $r['jenis_disabilitas'] : '-',
                $r['submitted_at'],
            ];
            foreach ($r['nilai'] as $n) {
                $row[] = $n;
            }
            $row[] = $r['saran'];
            $rows[] = $row;
        }

        return $rows;
    }

    // /**
    //  * Menerapkan styling pada sheet.
    //  *
    //  * Layout baris: baris 1 judul, baris 2 subjudul, baris 3 catatan
    //  * (di-highlight kuning untuk IKM), baris 4 header tabel, baris 5 ke
    //  * bawah adalah body. Pada body diterapkan alignment kolom sesuai
    //  * tipenya: kolom teks (Nama, Pekerjaan, Jenis Layanan, Jenis
    //  * Disabilitas, Saran) rata kiri dengan wrap text; kolom pendek
    //  * (No, JK, Umur, Pendidikan, Tgl Terima Layanan, Disabilitas,
    //  * Waktu Submit) rata tengah; serta P1..Pn rata tengah. Kolom P1..Pn
    //  * sekarang mulai di kolom M karena ada empat kolom identitas baru
    //  * di depan, dan kolom Saran berada di kolom terakhir. Selain itu
    //  * diterapkan zebra striping pada baris body, border tipis untuk
    //  * seluruh tabel, lebar kolom yang disesuaikan, freeze pane di D5,
    //  * autofilter, serta page setup A4 landscape fit-to-width dengan
    //  * pengulangan baris header di setiap halaman.
    //  *
    //  * @param  Worksheet $sheet
    //  * @return array|null
    //  */
    public function styles(Worksheet $sheet): ?array
    {
        $sheet->setShowGridlines(false);

        $isIkm           = $this->isIkm();
        $highestRow      = $sheet->getHighestRow();
        $highestCol      = $sheet->getHighestColumn();
        $highestColIndex = Coordinate::columnIndexFromString($highestCol);
        $lastCol         = $highestCol;

        $titleRow    = 1;
        $subtitleRow = 2;
        $noteRow     = 3;
        $headerRow   = 4;
        $bodyStart   = 5;

        $fill   = fn(string $rgb) => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $rgb]];
        $center = ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER];

        $sheet->getStyle("A1:{$highestCol}{$highestRow}")->getFont()->setName('Times New Roman')->setSize(11);

        $sheet->mergeCells("A{$titleRow}:{$highestCol}{$titleRow}");
        $sheet->getStyle("A{$titleRow}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => self::BLACK]],
            'alignment' => $center,
        ]);
        $sheet->getRowDimension($titleRow)->setRowHeight(30);

        $sheet->mergeCells("A{$subtitleRow}:{$highestCol}{$subtitleRow}");
        $sheet->getStyle("A{$subtitleRow}")->applyFromArray([
            'font' => ['italic' => true, 'color' => ['rgb' => self::BLACK]],
            'alignment' => $center,
        ]);
        $sheet->getRowDimension($subtitleRow)->setRowHeight(22);

        $sheet->mergeCells("A{$noteRow}:{$highestCol}{$noteRow}");
        $sheet->getStyle("A{$noteRow}")->applyFromArray([
            'font' => ['italic' => true, 'size' => 10, 'color' => ['rgb' => self::BLACK]],
            'fill' => $isIkm ? $fill(self::NOTE) : [],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
                'indent' => 1,
            ],
        ]);
        $sheet->getRowDimension($noteRow)->setRowHeight($isIkm ? 32 : 22);

        $sheet->getStyle("A{$headerRow}:{$highestCol}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => self::BLACK]],
            'fill' => $fill(self::HEAD),
            'alignment' => $center + ['wrapText' => true],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(28);

        if ($highestRow >= $bodyStart) {
            $sheet->getStyle("A{$bodyStart}:{$highestCol}{$highestRow}")
                ->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

            foreach (['B', 'F', 'G', 'H', 'K', $lastCol] as $col) {
                $sheet->getStyle("{$col}{$bodyStart}:{$col}{$highestRow}")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_LEFT)->setWrapText(true)->setIndent(1);
            }
            foreach (['A', 'C', 'D', 'E', 'I', 'J', 'L'] as $col) {
                $sheet->getStyle("{$col}{$bodyStart}:{$col}{$highestRow}")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }
            if ($highestColIndex > 13) {
                $pStart = Coordinate::stringFromColumnIndex(13);
                $pEnd   = Coordinate::stringFromColumnIndex($highestColIndex - 1);
                $sheet->getStyle("{$pStart}{$bodyStart}:{$pEnd}{$highestRow}")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }

            for ($r = $bodyStart + 1; $r <= $highestRow; $r += 2) {
                $sheet->getStyle("A{$r}:{$highestCol}{$r}")->applyFromArray(['fill' => $fill(self::ZEBRA)]);
            }
        }

        $sheet->getStyle("A{$headerRow}:{$highestCol}{$highestRow}")->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::BLACK]]],
        ]);

        $widths = [
            'A' => 6,
            'B' => 30,
            'C' => 15,
            'D' => 6,
            'E' => 8,
            'F' => 15,
            'G' => 18,
            'H' => 30,
            'I' => 15,
            'J' => 10,
            'K' => 18,
            'L' => 20,
        ];
        foreach ($widths as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }
        for ($i = 13; $i <= $highestColIndex - 1; $i++) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setWidth(6);
            }
            $sheet->getColumnDimension($lastCol)->setWidth(45);

        $sheet->freezePane('D' . $bodyStart);
        $sheet->setAutoFilter("A{$headerRow}:{$highestCol}{$highestRow}");

        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($headerRow, $headerRow);
        $sheet->getPageMargins()->setLeft(0.4)->setRight(0.4);

        return [];
    }

    // /**
    //  * Mencegah spreadsheet formula injection pada nilai sel dengan
    //  * mendelegasikan penulisan nilai ke SafeValueBinder. Signature
    //  * mengikuti IValueBinder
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