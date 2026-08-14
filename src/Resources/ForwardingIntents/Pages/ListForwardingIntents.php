<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\ForwardingIntents\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\ForwardingIntents\ForwardingIntentResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\Seams;

final class ListForwardingIntents extends ListRecords
{
    protected static string $resource = ForwardingIntentResource::class;

    /**
     * Said above the queue as well as on each row.
     *
     * An operator who opens this page and sees a column of "waiting" needs the
     * reason at the top, not inferred from a badge colour — and the reason is
     * about how this application is composed, not about any destination.
     */
    public function getSubheading(): ?string
    {
        return Seams::transportIsBound() ? null : Seams::NO_TRANSPORT_EXPLANATION;
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [];
    }
}
