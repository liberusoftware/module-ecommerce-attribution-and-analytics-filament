# Runbook

Operating this panel, and the things it will not let you do.

## "The funnel says Not measured"

Nobody entered it in the range you are looking at. It is not a rate of zero and
you should not treat it as one.

Check, in order:

1. **The range.** It defaults to the last thirty days in UTC. "Change the
   measured range" is on the funnel's page.
2. **The first step's event name.** If nothing is recording that name, nothing
   can enter. The event stream, filtered to that name, answers it in one look.
3. **Whether anything is recording at all.** The host must call `RecordEvent` or
   dispatch `RecordEventJob`; this module observes and does not instrument. The
   system this replaced had five tables that no production code ever wrote to,
   and that is the failure mode to rule out first.

## "The forwarding queue says No transport bound"

No implementation of `DeliversForwardedConversion` is bound in this application,
so nothing has been sent to any destination. **This is not a destination-side
failure**, and the intents are not lost — they deliver when a transport is
composed in.

Bind one in a host service provider:

```php
$this->app->bind(DeliversForwardedConversion::class, YourTransport::class);
```

Until then the "Deliver now" button is hidden rather than disabled, deliberately:
a button that quietly does nothing is how you end up debugging the ad network.

## "A segment calculation aborted"

A criterion could not be evaluated. The run row names which one and why, and
**nothing was written** — the previous snapshot is still in force, and the
segment page says so above the run list.

Almost always this means `ResolvesSegmentCriterion` is unbound and the criterion
asks about orders, lifetime value or purchase history. Those facts are Orders'
and Catalog's, and neither is extracted yet.

Two ways forward: bind a resolver, or redefine the segment using criteria this
module can answer from what it observed — event count, session count, last event
at.

It aborts rather than skipping the criterion on purpose. Dropping one under an
all-conditions match widens the segment to everybody, and a half-evaluated
segment is worse than a stale one: a stale one is dated and you can see it, a
half-evaluated one looks current and is wrong.

## "I need to change a retention window"

You cannot, in this release. The domain publishes `RegisterEventName` and no
update action, so the panel offers no edit page for an event name and
`canEdit()` is closed by name. Writing the column directly from here would go
around the name validation and the duplicate check.

**This is a gap in the domain package**, not a decision of this panel. It needs a
`SetRetentionWindow` action in `liberusoftware/ecommerce-attribution-and-analytics`
and is recorded for `0.2.0`.

Meanwhile: declare a new name with the window you want and migrate what writes
the events, or change the column from a console command in the host.

## "I need to switch off a destination"

Same shape. `RegisterDestination` always sets `is_active` to true and the domain
publishes no action that unsets it, so this panel offers no toggle. Recorded for
`0.2.0`. Meanwhile, remove every event name from its forwarded list — an
inactive-by-emptiness destination intends nothing.

## "I need to erase somebody"

Event stream → **Erase a person**. Supply the person reference shown in the
Person column and a reason.

It redacts rather than deletes: the events, their times and their contribution to
every rollup already computed all stay, and the person reference and any search
terms they typed are removed. Deleting the events would make last quarter's
report irreproducible.

It touches **this merchant only**. The same person's record at another merchant
is untouched, and this panel cannot tell you whether one exists — which is
itself the point, because telling you would leak that the other merchant has
them.

## "I need last month's numbers again"

Take a reading and it is stored, stamped with the range, the timezone, the
definition version and the moment. Nothing rewrites it afterwards.

If you take a second reading over the same range and definition, it updates that
row rather than adding one, because it is the same statement recomputed. Change
the definition version — by editing the funnel's steps, say — and you get a
second row, because that is a different statement.

## "Why is nothing scheduled?"

Because this module schedules nothing, deliberately. Schedule it yourself, per
merchant:

```php
Schedule::command('analytics:prune', ['acme'])->daily();
Schedule::command('analytics:segments:calculate', ['acme'])->hourly();
```

Both commands take an explicit merchant argument, and there is no all-merchants
variant in the console or in this panel. The system this replaced had a segment
command that ran `User::query()` over every user on the deployment and `sync()`ed
the result into every merchant's segments.

## Things this panel will never offer, and why

| Not offered | Why |
| --- | --- |
| Editing an event | Immutable. A wrong event is corrected by a compensating event. |
| Deleting an event | Destroys the rollups computed from it. Erasure redacts instead. |
| Re-sending a conversion to close a reconciliation gap | A duplicate conversion over-reports every downstream bid, budget and commission. Worse than a missing one. |
| Resolving or dismissing a finding | A finding is a dated statement, corrected by recording a later one. |
| Editing an acknowledgement | It is the destination's own answer, and the one number reconciliation exists to check. |
| Anything across all merchants | Host fault 2.13, in one line. |
| Searching a shopper's search terms | Search and filter state persist into the query string, and from there into history and pasted links. |
| A revenue figure | This module computes no money. It records what it was told. |
