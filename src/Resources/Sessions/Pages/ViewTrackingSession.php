<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Sessions\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Sessions\TrackingSessionResource;

final class ViewTrackingSession extends ViewRecord
{
    protected static string $resource = TrackingSessionResource::class;

    /**
     * Closing a session is not offered.
     *
     * `CloseSession` exists and belongs to whoever is doing the measuring. An
     * operator closing one by hand would stamp a `closed_at` that no visit
     * produced, and pruning already closes sessions whose every event expired.
     *
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }
}
