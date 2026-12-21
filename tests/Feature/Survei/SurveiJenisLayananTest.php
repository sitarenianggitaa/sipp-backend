<?php
namespace Tests\Feature\Survei;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class SurveiJenisLayananTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_create_jenis(): void
    {
        Sanctum::actingAs($this->createAdmin());
        $this->postJson('/api/admin/survei/jenis-layanan', [
            'nama_jenis' => 'Uji Coba', 'urutan' => 99, 'status' => true,
        ])->assertStatus(201);
    }
}
