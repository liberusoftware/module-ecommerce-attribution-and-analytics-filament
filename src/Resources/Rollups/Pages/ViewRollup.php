<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Rollups\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Rollups\RollupResource;

final class ViewRollup extends ViewRecord
{
    protected static string $resource = RollupResource::class;

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [];
    }
}
