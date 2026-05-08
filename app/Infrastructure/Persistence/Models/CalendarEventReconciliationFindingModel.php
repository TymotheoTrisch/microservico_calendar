<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CalendarEventReconciliationFindingModel extends Model
{
    use HasUuids;

    protected $table = 'calendar_event_reconciliation_findings';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'auto_repairable' => 'boolean',
            'safe_to_run' => 'boolean',
            'evidence' => 'array',
            'detected_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'ignored_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'action_started_at' => 'immutable_datetime',
            'repair_attempted_at' => 'immutable_datetime',
            'repair_finished_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(CalendarEventModel::class, 'calendar_event_id')->withTrashed();
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(CalendarAccountModel::class, 'calendar_account_id')->withTrashed();
    }
}
