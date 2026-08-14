<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Sessions\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Sessions\TrackingSessionResource;

final class ListTrackingSessions extends ListRecords
{
    protected static string $resource = TrackingSessionResource::class;

    /**
     * A session is opened by whoever is doing the measuring, never by an
     * operator, so there is nothing to create from here.
     *
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }
}
