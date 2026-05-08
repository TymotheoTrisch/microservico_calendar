<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdminRoleModel extends Model
{
    use HasUuids;

    protected $table = 'admin_roles';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    public function permissions(): HasMany
    {
        return $this->hasMany(AdminRolePermissionModel::class, 'role_id');
    }
}
