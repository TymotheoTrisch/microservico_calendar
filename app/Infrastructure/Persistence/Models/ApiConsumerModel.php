<?php

namespace App\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApiConsumerModel extends Model
{
    use HasUuids;

    protected $table = 'api_consumers';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'allow_all_accounts' => 'boolean',
            'disabled_at' => 'immutable_datetime',
        ];
    }

    public function scopes(): HasMany
    {
        return $this->hasMany(ApiConsumerScopeModel::class, 'consumer_id');
    }

    public function operations(): HasMany
    {
        return $this->hasMany(ApiConsumerOperationModel::class, 'consumer_id');
    }

    public function grants(): HasMany
    {
        return $this->hasMany(ApiConsumerGrantModel::class, 'consumer_id');
    }

    public function credentials(): HasMany
    {
        return $this->hasMany(ApiConsumerCredentialModel::class, 'api_consumer_id');
    }
}
