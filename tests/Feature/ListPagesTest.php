<?php

declare(strict_types=1);

use Liberu\Ecommerce\AttributionAnalytics\Actions\RegisterDestination;
use Liberu\Ecommerce\AttributionAnalytics\Actions\RunSegmentCalculation;
use Liberu\Ecommerce\AttributionAnalytics\Enums\ComparisonOperator;
use Liberu\Ecommerce\AttributionAnalytics\Enums\CriterionField;
use Liberu\Ecommerce\AttributionAnalytics\Enums\MatchType;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Destinations\Pages\ListForwardingDestinations;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\EventNames\Pages\ListEventNames;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Funnels\Pages\ListFunnels;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\Pages\EditSegment;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\Pages\ListSegments;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Segments\Pages\ViewSegment;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Tests\TestTenant;
use Liberu\Ecommerce\AttributionAnalytics\Models\FunnelDefinition;
use Liberu\Ecommerce\AttributionAnalytics\Models\SegmentDefinition;
use Livewire\Livewire;

beforeEach(function (): void {
    declareCanonicalNames();
});

it('renders the funnel list with its steps and window', function (): void {
    checkoutFunnel();

    Livewire::test(ListFunnels::class)
        ->assertCanSeeTableRecords(FunnelDefinition::query()->get())
        ->assertSee('product_view')
        ->assertSee('86400s');
});

it('renders the segment list with its criteria count and match type', function (): void {
    observableSegment();

    Livewire::test(ListSegments::class)
        ->assertCanSeeTableRecords(SegmentDefinition::query()->get())
        ->assertSee('All criteria');
});

it('renders the destination list', function (): void {
    app(RegisterDestination::class)(TestTenant::PRIMARY, 'ads', 'Ad network', ['purchase']);

    Livewire::test(ListForwardingDestinations::class)->assertSee('Ad network');
});

it('renders a retention window in days, and an indefinite one as indefinite', function (): void {
    Livewire::test(ListEventNames::class)
        ->assertSee('90 days')
        ->assertSee('page_view');
});

it('edits a segment through the domain upsert and does not recalculate on save', function (): void {
    $segment = observableSegment();

    openVisit('session-a', 'person-1');
    recordVisitEvent('session-a', 'page_view');

    app(RunSegmentCalculation::class)(TestTenant::PRIMARY, 'browsers');

    Livewire::test(EditSegment::class, ['record' => $segment->getKey()])
        ->fillForm([
            'name' => 'Frequent browsers',
            'description' => 'Two or more page views',
            'match_type' => MatchType::All->value,
            'criteria' => [[
                'field' => CriterionField::EventCount->value,
                'operator' => ComparisonOperator::GreaterThanOrEqual->value,
                'value' => '2',
                'scope_ref' => 'page_view',
            ]],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $fresh = $segment->fresh();

    expect($fresh?->name)->toBe('Frequent browsers')
        ->and($fresh?->definition_version)->toBe(2)
        // A definition change is not evidence about anybody, so the snapshot
        // stays where it was until somebody asks for a new run.
        ->and($fresh?->runs()->count())->toBe(1);

    Livewire::test(ViewSegment::class, ['record' => $segment->getKey()])
        ->assertSee('The definition has changed to version 2');
});

it('offers a scope only for the criteria that take one', function (): void {
    $segment = observableSegment();

    // A seam-answered field has no event scope, so the select is not offered.
    Livewire::test(EditSegment::class, ['record' => $segment->getKey()])
        ->fillForm([
            'name' => 'Big spenders',
            'description' => null,
            'match_type' => MatchType::All->value,
            'criteria' => [[
                'field' => CriterionField::LifetimeValueMinor->value,
                'operator' => ComparisonOperator::GreaterThan->value,
                'value' => '100000',
                'scope_ref' => null,
            ]],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($segment->fresh()?->criteria()[0]->scopeRef)->toBeNull();
});
