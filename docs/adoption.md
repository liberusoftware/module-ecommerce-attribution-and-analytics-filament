# Adopting the Attribution and Analytics panel

## 1. Composer

The domain package is not on Packagist, so the **host** needs the VCS repository
entry as well. Composer honours `repositories` only from the root manifest, so
the entry in this package's own `composer.json` serves this package's CI and
does nothing for you:

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/liberusoftware/module-ecommerce-attribution-and-analytics" },
        { "type": "vcs", "url": "https://github.com/liberusoftware/module-ecommerce-attribution-and-analytics-filament" }
    ]
}
```

```bash
composer require liberusoftware/ecommerce-attribution-and-analytics-filament:^0.1
```

Composer boots nothing: `extra.laravel.providers` is empty on purpose. The
host's `ModuleManagerServiceProvider` globs `config('modules.paths')` for
`*/module.json` and registers only modules named in `MODULES_ENABLED`. Add both
the domain module and this one:

```dotenv
MODULES_ENABLED=ecommerce-attribution-and-analytics,ecommerce-attribution-and-analytics-filament
```

## 2. Attach the plugin to the panels you mean to

```php
use Filament\Facades\Filament;
use Filament\Panel;
use Liberu\Ecommerce\AttributionAnalytics\Filament\AttributionAnalyticsPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        ->id('admin')
        ->plugin(
            AttributionAnalyticsPlugin::make()
                ->tenantUsing(fn (): string => (string) Filament::getTenant()?->getKey()),
        );
}
```

Attach it to your **merchant** panel and not to a shopper-facing one. Every
surface in this package is operator work — an event stream, a forwarding queue,
a reconciliation ledger. The shopper's only decision in this module is their
measurement consent, and that is the `-livewire` package's single component.

`tenantUsing()` is optional and defaults to `Filament::getTenant()`. Supply it
if your tenancy is not Filament's — a team resolved from the request, a store
resolved from the host header. It throws rather than resolving null or an empty
string, deliberately: `where('tenant_id', null)` compiles to `is null` and lists
exactly the orphan rows a scope was meant to hide.

## 3. What stays in your application

**`AnalyticsService` is not extracted, not ported and not reimplemented.**

Three different things get called "analytics", and only two of them are this
module's:

1. **A record of something that happened** — an event. Ours.
2. **A restatement of somebody else's current state** — "revenue last 30 days",
   "low stock products", "top customers by lifetime value". **Not ours.** These
   are questions asked of whoever owns the data, and the answer is theirs to
   define. `getSalesTrends()` encodes what revenue means — net of refunds,
   `payment_status = 'paid'` — and that is Orders' definition. Absorbing it
   would fork the definition, and then two modules disagree about revenue and
   both are authoritative.
3. **A derived judgement about a person** — a segment, a score. Ours, but stored
   only as a dated snapshot.

So `AnalyticsService` stays where it is and is later split among Orders, Catalog
and Inventory as those are extracted. This panel deliberately shows you nothing
resembling it.

Also staying elsewhere: A/B testing goes to Personalization (#885) — we measure
experiments, we do not run them, and a session's `variant` is a dimension
somebody else supplied. `ProductInteraction` stays with Recommendations (#898).
`OssReportService` is Tax's (#919).

## 4. The two seams, and what the panel says when they are unbound

Both are optional, both are unbound by default, and their blast radii differ —
which is why the panel reports them separately rather than behind one banner.

### `ResolvesSegmentCriterion`

Answers "is this fact true of this person, for this merchant?" for the facts
that belong to Orders and Catalog: lifetime value, order count, last order date,
has-purchased-subject. Three answers: satisfied, not satisfied, **unavailable**.

Unbound, any segment criterion that needs it makes the calculation **abort**.
The run is kept, listed, and carries the criterion that failed and why; the
previous snapshot stays in force. A half-evaluated segment is worse than a stale
one — a stale one is dated and you can see it, a half-evaluated one looks
current and is wrong.

```php
$this->app->bind(ResolvesSegmentCriterion::class, YourOrdersAdapter::class);
```

### `DeliversForwardedConversion`

Performs the actual send. Unbound, forwarding intents accumulate and never
deliver, and the panel says **"No transport bound"** on the queue, on each row
and on the destination. It does not say "0 forwarded", because that reads as the
destination rejecting everything and would send you to the wrong system.

```php
$this->app->bind(DeliversForwardedConversion::class, YourTransport::class);
```

The credential lives in your transport and in your configuration. There is no
credential field on a destination and there will not be one: a secret does not
belong in a row an operator surface lists, searches and puts in a back button.

## 5. Answering Promotions' eligibility contract

Promotions publishes:

```php
/** @param string $groupRef An opaque group or segment reference. */
public function isCustomerIn(string $customerRef, string $groupRef): bool;
```

Commerce Customers answers the **group** half. This module answers the
**segment** half, through the domain's `IsPersonInSegment($tenantId, $personRef,
$segmentRef)`. Your adapter composes both and resolves the tenant from request
context, **because the contract carries no tenant** — that omission is
Promotions' to fix in a `0.2.0`, and the workaround is never to answer across
every merchant.

A segment reference we do not recognise returns `false`. Promotions' own rule is
that an unanswerable eligibility check refuses the offer, and that is unchanged.

## 6. Scheduling

**Nothing in this module schedules anything, and this panel does not pretend
otherwise.** If you want rollups on a cadence, schedule them yourself, per
merchant:

```php
// routes/console.php
Schedule::command('analytics:prune', ['acme'])->daily();
Schedule::command('analytics:segments:calculate', ['acme'])->hourly();
```

Both commands take an explicit merchant argument. There is no all-merchants
variant, in the console or in this panel, and that is the direct correction of a
host fault where `CustomerSegment::calculateMembers()` ran over every user on
the deployment and `sync()`ed the result.

## 7. Policies

Every unpublished Filament ability is forced false by name inside this package,
per resource and per relation manager. Abilities the package *does* publish —
viewing, and creating or editing a definition — fall through to Filament's
normal policy lookup, so a gate policy you ship for `FunnelDefinition`,
`SegmentDefinition` or `ForwardingDestination` still governs who may use them.
