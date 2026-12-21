<?php
namespace Tests\Feature\Pengaduan;
use App\Models\Pengaduan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class PengaduanOperatorTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_operator_bisa_balas(): void
    {
        $bidang = $this->createBidang();
        $kategori = $this->createKategoriPengaduan($bidang);
        $operator = $this->createOperator($bidang);
        $pengaduan = Pengaduan::create([
            'kode_tiket' => 'PGD-20261116-CCCC', 'kategori_id' => $kategori->id,
            'isi_pengaduan' => 'Test minimal 20 karakter', 'status' => 'baru_diteruskan',
            'operator_id' => $operator->id, 'bidang_id' => $bidang->id,
        ]);
        Sanctum::actingAs($operator);
        $this->postJson("/api/operator/pengaduan/{$pengaduan->id}/balas", [
            'isi_balasan' => 'Terima kasih',
        ])->assertStatus(201);
    }
}
