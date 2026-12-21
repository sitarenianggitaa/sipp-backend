<?php

use Illuminate\Support\Facades\Route;

// routes/web.php (sementara)
Route::get('/test-survei-view', function () {
    return view('pdf.survei', [
        'ringkasan' => [
            'periode' => ['nama' => 'Test', 'tahun' => 2026],
            'total_responden' => 10,
            'ikm' => ['avg_skala_100' => 85, 'mutu' => ['huruf' => 'B', 'label' => 'Baik'], 'jenis' => 'IKM', 'jumlah_pertanyaan' => 9, 'jumlah_jawaban' => 90, 'sum_nilai' => 450, 'avg_skala_6' => 5, 'avg_skala_4' => 3.33],
            'ipkp' => null,
            'ipak' => null,
        ],
        'statistik' => [],
        'periode' => (object)['nama' => 'Test'],
        'jenis' => null,
        'tanggal' => now()->format('d F Y'),
    ]);
});
