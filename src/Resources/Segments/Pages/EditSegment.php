<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\App;
use Liberu\Ecommerce\AttributionAnalytics\Actions\DefineSegment;
use Liberu\Ecommerce\AttributionAnalytics\Enums\MatchType;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\SegmentResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;

final class EditSegment extends EditRecord
{
    protected static string $resource = SegmentResource::class;

    /**
     * Saving goes through `DefineSegment`, which raises the definition version
     * only when the criteria or the match type actually changed.
     *
     * That matters more here than for a funnel: a membership snapshot names the
     * version it was calculated under, so an operator reading a two-week-old
     * run can tell whether the definition has moved since. Renaming a segment
     * must not make every existing snapshot look stale.
     *
     * Editing does **not** recalculate. The previous snapshot stays in place
     * until somebody asks for a new run, because a definition change is not
     * evidence about anybody.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $description = $data['description'] ?? null;

        /** @var array<int, mixed> $rows */
        $rows = is_array($data['criteria'] ?? null) ? $data['criteria'] : [];

        return App::make(DefineSegment::class)(
            PanelTenant::current(),
            (string) $record->getAttribute('segment_ref'),
            (string) $data['name'],
            SegmentResource::criteriaFrom($rows),
            MatchType::from((string) $data['match_type']),
            is_string($description) && $description !== '' ? $description : null,
        );
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
