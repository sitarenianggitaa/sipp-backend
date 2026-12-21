<?php
namespace Tests\Feature\Pengaduan;
use App\Models\Pengaduan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class PengaduanAdminTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_admin_bisa_forward(): void
    {
        $bidang = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);
        $operator = $this->createOperator($bidang);
        $admin = $this->createAdmin();
        $pengaduan = Pengaduan::create([
            'kode_tiket' => 'PGD-20261116-AAAA', 'kategori_id' => $kategori->id,
            'isi_pengaduan' => 'Test minimal 20 karakter', 'status' => 'baru',
        ]);
        Sanctum::actingAs($admin);
        $this->postJson("/api/admin/pengaduan/{$pengaduan->id}/forward", [
            'operator_id' => $operator->id,
        ])->assertStatus(200);
    }
}
