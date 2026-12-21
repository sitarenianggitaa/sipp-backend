<?php

namespace Database\Seeders;

use App\Models\Bidang;
use Illuminate\Database\Seeder;

class BidangSeeder extends Seeder
{
    public function run(): void
    {
        $data = [
            [
                'id' => 'bd-1',
                'nama_bidang' => 'Bidang Penilaian Kinerja Aparatur dan Promosi',
                'deskripsi' => 'Menangani pengaduan terkait mutasi dan kenaikan pangkat',
            ],
            [
                'id' => 'bd-2',
                'nama_bidang' => 'Bidang Mutasi dan Penghargaan',
                'deskripsi' => 'Menangani pengaduan terkait pensiun dan kesejahteraan ASN',
            ],
            [
                'id' => 'bd-3',
                'nama_bidang' => 'Bidang Pengembangan Kompetensi Aparatur',
                'deskripsi' => 'Menangani pengaduan terkait diklat dan pengembangan karir',
            ],
            [
                'id' => 'bd-4',
                'nama_bidang' => 'Bidang Pengadaan Pemberhentian dan Informasi',
                'deskripsi' => 'Menangani pengaduan umum, SOP, dan pelayanan publik',
            ],
            [
                'id' => 'bd-5',
                'nama_bidang' => 'Sekretariat',
                'deskripsi' => 'Menangani pengaduan lainnya',
            ],
        ];

        foreach ($data as $b) {
            Bidang::updateOrCreate(['id' => $b['id']], $b);
        }
    }
}