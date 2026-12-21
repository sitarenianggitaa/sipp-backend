<?php

namespace App\Exports;

use App\Exports\Sheets\JawabanRespondenSheet;
use App\Exports\Sheets\PerhitunganPerJenisSheet;
use App\Exports\Sheets\DemografiSheet;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Workbook Excel multi-sheet untuk laporan survei per jenis
 * (IKM/IPKP/IPAK).
 *
 * Menyatukan tiga sheet dalam satu file export:
 * - JawabanRespondenSheet : identitas responden + jawaban P1..Pn + saran.
 * - PerhitunganPerJenisSheet : distribusi per pertanyaan dan indeks akhir.
 * - DemografiSheet : ringkasan demografi responden.
 *
 * Semua sheet menerima data yang sudah diolah di
 * SurveiExportController@excel.
 */

class SurveiJenisWorkbook implements WithMultipleSheets, Export
{
    // /**
    //  * Menyimpan data yang dibutuhkan oleh ketiga sheet.
    //  *
    //  * @param string $jenis         Jenis survei ("IKM", "IPKP", atau "IPAK").
    //  * @param array  $respondenData Data responden + jawaban per jenis.
    //  * @param array  $statistik     Distribusi per pertanyaan untuk jenis ini.
    //  * @param array  $indeks        Ringkasan indeks akhir per jenis.
    //  * @param array  $demografi     Ringkasan demografi responden.
    //  */
    public function __construct(
        private string $jenis,
        private array $respondenData,
        private array $statistik,
        private array $indeks,
        private array $demografi
    ) {}

    // /**
    //  * Mengembalikan daftar sheet yang akan ditulis ke dalam workbook,
    //  * berurutan: jawaban responden, perhitungan per jenis, demografi.
    //  *
    //  * @return array<int, object>
    //  */
    public function sheets(): array
    {
        return [
            new JawabanRespondenSheet($this->jenis, $this->respondenData),
            new PerhitunganPerJenisSheet($this->jenis, $this->statistik, $this->indeks),
            new DemografiSheet($this->demografi),
        ];
    }
}