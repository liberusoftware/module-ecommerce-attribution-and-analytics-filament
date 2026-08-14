<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Liberu\Ecommerce\AttributionAnalytics\Data\DateRange;
use Liberu\Ecommerce\AttributionAnalytics\Data\Money;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\PanelTenant;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\Render;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Support\Seams;

it('renders a null rate as not measured and a real one as a percentage', function (): void {
    // Null is the funnel nobody entered. Zero is everyone who entered dropping
    // out. A merchant acts on the second and asks about the first.
    expect(Render::basisPoints(null))->toBe(Render::NOT_MEASURED)
        ->and(Render::basisPoints(0))->toBe('0.00%')
        ->and(Render::basisPoints(5000))->toBe('50.00%')
        ->and(Render::basisPoints(10000))->toBe('100.00%')
        ->and(Render::basisPoints(1234))->toBe('12.34%');
});

it('renders money with its currency or not at all', function (): void {
    expect(Render::money(null))->toBe(Render::NOT_AVAILABLE)
        ->and(Render::money(new Money(1999, 'GBP')))->toBe('19.99 GBP')
        ->and(Render::money(new Money(0, 'GBP')))->toBe('0.00 GBP')
        ->and(Render::money(new Money(500, 'JPY', 0)))->toBe('500 JPY');
});

it('renders a range with the zone it was bucketed in', function (): void {
    $range = new DateRange(
        CarbonImmutable::parse('2026-08-01 00:00:00', 'UTC'),
        CarbonImmutable::parse('2026-08-08 00:00:00', 'UTC'),
        'Pacific/Auckland',
    );

    expect(Render::range($range))->toContain('Pacific/Auckland')
        ->and(Render::range($range))->toContain('→');
});

it('renders an absent count as not measured', function (): void {
    expect(Render::count(null))->toBe(Render::NOT_MEASURED)
        ->and(Render::count(0))->toBe('0')
        ->and(Render::count(1234))->toBe('1,234');
});

it('answers the two seams separately, because their blast radii differ', function (): void {
    expect(Seams::transportIsBound())->toBeFalse()
        ->and(Seams::criterionResolverIsBound())->toBeFalse()
        ->and(Seams::NO_TRANSPORT)->toBe('No transport bound')
        // The sentence that must never be written in place of it.
        ->and(Seams::NO_TRANSPORT_EXPLANATION)->not->toContain('0 forwarded');
});

it('refuses to resolve an empty tenant, because that would match orphan rows', function (): void {
    PanelTenant::resolveUsing(fn (): string => '');

    expect(fn (): string => PanelTenant::current())->toThrow(RuntimeException::class);
});

it('refuses to resolve no tenant at all rather than returning null', function (): void {
    PanelTenant::resolveUsing(fn (): ?string => null);

    expect(fn (): string => PanelTenant::current())->toThrow(RuntimeException::class);
});

it('accepts an integer tenant key and hands it on as a string', function (): void {
    PanelTenant::resolveUsing(fn (): int => 42);

    expect(PanelTenant::current())->toBe('42');
});
