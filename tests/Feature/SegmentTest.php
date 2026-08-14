<?php

declare(strict_types=1);

use Liberu\Ecommerce\AttributionAnalytics\Actions\DefineSegment;
use Liberu\Ecommerce\AttributionAnalytics\Actions\RunSegmentCalculation;
use Liberu\Ecommerce\AttributionAnalytics\Data\SegmentCriterion;
use Liberu\Ecommerce\AttributionAnalytics\Enums\ComparisonOperator;
use Liberu\Ecommerce\AttributionAnalytics\Enums\CriterionField;
use Liberu\Ecommerce\AttributionAnalytics\Enums\MatchType;
use Liberu\Ecommerce\AttributionAnalytics\Enums\SegmentRunStatus;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\Pages\CreateSegment;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\Pages\ViewSegment;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\RelationManagers\CalculationRunsRelationManager;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\Render;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\Seams;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Tests\TestTenant;
use Liberu\Ecommerce\AttributionAnalytics\Models\SegmentCalculationRun;
use Liberu\Ecommerce\AttributionAnalytics\Models\SegmentDefinition;
use Livewire\Livewire;

beforeEach(function (): void {
    declareCanonicalNames(TestTenant::PRIMARY);
    declareCanonicalNames(TestTenant::OTHER);
});

/** A segment answerable from what we observed, so it can actually complete. */
function observableSegment(string $ref = 'browsers', string $tenantId = TestTenant::PRIMARY): SegmentDefinition
{
    return app(DefineSegment::class)($tenantId, $ref, 'Browsers', [
        new SegmentCriterion(CriterionField::EventCount, ComparisonOperator::GreaterThanOrEqual, 1, 'page_view'),
    ], MatchType::All);
}

/** A segment that depends on Orders, which is not composed in. */
function ordersSegment(string $ref = 'big-spenders', string $tenantId = TestTenant::PRIMARY): SegmentDefinition
{
    return app(DefineSegment::class)($tenantId, $ref, 'Big spenders', [
        new SegmentCriterion(CriterionField::LifetimeValueMinor, ComparisonOperator::GreaterThan, 100000),
    ], MatchType::All);
}

it('defines a segment from the form’s criteria rows', function (): void {
    Livewire::test(CreateSegment::class)
        ->fillForm([
            'name' => 'Browsers',
            'segment_ref' => 'browsers',
            'description' => 'Anyone who has looked at a page',
            'match_type' => MatchType::All->value,
            'criteria' => [[
                'field' => CriterionField::EventCount->value,
                'operator' => ComparisonOperator::GreaterThanOrEqual->value,
                'value' => '1',
                'scope_ref' => 'page_view',
            ]],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $segment = SegmentDefinition::query()->where('segment_ref', 'browsers')->firstOrFail();

    expect($segment->criteria())->toHaveCount(1)
        // The operator token is `gte`, not `>=`. Accepting SQL here would
        // re-create the whitelist the enum removed.
        ->and($segment->criteria()[0]->operator)->toBe(ComparisonOperator::GreaterThanOrEqual)
        ->and($segment->criteria()[0]->scopeRef)->toBe('page_view')
        ->and($segment->match_type)->toBe(MatchType::All);
});

it('reports a segment nobody has calculated as not measured, never as nobody', function (): void {
    $segment = observableSegment();

    Livewire::test(ViewSegment::class, ['record' => $segment->getKey()])
        ->assertSee(Render::NOT_MEASURED)
        ->assertSee('Never calculated')
        ->assertSee('This segment has never been calculated.');
});

it('stores a snapshot when an operator asks for a calculation', function (): void {
    $segment = observableSegment();

    openVisit('session-a', 'person-1');
    recordVisitEvent('session-a', 'page_view');

    Livewire::test(ViewSegment::class, ['record' => $segment->getKey()])
        ->callAction('calculate')
        ->assertNotified('Snapshot stored');

    $run = SegmentCalculationRun::query()->firstOrFail();

    expect($run->status)->toBe(SegmentRunStatus::Completed)
        ->and($run->member_count)->toBe(1)
        ->and($run->candidates_considered)->toBe(1);
});

it('aborts and writes nothing when a criterion cannot be evaluated', function (): void {
    $segment = ordersSegment();

    openVisit('session-a', 'person-1');
    recordVisitEvent('session-a', 'page_view');

    expect(Seams::criterionResolverIsBound())->toBeFalse();

    Livewire::test(ViewSegment::class, ['record' => $segment->getKey()])
        ->callAction('calculate')
        ->assertNotified('The calculation aborted and nothing was written');

    $run = SegmentCalculationRun::query()->firstOrFail();

    expect($run->status)->toBe(SegmentRunStatus::Aborted)
        ->and($run->unavailable_criterion)->toBe(CriterionField::LifetimeValueMinor->value)
        ->and($run->abort_reason)->toBeString()
        ->and($run->memberships()->count())->toBe(0);
});

it('leaves the previous snapshot in force when a later run aborts', function (): void {
    // One definition that completes, then one that cannot. The snapshot an
    // operator is targeting is older than the run history suggests, and the
    // page has to say which.
    $segment = observableSegment();

    openVisit('session-a', 'person-1');
    recordVisitEvent('session-a', 'page_view');

    app(RunSegmentCalculation::class)(TestTenant::PRIMARY, 'browsers');

    app(DefineSegment::class)(TestTenant::PRIMARY, 'browsers', 'Browsers', [
        new SegmentCriterion(CriterionField::OrderCount, ComparisonOperator::GreaterThan, 0),
    ], MatchType::All);

    app(RunSegmentCalculation::class)(TestTenant::PRIMARY, 'browsers');

    Livewire::test(ViewSegment::class, ['record' => $segment->getKey()])
        ->assertSee('The most recent run aborted')
        ->assertSee('so the figures above are older than that run')
        ->assertSee('The definition has changed to version 2');
});

it('lists failed runs with the criterion that failed and the reason', function (): void {
    $segment = ordersSegment();

    openVisit('session-a', 'person-1');
    recordVisitEvent('session-a', 'page_view');

    app(RunSegmentCalculation::class)(TestTenant::PRIMARY, 'big-spenders');

    Livewire::test(CalculationRunsRelationManager::class, [
        'ownerRecord' => $segment,
        'pageClass' => ViewSegment::class,
    ])
        ->assertCanSeeTableRecords(SegmentCalculationRun::query()->get())
        ->assertSee('Aborted')
        ->assertSee(CriterionField::LifetimeValueMinor->value)
        // An aborted run did not find nobody. It did not look.
        ->assertSee(Render::NOT_MEASURED);
});

it('keeps one merchant’s calculation history out of another’s, despite a shared segment reference', function (): void {
    // `SegmentDefinition::runs()` joins on `segment_ref`, which is unique per
    // tenant rather than globally, so the bare relation crosses merchants.
    $mine = observableSegment('shared-ref', TestTenant::PRIMARY);
    observableSegment('shared-ref', TestTenant::OTHER);

    openVisit('session-b', 'person-2', TestTenant::OTHER);
    recordVisitEvent('session-b', 'page_view', TestTenant::OTHER);

    app(RunSegmentCalculation::class)(TestTenant::OTHER, 'shared-ref');

    Livewire::test(CalculationRunsRelationManager::class, [
        'ownerRecord' => $mine,
        'pageClass' => ViewSegment::class,
    ])->assertCanNotSeeTableRecords(SegmentCalculationRun::query()->where('tenant_id', TestTenant::OTHER)->get());
});

it('says on the segment page whether a criterion resolver is bound at all', function (): void {
    $segment = ordersSegment();

    Livewire::test(ViewSegment::class, ['record' => $segment->getKey()])
        ->assertSee(Seams::NO_CRITERION_RESOLVER);
});
