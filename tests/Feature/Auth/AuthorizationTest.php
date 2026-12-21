<?php
namespace Tests\Feature\Auth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    public function test_tanpa_token_401(): void
    {
        $this->getJson('/api/admin/users')->assertStatus(401);
    }

    public function test_admin_tidak_bisa_akses_manajemen_akun_403(): void
    {
        Sanctum::actingAs($this->createAdmin());
        $this->getJson('/api/admin/users')->assertStatus(403);
    }

    public function test_operator_tidak_bisa_akses_admin_403(): void
    {
        Sanctum::actingAs($this->createOperator());
        $this->getJson('/api/admin/pengaduan')->assertStatus(403);
    }
}
