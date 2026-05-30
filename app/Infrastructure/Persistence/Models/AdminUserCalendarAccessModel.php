<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminUserCalendarAccessModel extends Model
{
    use HasUuids;

    protected $table = 'admin_user_calendar_access';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(AdminCalendarAccessProfileModel::class, 'profile_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(AdminUserModel::class, 'user_id');
    }
}
