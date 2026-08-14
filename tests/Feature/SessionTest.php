<?php

declare(strict_types=1);

use Liberu\Ecommerce\AttributionAnalytics\Data\CampaignContext;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Sessions\Pages\ListTrackingSessions;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Sessions\Pages\ViewTrackingSession;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Sessions\RelationManagers\SessionEventsRelationManager;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Tests\TestTenant;
use Liberu\Ecommerce\AttributionAnalytics\Models\AnalyticsEvent;
use Liberu\Ecommerce\AttributionAnalytics\Models\TrackingSession;
use Livewire\Livewire;

beforeEach(function (): void {
    declareCanonicalNames(TestTenant::PRIMARY);
    declareCanonicalNames(TestTenant::OTHER);
});

it('shows the campaign a visit arrived with, captured once at arrival', function (): void {
    openVisit('session-a', 'person-1', campaign: new CampaignContext('newsletter', 'email', 'spring', 'jackets', 'hero'));

    $session = TrackingSession::query()->where('session_ref', 'session-a')->firstOrFail();

    Livewire::test(ViewTrackingSession::class, ['record' => $session->getKey()])
        ->assertSee('newsletter')
        ->assertSee('spring')
        ->assertSee('jackets');
});

it('shows the consent in force when the visit opened as a fact about the visit', function (): void {
    openVisit('session-a', 'person-1');

    $session = TrackingSession::query()->where('session_ref', 'session-a')->firstOrFail();

    Livewire::test(ViewTrackingSession::class, ['record' => $session->getKey()])
        // `create()` does not read column defaults back, so this boolean would
        // be null where the docblock promises a bool if the domain model had no
        // `$attributes` default. A surface is what pays for that.
        ->assertSee('Permitted');
});

it('has no IP address and no user agent to show', function (): void {
    openVisit('session-a', 'person-1');

    $session = TrackingSession::query()->where('session_ref', 'session-a')->firstOrFail();

    expect(array_keys($session->getAttributes()))
        ->not->toContain('ip_address')
        ->not->toContain('user_agent')
        ->not->toContain('referrer_url')
        ->not->toContain('page_url');
});

it('keeps one merchant’s events out of another’s visit, despite a shared session reference', function (): void {
    // `TrackingSession::events()` joins on `session_ref`, which the migration
    // makes unique per tenant rather than globally.
    openVisit('session-shared', 'person-1', TestTenant::PRIMARY);
    openVisit('session-shared', 'person-2', TestTenant::OTHER);

    recordVisitEvent('session-shared', 'page_view', TestTenant::PRIMARY);
    recordVisitEvent('session-shared', 'purchase', TestTenant::OTHER);

    $mine = TrackingSession::query()
        ->where('tenant_id', TestTenant::PRIMARY)
        ->where('session_ref', 'session-shared')
        ->firstOrFail();

    Livewire::test(SessionEventsRelationManager::class, [
        'ownerRecord' => $mine,
        'pageClass' => ViewTrackingSession::class,
    ])
        ->assertCanSeeTableRecords(AnalyticsEvent::query()->where('tenant_id', TestTenant::PRIMARY)->get())
        ->assertCanNotSeeTableRecords(AnalyticsEvent::query()->where('tenant_id', TestTenant::OTHER)->get());
});

it('lists this merchant’s visits only', function (): void {
    openVisit('session-a', 'person-1', TestTenant::PRIMARY);
    openVisit('session-b', 'person-2', TestTenant::OTHER);

    Livewire::test(ListTrackingSessions::class)
        ->assertCanSeeTableRecords(TrackingSession::query()->where('tenant_id', TestTenant::PRIMARY)->get())
        ->assertCanNotSeeTableRecords(TrackingSession::query()->where('tenant_id', TestTenant::OTHER)->get());
});

it('offers nothing that would write to a visit', function (): void {
    openVisit('session-a', 'person-1');

    $session = TrackingSession::query()->firstOrFail();

    $header = (fn (): array => $this->getHeaderActions())
        ->call(Livewire::test(ViewTrackingSession::class, ['record' => $session->getKey()])->instance());

    expect($header)->toBe([]);
});
