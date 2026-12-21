<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'nip',
        'name',
        'password',
        'role',
        'bidang_id',
        'is_active',
        'must_change_password',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password'             => 'hashed',
            'is_active'            => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at'        => 'datetime',
        ];
    }

    public function bidang(): BelongsTo
    {
        return $this->belongsTo(Bidang::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'superadmin';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isOperator(): bool
    {
        return $this->role === 'operator';
    }

    // Terima variadic maupun array: hasRole('a','b') / hasRole(['a','b']).
    public function hasRole(string|array ...$roles): bool
    {
        $flat = collect($roles)->flatten()->all();
        return in_array($this->role, $flat, true);
    }

    // Alias eksplisit agar terbaca di FormRequest.
    public function hasAnyRole(string|array ...$roles): bool
    {
        return $this->hasRole(...$roles);
    }

    // Password default = 8 digit terakhir NIP (fallback: pad ke 8 char).
    public static function defaultPasswordFromNip(string $nip): string
    {
        $nip = trim($nip);

        if ($nip === '') {
            throw new \InvalidArgumentException('NIP tidak boleh kosong.');
        }

        if (strlen($nip) < 8) {
            return str_pad($nip, 8, '0', STR_PAD_LEFT);
        }

        return substr($nip, -8);
    }

    // Update last_login_at tanpa event & tanpa sentuh updated_at.
    public function markLogin(): void
    {
        $this->forceFill(['last_login_at' => now()])->saveQuietly();
    }
}