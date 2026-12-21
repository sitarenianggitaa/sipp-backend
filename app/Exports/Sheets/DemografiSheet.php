<?php

namespace App\Exports\Sheets;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Sheet Excel "Demografi Responden" untuk laporan survei.
 *
 * Menyusun data demografi responden ke dalam worksheet Excel dengan
 * pengelompokan kategori (jenis kelamin, pendidikan, umur, pekerjaan,
 * disabilitas, jenis disabilitas), masing-masing berisi keterangan,
 * jumlah, dan persentase. Persentase per baris dihitung relatif terhadap
 * total grup terkait (bukan total responden), sehingga khusus kategori
 * "Jenis Disabilitas" hanya menghitung proporsi antar penyandang.
 *
 * Kelas ini mengimplementasikan:
 * - FromArray   : menyediakan data baris untuk worksheet.
 * - WithStyles  : mendefinisikan styling worksheet (border, font, format).
 * - WithTitle   : menetapkan nama/tab sheet.
 *
 * Konstanta warna yang dipakai pada styling:
 * - HEAD  : warna header tabel (abu-abu terang).
 * - SOFT  : warna latar kolom kategori dan baris total.
 * - BLACK : warna font/border utama.
 */

class DemografiSheet implements FromArray, WithStyles, WithTitle
{
    private const HEAD  = 'D1D5DB';
    private const SOFT  = 'E5E7EB';
    private const BLACK = '000000';

    private ?array $groupsCache = null;

    // /**
    //  * Menyimpan data demografi mentah yang akan diolah menjadi baris
    //  * worksheet beserta styling-nya.
    //  *
    //  * @param array $demografi Struktur demografi dari SurveiService::demografi(),
    //  *                         memuat total_responden, jenis_kelamin, pendidikan,
    //  *                         umur, pekerjaan, disabilitas, dan jenis_disabilitas.
    //  */
    public function __construct(
        private array $demografi
    ) {}

    // /**
    //  * Mengembalikan nama/tab sheet Excel.
    //  *
    //  * @return string
    //  */
    public function title(): string
    {
        return 'Demografi Responden';
    }

    // /**
    //  * Mengembalikan struktur grup demografi yang telah dinormalisasi.
    //  *
    //  * Hasilnya adalah array asosiatif `[label grup => [keterangan => jumlah]]`
    //  * yang dipakai baik oleh `array()` (untuk baris data) maupun `styles()`
    //  * (untuk styling per grup), sehingga keduanya konsisten. Hasil di-cache
    //  * pada `$groupsCache` agar struktur yang sama tidak dibangun ulang dan
    //  * urutan grup pun tetap deterministik antara kedua method tersebut.
    //  *
    //  * Semua nilai yang tidak tersedia pada `$demografi` fallback ke 0.
    //  *
    //  * @return array<string, array<string, int>>
    //  */
    private function groups(): array
    {
        if ($this->groupsCache !== null) {
            return $this->groupsCache;
        }

        $d = $this->demografi;

        return $this->groupsCache = [
            'JENIS KELAMIN' => [
                'Laki-laki' => $d['jenis_kelamin']['L'] ?? 0,
                'Perempuan' => $d['jenis_kelamin']['P'] ?? 0,
            ],
            'PENDIDIKAN' => [
                'Tidak sekolah' => $d['pendidikan']['Tidak sekolah'] ?? 0,
                'SD/Sederajat'  => $d['pendidikan']['SD/Sederajat'] ?? 0,
                'SMP/Sederajat' => $d['pendidikan']['SMP/Sederajat'] ?? 0,
                'SMA/Sederajat' => $d['pendidikan']['SMA/Sederajat'] ?? 0,
                'D1/D2/D3'      => $d['pendidikan']['D1/D2/D3'] ?? 0,
                'D4/S1'         => $d['pendidikan']['D4/S1'] ?? 0,
                'S2'            => $d['pendidikan']['S2'] ?? 0,
                'S3'            => $d['pendidikan']['S3'] ?? 0,
            ],
            'UMUR (3 Kelompok)' => [
                '20-35 Tahun' => $d['umur']['20-35'] ?? 0,
                '36-50 Tahun' => $d['umur']['36-50'] ?? 0,
                '51-65 Tahun' => $d['umur']['51-65'] ?? 0,
            ],
            'PEKERJAAN' => [
                'ASN'                     => $d['pekerjaan']['ASN'] ?? 0,
                'Swasta'                  => $d['pekerjaan']['Swasta'] ?? 0,
                'Pelajar/Mahasiswa'       => $d['pekerjaan']['Pelajar/Mahasiswa'] ?? 0,
                'Pensiunan'               => $d['pekerjaan']['Pensiunan'] ?? 0,
                'TNI'                     => $d['pekerjaan']['TNI'] ?? 0,
                'Wirausaha'               => $d['pekerjaan']['Wirausaha'] ?? 0,
                'Petani/Nelayan'          => $d['pekerjaan']['Petani/Nelayan'] ?? 0,
                'Lainnya'                 => $d['pekerjaan']['Lainnya'] ?? 0,
                'POLRI'                   => $d['pekerjaan']['POLRI'] ?? 0,
                'Ibu Rumah Tangga'        => $d['pekerjaan']['Ibu Rumah Tangga'] ?? 0,
                'Pekerja Lepas/Freelance' => $d['pekerjaan']['Pekerja Lepas/Freelance'] ?? 0,
            ],
            'DISABILITAS' => [
                'Penyandang Disabilitas' => $d['disabilitas']['ya'] ?? 0,
                'Non-Disabilitas'        => $d['disabilitas']['tidak'] ?? 0,
            ],
            'JENIS DISABILITAS' => [
                'Fisik'       => $d['jenis_disabilitas']['Fisik'] ?? 0,
                'Mental'      => $d['jenis_disabilitas']['Mental'] ?? 0,
                'Intelektual' => $d['jenis_disabilitas']['Intelektual'] ?? 0,
                'Sensorik'    => $d['jenis_disabilitas']['Sensorik'] ?? 0,
            ],
        ];
    }

    // /**
    //  * Menyusun seluruh baris worksheet demografi.
    //  *
    //  * Struktur baris:
    //  * 1) Judul sheet (baris 1).
    //  * 2) Info total responden (baris 2).
    //  * 3) Header kolom: Kategori | Keterangan | Jumlah | Persentase (baris 3).
    //  * 4) Untuk setiap grup demografi, ditulis satu baris per keterangan
    //  *    (label grup hanya ditulis pada baris pertama, karena akan
    //  *    di-merge di tahap styling), lalu diakhiri baris "Total" untuk grup.
    //  *
    //  * Persentase tiap baris dihitung relatif terhadap total per grup
    //  * (`array_sum` item grup), bukan total responden keseluruhan. Ini
    //  * penting khusus kategori "Jenis Disabilitas" agar persentase
    //  * dihitung hanya di antara penyandang disabilitas.
    //  *
    //  * @return array<int, array<int, mixed>>
    //  */
    public function array(): array
    {
        $total = (int) $this->demografi['total_responden'];

        $rows = [];
        $rows[] = ['DEMOGRAFI RESPONDEN', '', '', ''];
        $rows[] = ['Total Responden: ' . $total . ' orang', '', '', ''];
        $rows[] = ['Kategori', 'Keterangan', 'Jumlah', 'Persentase'];

        foreach ($this->groups() as $label => $items) {
            $groupTotal = (int) array_sum($items);

            $first = true;
            foreach ($items as $ket => $jml) {
                $rows[] = [
                    $first ? $label : '',
                    $ket,
                    $jml,
                    $groupTotal > 0 ? $jml / $groupTotal : 0,
                ];
                $first = false;
            }
            $rows[] = ['', 'Total', $groupTotal, $groupTotal > 0 ? 1 : 0];
        }

        return $rows;
    }

    // /**
    //  * Menerapkan styling pada worksheet: menyembunyikan gridline,
    //  * menetapkan font Times New Roman 11pt, mengatur lebar kolom,
    //  * memformat judul/info/header, serta merapikan tiap blok grup
    //  * (border, merge kolom kategori, alignment, format angka & persen,
    //  * tinggi baris) dan pengaturan halaman (A4 portrait, fit-to-width).
    //  *
    //  * Method ini juga memanfaatkan `groups()` untuk mengetahui jumlah
    //  * baris per grup sehingga merge dan pewarnaan konsisten dengan data
    //  * yang dihasilkan `array()`.
    //  *
    //  * @param  Worksheet $sheet
    //  * @return array|null
    //  */
    public function styles(Worksheet $sheet): ?array
    {
        $sheet->setShowGridlines(false);

        $fill   = fn(string $rgb) => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $rgb]];
        $thin   = ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::BLACK]]]];
        $center = ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER];

        $sheet->getStyle('A1:D' . $sheet->getHighestRow())->getFont()->setName('Times New Roman')->setSize(11);

        foreach (['A' => 22, 'B' => 26, 'C' => 14, 'D' => 14] as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }

        $sheet->mergeCells('A1:D1');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => self::BLACK]],
            'alignment' => $center,
        ]);
        $sheet->getRowDimension(1)->setRowHeight(30);

        $sheet->mergeCells('A2:D2');
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['italic' => true, 'color' => ['rgb' => self::BLACK]],
            'alignment' => $center,
        ]);
        $sheet->getRowDimension(2)->setRowHeight(24);

        $sheet->getStyle('A3:D3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => self::BLACK]],
            'fill' => $fill(self::HEAD),
            'alignment' => $center,
        ]);
        $sheet->getStyle('A3:D3')->applyFromArray($thin);
        $sheet->getRowDimension(3)->setRowHeight(26);

        $row = 4;
        foreach ($this->groups() as $items) {
            $start    = $row;
            $totalRow = $row + count($items);

            $sheet->getStyle("A{$start}:D{$totalRow}")->applyFromArray($thin);
            $sheet->getStyle("A{$start}:D{$totalRow}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

            $sheet->mergeCells("A{$start}:A{$totalRow}");
            $sheet->getStyle("A{$start}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => self::BLACK]],
                'fill' => $fill(self::SOFT),
                'alignment' => $center + ['wrapText' => true],
            ]);

            $sheet->getStyle("B{$start}:B{$totalRow}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
            $sheet->getStyle("C{$start}:D{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("C{$start}:C{$totalRow}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("D{$start}:D{$totalRow}")->getNumberFormat()->setFormatCode('0.0%');

            $sheet->getStyle("B{$totalRow}:D{$totalRow}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => self::BLACK]],
                'fill' => $fill(self::SOFT),
            ]);

            for ($r = $start; $r <= $totalRow; $r++) {
                $sheet->getRowDimension($r)->setRowHeight(22);
            }

            $row = $totalRow + 1;
        }

        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_PORTRAIT)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setHorizontalCentered(true);

        return [];
    }
}