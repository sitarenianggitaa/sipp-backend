<?php
namespace Tests\Feature\LogAktivitas;
use App\Models\LogAktivitas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class LogAktivitasTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_admin_bisa_list_log(): void
    {
        Sanctum::actingAs($this->createAdmin());
        $this->getJson('/api/admin/log-aktivitas')->assertStatus(200);
    }

    public function test_superadmin_bisa_hapus_log(): void
    {
        $superadmin = $this->createSuperadmin();
        Sanctum::actingAs($superadmin);
        $log = LogAktivitas::create([
            'admin_id' => null, 'admin_name' => 'G', 'admin_role' => 'g',
            'action' => 'auth.login.success', 'description' => 'T', 'data' => null,
        ]);
        $this->deleteJson("/api/admin/log-aktivitas/{$log->id}", ['reason' => 'Testing hapus'])->assertStatus(200);
        $this->assertSoftDeleted('log_aktivitas', ['id' => $log->id]);
    }
}
