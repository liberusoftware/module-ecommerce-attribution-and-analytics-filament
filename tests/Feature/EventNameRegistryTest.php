<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Liberu\Ecommerce\AttributionAnalytics\Enums\CanonicalEventName;
use Liberu\Ecommerce\AttributionAnalytics\Exceptions\InvalidEventName;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\EventNames\Pages\CreateEventName;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\EventNames\Pages\ListEventNames;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Tests\TestTenant;
use Liberu\Ecommerce\AttributionAnalytics\Models\AnalyticsEvent;
use Liberu\Ecommerce\AttributionAnalytics\Models\EventNameRegistration;
use Livewire\Livewire;

it('declares an event name with its retention window', function (): void {
    Livewire::test(CreateEventName::class)
        ->fillForm([
            'name' => 'newsletter_signup',
            'description' => 'Someone gave us an address on the footer form',
            'retention_days' => '365',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $registration = EventNameRegistration::query()->where('name', 'newsletter_signup')->firstOrFail();

    // A Filament numeric input hands back a string and the domain takes ?int.
    // Livewire would swallow the TypeError whole and nothing would be written,
    // so this assertion is about the cast as much as the value.
    expect($registration->retention_days)->toBe(365)
        ->and($registration->tenant_id)->toBe(TestTenant::PRIMARY)
        ->and($registration->is_canonical)->toBeFalse();
});

it('leaves retention null when none is given, which means kept indefinitely', function (): void {
    Livewire::test(CreateEventName::class)
        ->fillForm(['name' => 'kiosk_scan', 'description' => null, 'retention_days' => null])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(EventNameRegistration::query()->where('name', 'kiosk_scan')->firstOrFail()->retention_days)->toBeNull();
});

it('refuses a malformed name through the domain rather than through the form', function (): void {
    Livewire::test(CreateEventName::class)
        ->fillForm(['name' => 'Page View!', 'description' => null, 'retention_days' => null])
        ->call('create')
        ->assertActionHalted('create');

    expect(EventNameRegistration::query()->count())->toBe(0);
})->throws(InvalidEventName::class);

it('declares the canonical names for this merchant only', function (): void {
    Livewire::test(ListEventNames::class)->callAction('registerCanonical');

    expect(EventNameRegistration::query()->where('tenant_id', TestTenant::PRIMARY)->count())
        ->toBe(count(CanonicalEventName::cases()))
        ->and(EventNameRegistration::query()->where('tenant_id', TestTenant::OTHER)->count())->toBe(0);
});

it('prunes only this merchant’s expired events, and only names with a window', function (): void {
    declareCanonicalNames(TestTenant::PRIMARY);
    declareCanonicalNames(TestTenant::OTHER);

    openVisit('session-a', 'person-1', TestTenant::PRIMARY);
    openVisit('session-b', 'person-2', TestTenant::OTHER);

    // page_view is kept 90 days by the module's own canonical window.
    recordVisitEvent('session-a', 'page_view', TestTenant::PRIMARY, CarbonImmutable::now()->subDays(200));
    recordVisitEvent('session-a', 'purchase', TestTenant::PRIMARY, CarbonImmutable::now()->subDays(200));
    recordVisitEvent('session-b', 'page_view', TestTenant::OTHER, CarbonImmutable::now()->subDays(200));

    Livewire::test(ListEventNames::class)->callAction('prune');

    expect(AnalyticsEvent::query()->where('tenant_id', TestTenant::PRIMARY)->where('name', 'page_view')->count())->toBe(0)
        // A purchase is worth seven years, so it stays.
        ->and(AnalyticsEvent::query()->where('tenant_id', TestTenant::PRIMARY)->where('name', 'purchase')->count())->toBe(1)
        // And no all-merchants variant exists anywhere in this panel.
        ->and(AnalyticsEvent::query()->where('tenant_id', TestTenant::OTHER)->count())->toBe(1);
});

it('says nothing had expired rather than reporting a zero', function (): void {
    declareCanonicalNames();

    Livewire::test(ListEventNames::class)
        ->callAction('prune')
        ->assertNotified('Nothing had expired');
});
