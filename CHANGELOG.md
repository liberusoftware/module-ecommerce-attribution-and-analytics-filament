# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and this package
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.1.0] - 2026-08-14

First release. The operator's workspace over Attribution and Analytics.

### Added

- `AttributionAnalyticsPlugin`, attached by the host per panel. The service
  provider registers nothing, so no panel receives this by accident.
- **Event names** — the registry, with the retention window each stream is
  pruned on, the module's nine canonical names declarable in one action, and a
  prune action scoped to the panel's own merchant.
- **Event stream** — read-only, with no create, edit or delete path anywhere.
  Filters on a declared event name and nothing else; nothing shopper-typed is
  searchable or filterable. Erasure is offered as `RedactPerson` and as nothing
  else.
- **Sessions** — the visit, its campaign context captured once at arrival, the
  consent in force when it opened, and its events, read-only.
- **Funnels** — declared from registered event names, measured live over a range
  the operator chooses, with the completion rate rendered from `?int` basis
  points as "Not measured" when null. Funnel-step rollups stored on request.
- **Segments** — definitions with criteria built from the operator vocabulary
  (`eq`, `ne`, `lt`, `lte`, `gt`, `gte`; never SQL), calculation on request, and
  a relation manager listing **every** run including the aborted ones with the
  criterion that could not be evaluated and why.
- **Rollups** — read-only, stamped with the range, the IANA timezone, the
  definition version and the moment computed. Event and campaign readings taken
  on request; nothing refreshes itself.
- **Destinations** — registered against declared event names, with no credential
  field. States plainly whether a delivery transport is bound.
- **Forwarding queue** — the outbox, fed from the domain's own
  `ListForwardingIntents` through `Table::records()`. Renders "No transport
  bound" rather than "0 forwarded", and offers delivery only when something can
  actually send.
- **Reconciliation** — findings recorded against a period and a destination,
  with a signed difference so a destination counting more than we sent is
  visible rather than clamped. No resolve, no dismiss, no re-send.
- Every unpublished Filament ability forced false by name, per resource and per
  relation manager, `canAssociate` and `canDissociate` included.

### Known gaps, deferred to 0.2.0

- **A retention window cannot be changed once declared.** The domain publishes
  `RegisterEventName` and no update action, so the panel offers no edit page for
  an event name rather than writing the column directly. Needs a domain action.
- **A destination cannot be deactivated.** `RegisterDestination` always sets
  `is_active` to true. Same reasoning.
- **No person export.** `ExportPersonRecord` is published by the domain and
  surfaced by the `-api` package; rendering or downloading it from the panel is
  not yet built.
- **No segment member list.** The snapshot's member count and its date are
  shown; the person references themselves are not, because a screen listing them
  is a screen somebody will want to search.

[0.1.0]: https://github.com/liberusoftware/module-ecommerce-attribution-and-analytics-filament/releases/tag/0.1.0
