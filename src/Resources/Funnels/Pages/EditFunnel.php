<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Funnels\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\App;
use Liberu\Ecommerce\AttributionAnalytics\Actions\DefineFunnel;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Funnels\FunnelResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;

final class EditFunnel extends EditRecord
{
    protected static string $resource = FunnelResource::class;

    /**
     * Saving goes through `DefineFunnel`, which is an upsert.
     *
     * Not through Eloquent: the domain checks that every step names a declared
     * event, that no step repeats and that the window is not empty, and it
     * raises the definition version only when the steps or the window actually
     * changed. Renaming a funnel therefore leaves the version alone and the
     * rollups computed under it comparable, which is a distinction no `save()`
     * here could make.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var array<int, mixed> $steps */
        $steps = is_array($data['steps'] ?? null) ? $data['steps'] : [];

        return App::make(DefineFunnel::class)(
            PanelTenant::current(),
            (string) $record->getAttribute('funnel_ref'),
            (string) $data['name'],
            array_values(array_map(static fn (mixed $step): string => (string) $step, $steps)),
            (int) $data['window_seconds'],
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
