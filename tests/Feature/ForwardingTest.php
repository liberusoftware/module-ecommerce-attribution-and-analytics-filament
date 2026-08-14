<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Liberu\Ecommerce\AttributionAnalytics\Actions\RegisterDestination;
use Liberu\Ecommerce\AttributionAnalytics\Contracts\DeliversForwardedConversion;
use Liberu\Ecommerce\AttributionAnalytics\Data\EventRecord;
use Liberu\Ecommerce\AttributionAnalytics\Data\ForwardingReceipt;
use Liberu\Ecommerce\AttributionAnalytics\Enums\ForwardingStatus;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Destinations\Pages\CreateForwardingDestination;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Destinations\Pages\ViewForwardingDestination;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\ForwardingIntents\Pages\ListForwardingIntents;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\Seams;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Tests\TestTenant;
use Liberu\Ecommerce\AttributionAnalytics\Models\ForwardingDestination;
use Liberu\Ecommerce\AttributionAnalytics\Models\ForwardingIntent;
use Livewire\Livewire;

beforeEach(function (): void {
    declareCanonicalNames(TestTenant::PRIMARY);
    declareCanonicalNames(TestTenant::OTHER);
});

/** A transport the host would supply. Nothing in this package implements one. */
final class AcceptingTransport implements DeliversForwardedConversion
{
    public function deliver(string $tenantId, string $destinationRef, EventRecord $event): ForwardingReceipt
    {
        return ForwardingReceipt::accepted('ack-'.$event->eventRef);
    }
}

final class RefusingTransport implements DeliversForwardedConversion
{
    public function deliver(string $tenantId, string $destinationRef, EventRecord $event): ForwardingReceipt
    {
        return ForwardingReceipt::rejected('The destination rejected the payload.');
    }
}

function anIntent(string $tenantId = TestTenant::PRIMARY, string $sessionRef = 'session-a'): ForwardingIntent
{
    app(RegisterDestination::class)($tenantId, 'ads', 'Ad network', ['purchase']);

    openVisit($sessionRef, 'person-1', $tenantId);
    $event = recordVisitEvent($sessionRef, 'purchase', $tenantId);

    // `RecordEvent` intends the forwarding itself, inside the write. Recording
    // is where the outbox row is created; delivery is the separate step.
    return ForwardingIntent::query()
        ->where('tenant_id', $tenantId)
        ->where('event_ref', $event->eventRef)
        ->firstOrFail();
}

it('registers a destination from declared event names and stores no credential', function (): void {
    Livewire::test(CreateForwardingDestination::class)
        ->fillForm([
            'name' => 'Ad network',
            'destination_ref' => 'ads',
            'forwarded_event_names' => ['purchase'],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $destination = ForwardingDestination::query()->where('destination_ref', 'ads')->firstOrFail();

    expect($destination->forwarded_event_names)->toBe(['purchase'])
        ->and($destination->getAttributes())->not->toHaveKey('credential')
        ->and($destination->getAttributes())->not->toHaveKey('api_key');
});

it('says no transport is bound rather than reporting zero forwarded', function (): void {
    anIntent();

    expect(Seams::transportIsBound())->toBeFalse();

    Livewire::test(ListForwardingIntents::class)
        ->assertSee(Seams::NO_TRANSPORT)
        // The sentence a merchant would read as their tag manager rejecting
        // everything, and which must never appear when nothing was ever sent.
        ->assertDontSee('0 forwarded');
});

it('says the same thing on the destination itself', function (): void {
    $destination = ForwardingDestination::query()->create([
        'tenant_id' => TestTenant::PRIMARY,
        'destination_ref' => 'ads',
        'name' => 'Ad network',
        'forwarded_event_names' => ['purchase'],
    ]);

    Livewire::test(ViewForwardingDestination::class, ['record' => $destination->getKey()])
        ->assertSee(Seams::NO_TRANSPORT);
});

it('offers no delivery button when nothing in this application can send', function (): void {
    $intent = anIntent();

    Livewire::test(ListForwardingIntents::class)
        ->assertActionHidden(TestAction::make('deliver')->table($intent->intent_ref));
});

it('offers delivery once a transport is bound, and records the acknowledgement', function (): void {
    $intent = anIntent();

    app()->bind(DeliversForwardedConversion::class, AcceptingTransport::class);

    Livewire::test(ListForwardingIntents::class)
        ->assertActionVisible(TestAction::make('deliver')->table($intent->intent_ref))
        ->callAction(TestAction::make('deliver')->table($intent->intent_ref))
        ->assertNotified('Delivered');

    $settled = $intent->fresh();

    expect($settled?->status)->toBe(ForwardingStatus::Delivered)
        ->and($settled?->acknowledgement)->toBeString()
        ->and($settled?->attempts)->toBe(1);
});

it('records a refusal as the destination’s own answer, not as ours', function (): void {
    $intent = anIntent();

    app()->bind(DeliversForwardedConversion::class, RefusingTransport::class);

    Livewire::test(ListForwardingIntents::class)
        ->callAction(TestAction::make('deliver')->table($intent->intent_ref))
        ->assertNotified('The destination refused it');

    expect($intent->fresh()?->status)->toBe(ForwardingStatus::Failed)
        ->and($intent->fresh()?->failure_reason)->toBe('The destination rejected the payload.');
});

it('hides delivery on an intent already delivered, because a duplicate conversion is worse than a missing one', function (): void {
    $intent = anIntent();

    app()->bind(DeliversForwardedConversion::class, AcceptingTransport::class);

    Livewire::test(ListForwardingIntents::class)
        ->callAction(TestAction::make('deliver')->table($intent->intent_ref));

    Livewire::test(ListForwardingIntents::class)
        ->assertActionHidden(TestAction::make('deliver')->table($intent->intent_ref));
});

it('feeds the queue from the domain query and shows only this merchant’s intents', function (): void {
    anIntent(TestTenant::PRIMARY, 'session-a');
    anIntent(TestTenant::OTHER, 'session-b');

    // `assertCountTableRecords` cannot see a custom-data table: it falls
    // through to the Eloquent query's count rather than the records source.
    $records = Livewire::test(ListForwardingIntents::class)->instance()->getTable()->getRecords();

    expect($records)->toHaveCount(1)
        ->and(ForwardingIntent::query()->count())->toBe(2);
});

it('filters the queue by state without touching anything a shopper typed', function (): void {
    anIntent();

    $page = Livewire::test(ListForwardingIntents::class)->filterTable('status', ForwardingStatus::Delivered->value);

    expect($page->instance()->getTable()->getRecords())->toHaveCount(0);
});
