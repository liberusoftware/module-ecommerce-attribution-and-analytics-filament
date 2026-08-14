<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Liberu\Ecommerce\AttributionAnalytics\Actions\DefineFunnel;
use Liberu\Ecommerce\AttributionAnalytics\Enums\RollupKind;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Funnels\Pages\CreateFunnel;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Funnels\Pages\EditFunnel;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Resources\Funnels\Pages\ViewFunnel;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\Render;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Tests\TestTenant;
use Liberu\Ecommerce\AttributionAnalytics\Models\FunnelDefinition;
use Liberu\Ecommerce\AttributionAnalytics\Models\Rollup;
use Livewire\Livewire;

beforeEach(function (): void {
    declareCanonicalNames(TestTenant::PRIMARY);
    declareCanonicalNames(TestTenant::OTHER);
});

function checkoutFunnel(string $tenantId = TestTenant::PRIMARY): FunnelDefinition
{
    return app(DefineFunnel::class)($tenantId, 'checkout', 'Checkout', ['product_view', 'add_to_cart', 'purchase'], 86400);
}

it('declares a funnel from registered event names', function (): void {
    Livewire::test(CreateFunnel::class)
        ->fillForm([
            'name' => 'Checkout',
            'funnel_ref' => 'checkout',
            'window_seconds' => '86400',
            'steps' => [['step' => 'product_view'], ['step' => 'purchase']],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $funnel = FunnelDefinition::query()->where('funnel_ref', 'checkout')->firstOrFail();

    expect($funnel->steps)->toBe(['product_view', 'purchase'])
        ->and($funnel->window_seconds)->toBe(86400)
        ->and($funnel->definition_version)->toBe(1)
        ->and($funnel->tenant_id)->toBe(TestTenant::PRIMARY);
});

it('raises the definition version when the steps change and not when the name does', function (): void {
    $funnel = checkoutFunnel();

    Livewire::test(EditFunnel::class, ['record' => $funnel->getKey()])
        ->fillForm(['name' => 'Renamed', 'window_seconds' => '86400', 'steps' => [['step' => 'product_view'], ['step' => 'add_to_cart'], ['step' => 'purchase']]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($funnel->fresh()?->definition_version)->toBe(1);

    Livewire::test(EditFunnel::class, ['record' => $funnel->getKey()])
        ->fillForm(['name' => 'Renamed', 'window_seconds' => '86400', 'steps' => [['step' => 'product_view'], ['step' => 'purchase']]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($funnel->fresh()?->definition_version)->toBe(2);
});

it('renders a funnel nobody entered as not measured rather than as zero per cent', function (): void {
    $funnel = checkoutFunnel();

    $page = Livewire::test(ViewFunnel::class, ['record' => $funnel->getKey()]);

    expect($page->instance()->measurement()->completionBasisPoints())->toBeNull();

    $page->assertSee(Render::NOT_MEASURED)
        // The thing a merchant would act on, and the thing that must not appear.
        ->assertDontSee('0.00%');
});

it('renders a real completion rate as basis points turned into a percentage', function (): void {
    $funnel = checkoutFunnel();

    $at = CarbonImmutable::now()->subDays(2);

    // Two visits enter, one completes: 5,000 basis points.
    openVisit('session-a', 'person-1');
    recordVisitEvent('session-a', 'product_view', occurredAt: $at);
    recordVisitEvent('session-a', 'add_to_cart', occurredAt: $at->addMinute());
    recordVisitEvent('session-a', 'purchase', occurredAt: $at->addMinutes(2));

    openVisit('session-b', 'person-2');
    recordVisitEvent('session-b', 'product_view', occurredAt: $at);

    $page = Livewire::test(ViewFunnel::class, ['record' => $funnel->getKey()]);

    expect($page->instance()->measurement()->completionBasisPoints())->toBe(5000);

    $page->assertSee('50.00%');
});

it('measures only this merchant’s events', function (): void {
    $funnel = checkoutFunnel();
    checkoutFunnel(TestTenant::OTHER);

    $at = CarbonImmutable::now()->subDay();

    openVisit('session-x', 'person-9', TestTenant::OTHER);
    recordVisitEvent('session-x', 'product_view', TestTenant::OTHER, $at);
    recordVisitEvent('session-x', 'add_to_cart', TestTenant::OTHER, $at->addMinute());
    recordVisitEvent('session-x', 'purchase', TestTenant::OTHER, $at->addMinutes(2));

    $page = Livewire::test(ViewFunnel::class, ['record' => $funnel->getKey()]);

    expect($page->instance()->measurement()->completionBasisPoints())->toBeNull();
});

it('names the range and the timezone it measured over', function (): void {
    $funnel = checkoutFunnel();

    Livewire::test(ViewFunnel::class, ['record' => $funnel->getKey()])
        ->assertSee('(UTC)')
        ->callAction('setRange', ['from' => '2026-01-01', 'to' => '2026-02-01', 'timezone' => 'Pacific/Auckland'])
        ->assertSee('(Pacific/Auckland)');
});

it('stores a rollup when an operator asks, and never on its own', function (): void {
    $funnel = checkoutFunnel();

    $at = CarbonImmutable::now()->subDay();
    openVisit('session-a', 'person-1');
    recordVisitEvent('session-a', 'product_view', occurredAt: $at);

    expect(Rollup::query()->count())->toBe(0);

    Livewire::test(ViewFunnel::class, ['record' => $funnel->getKey()])
        ->callAction('computeRollup');

    $rollups = Rollup::query()->where('kind', RollupKind::FunnelStep->value)->get();

    expect($rollups)->toHaveCount(3)
        ->and($rollups->first()?->timezone)->toBe('UTC')
        ->and($rollups->first()?->computed_at)->not->toBeNull();
});
