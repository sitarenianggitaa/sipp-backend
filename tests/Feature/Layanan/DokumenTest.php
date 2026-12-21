<?php
namespace Tests\Feature\Layanan;
use App\Models\DokumenPelayanan;
use App\Models\KategoriLayanan;
use App\Models\LayananInfo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class DokumenTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake('public');
    }

    public function test_admin_bisa_upload_dokumen(): void
    {
        $admin = $this->createAdmin();
        $kategori = KategoriLayanan::create(['nama_kategori' => 'Kat', 'urutan' => 1]);
        $layanan = LayananInfo::create([
            'kategori_layanan_id' => $kategori->id, 'judul' => 'Layanan',
            'deskripsi' => 'D', 'isi' => 'I', 'syarat' => ['A'], 'estimasi_waktu' => '1 Hari',
            'status' => 'published', 'created_by' => $admin->id,
        ]);
        Sanctum::actingAs($admin);
        $file = UploadedFile::fake()->create('sop.pdf', 500, 'application/pdf');
        $this->post('/api/admin/dokumen', [
            'layanan_info_id' => $layanan->id, 'jenis' => 'SOP', 'file' => $file,
        ], ['Accept' => 'application/json'])->assertStatus(201);
    }
}
