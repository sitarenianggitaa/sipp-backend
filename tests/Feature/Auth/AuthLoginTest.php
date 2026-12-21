<?php
namespace Tests\Feature\Auth;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class AuthLoginTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_login_sukses(): void
    {
        $user = $this->createUser();
        $response = $this->postJson('/api/auth/login', [
            'nip' => $user->nip,
            'password' => User::defaultPasswordFromNip($user->nip),
        ]);
        $response->assertStatus(200)->assertJsonPath('data.user.nip', $user->nip);
    }

    public function test_login_gagal_nip_salah(): void
    {
        $this->postJson('/api/auth/login', [
            'nip' => '199999999999999999', 'password' => 'x',
        ])->assertStatus(422);
    }

        public function test_login_akun_nonaktif_403(): void
    {
        $user = $this->createUser(['is_active' => false]);
        $this->postJson('/api/auth/login', [
            'nip' => $user->nip, 
            'password' => User::defaultPasswordFromNip($user->nip),
        ])->assertStatus(403);
    }
}
