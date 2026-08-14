<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\EventNames\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Liberu\Ecommerce\AttributionAnalytics\Actions\RegisterEventName;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\EventNames\EventNameResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;

final class CreateEventName extends CreateRecord
{
    protected static string $resource = EventNameResource::class;

    /**
     * The tenant comes from the panel and never from the form.
     *
     * A tenant a client can name is a tenant a client can change, which is how
     * one storefront's operator files rows into another business.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $description = $data['description'] ?? null;
        $retention = $data['retention_days'] ?? null;

        return App::make(RegisterEventName::class)(
            PanelTenant::current(),
            (string) $data['name'],
            is_string($description) && $description !== '' ? $description : null,
            // A Filament numeric input hands back a string, and the domain
            // takes `?int`. Livewire swallows the TypeError whole, so a cast
            // that looks unnecessary is the difference between a saved row and
            // a silent 419.
            is_numeric($retention) ? (int) $retention : null,
            self::actorRef(),
        );
    }

    private static function actorRef(): ?string
    {
        $id = Auth::id();

        return $id === null ? null : 'actor:'.$id;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
