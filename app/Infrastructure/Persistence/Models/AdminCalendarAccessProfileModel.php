<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AdminCalendarAccessProfileModel extends Model
{
    use HasUuids;

    protected $table = 'admin_calendar_access_profiles';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'can_read_own' => 'boolean',
            'can_write_own' => 'boolean',
            'can_read_team' => 'boolean',
            'can_write_team' => 'boolean',
            'can_read_sector' => 'boolean',
            'can_write_sector' => 'boolean',
            'can_read_all' => 'boolean',
            'can_write_all' => 'boolean',
            'disabled_at' => 'immutable_datetime',
        ];
    }
}
