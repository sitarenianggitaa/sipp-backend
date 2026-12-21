<?php
namespace Tests\Feature\User;
use App\Models\Bidang;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class BidangTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_create_bidang(): void
    {
        Sanctum::actingAs($this->createSuperadmin());
        $this->postJson('/api/admin/bidang', [
            'nama_bidang' => 'Baru', 'deskripsi' => 'D',
        ])->assertStatus(201);
    }

    public function test_delete_mutate_nama(): void
    {
        Sanctum::actingAs($this->createSuperadmin());
        $bidang = Bidang::create(['nama_bidang' => 'Unik', 'deskripsi' => 'D']);
        $this->deleteJson("/api/admin/bidang/{$bidang->id}")->assertStatus(200);
        $trashed = Bidang::withTrashed()->find($bidang->id);
        $this->assertStringStartsWith('Unik _deleted_', $trashed->nama_bidang);
    }
}
