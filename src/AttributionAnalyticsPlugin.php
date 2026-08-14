<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Destinations\ForwardingDestinationResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\EventNames\EventNameResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Events\AnalyticsEventResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\ForwardingIntents\ForwardingIntentResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Funnels\FunnelResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Reconciliations\ReconciliationResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Rollups\RollupResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\SegmentResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Sessions\TrackingSessionResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;

/**
 * What the host attaches to a merchant panel.
 *
 * Nothing here registers globally. Every surface in this package is an operator
 * surface — an event stream, a forwarding queue, a reconciliation ledger — and
 * a host with a shopper-facing panel attaches this to the merchant one and not
 * to that. The shopper's single decision in this module is their measurement
 * consent, and it lives in the `-livewire` package.
 *
 *     use Liberu\Ecommerce\AttributionAnalytics\Filament\AttributionAnalyticsPlugin;
 *
 *     $panel->plugin(
 *         AttributionAnalyticsPlugin::make()
 *             ->tenantUsing(fn (): string => (string) Filament::getTenant()?->getKey()),
 *     );
 */
final class AttributionAnalyticsPlugin implements Plugin
{
    public static function make(): self
    {
        return new self();
    }

    public function getId(): string
    {
        return 'ecommerce-attribution-and-analytics';
    }

    /**
     * How this panel names the merchant whose measurements it is showing.
     *
     * Optional: without it the panel's own Filament tenant is used. A host whose
     * tenancy is not Filament's — a team resolved from the request, a store
     * resolved from the host header — says so here rather than leaving every
     * query to guess.
     */
    public function tenantUsing(?Closure $resolver): self
    {
        PanelTenant::resolveUsing($resolver);

        return $this;
    }

    public function register(Panel $panel): void
    {
        $panel->resources([
            EventNameResource::class,
            AnalyticsEventResource::class,
            TrackingSessionResource::class,
            RollupResource::class,
            FunnelResource::class,
            SegmentResource::class,
            ForwardingDestinationResource::class,
            ForwardingIntentResource::class,
            ReconciliationResource::class,
        ]);
    }

    public function boot(Panel $panel): void
    {
        //
    }
}
