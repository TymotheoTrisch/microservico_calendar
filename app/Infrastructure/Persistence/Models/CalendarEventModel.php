<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CalendarEventModel extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $table = 'calendar_events';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'is_all_day' => 'boolean',
            'response_requested' => 'boolean',
            'allow_new_time_proposals' => 'boolean',
            'hide_attendees' => 'boolean',
            'is_online_meeting' => 'boolean',
            'is_organizer' => 'boolean',
            'metadata' => 'array',
            'location' => 'array',
            'locations' => 'array',
            'attendees' => 'array',
            'online_meeting' => 'array',
            'recurrence' => 'array',
            'response_status' => 'array',
            'organizer' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(CalendarAccountModel::class, 'calendar_account_id');
    }

    public function links(): HasMany
    {
        return $this->hasMany(EventLinkModel::class, 'calendar_event_id');
    }
}
