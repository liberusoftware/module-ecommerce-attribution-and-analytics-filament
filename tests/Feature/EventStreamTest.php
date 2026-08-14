<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Events\AnalyticsEventResource;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Events\Pages\ListAnalyticsEvents;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Events\Pages\ViewAnalyticsEvent;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Tests\TestTenant;
use Liberu\Ecommerce\AttributionAnalytics\Models\AnalyticsEvent;
use Livewire\Livewire;

beforeEach(function (): void {
    declareCanonicalNames(TestTenant::PRIMARY);
    declareCanonicalNames(TestTenant::OTHER);
});

it('lists this merchant’s events and not another merchant’s', function (): void {
    openVisit('session-a', 'person-1', TestTenant::PRIMARY);
    recordVisitEvent('session-a', 'page_view', TestTenant::PRIMARY);

    // The same person, the same session reference, a different merchant. A test
    // with one merchant passes whether or not the tenant predicate is there.
    openVisit('session-a', 'person-1', TestTenant::OTHER);
    recordVisitEvent('session-a', 'purchase', TestTenant::OTHER);

    Livewire::test(ListAnalyticsEvents::class)
        ->assertCanSeeTableRecords(AnalyticsEvent::query()->where('tenant_id', TestTenant::PRIMARY)->get())
        ->assertCanNotSeeTableRecords(AnalyticsEvent::query()->where('tenant_id', TestTenant::OTHER)->get());
});

it('shows the other merchant’s events once the panel is showing that merchant', function (): void {
    openVisit('session-a', 'person-1', TestTenant::OTHER);
    recordVisitEvent('session-a', 'purchase', TestTenant::OTHER);

    TestTenant::use(TestTenant::OTHER);

    Livewire::test(ListAnalyticsEvents::class)
        ->assertCanSeeTableRecords(AnalyticsEvent::query()->where('tenant_id', TestTenant::OTHER)->get());
});

it('makes nothing shopper-typed searchable', function (): void {
    // Both a table search and a filter's state persist into the query string,
    // so a searchable search term would put a shopper's words into an
    // operator's history, bookmarks and pasted links.
    $columns = AnalyticsEventResource::table(
        Table::make(Livewire::test(ListAnalyticsEvents::class)->instance())
    )->getColumns();

    $searchable = array_keys(array_filter(
        $columns,
        static fn (mixed $column): bool => $column instanceof TextColumn && $column->isSearchable(),
    ));

    expect($searchable)->toBe([])
        ->and(array_keys($columns))->not->toContain('search_term');
});

it('filters only on declared event names', function (): void {
    openVisit('session-a', 'person-1');
    recordVisitEvent('session-a', 'page_view');
    recordVisitEvent('session-a', 'purchase');

    $filters = AnalyticsEventResource::table(
        Table::make(Livewire::test(ListAnalyticsEvents::class)->instance())
    )->getFilters();

    expect(array_keys($filters))->toBe(['name']);

    Livewire::test(ListAnalyticsEvents::class)
        ->filterTable('name', 'purchase')
        ->assertCanSeeTableRecords(AnalyticsEvent::query()->where('name', 'purchase')->get())
        ->assertCanNotSeeTableRecords(AnalyticsEvent::query()->where('name', 'page_view')->get());
});

it('offers no create or edit route for an event', function (): void {
    $pages = array_keys(AnalyticsEventResource::getPages());

    expect($pages)->toBe(['index', 'view']);
});

it('renders one event, its two times and its search term', function (): void {
    openVisit('session-a', 'person-1');
    $event = recordVisitEvent('session-a', 'search', occurredAt: CarbonImmutable::parse('2026-08-01 09:00:00'), searchTerm: 'waterproof jacket');

    $model = AnalyticsEvent::query()->where('event_ref', $event->eventRef)->firstOrFail();

    Livewire::test(ViewAnalyticsEvent::class, ['record' => $model->getKey()])
        ->assertOk()
        // The search term is legible on the record's own page, where an
        // operator arrived on purpose. It is simply not a thing you can look
        // for.
        ->assertSee('waterproof jacket');
});

it('renders an amount that was never reported as not available rather than as zero', function (): void {
    openVisit('session-a', 'person-1');
    $event = recordVisitEvent('session-a', 'page_view');

    $model = AnalyticsEvent::query()->where('event_ref', $event->eventRef)->firstOrFail();

    Livewire::test(ViewAnalyticsEvent::class, ['record' => $model->getKey()])
        ->assertSee('Not available')
        ->assertDontSee('0.00');
});
