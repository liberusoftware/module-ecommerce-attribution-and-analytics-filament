<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Liberu\Ecommerce\AttributionAnalytics\Data\CampaignContext;
use Liberu\Ecommerce\AttributionAnalytics\Enums\RollupKind;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Rollups\Pages\ListRollups;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Rollups\Pages\ViewRollup;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Tests\TestTenant;
use Liberu\Ecommerce\AttributionAnalytics\Models\Rollup;
use Livewire\Livewire;

beforeEach(function (): void {
    declareCanonicalNames(TestTenant::PRIMARY);
    declareCanonicalNames(TestTenant::OTHER);
});

it('takes an event reading only when an operator asks', function (): void {
    openVisit('session-a', 'person-1');
    recordVisitEvent('session-a', 'page_view', occurredAt: CarbonImmutable::now()->subDay());

    expect(Rollup::query()->count())->toBe(0);

    Livewire::test(ListRollups::class)
        ->callAction('computeEventRollup', [
            'event_name' => 'page_view',
            'dimension_ref' => null,
            'from' => CarbonImmutable::now()->subDays(7)->format('Y-m-d'),
            'to' => CarbonImmutable::now()->addDay()->format('Y-m-d'),
            'timezone' => 'UTC',
        ]);

    $rollup = Rollup::query()->firstOrFail();

    expect($rollup->kind)->toBe(RollupKind::EventOccurrences)
        ->and($rollup->occurrences)->toBe(1)
        ->and($rollup->tenant_id)->toBe(TestTenant::PRIMARY);
});

it('stamps a reading with the timezone it was bucketed in', function (): void {
    openVisit('session-a', 'person-1');
    recordVisitEvent('session-a', 'page_view', occurredAt: CarbonImmutable::now()->subDay());

    Livewire::test(ListRollups::class)
        ->callAction('computeEventRollup', [
            'event_name' => 'page_view',
            'dimension_ref' => null,
            'from' => CarbonImmutable::now()->subDays(7)->format('Y-m-d'),
            'to' => CarbonImmutable::now()->addDay()->format('Y-m-d'),
            'timezone' => 'Pacific/Auckland',
        ]);

    expect(Rollup::query()->firstOrFail()->timezone)->toBe('Pacific/Auckland');

    Livewire::test(ListRollups::class)->assertSee('(Pacific/Auckland)');
});

it('takes a campaign reading against the campaign the session arrived with', function (): void {
    openVisit('session-a', 'person-1', campaign: new CampaignContext('newsletter', 'email', 'spring'));
    recordVisitEvent('session-a', 'purchase', occurredAt: CarbonImmutable::now()->subDay());

    Livewire::test(ListRollups::class)
        ->callAction('computeCampaignRollup', [
            'campaign_name' => 'spring',
            'event_name' => 'purchase',
            'from' => CarbonImmutable::now()->subDays(7)->format('Y-m-d'),
            'to' => CarbonImmutable::now()->addDay()->format('Y-m-d'),
            'timezone' => 'UTC',
        ]);

    $rollup = Rollup::query()->where('kind', RollupKind::CampaignConversions->value)->firstOrFail();

    expect($rollup->occurrences)->toBe(1)
        ->and($rollup->definition_ref)->toBe('spring');
});

it('renders an amount nobody reported as not available rather than as zero money', function (): void {
    openVisit('session-a', 'person-1');
    recordVisitEvent('session-a', 'page_view', occurredAt: CarbonImmutable::now()->subDay());

    Livewire::test(ListRollups::class)
        ->callAction('computeEventRollup', [
            'event_name' => 'page_view',
            'dimension_ref' => null,
            'from' => CarbonImmutable::now()->subDays(7)->format('Y-m-d'),
            'to' => CarbonImmutable::now()->addDay()->format('Y-m-d'),
            'timezone' => 'UTC',
        ]);

    Livewire::test(ViewRollup::class, ['record' => Rollup::query()->firstOrFail()->getKey()])
        ->assertSee('Not available')
        ->assertSee('Nothing recomputes this');
});

it('shows only this merchant’s readings', function (): void {
    Rollup::query()->create([
        'tenant_id' => TestTenant::OTHER,
        'kind' => RollupKind::EventOccurrences,
        'definition_ref' => 'page_view',
        'definition_version' => 1,
        'range_from' => CarbonImmutable::now()->subDay(),
        'range_to' => CarbonImmutable::now(),
        'timezone' => 'UTC',
        'computed_at' => CarbonImmutable::now(),
    ]);

    Livewire::test(ListRollups::class)
        ->assertCanNotSeeTableRecords(Rollup::query()->where('tenant_id', TestTenant::OTHER)->get());
});
