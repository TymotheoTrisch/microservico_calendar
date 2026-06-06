<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CalendarAccountModel extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $table = 'calendar_accounts';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'external_identifiers' => 'array',
            'sync_enabled' => 'boolean',
            'panel_access_enabled' => 'boolean',
            'requires_resync' => 'boolean',
            'organization_resolved_at' => 'immutable_datetime',
            'last_synced_at' => 'immutable_datetime',
            'last_successful_sync_at' => 'immutable_datetime',
            'last_failed_sync_at' => 'immutable_datetime',
            'last_panel_login_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    public function events(): HasMany
    {
        return $this->hasMany(CalendarEventModel::class, 'calendar_account_id');
    }

    public function accessProfile(): BelongsTo
    {
        return $this->belongsTo(AdminCalendarAccessProfileModel::class, 'calendar_access_profile_id');
    }
}
