<?php
namespace Tests\Feature\Portal;
use App\Models\PortalAplikasi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class PortalTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_create_portal(): void
    {
        Sanctum::actingAs($this->createAdmin());
        $this->postJson('/api/admin/portal', [
            'nama' => 'Baru', 'deskripsi_singkat' => 'D', 'url' => 'https://test.com',
            'urutan' => 10, 'status' => true,
        ])->assertStatus(201);
    }

    public function test_delete_mutate_nama_dan_urutan(): void
    {
        $admin = $this->createAdmin();
        $portal = PortalAplikasi::create([
            'nama' => 'Unik', 'deskripsi_singkat' => 'D', 'url' => 'https://test.com',
            'urutan' => 5, 'status' => true,
        ]);
        Sanctum::actingAs($admin);
        $this->deleteJson("/api/admin/portal/{$portal->id}")->assertStatus(200);
        $trashed = PortalAplikasi::withTrashed()->find($portal->id);
        $this->assertStringStartsWith('Unik _deleted_', $trashed->nama);
    }
}
