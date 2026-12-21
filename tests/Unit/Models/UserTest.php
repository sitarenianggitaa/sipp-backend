<?php
namespace Tests\Unit\Models;
use App\Models\User;
use Tests\TestCase;

class UserTest extends TestCase
{
    public function test_default_password_from_nip_mengambil_8_digit_terakhir(): void
    {
        $this->assertSame('05011001', User::defaultPasswordFromNip('198001012005011001'));
        $this->assertSame('10011002', User::defaultPasswordFromNip('198502022010011002'));
    }

    public function test_default_password_dari_nip_panjang_50_karakter(): void
    {
        $this->assertSame('00000000', User::defaultPasswordFromNip('198502022010011002_deleted_1700000000'));
    }
}
