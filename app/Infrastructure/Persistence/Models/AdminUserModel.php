<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdminUserModel extends Model
{
    use HasUuids;

    protected $table = 'admin_users';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = [
        'password_hash',
    ];

    protected function casts(): array
    {
        return [
            'last_login_at' => 'immutable_datetime',
            'password_changed_at' => 'immutable_datetime',
            'must_change_password' => 'boolean',
            'failed_login_attempts' => 'integer',
            'locked_until' => 'immutable_datetime',
            'disabled_at' => 'immutable_datetime',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(AdminRoleModel::class, 'admin_user_roles', 'user_id', 'role_id')
            ->withPivot('id', 'created_at');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(AdminSessionModel::class, 'user_id');
    }
}
