<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Events\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Events\AnalyticsEventResource;

final class ViewAnalyticsEvent extends ViewRecord
{
    protected static string $resource = AnalyticsEventResource::class;

    /**
     * No edit, no delete, and no "resend this one".
     *
     * Forwarding is intended by the domain when the event is recorded and
     * delivered from the outbox; a button here that re-fired a single
     * conversion would be exactly the silent re-send that reconciliation
     * refuses to do, and a duplicate conversion is a worse error than a
     * missing one.
     *
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }
}
