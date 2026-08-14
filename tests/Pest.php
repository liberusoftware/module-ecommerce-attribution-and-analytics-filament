<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Liberu\Ecommerce\AttributionAnalytics\Actions\OpenSession;
use Liberu\Ecommerce\AttributionAnalytics\Actions\RecordConsent;
use Liberu\Ecommerce\AttributionAnalytics\Actions\RecordEvent;
use Liberu\Ecommerce\AttributionAnalytics\Actions\RegisterCanonicalEventNames;
use Liberu\Ecommerce\AttributionAnalytics\Data\CampaignContext;
use Liberu\Ecommerce\AttributionAnalytics\Data\EventDraft;
use Liberu\Ecommerce\AttributionAnalytics\Data\EventRecord;
use Liberu\Ecommerce\AttributionAnalytics\Data\SessionRecord;
use Liberu\Ecommerce\AttributionAnalytics\Enums\ConsentPurpose;
use Liberu\Ecommerce\AttributionAnalytics\Enums\ConsentState;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Tests\TestCase;
use Liberu\Ecommerce\AttributionAnalytics\Filament\Tests\TestTenant;

uses(TestCase::class, RefreshDatabase::class)
    ->beforeEach(fn () => TestTenant::reset())
    ->in(__DIR__.'/Feature');

/** The nine names the module defines, so a funnel or a destination has something legal to name. */
function declareCanonicalNames(string $tenantId = TestTenant::PRIMARY): void
{
    app(RegisterCanonicalEventNames::class)($tenantId, 'actor:test');
}

/** Measurement consent, which is prior to every write in this module. */
function permitMeasurement(string $subjectRef, string $tenantId = TestTenant::PRIMARY): void
{
    app(RecordConsent::class)(
        $tenantId,
        $subjectRef,
        ConsentPurpose::Measurement,
        ConsentState::Granted,
        CarbonImmutable::now()->subYear(),
    );
}

/** Forwarding consent, which is a separate answer to a separate question. */
function permitForwarding(string $subjectRef, string $tenantId = TestTenant::PRIMARY): void
{
    app(RecordConsent::class)(
        $tenantId,
        $subjectRef,
        ConsentPurpose::Forwarding,
        ConsentState::Granted,
        CarbonImmutable::now()->subYear(),
    );
}

/**
 * A visit opened the way the domain opens one, with the consent it needs
 * already in force.
 */
function openVisit(
    string $sessionRef = 'session-1',
    ?string $personRef = 'person-1',
    string $tenantId = TestTenant::PRIMARY,
    ?CampaignContext $campaign = null,
): SessionRecord {
    $subject = $personRef ?? $sessionRef;

    permitMeasurement($subject, $tenantId);
    permitForwarding($subject, $tenantId);

    return app(OpenSession::class)(
        $tenantId,
        $sessionRef,
        $personRef,
        $campaign ?? new CampaignContext('newsletter', 'email', 'spring'),
        'GB',
    );
}

/** One observation, recorded through the published action rather than inserted. */
function recordVisitEvent(
    string $sessionRef = 'session-1',
    string $name = 'page_view',
    string $tenantId = TestTenant::PRIMARY,
    ?CarbonImmutable $occurredAt = null,
    ?string $searchTerm = null,
): EventRecord {
    return app(RecordEvent::class)($tenantId, new EventDraft(
        $name,
        $sessionRef,
        $occurredAt ?? CarbonImmutable::now()->subHour(),
        searchTerm: $searchTerm,
    ));
}
