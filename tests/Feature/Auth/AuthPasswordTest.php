<?php
namespace Tests\Feature\Auth;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class AuthPasswordTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_change_password_sukses(): void
    {
        $user = $this->createUser();
        $token = $this->postJson('/api/auth/login', [
            'nip' => $user->nip, 'password' => User::defaultPasswordFromNip($user->nip),
        ])->json('data.token');

        $this->withToken($token)->putJson('/api/auth/change-password', [
            'current_password' => User::defaultPasswordFromNip($user->nip),
            'password' => 'PasswordBaru123!',
            'password_confirmation' => 'PasswordBaru123!',
        ])->assertStatus(200);

        $this->assertTrue(Hash::check('PasswordBaru123!', $user->fresh()->password));
    }

    public function test_superadmin_reset_password(): void
    {
        $superadmin = $this->createSuperadmin();
        $target = $this->createUser();
        Sanctum::actingAs($superadmin);

        $this->postJson("/api/admin/users/{$target->id}/reset-password")->assertStatus(200);
        $this->assertTrue($target->fresh()->must_change_password);
    }
}
