<?php
namespace Tests\Feature\User;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class UserManagementTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_create_user_password_default(): void
    {
        Sanctum::actingAs($this->createSuperadmin());
        $nip = '198502022010011003';
        $this->postJson('/api/admin/users', [
            'nip' => $nip, 'name' => 'User Baru', 'role' => 'admin', 'is_active' => true,
        ])->assertStatus(201);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check(substr($nip, -8), User::where('nip', $nip)->first()->password));
    }

    public function test_delete_user_mutate_nip(): void
    {
        $superadmin = $this->createSuperadmin();
        $target = $this->createAdmin();
        $nipAsli = $target->nip;
        Sanctum::actingAs($superadmin);
        $this->deleteJson("/api/admin/users/{$target->id}")->assertStatus(200);
        $trashed = User::withTrashed()->find($target->id);
        $this->assertStringStartsWith($nipAsli . '_deleted_', $trashed->nip);
    }
}
