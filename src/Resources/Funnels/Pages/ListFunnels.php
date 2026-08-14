<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Funnels\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Funnels\FunnelResource;

final class ListFunnels extends ListRecords
{
    protected static string $resource = FunnelResource::class;

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Declare a funnel'),
        ];
    }
}
