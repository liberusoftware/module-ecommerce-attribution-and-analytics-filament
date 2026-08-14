<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Support;

use Closure;
use Filament\Facades\Filament;
use RuntimeException;

/**
 * Where the panel gets its merchant id from.
 *
 * Every query and every action in the domain package takes the tenant as an
 * argument and never reads one from ambient state. That is a direct correction
 * of host fault 2.13, where `CustomerSegment::calculateMembers()` ran
 * `User::query()` over every user on the deployment because the model's
 * tenancy trait wrote `team_id` on create and installed no read scope.
 *
 * The argument has to come from somewhere at the edge, and this is that
 * somewhere: one place, stated out loud, rather than `Filament::getTenant()`
 * sprinkled through nine resources where one of them can quietly forget.
 *
 * There is no fallback to "no tenant": an unresolvable tenant throws rather
 * than returning null, because `where('tenant_id', null)` compiles to `is null`
 * and lists precisely the orphan rows a scope was meant to hide.
 */
final class PanelTenant
{
    /**
     * ponytail: one process-global resolver, because one deployment has one way
     * of naming its merchants. If a host ever needs a different rule per panel,
     * move this onto the plugin and read it from the current panel.
     */
    private static ?Closure $resolver = null;

    public static function resolveUsing(?Closure $resolver): void
    {
        self::$resolver = $resolver;
    }

    public static function current(): string
    {
        $tenant = self::$resolver !== null
            ? (self::$resolver)()
            : Filament::getTenant()?->getKey();

        if (! is_string($tenant) && ! is_int($tenant)) {
            throw new RuntimeException(
                'Attribution and Analytics could not resolve a tenant for this panel. '
                .'Set one with AttributionAnalyticsPlugin::make()->tenantUsing(...) in the panel provider.'
            );
        }

        $tenant = (string) $tenant;

        if ($tenant === '') {
            throw new RuntimeException('Attribution and Analytics resolved an empty tenant id, which would match orphan rows.');
        }

        return $tenant;
    }
}
