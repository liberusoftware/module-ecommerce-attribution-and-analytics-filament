# The panel, screen by screen

Nine resources, two relation managers, no widgets. Which panel this attaches to
and how is in [`adoption.md`](adoption.md); this file is what is on each screen
and why it is that and not something else.

## Navigation

| Group | Resource | Writes anything? |
| --- | --- | --- |
| Measurement | Event names | Declares a name; prunes |
| Measurement | Event stream | Erasure only |
| Measurement | Sessions | No |
| Measurement | Rollups | Takes a reading on request |
| Definitions | Funnels | Declares and edits a funnel; stores a rollup |
| Definitions | Segments | Declares and edits a segment; runs a calculation |
| Forwarding | Destinations | Registers and edits a destination |
| Forwarding | Forwarding queue | Delivers one intent |
| Forwarding | Reconciliation | Records a finding |

## Event names — the registry, and retention

`EventNameResource` · pages `ListEventNames`, `CreateEventName`

An event name is declared before it is accepted; an unregistered name is refused
with a typed failure rather than stored. One typo, stored, is a second metric
that looks real forever.

Retention lives here rather than on a settings page because a retention window
is a property of a stream and not of the module: `page_view` is worth ninety
days and `purchase` is worth seven years, and a single global window would have
to be the longer of the two. A name with no window is kept indefinitely, and the
column says so rather than showing a blank.

Two header actions besides create:

- **Declare the canonical names** — the module's nine, each with the retention
  its kind is worth. Names already declared are left alone.
- **Prune expired events** — for **this merchant only**. There is no
  all-merchants variant here or in `analytics:prune`. When nothing had expired
  it says so; it does not report a zero.

**There is no edit page and `canEdit()` is closed by name.** The domain
publishes `RegisterEventName` and no update action, so changing a retention
window here would be a plain Eloquent write around the name validation and the
duplicate check. Recorded as a domain gap in [`runbook.md`](runbook.md).

## Event stream — read, and only read

`AnalyticsEventResource` · pages `ListAnalyticsEvents`, `ViewAnalyticsEvent`

No create, no edit, no delete, and each of those closed by name rather than left
to the absence of a route. An event is this module's aggregate and it is
immutable; one that was wrong is corrected by a compensating event.

**Nothing shopper-typed is searchable or filterable.** No column in this table
is searchable at all, and the only filter is the declared event name — whose
options come from the registry, so the filter cannot offer a value nobody
declared. `search_term` is not in the list; it is on the record's own page,
where an operator arrived on purpose rather than by scrolling. The reason is
that a table search and a filter's state both persist into the query string, and
from there into history, bookmarks and pasted links.

Two times are shown and they are different questions: `occurred_at` is when the
thing happened, supplied by the caller, and `received_at` is when we stored it.
They differ by hours for an offline batch and by days for a replayed export.
`created_at` is neither and does not exist on this table.

An amount that was never reported renders as **Not available**. This module
computes no money — it records what it was told, in the currency it was told, or
it records nothing.

**Erasure** is the one header action, and the only thing in this panel that ever
writes to an event. It nulls the person reference on their events, sessions and
consent and removes any search terms they typed, and leaves the events, their
times and their contribution to every rollup exactly where they were. Deleting
them would destroy the rollups computed from them and make last quarter's report
irreproducible. It touches this merchant only, and the panel cannot tell you
whether the same person has a record elsewhere.

## Sessions — the visit, and the attribution half

`TrackingSessionResource` · pages `ListTrackingSessions`, `ViewTrackingSession`
· relation manager `SessionEventsRelationManager`

The campaign context belongs to the arrival rather than to each click within it,
so it is captured once when the session opens and carried. That is what makes
"which campaign produced this purchase" answerable without re-reading five loose
UTM columns off every event.

There is no IP address and no user agent to show, because neither is stored, not
even hashed or truncated. A coarse country and a device type from a closed enum
is the whole of what this module knows about where a visit came from — which
removes an entire retention and lawful-basis problem rather than managing it.

The consent shown is what was in force **when the visit opened**. It is a fact
about the visit and not the authority on any write: a shopper who withdraws
mid-visit withdraws from that moment, and the domain checks the consent stream
at each event's own `occurred_at`.

`first_event_at` and `last_event_at` are recomputed by the domain from the
events inside the transaction that inserts one. Nothing here writes them, and no
correction is offered — a panel that let you fix them would be re-introducing
the drift the recomputation prevents.

The events relation manager adds an explicit tenant predicate.
`TrackingSession::events()` joins on `session_ref`, which the migration makes
unique **per tenant** rather than globally, so the bare relation would list
another merchant's events inside this one's visit.

## Rollups — stored, stamped, and never self-refreshing

`RollupResource` · pages `ListRollups`, `ViewRollup`

Read-only. A rollup is a row per (kind, definition, version, dimension, range,
zone), so two rollups over the same range under different definitions are two
rows rather than a conflict.

Every row carries the half-open range it covers, the IANA timezone it was
bucketed in, and the moment it was computed — and the detail page says plainly
that nothing recomputes it. A day without its timezone is not a day: the host
bucketed one report in the database server's zone and another in the
application's and said neither, so a merchant in Auckland and one in Los Angeles
read the same figure as two different days.

Two header actions, both phrased as *taking a reading* rather than *refreshing*,
because there is nothing live to refresh: **Take an event reading** and **Take a
campaign reading**. The amount column is the amounts callers reported, added up
— it is not a revenue figure and the page says so.

## Funnels — a declaration, measured by query

`FunnelResource` · pages `ListFunnels`, `CreateFunnel`, `ViewFunnel`,
`EditFunnel`

Steps are chosen from the registry, ordered, at least two, none repeated. A step
naming an event nobody declared can never be reached, and a funnel that can
never be entered renders as `0%` — the lie this whole module is built around not
telling.

`ViewFunnel` is the measurement. The range is a property of the page rather than
of the funnel, because a funnel has no range; it defaults to the last thirty
days in UTC and the page names the range and the zone on screen. The measurement
is a query against the events on every render, so it is always current — which
is exactly why the separately stored rollup carries its own `computed_at`.

**The completion rate is `?int` basis points and null is not zero.** Null means
nobody entered the funnel in this range and renders as **Not measured**; `0%`
would mean everyone who entered dropped out, which is a different and much more
alarming fact. Each step's count renders the same way.

Editing raises the definition version only when the steps or the window actually
changed, so renaming a funnel leaves the rollups computed under it comparable.

**Store a rollup of this range** is how a reading gets taken. Nothing takes one
by itself.

## Segments — judgements, stored only as dated snapshots

`SegmentResource` · pages `ListSegments`, `CreateSegment`, `ViewSegment`,
`EditSegment` · relation manager `CalculationRunsRelationManager`

There is no `customer_segment` column anywhere in this module. The host had four
separate segmentation mechanisms — one of them an `enum` column, so adding a
segment meant a schema migration — and no two agreed. A judgement is produced by
a definition that changes, so it is stored with the definition version and the
moment, or not at all.

The criteria form offers `eq`, `ne`, `lt`, `lte`, `gt`, `gte`. **These are not
SQL.** Nothing picked here is interpolated into a query; the comparison happens
in PHP against the seam's answer, which is what removes the operator whitelist
the host needed for the strings it fed to `whereRaw`. Fields that ask about
orders are labelled as needing Orders, and the section says whether a resolver
is bound at all.

`ViewSegment` shows **the snapshot in force**, which is the last run that
*completed*. A segment nobody has calculated says "Never calculated" and "Not
measured", never "0 members". If the definition has moved since the snapshot was
taken, the page says which version it was taken under. If the most recent run
aborted, the page says so explicitly — the figures above it are older than the
run history suggests, and that is the whole reason an aborted run is kept.

**Calculate now** runs it for this merchant, and the notification distinguishes
the two outcomes plainly. An abort is a persistent danger notification naming
the criterion and the reason; nothing was written and the previous snapshot is
still in force.

The runs relation manager lists **every** run. A panel that showed only the ones
that completed would hide exactly the state the abort decision exists to make
visible. An aborted run's member count renders as "Not measured" — it did not
find nobody, it did not look. Its query carries an explicit tenant predicate,
because `SegmentDefinition::runs()` joins on `segment_ref`, which is unique per
tenant rather than globally.

## Destinations — where conversions go, without the key

`ForwardingDestinationResource` · pages `ListForwardingDestinations`,
`CreateForwardingDestination`, `ViewForwardingDestination`,
`EditForwardingDestination`

A name, a reference, and which declared events to forward. **No credential
field, ever** — a secret belongs in the host's configuration, not in a row an
operator surface lists and searches. The transport holding the credential is the
host's implementation of `DeliversForwardedConversion`.

Which means a destination can be perfectly configured while nothing is ever
sent. The page states whether a transport is bound, because this is the page
somebody opens when a destination "is not receiving anything".

There is no deactivation toggle: `RegisterDestination` always sets `is_active`
true and the domain publishes no action that unsets it. Recorded as a domain gap
in [`runbook.md`](runbook.md).

## Forwarding queue — the outbox

`ForwardingIntentResource` · page `ListForwardingIntents`

Recording an event writes an intent; delivery is a separate, retryable,
idempotent step; the destination's acknowledgement is stored against the intent.
A module that fired a conversion inside the request that recorded the event
would have no "what we intended to send" to reconcile against.

**This table is fed by the domain's `ListForwardingIntents` query**, through
Filament 5's `Table::records()`, so the rows are the query's records rather than
models. Three things are unwired for that and each would have failed separately:
`recordUrl` and `recordAction` are typed against a `Model`, and a `ViewAction`
would authorize against one. There is no view page for an intent and its absence
is deliberate — every field an intent has is in this table.

**"No transport bound", never "0 forwarded."** It appears above the queue as an
explanation, and on every waiting row as part of its state. "0 forwarded" reads
as the destination rejecting everything and would send an operator to the wrong
system entirely; nothing was ever sent, and that is a fact about how this
application is composed.

**Deliver now** is hidden — not disabled — when no transport is bound, and
hidden on an intent already delivered. An enabled button that quietly does
nothing is how an operator concludes a destination is broken; and delivering
twice is worse than not delivering, because a duplicate conversion over-reports
every downstream bid, budget and commission.

## Reconciliation — three counts, recorded and never closed

`ReconciliationResource` · pages `ListReconciliations`, `ViewReconciliation`

For a period and a destination: what we intended to forward, what we forwarded,
what the destination says it received. We count the first two; the operator
supplies the third, read from the destination's own reporting. A count somebody
typed for our own side would not be evidence.

The difference is **signed**. A destination reporting more than we sent is a
real and instructive discrepancy — usually a tag firing twice — and clamping it
at zero would hide precisely that.

**The module never re-sends to close a gap, and there is no button here that
would.** A finding is also never resolved or dismissed: it is a dated statement
about a period that was true when it was recorded, and a correction is expressed
by recording a later one. Both stay.

## Accessibility

Every column, entry and form field carries an explicit `->label()`. Sections
carry headings and, where the screen is making a claim a reader could misread,
a `->description()` or `->helperText()` that states it in words rather than
relying on a badge colour: "no transport bound", "this is not a rate of zero",
"nothing recomputes this". Colour is never the only carrier of meaning — every
badge that is coloured also says what it means in its text.
