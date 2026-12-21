<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pengaturan extends Model
{
    protected $table = 'pengaturan';
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = ['key', 'value', 'group'];

    public static function getValue(string $key, string $fallback = ''): string
    {
        return static::where('key', $key)->value('value') ?? $fallback;
    }

    public static function setValue(string $key, ?string $value, string $group = 'umum'): void
    {
        static::updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'group' => $group]
        );
    }

    public static function getAllAsArray(): array
    {
        return static::query()
            ->pluck('value', 'key')
            ->toArray();
    }
}