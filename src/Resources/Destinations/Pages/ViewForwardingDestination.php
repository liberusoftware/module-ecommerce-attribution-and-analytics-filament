<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Destinations\Pages;

use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Destinations\ForwardingDestinationResource;

final class ViewForwardingDestination extends ViewRecord
{
    protected static string $resource = ForwardingDestinationResource::class;

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label('Change what is forwarded'),
        ];
    }
}
