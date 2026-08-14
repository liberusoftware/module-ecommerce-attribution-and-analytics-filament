<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\SegmentResource;

final class ListSegments extends ListRecords
{
    protected static string $resource = SegmentResource::class;

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Define a segment'),
        ];
    }
}
