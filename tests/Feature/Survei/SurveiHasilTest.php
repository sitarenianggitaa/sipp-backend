<?php
namespace Tests\Feature\Survei;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class SurveiHasilTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_hasil(): void
    {
        Sanctum::actingAs($this->createAdmin());
        $periode = $this->createPeriode();
        $this->getJson("/api/admin/survei/hasil?periode_id={$periode->id}")->assertStatus(200);
    }
}
