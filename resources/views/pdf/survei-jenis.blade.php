{{--
 Template PDF Laporan Hasil Survei (IKM/IPKP/IPAK).

 Variabel dari SurveiExportController@pdf:
 $jenis, $periode, $bulan, $responden, $pertanyaan, $statistik,
 $indeks, $demografi, $kepala_badan, $kop_surat, $logo_bkpsdm,
 $logo_bsre, $logo_bsre_pudar, $dicetak_pada.
--}}

<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Laporan Hasil Survei {{ $jenis }}</title>

    <style>
        /* Margin ±3 cm di semua sisi. Jangan tambahkan "html { margin:0 }"
           karena akan membatalkan @page pada DomPDF. */
        @page { margin: 85pt; }

        body {
            margin: 0; padding: 0;
            font-family: 'Bookman Old Style', 'Bookman', serif;
            font-size: 10pt;
            line-height: 1.4;
            color: #000;
        }

        .judul    { text-align: center; font-size: 12pt; font-weight: bold; margin: 0 0 3px; }
        .subjudul { text-align: center; font-size: 9.5pt; margin-bottom: 12px; }

        h3 {
            font-size: 10pt; font-weight: bold;
            margin: 12px 0 6px; padding: 5px 8px;
            background: #e5e7eb; border-left: 4px solid #000;
            line-height: 1.3;
        }
        h4 { font-size: 9.5pt; margin: 8px 0 4px; line-height: 1.3; }

        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 8.5pt; line-height: 1.25; }
        th { background: #d1d5db; padding: 4px 3px; text-align: center; font-weight: bold; border: 1px solid #000; }
        td { padding: 3px 4px; border: 1px solid #000; vertical-align: top; }
        tr { page-break-inside: avoid; }
        tr:nth-child(even) td { background: #f9fafb; }

        .text-center { text-align: center; }
        .text-right  { text-align: right; }
        .fw-bold     { font-weight: bold; }
        .bg-blue     { background: #e5e7eb; }

        .summary-box { border: 2px solid #000; padding: 10px 14px; background: #f9fafb; margin-top: 12px; }
        .summary-box table { margin: 0; font-size: 10pt; }
        .summary-box td    { border: none; padding: 3px 5px; background: transparent; }
        .summary-box .value { font-weight: bold; text-align: right; }

        .page-break  { page-break-before: always; }
        .catatan-box { background: #fef3c7; border-left: 3px solid #f59e0b; padding: 6px 10px; margin-top: 8px; font-size: 9pt; }

        /* Kop sengaja ditarik ke atas (margin negatif) agar menembus area
           margin @page dan mendekati tepi kertas. */
        .kop-image { margin-top: -70pt; margin-bottom: 10px; text-align: center; }
        .kop-image img { width: 100%; max-height: 4cm; }

        /* Demografi dipadatkan agar muat satu halaman bersama kotak TTE. */
        .demo { margin-bottom: 8px; font-size: 8pt; line-height: 1.15; }
        .demo td, .demo th { padding: 1.5px 4px; }

        /* Footer BSrE diposisikan absolut ke dasar kertas halaman TTE. */
        .page-footer { position: absolute; left: 0; right: 0; bottom: -70pt; }
        .bsre-table { width: auto; margin: 0 auto; border-collapse: collapse; }
        .bsre-table td { border: 0; background: transparent; padding: 0 3mm 0 0; vertical-align: middle; }
        .bsre-text { font-family: Arial, sans-serif; font-size: 9pt; line-height: 1.35; color: #333; text-align: center; }

        /* Kotak TTE bersarang untuk menghasilkan border tunggal yang rapi. */
        .tte-wrapper { margin-top: 8mm; page-break-inside: avoid; }

        .tte-box   { width: 80mm; margin-left: auto; border: 1px solid #000; padding: 1.2mm; }
        .tte-box-in { border: 1px solid #000; padding: 3mm; }
        .tte-inner { width: 100%; margin: 0; border-collapse: collapse; font-size: 7pt; line-height: 1.3; }
        .tte-inner td { border: 0; background: transparent; padding: 0.05mm; vertical-align: middle; text-align: center; }
        .tte-nama { font-weight: bold; text-decoration: underline; font-size: 8pt; margin: 3mm 0 1mm; }
        .tte-bold { font-weight: bold; }
    </style>
</head>
<body>

@php
    $isIkm = strtoupper($jenis) === 'IKM';
    $bulanLabel = !empty($bulan)
        ? \Carbon\Carbon::parse($bulan . '-01')->locale('id')->translatedFormat('F Y')
        : null;
@endphp

{{-- Kop surat instansi --}}
@if(!empty($kop_surat))
<div class="kop-image">
    <img src="{{ $kop_surat }}" alt="Kop Surat">
</div>
@endif

{{-- Judul laporan dan info periode / bulan --}}
<div class="judul">LAPORAN HASIL SURVEI {{ $jenis }}</div>
<div class="subjudul">
    Periode: {{ $periode->nama }} ·
    {{ $periode->tanggal_mulai?->format('d/m/Y') }} – {{ $periode->tanggal_selesai?->format('d/m/Y') }}
    @if($bulanLabel)
        · Bulan: {{ $bulanLabel }}
    @endif
</div>

<h3>A. JAWABAN RESPONDEN</h3>

@if(count($responden) === 0)
    <p class="text-center" style="padding: 20px;">Belum ada responden.</p>
@else

{{-- A.1 Identitas responden --}}
<h4>A.1 Identitas Responden</h4>
<table style="font-size: 6.5pt; line-height: 1.15;">
    <thead>
        <tr>
            <th width="3%">No</th>
            <th width="12%">Nama</th>
            <th width="10%">No HP</th>
            <th width="3%">JK</th>
            <th width="5%">Umur</th>
            <th width="11%">Pendidikan</th>
            <th width="10%">Pekerjaan</th>
            <th width="9%">Tgl Layanan</th>
            <th width="9%">Disabilitas</th>
            <th width="13%">Jenis Layanan</th>
            <th width="15%">Waktu Mengisi</th>
        </tr>
    </thead>
    <tbody>
        @foreach($responden as $r)
        <tr>
            <td class="text-center">{{ $r['no'] }}</td>
            <td>{{ $r['nama'] }}</td>
            <td class="text-center">{{ $r['no_hp'] ?? '-' }}</td>
            <td class="text-center">{{ $r['jenis_kelamin'] }}</td>
            <td class="text-center">{{ $r['umur'] }}</td>
            <td>{{ $r['pendidikan'] }}</td>
            <td>{{ $r['pekerjaan'] ?? '-' }}</td>
            <td class="text-center">{{ $r['tanggal_menerima_layanan'] ?? '-' }}</td>
            <td>
                @if($r['is_disabilitas'])
                    Ya{{ $r['jenis_disabilitas'] ? ' - ' . $r['jenis_disabilitas'] : '' }}
                @else
                    Tidak
                @endif
            </td>
            <td>{{ $r['jenis_layanan'] }}</td>
            <td class="text-center">{{ $r['submitted_at'] ?? '-' }}</td>
        </tr>
        @endforeach
    </tbody>
</table>

{{-- A.2 Matriks jawaban responden per pertanyaan (P1..Pn) --}}
<h4>A.2 Jawaban per Pertanyaan</h4>
<table style="font-size: 8.5pt; line-height: 1.25;">
    <thead>
        <tr>
            <th width="3%">No</th>
            <th width="22%">Nama</th>
            @foreach($pertanyaan as $p)
                <th width="5%">P{{ $loop->iteration }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach($responden as $r)
        <tr>
            <td class="text-center">{{ $r['no'] }}</td>
            <td>{{ $r['nama'] }}</td>
            @foreach($r['nilai'] as $n)
                <td class="text-center">{{ $n }}</td>
            @endforeach
        </tr>
        @endforeach
    </tbody>
</table>

{{-- A.3 Saran responden (hanya yang terisi) --}}
@php
    $saranList = array_values(array_filter(
        $responden,
        fn ($r) => trim((string) ($r['saran'] ?? '')) !== ''
    ));
@endphp
@if(count($saranList) > 0)
<h4>A.3 Saran Responden</h4>
<table style="font-size: 9pt; line-height: 1.3;">
    <thead>
        <tr>
            <th width="4%">No</th>
            <th width="22%">Nama</th>
            <th>Saran</th>
        </tr>
    </thead>
    <tbody>
        @foreach($saranList as $r)
        <tr>
            <td class="text-center">{{ $r['no'] }}</td>
            <td>{{ $r['nama'] }}</td>
            <td>{{ $r['saran'] }}</td>
        </tr>
        @endforeach
    </tbody>
</table>
@endif

@endif

{{-- Catatan konversi skala 6 → 4 khusus IKM --}}
@if($isIkm && count($responden) > 0)
<div class="catatan-box">
    <strong>Catatan:</strong> Nilai jawaban responden pada kolom P1–P{{ count($pertanyaan) }}
    sudah dikonversi dari skala 6 (input form asli) ke <strong>skala 4</strong> dengan pembulatan.
    Rata-rata IKM dihitung berdasarkan nilai skala 4 ini (Avg Skala 4 × 25 = Skala 100).
</div>
@endif

{{-- B. Perhitungan distribusi & indeks per pertanyaan (skala 4 untuk IKM,
     skala 6 & 4 untuk IPKP/IPAK) --}}
<div class="page-break"></div>
<h3>B. PERHITUNGAN PER PERTANYAAN</h3>

@if($isIkm)
    <table style="font-size: 8pt; line-height: 1.2;">
        <thead>
            <tr>
                <th rowspan="2" width="4%">No</th>
                <th rowspan="2" width="38%">Pertanyaan</th>
                <th colspan="4">Jumlah Pemilih per Skala</th>
                <th rowspan="2" width="9%">Total</th>
                <th rowspan="2" width="12%">Skala × Pemilih</th>
                <th rowspan="2" width="13%">Indeks Skala 4</th>
            </tr>
            <tr>
                @foreach([4,3,2,1] as $s)
                    <th width="6%">{{ $s }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($statistik as $idx => $p)
            <tr>
                <td class="text-center">{{ $idx + 1 }}</td>
                <td>{{ $p['teks_pertanyaan'] }}</td>
                @foreach([4,3,2,1] as $s)
                    @php $j = $p['distribusi'][$s] ?? 0; @endphp
                    <td class="text-center">{{ $j > 0 ? $j : '-' }}</td>
                @endforeach
                <td class="text-center">{{ $p['total'] }}</td>
                <td class="text-center">{{ $p['sum_axb'] }}</td>
                <td class="text-center fw-bold">{{ $p['avg_skala_4'] }}</td>
            </tr>
            @endforeach
            <tr class="fw-bold bg-blue">
                <td colspan="8" class="text-right">RATA-RATA INDEKS IKM</td>
                <td class="text-center">{{ $indeks['avg_skala_4'] }}</td>
            </tr>
            <tr class="fw-bold bg-blue">
                <td colspan="8" class="text-right">MUTU PELAYANAN</td>
                <td class="text-center">{{ $indeks['mutu']['huruf'] }} - {{ $indeks['mutu']['label'] }}</td>
            </tr>
        </tbody>
    </table>
@else
    <table style="font-size: 7.5pt; line-height: 1.15;">
        <thead>
            <tr>
                <th rowspan="2" width="4%">No</th>
                <th rowspan="2" width="28%">Pertanyaan</th>
                <th colspan="6">Jumlah Pemilih per Skala</th>
                <th rowspan="2" width="8%">Total</th>
                <th rowspan="2" width="9%">Skala × Pemilih</th>
                <th colspan="2">Indeks Rata-rata</th>
            </tr>
            <tr>
                @foreach([6,5,4,3,2,1] as $s)
                    <th width="5%">{{ $s }}</th>
                @endforeach
                <th width="10%">Skala 6</th>
                <th width="10%">Skala 4</th>
            </tr>
        </thead>
        <tbody>
            @foreach($statistik as $idx => $p)
            <tr>
                <td class="text-center">{{ $idx + 1 }}</td>
                <td>{{ $p['teks_pertanyaan'] }}</td>
                @foreach([6,5,4,3,2,1] as $s)
                    @php $j = $p['distribusi'][$s] ?? 0; @endphp
                    <td class="text-center">{{ $j > 0 ? $j : '-' }}</td>
                @endforeach
                <td class="text-center">{{ $p['total'] }}</td>
                <td class="text-center">{{ $p['sum_axb'] }}</td>
                <td class="text-center fw-bold">{{ $p['avg_skala_6'] }}</td>
                <td class="text-center fw-bold">{{ $p['avg_skala_4'] }}</td>
            </tr>
            @endforeach
            <tr class="fw-bold bg-blue">
                <td colspan="10" class="text-right">RATA-RATA INDEKS {{ $jenis }}</td>
                <td class="text-center">{{ $indeks['avg_skala_6'] }}</td>
                <td class="text-center">{{ $indeks['avg_skala_4'] }}</td>
            </tr>
            <tr class="fw-bold bg-blue">
                <td colspan="10" class="text-right">MUTU PELAYANAN</td>
                <td colspan="2" class="text-center">{{ $indeks['mutu']['huruf'] }} - {{ $indeks['mutu']['label'] }}</td>
            </tr>
        </tbody>
    </table>
@endif

{{-- C. Rangkuman indeks per pertanyaan (kolom pertanyaan dilebarkan) --}}
<div class="page-break"></div>
<h3>C. RANGKUMAN INDEKS PER PERTANYAAN</h3>

@if($isIkm)
    <table style="font-size: 8pt; line-height: 1.2;">
        <thead>
            <tr>
                <th style="width: 5%;">No</th>
                <th style="width: 63%;">Pertanyaan</th>
                <th style="width: 10%; font-size: 7pt;">Sum (Skala 4)</th>
                <th style="width: 11%; font-size: 7pt;">Avg Skala 4</th>
                <th style="width: 11%; font-size: 7pt;">Avg Skala 100</th>
            </tr>
        </thead>
        <tbody>
            @foreach($statistik as $idx => $p)
            <tr>
                <td class="text-center" style="font-size: 7.5pt;">{{ $idx + 1 }}</td>
                <td>{{ $p['teks_pertanyaan'] }}</td>
                <td class="text-center" style="font-size: 7.5pt;">{{ $p['sum_axb'] }}</td>
                <td class="text-center" style="font-size: 7.5pt;">{{ $p['avg_skala_4'] }}</td>
                <td class="text-center fw-bold" style="font-size: 7.5pt;">{{ $p['avg_skala_100'] }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
@else
    <table style="font-size: 8pt; line-height: 1.2;">
        <thead>
            <tr>
                <th style="width: 5%;">No</th>
                <th style="width: 53%;">Pertanyaan</th>
                <th style="width: 8%;  font-size: 7pt;">Sum</th>
                <th style="width: 11%; font-size: 7pt;">Avg Skala 6</th>
                <th style="width: 11%; font-size: 7pt;">Avg Skala 4</th>
                <th style="width: 12%; font-size: 7pt;">Avg Skala 100</th>
            </tr>
        </thead>
        <tbody>
            @foreach($statistik as $idx => $p)
            <tr>
                <td class="text-center" style="font-size: 7.5pt;">{{ $idx + 1 }}</td>
                <td>{{ $p['teks_pertanyaan'] }}</td>
                <td class="text-center" style="font-size: 7.5pt;">{{ $p['sum_axb'] }}</td>
                <td class="text-center" style="font-size: 7.5pt;">{{ $p['avg_skala_6'] }}</td>
                <td class="text-center" style="font-size: 7.5pt;">{{ $p['avg_skala_4'] }}</td>
                <td class="text-center fw-bold" style="font-size: 7.5pt;">{{ $p['avg_skala_100'] }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
@endif

{{-- D. Ringkasan indeks akhir --}}
<h3>D. INDEKS AKHIR {{ $jenis }}</h3>

<div class="summary-box">
    <table>
        <tr>
            <td width="50%">Jumlah Pertanyaan</td>
            <td class="value" width="50%">{{ $indeks['jumlah_pertanyaan'] }}</td>
        </tr>
        <tr>
            <td>Jumlah Jawaban</td>
            <td class="value">{{ $indeks['jumlah_jawaban'] }}</td>
        </tr>
        @if($isIkm)
            <tr>
                <td>Rata-rata Skala 4</td>
                <td class="value">{{ $indeks['avg_skala_4'] }}</td>
            </tr>
        @else
            <tr>
                <td>Rata-rata Skala 6</td>
                <td class="value">{{ $indeks['avg_skala_6'] }}</td>
            </tr>
            <tr>
                <td>Rata-rata Skala 4</td>
                <td class="value">{{ $indeks['avg_skala_4'] }}</td>
            </tr>
        @endif
        <tr>
            <td>Rata-rata Skala 100</td>
            <td class="value highlight">{{ $indeks['avg_skala_100'] }}</td>
        </tr>
        <tr>
            <td>Mutu Pelayanan</td>
            <td class="value highlight">
                {{ $indeks['mutu']['huruf'] }} - {{ $indeks['mutu']['label'] }}
            </td>
        </tr>
    </table>
</div>

{{-- E. Demografi responden (dipadatkan agar muat bersama TTE) --}}
<div class="page-break"></div>
<h3>E. DEMOGRAFI RESPONDEN</h3>

@php
    $totalResp = (int) $demografi['total_responden'];
    $grupDemografi = [
        'JENIS KELAMIN' => [
            'Laki-laki' => $demografi['jenis_kelamin']['L'] ?? 0,
            'Perempuan' => $demografi['jenis_kelamin']['P'] ?? 0,
        ],
        'PENDIDIKAN' => [
            'Tidak sekolah'  => $demografi['pendidikan']['Tidak sekolah']  ?? 0,
            'SD/Sederajat'   => $demografi['pendidikan']['SD/Sederajat']   ?? 0,
            'SMP/Sederajat'  => $demografi['pendidikan']['SMP/Sederajat']  ?? 0,
            'SMA/Sederajat'  => $demografi['pendidikan']['SMA/Sederajat']  ?? 0,
            'D1/D2/D3'       => $demografi['pendidikan']['D1/D2/D3']       ?? 0,
            'D4/S1'          => $demografi['pendidikan']['D4/S1']          ?? 0,
            'S2'             => $demografi['pendidikan']['S2']             ?? 0,
            'S3'             => $demografi['pendidikan']['S3']             ?? 0,
        ],
        'UMUR' => [
            '20-35 Tahun' => $demografi['umur']['20-35'] ?? 0,
            '36-50 Tahun' => $demografi['umur']['36-50'] ?? 0,
            '51-65 Tahun' => $demografi['umur']['51-65'] ?? 0,
        ],
        'PEKERJAAN' => [
            'ASN'                     => $demografi['pekerjaan']['ASN']                     ?? 0,
            'TNI'                     => $demografi['pekerjaan']['TNI']                     ?? 0,
            'POLRI'                   => $demografi['pekerjaan']['POLRI']                   ?? 0,
            'Swasta'                  => $demografi['pekerjaan']['Swasta']                  ?? 0,
            'Wirausaha'               => $demografi['pekerjaan']['Wirausaha']               ?? 0,
            'Petani/Nelayan'          => $demografi['pekerjaan']['Petani/Nelayan']          ?? 0,
            'Pelajar/Mahasiswa'       => $demografi['pekerjaan']['Pelajar/Mahasiswa']       ?? 0,
            'Pensiunan'               => $demografi['pekerjaan']['Pensiunan']               ?? 0,
            'Ibu Rumah Tangga'        => $demografi['pekerjaan']['Ibu Rumah Tangga']        ?? 0,
            'Pekerja Lepas/Freelance' => $demografi['pekerjaan']['Pekerja Lepas/Freelance'] ?? 0,
            'Lainnya'                 => $demografi['pekerjaan']['Lainnya']                 ?? 0,
        ],
        'DISABILITAS' => [
            'Ya'    => $demografi['disabilitas']['ya']    ?? 0,
            'Tidak' => $demografi['disabilitas']['tidak'] ?? 0,
        ],
        'JENIS DISABILITAS' => [
            'Fisik'       => $demografi['jenis_disabilitas']['Fisik']       ?? 0,
            'Mental'      => $demografi['jenis_disabilitas']['Mental']      ?? 0,
            'Intelektual' => $demografi['jenis_disabilitas']['Intelektual'] ?? 0,
            'Sensorik'    => $demografi['jenis_disabilitas']['Sensorik']    ?? 0,
        ],
    ];
    $pct = fn($n) => $totalResp > 0
        ? number_format($n / $totalResp * 100, 1, ',', '.') . '%'
        : '0,0%';
@endphp

<table class="demo">
    <thead>
        <tr>
            <th style="width: 50%; text-align: left; padding-left: 10px;">Keterangan</th>
            <th style="width: 25%;">Jumlah</th>
            <th style="width: 25%;">Persentase</th>
        </tr>
    </thead>
    <tbody>
        @foreach($grupDemografi as $label => $items)
            @php $subtotal = array_sum($items); @endphp
            <tr>
                <td colspan="3" class="fw-bold bg-blue" style="padding-left: 10px;">{{ $label }}</td>
            </tr>
            @foreach($items as $ket => $jml)
            <tr>
                <td style="padding-left: 20px;">{{ $ket }}</td>
                <td class="text-center">{{ $jml }}</td>
                <td class="text-center">{{ $pct($jml) }}</td>
            </tr>
            @endforeach
            <tr class="fw-bold">
                <td style="padding-left: 20px;">Total</td>
                <td class="text-center">{{ $subtotal }}</td>
                <td class="text-center">{{ $pct($subtotal) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<div style="font-size: 8pt;">Dicetak pada: {{ $dicetak_pada }}</div>

{{-- Kotak TTE: satu border, watermark BSrE pudar, nama & NIP kepala badan --}}
<div class="tte-wrapper">
    <div class="tte-box">
        <div class="tte-box-in">
            <table class="tte-inner">
                <tr>
                    @if(!empty($logo_bkpsdm))
                    <td style="width: 26mm;">
                        <img src="{{ $logo_bkpsdm }}" style="width: 24mm; height: auto;" alt="Logo Instansi">
                    </td>
                    @endif
                    <td @if(!empty($logo_bsre_pudar))
                            style="background-image: url('{{ $logo_bsre_pudar }}'); background-position: center center; background-repeat: no-repeat; background-size: 34mm auto;"
                        @endif>
                        <div>Ditandatangani secara elektronik oleh</div>
                        <div class="tte-bold">{{ $kepala_badan['jabatan'] }}</div>
                        <div class="tte-nama">{{ $kepala_badan['nama'] }}</div>
                        <div class="tte-bold">{{ $kepala_badan['pangkat'] }}</div>
                        <div class="tte-bold">NIP. {{ $kepala_badan['nip'] }}</div>
                    </td>
                </tr>
            </table>
        </div>
    </div>
</div>

{{-- Footer BSrE: menempel di dasar halaman TTE --}}
<div class="page-footer">
    <table class="bsre-table">
        <tr>
            @if(!empty($logo_bsre))
            <td style="width: 19mm;">
                <img src="{{ $logo_bsre }}" style="width: 18mm; height: auto;" alt="BSrE">
            </td>
            @endif
            <td class="bsre-text">
                Dokumen ini telah ditandatangani secara elektronik<br>
                menggunakan sertifikat elektronik yang diterbitkan oleh BSrE
            </td>
        </tr>
    </table>
</div>

</body>
</html>
</body>
</html>