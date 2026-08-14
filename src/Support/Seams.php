<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Support;

use Illuminate\Support\Facades\App;
use Liberu\Ecommerce\AttributionAnalytics\Contracts\DeliversForwardedConversion;
use Liberu\Ecommerce\AttributionAnalytics\Contracts\ResolvesSegmentCriterion;

/**
 * Whether the two optional seams are bound, and what the panel says when they
 * are not.
 *
 * Both are unbound by default and their blast radii differ, which is why this
 * class answers them separately rather than offering one "seams are missing"
 * banner.
 *
 * An unbound `ResolvesSegmentCriterion` aborts a segment calculation and
 * touches nothing else. An unbound `DeliversForwardedConversion` means
 * forwarding intents accumulate and never deliver — and the sentence the panel
 * must not write there is "0 forwarded", which a merchant reads as a broken
 * integration at the destination's end. Nothing was ever sent, and that is a
 * fact about this application's composition rather than about the destination.
 */
final class Seams
{
    public const NO_TRANSPORT = 'No transport bound';

    public const NO_TRANSPORT_EXPLANATION = 'No transport is bound to DeliversForwardedConversion in this application, so nothing has been sent to any destination. This is not a destination-side failure and these intents are not lost — they deliver when a transport is composed in.';

    public const NO_CRITERION_RESOLVER = 'No criterion resolver bound';

    public const NO_CRITERION_RESOLVER_EXPLANATION = 'No resolver is bound to ResolvesSegmentCriterion, so any criterion that asks about orders, lifetime value or purchase history cannot be evaluated. A calculation using one will abort and record why, rather than half-evaluate and widen the segment.';

    public static function transportIsBound(): bool
    {
        return App::bound(DeliversForwardedConversion::class);
    }

    public static function criterionResolverIsBound(): bool
    {
        return App::bound(ResolvesSegmentCriterion::class);
    }
}
