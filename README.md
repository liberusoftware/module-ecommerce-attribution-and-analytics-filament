# Ecommerce Attribution and Analytics — Filament panel

[![Tests](https://github.com/liberusoftware/module-ecommerce-attribution-and-analytics-filament/actions/workflows/tests.yml/badge.svg)](https://github.com/liberusoftware/module-ecommerce-attribution-and-analytics-filament/actions/workflows/tests.yml)

The operator's workspace over
[`liberusoftware/ecommerce-attribution-and-analytics`](https://github.com/liberusoftware/module-ecommerce-attribution-and-analytics):
the event stream, the visits those events belonged to, funnel definitions and
their measurement, segment definitions and every calculation run including the
ones that failed, stored rollups, forwarding destinations and their outbox,
reconciliation findings, and the event-name registry that carries each stream's
retention window.

Everything here is a merchant surface. The shopper's one decision in this
module — may we measure you, and separately, may we forward what we measured —
lives in the `-livewire` package.

## What this panel refuses to say

The module exists because the host shipped an analytics system in which nothing
was ever measured, and no reader could tell. Five tables no production code
wrote, a reporting service that read none of them, two scheduled-looking
commands that were not scheduled. A merchant looking at that saw a conversion
funnel and an empty chart and concluded their conversion rate was zero.

So this panel never renders an unanswered question as a zero:

| The state | What you see | What you never see |
| --- | --- | --- |
| Nobody entered a funnel in the range | **Not measured** | `0%` |
| No amount was ever reported | **Not available** | `0.00` |
| No transport is bound to `DeliversForwardedConversion` | **No transport bound** | `0 forwarded` |
| A segment has never been calculated | **Not measured** / **Never calculated** | `0 members` |
| A segment calculation aborted | **Not measured**, with the criterion that failed | a member count of `0` |

Those are five different facts, and a merchant acts differently on each. `0%`
means everybody who entered dropped out and somebody should be paged; "not
measured" means the question was never answered.

## Attaching it

The package ships **no** `extra.laravel.providers` and its service provider
registers nothing. A panel is composed by the host, so everything arrives
through a plugin the host attaches to exactly the panels it means to:

```php
use Filament\Facades\Filament;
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

`tenantUsing()` is optional and defaults to the panel's own Filament tenant. It
exists because every query and every action in the domain takes its merchant as
an argument and never reads one from ambient state — that is the direct
correction of a host fault where a segment calculation ran `User::query()` over
every user on the deployment. An unresolvable tenant throws rather than
returning null, because `where('tenant_id', null)` compiles to `is null` and
lists exactly the orphan rows a scope was meant to hide.

See [`docs/adoption.md`](docs/adoption.md) for the Composer repository entry the
host needs, and [`docs/panel.md`](docs/panel.md) for what is on each screen and
why.

## What is in the panel

Nine resources, grouped:

- **Measurement** — Event names, Event stream, Sessions, Rollups
- **Definitions** — Funnels, Segments
- **Forwarding** — Destinations, Forwarding queue, Reconciliation

Two relation managers: a session's events, and a segment's calculation runs.

## Constraints worth knowing before you read the code

- **Nothing shopper-typed is searchable or filterable.** A search term is free
  text a shopper wrote, and both a table search and a filter's state persist
  into the query string — and from there into browser history, bookmarks and
  pasted links. The event stream filters on an event name and nothing else.
- **No edit path on an event.** Events are immutable through one narrow door:
  the domain's `updating` hook refuses any column outside `{person_ref,
  search_term}`, and `RedactPerson` is the only thing permitted to write those.
  Erasure is offered; editing is not.
- **Nothing schedules anything.** There is no rollup worker and no delivery
  worker. A rollup shows when it was computed and over what range, and an
  operator asks for a new one.
- **Both console entry points take an explicit merchant**, and so does every
  button here. There is no all-merchants variant of pruning or of segment
  calculation anywhere in this panel.
- **Every unpublished Filament ability is forced false by name**, per resource
  and per relation manager, `canAssociate` and `canDissociate` included. A
  missing policy is permissive, and a policy missing the method asked about is
  *also* permissive.

## Requirements

- PHP `^8.5`
- `filament/filament` `^5.6`
- `liberusoftware/ecommerce-attribution-and-analytics` `^0.1`

**`^5.6` is a choice, not a requirement.** Filament's true Laravel-13 floor is
`^5.4`: reading each tag's own `packages/support/composer.json`, `v5.3.0` caps
at `illuminate/contracts: ^11.28|^12.0` and `v5.4.0` is the first to add
`^13.0`, which `filament/filament` inherits through `self.version`. We pin
higher because that is the range this package's suite is exercised against, not
because anything below it is known to break.

## Licence

MIT. See [LICENSE.md](LICENSE.md).

<!-- module-presentation-guide:begin -->
## Presentation architecture and project hosts

- Capability/source key: `planned:ecommerce:attribution-and-analytics`.
- Actual Composer identity: `liberusoftware/ecommerce-attribution-and-analytics-filament`.
- [Filament capability plan](https://github.com/liberusoftware/documentation/blob/main/projects/ecommerce/filament/attribution-and-analytics.md) · [Filament standard](https://github.com/liberusoftware/documentation/blob/main/standards/FILAMENT.md) · [Module architecture](https://github.com/liberusoftware/documentation/blob/main/architecture/MODULES.md).

The application owns panel composition, routing, session integration and deployment. This module owns its focused presentation and delegates domain behavior to reviewed public owner contracts. Keep host App aliases, duplicate records and client-only authorization outside reusable package boundaries.

Documented consumer project families:

- [Ecommerce](https://github.com/liberusoftware/project-ecommerce-laravel-filament): Catalogs, checkout, orders and fulfillment.

Other web, mobile and desktop presentations are listed in the [project catalog](https://github.com/liberusoftware/documentation/blob/main/projects/REPOSITORIES.md). Those skeletons provide starting structures; links do not establish feature parity, compatible releases or completed device/API integrations. Independent presentation packages keep their own Composer, npm or pub metadata.
<!-- module-presentation-guide:end -->
