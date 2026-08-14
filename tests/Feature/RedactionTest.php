<?php

declare(strict_types=1);

use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Events\Pages\ListAnalyticsEvents;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Tests\TestTenant;
use Liberu\Ecommerce\AttributionAnalytics\Models\AnalyticsEvent;
use Liberu\Ecommerce\AttributionAnalytics\Models\TrackingSession;
use Livewire\Livewire;

beforeEach(function (): void {
    declareCanonicalNames(TestTenant::PRIMARY);
    declareCanonicalNames(TestTenant::OTHER);
});

it('erases a person by redacting rather than by deleting', function (): void {
    openVisit('session-a', 'person-1');
    recordVisitEvent('session-a', 'search', searchTerm: 'something private');
    recordVisitEvent('session-a', 'purchase');

    Livewire::test(ListAnalyticsEvents::class)
        ->callAction('redactPerson', ['person_ref' => 'person-1', 'reason' => 'Erasure request']);

    // The events survive. Deleting them would destroy the rollups computed from
    // them and make last quarter's report irreproducible.
    expect(AnalyticsEvent::query()->where('tenant_id', TestTenant::PRIMARY)->count())->toBe(2)
        ->and(AnalyticsEvent::query()->whereNotNull('person_ref')->where('tenant_id', TestTenant::PRIMARY)->count())->toBe(0)
        ->and(AnalyticsEvent::query()->whereNotNull('search_term')->where('tenant_id', TestTenant::PRIMARY)->count())->toBe(0)
        ->and(TrackingSession::query()->where('tenant_id', TestTenant::PRIMARY)->whereNotNull('person_ref')->count())->toBe(0);
});

it('leaves the same person’s record at another merchant untouched', function (): void {
    openVisit('session-a', 'person-1', TestTenant::PRIMARY);
    recordVisitEvent('session-a', 'page_view', TestTenant::PRIMARY);

    openVisit('session-b', 'person-1', TestTenant::OTHER);
    recordVisitEvent('session-b', 'page_view', TestTenant::OTHER);

    Livewire::test(ListAnalyticsEvents::class)
        ->callAction('redactPerson', ['person_ref' => 'person-1', 'reason' => null]);

    expect(AnalyticsEvent::query()->where('tenant_id', TestTenant::OTHER)->where('person_ref', 'person-1')->count())->toBe(1);
});

it('reports what it touched without saying whether the person exists elsewhere', function (): void {
    openVisit('session-a', 'person-1');
    recordVisitEvent('session-a', 'page_view');
    openVisit('session-b', 'person-1', TestTenant::OTHER);

    Livewire::test(ListAnalyticsEvents::class)
        ->callAction('redactPerson', ['person_ref' => 'person-1', 'reason' => null])
        ->assertNotified();
});

it('offers erasure and nothing else that writes to an event', function (): void {
    $page = Livewire::test(ListAnalyticsEvents::class);

    $page->assertActionExists('redactPerson')
        ->assertActionDoesNotExist('create')
        ->assertActionDoesNotExist('delete');
});
