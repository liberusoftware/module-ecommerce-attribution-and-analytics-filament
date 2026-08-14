<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Support;

use Liberu\Ecommerce\AttributionAnalytics\Data\DateRange;
use Liberu\Ecommerce\AttributionAnalytics\Data\Money;

/**
 * The three things this panel is most likely to lie about, rendered in one
 * place so it cannot lie about them differently on two screens.
 *
 * The module's shaping fact is that the host shipped an analytics system in
 * which nothing was ever measured, and the reader could not tell. A merchant
 * who sees a conversion funnel reading `0%` acts on it. A merchant who sees
 * "not measured" asks why. Those are different products.
 */
final class Render
{
    public const NOT_MEASURED = 'Not measured';

    public const NOT_AVAILABLE = 'Not available';

    /**
     * A completion rate is `?int` basis points, and null means nobody entered
     * the funnel in this range.
     *
     * Null is not zero. `0` basis points means everyone who entered dropped
     * out, which is a catastrophe a merchant should be paged about; null means
     * the question was never answered. Rendering the second as the first is
     * the module's central rendering fault.
     */
    public static function basisPoints(?int $basisPoints): string
    {
        if ($basisPoints === null) {
            return self::NOT_MEASURED;
        }

        return number_format($basisPoints / 100, 2).'%';
    }

    /**
     * Money is minor units and a currency, or it is nothing.
     *
     * Never `0.00`, and never a bare number: the host stored four decimal money
     * columns with no currency column anywhere in the schema, so its sums
     * crossed currencies silently. An amount without its currency is not a
     * smaller truth, it is a different one.
     */
    public static function money(?Money $money): string
    {
        if ($money === null) {
            return self::NOT_AVAILABLE;
        }

        return $money->decimal().' '.$money->currency;
    }

    /**
     * A half-open range with the zone it was bucketed in.
     *
     * The zone is not decoration. A merchant in Auckland and one in Los Angeles
     * reading "daily revenue" bucketed by the database server's clock are
     * reading two different days, and the host's reports said neither.
     */
    public static function range(DateRange $range): string
    {
        return $range->from->format('Y-m-d H:i').' → '.$range->to->format('Y-m-d H:i').' ('.$range->timezone.')';
    }

    /** A count the domain measured, or the reason there is no count. */
    public static function count(?int $count): string
    {
        return $count === null ? self::NOT_MEASURED : number_format($count);
    }
}
