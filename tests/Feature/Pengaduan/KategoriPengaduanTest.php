<?php
namespace Tests\Feature\Pengaduan;
use App\Models\KategoriPengaduan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class KategoriPengaduanTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_create_kategori(): void
    {
        $bidang = $this->createBidang();
        Sanctum::actingAs($this->createAdmin());
        $this->postJson('/api/admin/kategori-pengaduan', [
            'nama_kategori' => 'Baru', 'urutan' => 1, 'bidang_id' => $bidang->id,
        ])->assertStatus(201);
    }
}
