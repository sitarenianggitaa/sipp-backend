<?php
namespace Tests\Feature\Survei;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class SurveiPertanyaanTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_create_pertanyaan(): void
    {
        $periode = $this->createPeriode();
        Sanctum::actingAs($this->createAdmin());
        $this->postJson('/api/admin/survei/pertanyaan', [
            'periode_id' => $periode->id, 'teks_pertanyaan' => 'Baru?',
            'urutan' => 1, 'status' => true, 'dipakai_untuk' => ['IKM'],
        ])->assertStatus(201);
    }
}
