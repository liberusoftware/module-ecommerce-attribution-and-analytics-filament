<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament;

use Illuminate\Support\ServiceProvider;

/**
 * The module's provider, and it registers nothing.
 *
 * A panel is composed by the host: it decides which panels exist and which of
 * them the merchant's measurement workspace belongs on. Registering resources
 * globally from a provider would put this navigation into every panel the
 * application has, shopper-facing ones included — and nothing in this package
 * is a shopper surface. The shopper's one decision in this module is their
 * measurement consent, and that is the `-livewire` package's.
 *
 * Everything offered here arrives through `AttributionAnalyticsPlugin`, which
 * the host attaches to exactly the panels it means to. The provider exists
 * because the module manifest must name one and the boundary suite boots it.
 */
class AttributionAnalyticsFilamentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        //
    }
}
