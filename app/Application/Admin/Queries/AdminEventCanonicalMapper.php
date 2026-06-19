<?php

namespace App\Application\Admin\Queries;

use App\Application\Services\CanonicalCalendarEventMapper;
use App\Application\Services\EventPublicationDiagnosticsResolver;
use App\Application\Services\EventPublicationResolver;
use App\Infrastructure\Persistence\Mappers\CalendarEventModelMapper;
use App\Infrastructure\Persistence\Models\CalendarEventModel;
use Illuminate\Support\Collection;

final class AdminEventCanonicalMapper
{
    public function __construct(
        private readonly CalendarEventModelMapper $calendarEventModelMapper,
        private readonly CanonicalCalendarEventMapper $canonicalCalendarEventMapper,
        private readonly EventPublicationResolver $publicationResolver,
        private readonly EventPublicationDiagnosticsResolver $diagnosticsResolver,
    ) {
    }

    public function fromModel(CalendarEventModel $model): object
    {
        $domain = $this->calendarEventModelMapper->toDomain($model);
        $canonical = $this->canonicalCalendarEventMapper->fromDomain($domain);

        return $this->diagnosticsResolver->attachToCanonicalEvent(
            $this->publicationResolver->attachToCanonicalEvent($canonical),
        );
    }

    /**
     * @param  Collection<int, CalendarEventModel>  $models
     * @return Collection<int, object>
     */
    public function fromModels(Collection $models): Collection
    {
        if ($models->isEmpty()) {
            return collect();
        }

        $canonicalEvents = $models
            ->map(function (CalendarEventModel $model): object {
                $domain = $this->calendarEventModelMapper->toDomain($model);

                return $this->canonicalCalendarEventMapper->fromDomain($domain);
            })
            ->all();

        return collect($this->diagnosticsResolver->attachToCanonicalEvents(
            $this->publicationResolver->attachToCanonicalEvents($canonicalEvents),
        ));
    }
}
