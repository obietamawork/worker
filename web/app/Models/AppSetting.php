<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan aplikasi yang diubah dari halaman Pengaturan (bukan dari .env).
 *
 * @property string $key
 * @property array<string, mixed> $value
 */
class AppSetting extends Model
{
    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }
}
