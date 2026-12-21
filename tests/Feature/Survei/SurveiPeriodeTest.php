<?php
namespace Tests\Feature\Survei;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class SurveiPeriodeTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_setup_tahun_buat_4_periode(): void
    {
        Sanctum::actingAs($this->createAdmin());
        $response = $this->postJson('/api/admin/survei/periode/setup-tahun', ['tahun' => 2075]);
        $response->assertStatus(201);
        $this->assertCount(4, $response->json('data'));
    }
}
