<?php
namespace Tests\Feature\Dashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class DashboardTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_admin_bisa_akses_dashboard(): void
    {
        Sanctum::actingAs($this->createAdmin());
        $this->getJson('/api/admin/dashboard')->assertStatus(200);
    }

    public function test_operator_bisa_akses_dashboard(): void
    {
        Sanctum::actingAs($this->createOperator());
        $this->getJson('/api/operator/dashboard')->assertStatus(200);
    }
}
