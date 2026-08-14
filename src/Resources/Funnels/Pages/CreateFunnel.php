<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Funnels\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\App;
use Liberu\Ecommerce\AttributionAnalytics\Actions\DefineFunnel;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Funnels\FunnelResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;

final class CreateFunnel extends CreateRecord
{
    protected static string $resource = FunnelResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var array<int, mixed> $steps */
        $steps = is_array($data['steps'] ?? null) ? $data['steps'] : [];

        return App::make(DefineFunnel::class)(
            PanelTenant::current(),
            (string) $data['funnel_ref'],
            (string) $data['name'],
            array_values(array_map(static fn (mixed $step): string => (string) $step, $steps)),
            // A Filament numeric input hands back a string. The domain takes an
            // `int`, and Livewire turns the resulting TypeError into a bare 419
            // with nothing written, nothing thrown and no error state — so the
            // cast is the difference between a saved funnel and a session bug
            // that is not one.
            (int) $data['window_seconds'],
        );
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
