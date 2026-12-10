<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Kueri untuk "Cari dengan AI".
 *
 * @property int $id
 * @property string $query
 * @property bool $active
 * @property ?CarbonImmutable $last_used_at
 */
class SearchKeyword extends Model
{
    protected $fillable = ['query', 'active', 'last_used_at'];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'last_used_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
