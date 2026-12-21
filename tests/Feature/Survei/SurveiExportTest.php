<?php
namespace Tests\Feature\Survei;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class SurveiExportTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_export_preview(): void
    {
        Sanctum::actingAs($this->createAdmin());
        $periode = $this->createPeriode();
        $this->getJson("/api/admin/survei/export/preview?periode_id={$periode->id}&jenis=IKM")
            ->assertStatus(200);
    }
}
