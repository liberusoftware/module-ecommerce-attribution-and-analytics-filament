<?php

declare(strict_types=1);

namespace Liberu\Ecommerce\AttributionAnalytics\Filament\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * The abilities no resource in this package publishes, forced closed by name.
 *
 * Naming them is the whole point. A missing policy is permissive; a policy that
 * exists but lacks the method asked about is *also* permissive, because
 * Filament's `get_authorization_response()` falls through to allow when the
 * method is absent. "We did not write a delete policy" is therefore not "delete
 * is off" — it is "delete is on and nobody decided".
 *
 * Every one of these is a destructive or mutating operation over a domain whose
 * central aggregate is immutable. An event is corrected by a compensating
 * event, a person is erased by redaction that keeps the row, and a rollup is
 * recomputed rather than edited. Deleting an event through a panel button would
 * destroy the rollups computed from it and make yesterday's report
 * irreproducible.
 *
 * Abilities a resource *does* publish are deliberately absent from this list:
 * they fall through to Filament's policy lookup, so a host shipping a gate
 * policy for these models still governs who may read and write.
 */
trait DeniesUnpublishedResourceAbilities
{
    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function canForceDelete(Model $record): bool
    {
        return false;
    }

    public static function canForceDeleteAny(): bool
    {
        return false;
    }

    public static function canReorder(): bool
    {
        return false;
    }

    public static function canReplicate(Model $record): bool
    {
        return false;
    }

    public static function canRestore(Model $record): bool
    {
        return false;
    }

    public static function canRestoreAny(): bool
    {
        return false;
    }
}
