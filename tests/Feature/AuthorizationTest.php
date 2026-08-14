<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Destinations\ForwardingDestinationResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\EventNames\EventNameResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Events\AnalyticsEventResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\ForwardingIntents\ForwardingIntentResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Funnels\FunnelResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Reconciliations\ReconciliationResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Rollups\RollupResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\RelationManagers\CalculationRunsRelationManager;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\SegmentResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Sessions\RelationManagers\SessionEventsRelationManager;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Sessions\TrackingSessionResource;
use Liberu\Ecommerce\AttributionAnalytics\Models\AnalyticsEvent;

/**
 * The ability matrix, asserted by name.
 *
 * A missing policy is permissive and a present policy missing the method asked
 * about is *also* permissive, because Filament falls through to allow. So the
 * only way to know an ability is closed is to ask it and be told no. These
 * tests are the "and be told no" half.
 */
$resources = [
    [AnalyticsEventResource::class],
    [TrackingSessionResource::class],
    [EventNameResource::class],
    [FunnelResource::class],
    [SegmentResource::class],
    [RollupResource::class],
    [ForwardingDestinationResource::class],
    [ForwardingIntentResource::class],
    [ReconciliationResource::class],
];

// Nested rows deliberately: `[ClassA::class, ClassB::class]` is PHP's callable
// array syntax, and Pest calls it instead of iterating it.
it('closes every destructive resource ability by name', function (string $resource): void {
    $record = new AnalyticsEvent();

    expect($resource::canDelete($record))->toBeFalse()
        ->and($resource::canDeleteAny())->toBeFalse()
        ->and($resource::canForceDelete($record))->toBeFalse()
        ->and($resource::canForceDeleteAny())->toBeFalse()
        ->and($resource::canReorder())->toBeFalse()
        ->and($resource::canReplicate($record))->toBeFalse()
        ->and($resource::canRestore($record))->toBeFalse()
        ->and($resource::canRestoreAny())->toBeFalse();
})->with($resources);

it('refuses to create or edit anything the domain publishes no action for', function (): void {
    $record = new AnalyticsEvent();

    // Read-only in both directions: an event, a session, a rollup, an intent
    // and a finding are all records of something that already happened.
    expect(AnalyticsEventResource::canCreate())->toBeFalse()
        ->and(AnalyticsEventResource::canEdit($record))->toBeFalse()
        ->and(TrackingSessionResource::canCreate())->toBeFalse()
        ->and(TrackingSessionResource::canEdit($record))->toBeFalse()
        ->and(RollupResource::canCreate())->toBeFalse()
        ->and(RollupResource::canEdit($record))->toBeFalse()
        ->and(ForwardingIntentResource::canCreate())->toBeFalse()
        ->and(ForwardingIntentResource::canEdit($record))->toBeFalse()
        ->and(ReconciliationResource::canCreate())->toBeFalse()
        ->and(ReconciliationResource::canEdit($record))->toBeFalse()
        // An event name has no domain update action, so no edit is published
        // even though the row is otherwise a perfectly ordinary definition.
        ->and(EventNameResource::canEdit($record))->toBeFalse();
});

it('publishes create and edit only where the domain publishes an upsert', function (): void {
    $record = new AnalyticsEvent();

    expect(FunnelResource::canCreate())->toBeTrue()
        ->and(FunnelResource::canEdit($record))->toBeTrue()
        ->and(SegmentResource::canCreate())->toBeTrue()
        ->and(SegmentResource::canEdit($record))->toBeTrue()
        ->and(ForwardingDestinationResource::canCreate())->toBeTrue()
        ->and(ForwardingDestinationResource::canEdit($record))->toBeTrue()
        ->and(EventNameResource::canCreate())->toBeTrue();
});

it('closes every relation-manager ability by name, including associate and dissociate', function (string $manager): void {
    /** @var object $instance */
    $instance = new $manager();
    $record = new AnalyticsEvent();

    // canAssociate and canDissociate are live on a hasMany and default open.
    // They are the two that matter and the two nobody remembers.
    expect($instance->canAssociate())->toBeFalse()
        ->and($instance->canDissociate($record))->toBeFalse()
        ->and($instance->canDissociateAny())->toBeFalse()
        ->and($instance->canAttach())->toBeFalse()
        ->and($instance->canDetach($record))->toBeFalse()
        ->and($instance->canDetachAny())->toBeFalse()
        ->and($instance->canCreate())->toBeFalse()
        ->and($instance->canEdit($record))->toBeFalse()
        ->and($instance->canDelete($record))->toBeFalse()
        ->and($instance->canDeleteAny())->toBeFalse()
        ->and($instance->canForceDelete($record))->toBeFalse()
        ->and($instance->canForceDeleteAny())->toBeFalse()
        ->and($instance->canReorder())->toBeFalse()
        ->and($instance->canReplicate($record))->toBeFalse()
        ->and($instance->canRestore($record))->toBeFalse()
        ->and($instance->canRestoreAny())->toBeFalse()
        ->and($instance->canView($record))->toBeFalse()
        // The one ability published, stated rather than inherited.
        ->and($instance->canViewAny())->toBeTrue();
})->with([
    [CalculationRunsRelationManager::class],
    [SessionEventsRelationManager::class],
]);

it('names no policy method after a Filament relation-manager ability', function (): void {
    // A subclass method wins over a trait's, so a method named for an ability
    // would silently reopen it. Nothing in this package defines one outside the
    // two traits that exist to close them.
    $files = [];

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/src'));

    foreach ($iterator as $file) {
        if ($file instanceof SplFileInfo && $file->getExtension() === 'php' && ! str_contains($file->getPathname(), '/Concerns/')) {
            $files[] = $file->getPathname();
        }
    }

    $reopened = [];

    foreach ($files as $path) {
        $source = (string) file_get_contents($path);

        foreach (['canAssociate', 'canDissociate', 'canAttach', 'canDetach', 'canRestore', 'canForceDelete'] as $ability) {
            if (preg_match('/function\s+'.$ability.'\s*\(/', $source) === 1) {
                $reopened[] = basename($path).'::'.$ability;
            }
        }
    }

    expect($reopened)->toBe([]);
});

it('resolves the record model for every resource, because Filament has no model-less resource', function (string $resource): void {
    expect($resource::getModel())->toBeString()
        ->and(is_subclass_of($resource::getModel(), Model::class))->toBeTrue();
})->with($resources);
