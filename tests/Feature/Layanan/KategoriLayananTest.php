<?php

namespace Tests\Feature\Layanan;

use App\Models\KategoriLayanan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\CreatesTestData;

class KategoriLayananTest extends TestCase
{
    use RefreshDatabase, CreatesTestData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_create_kategori(): void
    {
        Sanctum::actingAs($this->createAdmin());
        $this->postJson('/api/admin/kategori-layanan', [
            'nama_kategori' => 'Baru', 'urutan' => 1,
        ])->assertStatus(201);
    }

    public function test_delete_set_deleted_marker_uuid(): void
    {
        $admin = $this->createAdmin();
        $kategori = KategoriLayanan::create(['nama_kategori' => 'Unik', 'urutan' => 1]);

        Sanctum::actingAs($admin);
        $this->deleteJson("/api/admin/kategori-layanan/{$kategori->id}")->assertStatus(200);

        $trashed = KategoriLayanan::withTrashed()->find($kategori->id);

        // deleted_marker berubah dari 'ACTIVE' ke UUID
        $this->assertNotSame('ACTIVE', $trashed->deleted_marker);
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/',
            $trashed->deleted_marker
        );
        // nama_kategori TIDAK dimutasi lagi
        $this->assertSame('Unik', $trashed->nama_kategori);
    }

    public function test_nama_kategori_bisa_dipakai_ulang_setelah_delete(): void
    {
        $admin = $this->createAdmin();
        $kategori = KategoriLayanan::create(['nama_kategori' => 'Unik', 'urutan' => 1]);

        Sanctum::actingAs($admin);
        $this->deleteJson("/api/admin/kategori-layanan/{$kategori->id}")->assertStatus(200);

        // Unique constraint (nama_kategori, deleted_marker) → boleh reuse nama
        $this->postJson('/api/admin/kategori-layanan', [
            'nama_kategori' => 'Unik', 'urutan' => 2,
        ])->assertStatus(201);
    }
}