<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

/**
 * Test rate limiting manual di AuthController::login() dan
 * SurveiPublikController::form() (check_duplicate).
 *
 * Strategi isolasi: Cache::flush() di setUp/tearDown karena RateLimiter
 * memakai cache sebagai backend counter. Tanpa flush, counter dari test
 * sebelumnya bisa membuat test berikutnya langsung 429.
 *
 * Catatan: ThrottleRequests middleware TIDAK di-disable — tapi route
 * login tidak memakai throttle middleware (rate limit manual), sedangkan
 * route form memakai throttle:600,1 (jauh di atas 11 percobaan), jadi
 * middleware route tidak mengganggu test ini.
 */
class RateLimiterTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Cache::flush();
        parent::tearDown();
    }

    // ============ LOGIN: PER IP (30/menit) ============

    public function test_login_per_ip_dibatasi_30_per_menit(): void
    {
        // 30 percobaan dengan NIP BERBEDA dari IP yang sama → semua 422
        // (NIP berbeda agar tidak kena limit per-NIP lebih dulu)
        for ($i = 1; $i <= 30; $i++) {
            $nip = '000000000000000' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);
            $this->postJson('/api/auth/login', [
                'nip'      => $nip,
                'password' => 'salah',
            ])->assertStatus(422);
        }

        // Percobaan ke-31 → 429
        $response = $this->postJson('/api/auth/login', [
            'nip'      => '000000000000000999',
            'password' => 'salah',
        ])->assertStatus(429);

        $response->assertJsonStructure(['message', 'retry_after']);
        $this->assertNotNull($response->headers->get('Retry-After'));
        $this->assertMatchesRegularExpression('/IP/i', $response->json('message'));
    }

    // ============ LOGIN: PER NIP+IP (5/menit) ============

    public function test_login_per_nip_dibatasi_5_per_menit(): void
    {
        $nip = '999999999999999999'; // NIP tidak ada di DB

        // 5 percobaan dengan NIP SAMA → semua 422
        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/api/auth/login', [
                'nip'      => $nip,
                'password' => 'salah',
            ])->assertStatus(422);
        }

        // Percobaan ke-6 → 429
        $response = $this->postJson('/api/auth/login', [
            'nip'      => $nip,
            'password' => 'salah',
        ])->assertStatus(429);

        $response->assertJsonStructure(['message', 'retry_after']);
        $this->assertMatchesRegularExpression('/NIP/i', $response->json('message'));
    }

    public function test_login_nip_lain_tidak_terpengaruh_limit_nip_sebelumnya(): void
    {
        $nip1 = '999999999999999991';
        $nip2 = '999999999999999992';

        // Habiskan limit NIP 1
        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/api/auth/login', ['nip' => $nip1, 'password' => 'salah'])
                ->assertStatus(422);
        }
        $this->postJson('/api/auth/login', ['nip' => $nip1, 'password' => 'salah'])
            ->assertStatus(429);

        // NIP lain masih boleh dicoba (masih di bawah limit IP)
        $this->postJson('/api/auth/login', ['nip' => $nip2, 'password' => 'salah'])
            ->assertStatus(422);
    }

    // ============ CLEAR SETELAH LOGIN SUKSES ============

    public function test_login_sukses_clear_rate_limiter(): void
    {
        $user = $this->createUser();

        // 4 percobaan gagal → counter = 4
        for ($i = 1; $i <= 4; $i++) {
            $this->postJson('/api/auth/login', [
                'nip'      => $user->nip,
                'password' => 'salah',
            ])->assertStatus(422);
        }

        // Login sukses → clear counter
        $this->postJson('/api/auth/login', [
            'nip'      => $user->nip,
            'password' => User::defaultPasswordFromNip($user->nip),
        ])->assertStatus(200);

        // Percobaan berikutnya TIDAK 429 (counter sudah di-clear)
        $this->postJson('/api/auth/login', [
            'nip'      => $user->nip,
            'password' => 'salah',
        ])->assertStatus(422); // 422 = sampai ke validasi, bukan 429
    }

    // ============ CHECK-DUPLICATE: 10/menit ============

    public function test_check_duplicate_dibatasi_10_per_menit(): void
    {
        // Setup minimal agar endpoint tidak crash setelah melewati rate limit
        $periode = $this->createPeriode(['status' => 'aktif']);
        $jenis   = $this->createJenisLayanan();

        $url = '/api/public/survei/form?check_duplicate=true'
            . '&nama_pengisi=Tester'
            . '&no_hp=0812345678'
            . '&jenis_layanan_survei_id=' . $jenis->id;

        // 10 percobaan → 200
        for ($i = 1; $i <= 10; $i++) {
            $this->getJson($url)->assertStatus(200);
        }

        // Percobaan ke-11 → 429
        $response = $this->getJson($url)->assertStatus(429);

        $response->assertJsonStructure(['message', 'retry_after']);
        $this->assertMatchesRegularExpression('/pengecekan/i', $response->json('message'));
    }

    public function test_form_tanpa_check_duplicate_tidak_terkena_limit(): void
    {
        $this->createPeriode(['status' => 'aktif']);

        // Tanpa check_duplicate → tidak memakai rate limiter
        for ($i = 1; $i <= 15; $i++) {
            $this->getJson('/api/public/survei/form')->assertStatus(200);
        }
    }
}