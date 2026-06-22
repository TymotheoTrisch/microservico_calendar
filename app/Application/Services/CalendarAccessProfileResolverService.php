<?php

namespace App\Application\Services;

use App\Application\Admin\Support\AdminSchemaInspector;
use App\Infrastructure\Persistence\Models\AdminCalendarAccessProfileModel;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

final class CalendarAccessProfileResolverService
{
    public function __construct(private readonly AdminSchemaInspector $schema)
    {
    }

    public function resolveProfileByCode(string $profileCode): AdminCalendarAccessProfileModel
    {
        $profileCode = trim($profileCode);
        $profile = AdminCalendarAccessProfileModel::query()
            ->where('code', $profileCode)
            ->when(
                $this->schema->hasColumn('admin_calendar_access_profiles', 'disabled_at'),
                static fn (Builder $query): Builder => $query->whereNull('disabled_at'),
            )
            ->first();

        if (! $profile instanceof AdminCalendarAccessProfileModel) {
            throw new InvalidArgumentException(sprintf(
                'Calendar access profile %s was not found.',
                $profileCode,
            ));
        }

        return $profile;
    }
}
