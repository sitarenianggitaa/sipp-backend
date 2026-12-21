{{--
 Template PDF Laporan Pengaduan (per periode / bulan / bidang).

 Variabel dari PengaduanExportController@pdf:
 $judul, $subjudul, $rows, $kepala_badan, $kop_surat, $logo_bkpsdm,
 $logo_bsre, $logo_bsre_pudar, $dicetak_pada.
--}}

<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $judul }}</title>
    <style>
        /* Margin ±3 cm di semua sisi (folio portrait). */
        @page { margin: 85pt; }

        body {
            margin: 0; padding: 0;
            font-family: 'Bookman Old Style', 'Bookman', serif;
            font-size: 11pt;
            line-height: 1.3;
            color: #000;
        }

        .judul    { text-align: center; font-size: 14pt; font-weight: bold; margin: 0 0 5px; }
        .subjudul { text-align: center; font-size: 10.5pt; margin-bottom: 14px; }

        /* Kop ditarik ke atas (margin negatif) agar menembus area margin @page. */
        .kop-image { margin-top: -70pt; margin-bottom: 10px; text-align: center; }
        .kop-image img { width: 100%; max-height: 4cm; } 

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9pt;
            line-height: 1.3;
        }

        /* thead/tfoot berulang otomatis di setiap halaman saat tabel panjang. */
        thead { display: table-header-group; }
        tfoot { display: table-footer-group; }

        th {
            background: #d1d5db;
            padding: 6px 4px;
            text-align: center;
            font-weight: bold;
            border: 1px solid #000;
            vertical-align: middle;
        }

        td {
            padding: 4px 5px;
            border: 1px solid #000;
            vertical-align: top;
            word-wrap: break-word;
        }

        tr:nth-child(even) td { background: #f9fafb; }
        tr { page-break-inside: avoid; }

        .text-center { text-align: center; }
        .fw-bold     { font-weight: bold; }
        .nowrap      { white-space: nowrap; }

        .small { font-size: 9.5pt; font-style: italic; margin-top: 12px; }

        .empty {
            text-align: center;
            padding: 30px;
            font-style: italic;
            color: #555;
        }

        /* Kotak TTE bersarang untuk menghasilkan border tunggal yang rapi. */
        .tte-wrapper { margin-top: 8mm; page-break-inside: avoid; }

        .tte-box    { width: 70mm; margin-left: auto; border: 1px solid #000; padding: 1mm; }
        .tte-box-in { border: 1px solid #000; padding: 2mm; }
        .tte-inner  { width: 100%; margin: 0; border-collapse: collapse; font-size: 7.5pt; line-height: 1.3; }
        .tte-inner td { border: 0; background: transparent; padding: 0.05mm; vertical-align: middle; text-align: center; }
        .tte-nama  { font-weight: bold; text-decoration: underline; font-size: 8.5pt; margin: 2mm 0 0.5mm; }
        .tte-bold  { font-weight: bold; }

        /* Footer BSrE diposisikan absolut ke dasar kertas halaman TTE. */
        .page-footer { position: absolute; left: 0; right: 0; bottom: -70pt; }
        .bsre-table { width: auto; margin: 0 auto; border-collapse: collapse; }
        .bsre-table td { border: 0; background: transparent; padding: 0 3mm 0 0; vertical-align: middle; }
        .bsre-text { font-family: Arial, sans-serif; font-size: 9pt; line-height: 1.3; color: #333; text-align: left; }
    </style>
</head>
<body>

{{-- Kop surat: pakai base64 dari controller, fallback ke file lokal jika kosong. --}}
@php
    $kopSource = $kop_surat ?? null;
    if (empty($kopSource) && file_exists(public_path('images/kop-surat.jpg'))) {
        $kopSource = 'data:image/png;base64,' . base64_encode(file_get_contents(public_path('images/kop-surat.jpg')));
    }
@endphp

@if($kopSource)
<div class="kop-image">
    <img src="{{ $kopSource }}" alt="Kop Surat">
</div>
@endif

{{-- Judul dan subjudul laporan (berisi info filter periode/bulan/bidang). --}}
<div class="judul">{{ $judul }}</div>
<div class="subjudul">{{ $subjudul }}</div>

{{-- Tabel utama pengaduan; thead berulang otomatis tiap halaman. --}}
@if(count($rows) === 0)
    <div class="empty">Belum ada data pengaduan untuk filter yang dipilih.</div>
@else
<table>
    <thead>
        <tr>
            <th style="width:3%">No</th>
            <th style="width:7%">Tanggal Penerimaan Aduan</th>
            <th style="width:8%">Kode Tiket</th>
            <th style="width:10%">Bidang yang Menindaklanjuti</th>
            <th style="width:10%">Kategori Pengaduan</th>
            <th style="width:18%">Uraian Pengaduan</th>
            <th style="width:7%">Tanggal Ditindaklanjuti</th>
            <th style="width:18%">Uraian Tindak Lanjut</th>
            <th style="width:9%">Status Penutupan</th>
            <th style="width:10%">Keterangan</th>
        </tr>
    </thead>
    <tbody>
        @foreach($rows as $r)
        <tr>
            <td class="text-center">{{ $r['no'] }}</td>
            <td class="text-center nowrap">{{ $r['tanggal_penerimaan'] }}</td>
            <td class="text-center nowrap">{{ $r['kode_tiket'] }}</td>
            <td>{{ $r['bidang'] }}</td>
            <td>{{ $r['kategori'] }}</td>
            <td>{{ $r['uraian_pengaduan'] }}</td>
            <td class="text-center nowrap">{{ $r['tanggal_tindak_lanjut'] }}</td>
            <td>{{ $r['uraian_tindak_lanjut'] }}</td>
            <td class="text-center">{{ $r['close_type'] }}</td>
            <td class="text-center">{{ $r['keterangan'] }}</td>
        </tr>
        @endforeach
    </tbody>
</table>
@endif

<div class="small">
    Dicetak pada: {{ $dicetak_pada }}
</div>

{{-- Kotak TTE: satu border, watermark BSrE pudar, nama & NIP kepala badan. --}}
<div class="tte-wrapper">
    <div class="tte-box">
        <div class="tte-box-in">
            <table class="tte-inner">
                <tr>
                    @if(!empty($logo_bkpsdm))
                    <td style="width: 19mm;">
                        <img src="{{ $logo_bkpsdm }}" style="width: 18mm; height: auto;" alt="Logo Instansi">
                    </td>
                    @endif
                    <td @if(!empty($logo_bsre_pudar))
                            style="background-image: url('{{ $logo_bsre_pudar }}'); background-position: center center; background-repeat: no-repeat; background-size: 26mm auto;"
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

{{-- Footer BSrE: menempel di dasar halaman tanda tangan. --}}
<div class="page-footer">
    <table class="bsre-table">
        <tr>
            @if(!empty($logo_bsre))
            <td style="width: 18mm;">
                <img src="{{ $logo_bsre }}" style="width: 16mm; height: auto;" alt="BSrE">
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