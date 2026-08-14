<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\App;
use Liberu\Ecommerce\AttributionAnalytics\Actions\DefineSegment;
use Liberu\Ecommerce\AttributionAnalytics\Enums\MatchType;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\SegmentResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;

final class CreateSegment extends CreateRecord
{
    protected static string $resource = SegmentResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $description = $data['description'] ?? null;

        /** @var array<int, mixed> $rows */
        $rows = is_array($data['criteria'] ?? null) ? $data['criteria'] : [];

        return App::make(DefineSegment::class)(
            PanelTenant::current(),
            (string) $data['segment_ref'],
            (string) $data['name'],
            SegmentResource::criteriaFrom($rows),
            MatchType::from((string) $data['match_type']),
            is_string($description) && $description !== '' ? $description : null,
        );
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
