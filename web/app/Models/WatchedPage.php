<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Halaman daftar lowongan milik perusahaan yang dicek gratis (mode pantauan).
 *
 * @property int $id
 * @property string $url
 * @property ?string $company
 * @property bool $active
 * @property ?CarbonImmutable $last_checked_at
 * @property ?string $last_result
 */
class WatchedPage extends Model
{
    protected $fillable = ['url', 'company', 'active', 'last_checked_at', 'last_result'];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'last_checked_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
