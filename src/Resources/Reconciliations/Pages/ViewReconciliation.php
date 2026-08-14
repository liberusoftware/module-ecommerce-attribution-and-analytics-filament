<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Reconciliations\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Reconciliations\ReconciliationResource;

final class ViewReconciliation extends ViewRecord
{
    protected static string $resource = ReconciliationResource::class;

    /**
     * No "resolve", no "dismiss", and above all no "re-send the difference".
     *
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }
}
