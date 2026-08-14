<?php

declare(strict_types=1);

use Liberu\Ecommerce\AttributionAnalytics\Actions\RegisterDestination;
use Liberu\Ecommerce\AttributionAnalytics\Enums\DiscrepancyReason;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Reconciliations\Pages\ListReconciliations;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Reconciliations\Pages\ViewReconciliation;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Tests\TestTenant;
use Liberu\Ecommerce\AttributionAnalytics\Models\ReconciliationFinding;
use Livewire\Livewire;

beforeEach(function (): void {
    declareCanonicalNames();
    app(RegisterDestination::class)(TestTenant::PRIMARY, 'ads', 'Ad network', ['purchase']);
});

it('records what the destination says it received, counting the rest itself', function (): void {
    Livewire::test(ListReconciliations::class)
        ->callAction('record', [
            'destination_ref' => 'ads',
            'from' => '2026-08-01',
            'to' => '2026-08-08',
            'timezone' => 'UTC',
            'acknowledged_count' => '0',
            'note' => 'Read from the ad network’s own report',
        ]);

    $finding = ReconciliationFinding::query()->firstOrFail();

    expect($finding->intended_count)->toBe(0)
        ->and($finding->forwarded_count)->toBe(0)
        ->and($finding->acknowledged_count)->toBe(0)
        ->and($finding->reason)->toBe(DiscrepancyReason::None)
        ->and($finding->timezone)->toBe('UTC');
});

it('records a destination counting more than we sent, without clamping it away', function (): void {
    openVisit('session-a', 'person-1');
    recordVisitEvent('session-a', 'purchase');

    Livewire::test(ListReconciliations::class)
        ->callAction('record', [
            'destination_ref' => 'ads',
            'from' => '2026-01-01',
            'to' => '2030-01-01',
            'timezone' => 'UTC',
            // A tag firing twice is a real and instructive discrepancy.
            'acknowledged_count' => '5',
            'note' => null,
        ]);

    $finding = ReconciliationFinding::query()->firstOrFail();

    expect($finding->reason)->toBe(DiscrepancyReason::OverDelivered)
        ->and($finding->acknowledged_count)->toBe(5);

    Livewire::test(ViewReconciliation::class, ['record' => $finding->getKey()])
        ->assertSee('+5')
        ->assertSee('More arrived than we sent');
});

it('renders a period whose intents were never sent as not acknowledged', function (): void {
    openVisit('session-a', 'person-1');
    recordVisitEvent('session-a', 'purchase');

    Livewire::test(ListReconciliations::class)
        ->callAction('record', [
            'destination_ref' => 'ads',
            'from' => '2026-01-01',
            'to' => '2030-01-01',
            'timezone' => 'UTC',
            'acknowledged_count' => '0',
            'note' => null,
        ]);

    expect(ReconciliationFinding::query()->firstOrFail()->reason)->toBe(DiscrepancyReason::NotAcknowledged);
});

it('offers no way to resolve, dismiss or re-send a finding', function (): void {
    Livewire::test(ListReconciliations::class)
        ->callAction('record', [
            'destination_ref' => 'ads',
            'from' => '2026-08-01',
            'to' => '2026-08-08',
            'timezone' => 'UTC',
            'acknowledged_count' => '0',
            'note' => null,
        ]);

    $finding = ReconciliationFinding::query()->firstOrFail();

    Livewire::test(ViewReconciliation::class, ['record' => $finding->getKey()])
        ->assertOk()
        ->assertDontSee('Resolve')
        ->assertDontSee('Dismiss')
        ->assertDontSee('Re-send')
        ->assertDontSee('Delete');

    // Nothing is offered because nothing is published: the page's header is
    // empty, and the resource closes edit and every destructive ability.
    $header = (fn (): array => $this->getHeaderActions())
        ->call(Livewire::test(ViewReconciliation::class, ['record' => $finding->getKey()])->instance());

    expect($header)->toBe([]);
});
