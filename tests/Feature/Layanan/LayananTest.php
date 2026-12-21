<?php
namespace Tests\Feature\Layanan;
use App\Models\KategoriLayanan;
use App\Models\LayananInfo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class LayananTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_create_layanan(): void
    {
        $admin = $this->createAdmin();
        $kategori = KategoriLayanan::create(['nama_kategori' => 'Kat', 'urutan' => 1]);
        Sanctum::actingAs($admin);
        $this->postJson('/api/admin/layanan', [
            'kategori_layanan_id' => $kategori->id, 'judul' => 'Layanan', 'deskripsi' => 'D',
            'isi' => 'I', 'syarat' => ['A'], 'estimasi_waktu' => '1 Hari', 'status' => 'draft',
        ])->assertStatus(201);
    }
}
