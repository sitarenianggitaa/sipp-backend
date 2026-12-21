<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder; 
use App\Support\SafeValueBinder; 

/**
 * Export Excel laporan pengaduan untuk admin.
 *
 * Menyusun worksheet dengan layout:
 * - Baris 1  : judul laporan (merge A1:I1).
 * - Baris 2  : subjudul (info filter periode/bulan/bidang, merge A2:I2).
 * - Baris 3  : baris kosong sebagai pemisah.
 * - Baris 4  : header kolom (No, Tanggal Penerimaan Aduan, Kode Tiket,
 *              Bidang, Kategori, Uraian Pengaduan, Tanggal Ditindaklanjuti,
 *              Uraian Tindak Lanjut, Keterangan).
 * - Baris 5+ : data pengaduan.
 *
 * Styling diterapkan via event AfterSheet (font Times New Roman, border
 * tipis, alignment center pada kolom tertentu, tinggi baris header,
 * freeze pane di A5, dan auto-filter pada header). Nilai string yang
 * berpotensi menjadi formula dinetralkan melalui SafeValueBinder agar
 * aman dari formula injection.
 */

class PengaduanExport implements
    FromArray,
    WithColumnWidths,
    WithTitle,
    WithEvents,
     WithCustomValueBinder   
{
    private array $data;
    private int $headerRow;
    private int $dataStartRow;

    // /**
    //  * Menyusun struktur data laporan: judul, subjudul, baris kosong,
    //  * header kolom, dan seluruh baris data pengaduan.
    //  *
    //  * @param iterable $rows     Baris data pengaduan dari service
    //  *                           (formatExportRow).
    //  * @param string   $judul    Judul laporan (mis. "LAPORAN PENGADUAN ...").
    //  * @param string   $subjudul Subjudul berisi info filter periode.
    //  * @param string   $filename Nama file export.
    //  */
        public function __construct(
        iterable $rows,
        private string $judul,
        private string $subjudul,
        private string $filename
    ) {
        $this->headerRow    = 4;
        $this->dataStartRow = 5;

        $this->data = [
            [$this->judul],
            [$this->subjudul],
            [''],
            [
                'No',
                'Tanggal Penerimaan Aduan',
                'Kode Tiket',
                'Bidang yang Menindaklanjuti',
                'Kategori Pengaduan',
                'Uraian Pengaduan',
                'Tanggal Ditindaklanjuti',
                'Uraian Tindak Lanjut',
                'Status Penutupan',
                'Keterangan',
            ],
        ];

        foreach ($rows as $row) {
            $this->data[] = [
                $row['no'],
                $row['tanggal_penerimaan'],
                $row['kode_tiket'],
                $row['bidang'],
                $row['kategori'],
                $row['uraian_pengaduan'],
                $row['tanggal_tindak_lanjut'],
                $row['uraian_tindak_lanjut'],
                $row['close_type'],
                $row['keterangan'],
            ];
        }
    }

    // /**
    //  * Mengembalikan seluruh baris data yang akan ditulis ke worksheet
    //  * oleh Maatwebsite Excel.
    //  *
    //  * @return array
    //  */
    public function array(): array
    {
        return $this->data;
    }

    // /**
    //  * Mengembalikan nama/tab sheet Excel.
    //  *
    //  * @return string
    //  */
    public function title(): string
    {
        return 'Laporan Pengaduan';
    }

    // /**
    //  * Menetapkan lebar kolom per kolom (A–I) agar proporsional untuk
    //  * konten laporan pengaduan.
    //  *
    //  * @return array<string, int>
    //  */
    public function columnWidths(): array
    {
        return [
            'A' => 5,
            'B' => 18,
            'C' => 20,
            'D' => 28,
            'E' => 24,
            'F' => 50,
            'G' => 18,
            'H' => 50,
            'I' => 20,  // Status Penutupan (baru)
            'J' => 20,  // Keterangan
        ];
    }

    // /**
    //  * Mendaftarkan handler event AfterSheet untuk menerapkan styling
    //  * pada worksheet setelah data ditulis. Styling yang diterapkan:
    //  * judul (merge, tebal, center), subjudul (merge, italic, center),
    //  * header kolom (tebal, fill abu-abu, border tipis, wrap, tinggi
    //  * baris 30), body (font Times New Roman 10pt, border tipis, wrap,
    //  * alignment top; kolom A, B, C, G, I rata tengah), freeze pane di
    //  * A5, dan auto-filter pada rentang header s.d. baris data terakhir.
    //  *
    //  * @return array
    //  */
        public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet   = $event->sheet->getDelegate();
                $lastRow = $sheet->getHighestRow();
                $lastCol = 'J';   // ⬅️ dari 'I' menjadi 'J'

                $sheet->mergeCells("A1:{$lastCol}1");
                $sheet->getStyle('A1')->applyFromArray([
                    'font'      => ['bold' => true, 'size' => 14, 'name' => 'Times New Roman'],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getRowDimension(1)->setRowHeight(24);

                $sheet->mergeCells("A2:{$lastCol}2");
                $sheet->getStyle('A2')->applyFromArray([
                    'font'      => ['italic' => true, 'size' => 10, 'name' => 'Times New Roman'],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                ]);

                $headerRange = "A4:{$lastCol}4";
                $sheet->getStyle($headerRange)->applyFromArray([
                    'font'      => ['bold' => true, 'size' => 11, 'name' => 'Times New Roman'],
                    'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D9D9D9']],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical'   => Alignment::VERTICAL_CENTER,
                        'wrapText'   => true,
                    ],
                    'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                ]);
                $sheet->getRowDimension(4)->setRowHeight(30);

                if ($lastRow >= $this->dataStartRow) {
                    $dataRange = "A{$this->dataStartRow}:{$lastCol}{$lastRow}";
                    $sheet->getStyle($dataRange)->applyFromArray([
                        'font'      => ['name' => 'Times New Roman', 'size' => 10],
                        'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                        'alignment' => [
                            'vertical' => Alignment::VERTICAL_TOP,
                            'wrapText' => true,
                        ],
                    ]);

                    foreach (['A', 'B', 'C', 'G', 'I', 'J'] as $col) {
                        $sheet->getStyle("{$col}{$this->dataStartRow}:{$col}{$lastRow}")
                            ->getAlignment()
                            ->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    }
                }

                $sheet->freezePane('A5');

                if ($lastRow >= $this->dataStartRow) {
                    $sheet->setAutoFilter("A4:{$lastCol}{$lastRow}");
                }
            },
        ];
    }
    // /**
    //  * Mencegah spreadsheet formula injection dengan mendelegasikan
    //  * penulisan nilai sel ke SafeValueBinder, sehingga string yang
    //  * diawali karakter berbahaya (=, +, -, @, \t, \r) dipaksa menjadi
    //  * TYPE_STRING. Signature mengikuti IValueBinder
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