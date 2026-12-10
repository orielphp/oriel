# ADR-0070: Deferred, lazy and polled regions

Status: accepted

Date: 2026-08-24

## Context

The sixth election's bundle 3, and the only item in that sequence expected to touch the protocol. Its demand came from the consumer audit's later-loading-regions need (`docs/consumer-trial.md`, "From the audit"), and its filing named the missing half precisely: a skeleton wire contract, meaning a placeholder shape, a size hint, and an accessible busy state.

Oriel had the pieces in three places and no single answer. `poll()` on widget nodes with four client stop conditions (ADR-0059 D2). `Effect::refresh($region)` for one region (ADR-0039 R5). Deferred region loading FILED and unbuilt, as one item since ADR-0060 Part 0c merged ADR-0039 R4b's `Inertia::defer()` deferral with ADR-0059's separately filed widget lazy loading, on the reasoning that a widget is a node inside a region so there is exactly one unit that could be deferred.

## The gate: is a region the right unit?

The election recorded its own insurance. M held only if the region was the right unit, and the falsifier was that the consumer's dashboard defers per card. The bundle was to be re-sized L, and stopped, if per node deferral turned out to be required.

**The region unit holds, and the evidence is that the consumer's cards already ARE regions in everything but name.**

The dashboard's server maps every card's source record to a view object that mints, for the card, its own server-generated statistics URL, one named route with the record's slug. A per card address the server minted is exactly what a region name is. The card component fetches its statistics in a bare mount hook, so N cards fire N independent fetches, each with its own loading, statistics and progress state.

Inertia reproduces that shape without anything being invented for it. Deferred props are grouped, `loadDeferredProps()` issues one request per group, and this record defaults a region's group to its own name, so N regions are N parallel requests. The merge was verified rather than assumed: responses process sequentially and `deepMergeObjects` preserves sibling regions (`@inertiajs/core/dist/index.js:2712-2718`).

Nothing in a card wants a sub region address either. The fetch fills the card's whole deferred body. **A card is a region**, the unit was right, and the bundle stayed M on its own terms.

**Two things the gate found that the audit had wrong, recorded because an instrument that is not corrected decays.**

**The later-loading-regions need names three consumers and there are two.** The "score recalculation poll" is not a poll. Both banners render eagerly in the initial Blade, their visibility computed server side by a view composer, and the refresh is a Pusher broadcast ending in a pjax reload. A sweep for `setInterval|setTimeout` across that module and the broadcast client returns one unrelated hit. That consumer belongs to the `rejected` broadcast row, which the audit itself records the consumer as validating by construction.

**Both of the consumer's placeholders are unreachable code.** Each placeholder's condition reads a data property that initialises to null (the statistics through a null check, the progress through an emptiness check), so each condition is false on the first paint. Neither placeholder ever renders while the fetch is in flight, and a search of the dashboard and card modules for `aria-busy|role="status"|aria-live|sr-only` returns nothing against positive controls elsewhere in the same tree. The live consumer's cards paint nothing while loading, with no busy state at all. That is not an argument for copying it.

The consumer was READ ONLY throughout. `git status --porcelain` was empty at the start of this session and at its end.

## Verified mechanism (Inertia v3)

Read from the installed source at `inertiajs/inertia-laravel` v3.1.1 and `@inertiajs/core` / `@inertiajs/vue3` 3.6.1, not from documentation.

- **`Inertia::defer(callable $callback, string $group = 'default', bool $rescue = false): DeferProp`** (`ResponseFactory.php:246`). `DeferProp implements Deferrable, IgnoreFirstLoad, Mergeable, Onceable, Rescuable`.
- **The closure never runs on the first load.** `PropsResolver::resolveProps()` calls `excludeFromInitialResponse()` and `continue`s before `resolveValue()`, at every recursion level (`PropsResolver.php:267`). This IS the feature, and it is why the query count is the honest assertion.
- **The path is recursive and dotted.** `collectDeferredPropMetadata()` records the full `"{$prefix}.{$key}"` path, so a leaf inside the plain `regions` array advertises as `regions.<name>`, which is already what `orielRegionPropPath()` emits and what the poll and the refresh effect already send.
- **One group is one request.** `loadDeferredProps()` iterates `Object.values(deferred)` and calls `doReload` per group.
- **A deferred prop is an ordinary one on any later partial.** The exclusion is gated on `! $this->isPartial`, so the ADR-0059 poll keeps working after arrival with no change at all.
- **`rescue: true`** catches, calls `report()`, drops the key, and names the path in a top level `rescuedProps` array. Left false, the exception reaches the client as Inertia's page covering error dialog.
- **`Inertia::optional()` is `IgnoreFirstLoad, Onceable` and NOT `Rescuable`** (`OptionalProp.php:5`). It advertises nothing, which is what the viewport trigger needs, and it has no rescue flag, which is what makes the two triggers fail differently.
- **`<Deferred>` requires a `#fallback` slot, offers an optional `#rescue` slot, tests arrival as `get(page.props, key) !== undefined`, and renders a bare `Fragment`.** It ships NO accessible busy state whatsoever (`@inertiajs/vue3/dist/index.js:818-874`). That absence is the half Oriel owns.
- **`WhenVisible` renders an array of vnodes rather than a wrapper.** The observed sentinel `h(props.as, {ref})` is pushed only while `!loaded`, and once loaded only the default slot is pushed (`dist/index.js:2283-2292`). ADR-0039 R3's no wrapper guarantee therefore survives untouched in the arrived state. It has no rescue slot, and its `onFinish` sets `loaded = true` and disconnects the observer even on a failed reload (`dist/index.js:2249-2255`).

## Filament v5: a port, and two divergences

Verified against v5.7.6 (`filamentphp/filament`, `e220b31a3eb29e6e2ce2f19d86e94be10bdc5703`), re-confirmed as current stable by `git ls-remote --tags` rather than inherited from the previous session's citation.

`Support\Concerns\CanBeLazy` declares `protected static bool $isLazy = true` and `protected ?string $placeholderHeight = null`. `Widget` emits `['lazy' => true]` into Livewire's `SupportLazyLoading`, which injects `x-intersect`, so **a v5 lazy widget is viewport triggered**. The placeholder is `loading-section.blade.php`: an empty pulsing block with `role="status"`, `aria-busy="true"`, an `fi-sr-only` label and `height: 8rem`. There is no fluent `placeholderHeight()` setter anywhere (`rg -n 'function placeholderHeight' packages/` returns nothing, against a positive control that finds `poll()`).

So the author's whole surface in v5 is **one height**. The live consumer's placeholder is a fixed 62px grey box with no props. Both references converged independently on a height and nothing else, which is what bounds D3.

**Research decay caught one claim of this project's own, in the useful direction.** At v5.5.1, the copy that happened to be on disk, `loading-section.blade.php` is a bare `<div>` with only a height and a class. The accessible busy state was added between 5.5.1 and 5.7.6. A first pass had drafted this as a place where Oriel exceeds v5; at current stable it is a PORT. Recorded because the doctrine line about research decaying is only worth having if it corrects claims in both directions.

**A second, larger correction, to ADR-0059 D2's own comparison table.** That table says Livewire re-renders "the whole owning component" and Oriel's region reload is "strictly narrower". At v5.7.6 that is false for the schemas package. `Filament\Schemas\Components\Concerns\CanPoll::poll(string|Closure|null $interval = '10s')` sits on the base schema `Component`, and `Component.php:179` emits `wire:poll.{interval}="partiallyRenderSchemaComponent('{key}')"`, which re-renders ONE keyed schema component through Filament's own `wire:partial` / `PartialsComponentHook` / `partials.js` morph substrate. **v5's finest poll target is a single field or entry, which is finer than a region.** ADR-0059's claim survives only for `ChartWidget` and `StatsOverviewWidget`, which use the separate `Widgets\Concerns\CanPoll`, and for tables. Filament built that substrate itself rather than adopting Livewire's Islands, which it references nowhere.

Two smaller findings recorded rather than acted on. v5's fluent poll setter is named `poll()` on both schemas and tables, where Oriel named its own `pollingInterval()` after the widget PROPERTY; renaming would be breaking and nobody elected it. And `Table::deferLoading()` exists in v5, deferring a whole table body behind `wire:init="loadTable"`, which is a separate parity row a table inside a deferred region now serves in a different way.

## Decisions

Locked at a maintainer checkpoint under the ADR-0016 protocol v3, two rounds as announced. **Three verdicts elected against the recommendation**, each recorded as such.

### D1: the region is the unit

Per the gate. A card is a region, one region per card, one defer group per card, N parallel requests. The cost is the declaration verbosity ADR-0039 R1b already priced, and no new addressing concept.

### D2: ride Inertia's own defer, with `rescue: true`

`Page::regionProps()` wraps a deferred region's leaf in `Inertia::defer($resolve, $group, rescue: true)`. Oriel adds three things and only three: the skeleton contract, the region scoped grouping, and the poll composition.

A hand rolled lazy fetch on the ADR-0031 async lineage was rejected without needing much argument: it reopens the dedicated region route ADR-0039 already rejected, re-derives auth and middleware the page owns, and adds a second call site under the ADR-0035 non visit seam. Inertia's mechanism provably carries a region, so the reopen-with-evidence condition was never met.

**The group defaults to the region's own name**, not to Inertia's literal `'default'`. This is what makes D1's mapping true rather than merely available: with one shared group a page of six deferred cards would fetch them in one request and serialise the slow one in front of the fast ones. `group()` co-groups deliberately, and is refused on a viewport triggered region in BOTH orders of the two calls, per the ADR-0017 amendment rule about guards that accept one spelling and refuse its mirror.

### D2b: BOTH triggers ship (elected against the recommendation)

The recommendation was on load only, filing the viewport variant with its mechanism named. The maintainer elected both.

`deferred()` is on load and rides `Inertia::defer()`. `whenVisible()` is on viewport and rides `Inertia::optional()` plus `WhenVisible`, which is v5's own literal trigger. The consumer's own card fires from `mounted()`, so the load trigger is what the demand actually asked for; the viewport one is what parity asks for.

The cost flagged when the option was offered did NOT materialise, and that is worth recording rather than quietly dropping: `WhenVisible` was expected to introduce a wrapper element in conflict with ADR-0039 R3, and reading its render function shows it emits an array of vnodes whose sentinel exists only while unloaded. The arrived state is a bare fragment either way.

### D3: the skeleton contract

The elected protocol touch, and it is a WIRE contract addition rather than a schema change. `protocol/oriel-protocol.schema.json:41-44` declares `props` as `{"type": "object", "minProperties": 1}` with no per type enumeration and no `additionalProperties: false`, so **the protocol schema moves by zero bytes**. The contract is pinned by a fixture instead, which the region placeholder can carry because unlike a region's payload it rides in the envelope.

The placeholder gains two props:

- **`deferred`**, a STRING of `"load"` or `"visible"`, omitted entirely when the region is not deferred. A string rather than a pair of booleans because the state is three valued and Vue coerces an absent boolean prop to `false` rather than `undefined`, the trap ADR-0027, ADR-0032 and the ADR-0059 amendment each recorded, which here would collapse "not deferred" into "deferred on load" silently.
- **`skeleton`**, an optional `{height?, lines?}`, both members optional and the key omitted when neither is given.

**`deferred` is DERIVED, not authored.** It is stamped onto the placeholder at serialization from the `regions()` declaration (`Envelope::withDeferredRegions()`, a pure walk returning a new tree). The author writes the region name exactly twice, as before; the deferral once. Unlike the name, this needs no cross guard in either direction because there is no second place to disagree.

The skeleton hint IS authored, on the placeholder, because a height and a line count are presentation and presentation belongs where the author is looking at the layout. A skeleton on a region the page does not defer is refused at serialization, where the declaration and the placeholder are both in view. An accepted setting that paints nothing is the inert control this project declines to reproduce from v5 and declines to introduce on its own.

An author authored placeholder subtree was refused on evidence rather than omitted: it doubles a deferred region's schema, makes the loading state a second thing to keep in step with the content, and neither reference asks for it.

**Where the chrome lives is a deliberate departure from ADR-0014.** The three strings (`loading`, `failed`, `retry`) ride the shared `oriel` bag rather than the node, beside the `modals` bag, which is the same shape of thing: host chrome for a surface that fetches and can fail, identical on every instance. Node owned chrome would have added a bag to EVERY region node including undeferred ones, which breaks ADR-0039's byte identical additivity proof outright, and a dashboard of six deferred cards would carry six copies of three strings. Riding `Inertia::always()` is load bearing rather than incidental here: a region's failure state is reached ON a partial, and a filtered out bag would leave it with nothing to say.

### D4a: Inertia native per mode (elected against the recommendation)

The recommendation was one Oriel owned three state signal (undefined pending, null failed, array arrived) for both modes, on the ground that `WhenVisible` has no rescue slot. The maintainer elected each Inertia component as shipped.

So `<Deferred>` provides the arrival test and the `#rescue` slot for the load mode, `WhenVisible` provides the observer for the viewport mode, and Oriel supplies the fallback and rescue CONTENT rather than the state machine.

**The consequence is that the two triggers fail differently, and it is documented for authors rather than buried.** A load triggered region that throws is contained: reported, region scoped, announced, retryable. A viewport triggered one is not: `Inertia::optional()` is not `Rescuable`, so its failure surfaces as Inertia's own page level dialog, and `WhenVisible`'s `onFinish` marks it loaded and disconnects the observer even on failure, so the region stays blank with no retry. The docs say to prefer the load trigger for anything that can plausibly fail.

### D4b: the poll composes, and nothing new ships on the timer

One lifecycle: the defer resolves, the region's widgets mount, and only then do their timers start, because until then those widgets do not exist. All four ADR-0059 stops are inherited unchanged, including the in flight one.

**A brief correction, because this record's own brief had it backwards.** The in flight condition still DROPS, and ADR-0068 did not change it. What ADR-0068 built is a deliberately different discipline for its own non navigating save (`OrielForm.vue`'s `saveForm()`), whose docblock names `orielPoll`'s `if (poll.inFlight) return` as the explicit contrast case: a skipped refresh costs nothing, a skipped save is a lost update.

What the surviving consumer adds is filed rather than built, at S each. The consumer's domain status poll ramps on SUCCESS (its delay grows by one second after every tick, uncapped, to spare the server) where Oriel backs off on ERROR, and dies silently on error where Oriel backs off. The two are complementary rather than the same, and Oriel is strictly ahead on three of the four stops. Neither consumer has a TERMINAL stop, and both want one: a domain that is online never needs another check. A success side ramp needs a change detection rule Oriel has no seam for, since a region payload is opaque node JSON; a terminal stop needs a new wire channel. Both were declined on this bundle, which was already carrying the protocol touch plus a second trigger mode.

### D5: all four interplay cells, pinned (elected against the recommendation)

The recommendation was to build the view and poll cells and file the other two with verdicts. The maintainer elected all four with pins, and **that election paid for itself immediately: it found two genuine pre-existing defects that no amount of filing would have surfaced.**

Both have the same root shape, which is worth stating once: **region content does not pass through `content()`, so anything wired by walking `content()` has never applied to it.**

**Defect 1: a reactive form inside a region threw.** `Page::prepareReactiveForms()` was only ever called from `envelope()`, over `content()`, so a form inside ANY region reached its first `$get()` unwired and threw "This closure reads or writes form state, which needs a reactive form". Confirmed against an EAGER region before it was attributed here, so it is pre-existing and has nothing to do with deferral. It survived since ADR-0048 because no demo had ever put a reactive form in a region, which is the coverage asymmetry pattern rather than a subtle bug. Fixed in `regionNodes()`, after the element check and before serialization.

**Defect 2: its re-evaluation then went nowhere.** With the wiring fixed, the form rendered and its conditional field still never appeared. `OrielForm`'s `reevaluate()` scoped its `router.post` to `only: ["envelope"]` unconditionally, and a form inside a region is not in the envelope. The server re-evaluated the schema correctly and answered with a payload the client had not asked for. Fixed with the idiom `useOrielTableState.scopedProps()` already ships for exactly this: inject the enclosing region name and address `regions.<name>` instead. Also pre-existing, also eager regions too.

The four cells as built: the view cell passes and carries a finding (below); the poll cell is D4b's lifecycle; the reactive cell passes after two fixes; the non navigating save cell passes untouched, because an ADR-0068 save posts its own body to its own endpoint and consults no region at all.

**The view cell's finding.** A table inside a region must declare `queryStringIdentifier()` equal to the region name (ADR-0039 R2), and that identifier namespaces every state parameter the table reads, `view` included. So a saved view applied to a table inside a region is addressed `?<region>[view]=<key>`, never the bare `?view=<key>` the members table uses. Both spellings are correct and this is the region one. It is pinned by ORDER rather than by the picker's label, because a trigger showing a name proves the picker and not the query.

### D6: the demo, and the mutation seam

The dashboard's existing `live` region is deferred, and a second `breakdown` region below the fold demonstrates the viewport trigger. No schema and no seed authorization was needed. A separate interplay page carries D5's other three cells rather than perturbing shipped demos, because moving the members table into a region would have forced a `queryStringIdentifier()` onto a shipped URL contract, which is exactly the trade ADR-0039 refused when it declined to make the projects index a region.

The mutation seam is the defer lifecycle itself, named in advance: remove the `Inertia::defer()` wrapper so the region resolves eagerly.

## Consequences

- A page's first paint is now decomposable, where ADR-0039 made its reloads decomposable.
- An author who defers a region takes on a failure state that did not exist before, and a choice between two triggers that fail differently.
- `Page::regions()` accepts a second value type. Every existing declaration is untouched and every existing page serializes byte identically.
- Two pre-existing region defects are fixed, so reactive forms inside regions work for the first time.
- The renderer takes no new dependency: `Deferred` and `WhenVisible` come from the `@inertiajs/vue3` peer it already had, and the `skeleton` primitive was already vendored.

## Rejected

- **An author authored placeholder subtree**, per D3.
- **A hand rolled lazy fetch**, per D2.
- **Deferral declared on the placeholder.** It cannot be read without building `content()` on every request, which undoes the saving regions exist for.
- **Node owned skeleton chrome**, per D3, because it breaks ADR-0039's additivity proof.
- **A success side poll ramp and a terminal stop condition**, filed at S each per D4b.

## Filed, not built

- **A terminal stop for a poll** (`stopPollingWhen`), S. Both surviving consumers lack one and both want one. It needs a new wire channel, which this bundle was not going to add on top of the protocol touch. **CORRECTED 2026-08-27 (ADR-0071 amendment): it needs no new wire channel, and the capability already ships end to end.** `pollProps()` omits the prop whenever the Closure resolves to a non-string, and both widget consumers pass a reactive computed off that prop into a watcher that routes undefined into `detach()`. Both halves were executed rather than read, and a reverted probe drove the transition with a positive control. What is missing is one renderer test and one sentence of documentation, so the size is XS. See `0071-the-small-chrome-sweep.md`, amendment 2026-08-27.
- **A success side poll ramp**, S. Needs a change detection rule over an opaque node payload. **Promoted into the central pool 2026-08-27** (`README.md`, "Filed, not built"), after the seventh election's slate check reported it absent by searching for a name this record never used; its three candidate change-detection rules are recorded there and its size is worth re-deriving before it is elected.
- **`wire:poll.visible`**, still filed from ADR-0059, and now joined by the viewport family this record shipped half of.
- **Renaming `pollingInterval()` to v5's `poll()`**, breaking, unelected.

## Amendment 2026-09-08 (D4b's filed row ships: the success ramp)

The ninth election's verdict 5 elected option (c), the literal port, closing the row this record filed at S in "Filed, not built" , promoted into the central pool by the seventh election. Built in `../oriel-vue3/src/composables/orielPoll.ts`.

**The filing's blocking premise was already falsified before this session, and it is worth restating because it is what turned an S into an XS.** The filing read "a ramp fires when a poll returns nothing new," which makes change detection the hard part and forces a choice among a deep tree comparison, a server-supplied version or etag, or a time-based ramp (`docs/adr/README.md:631`). The one measured consumer, the consumer's domain status poll, ramps on every success with no change check at all (one second more per tick, uncapped). So no payload is read, and the protocol does not move: this is a client-only change, and the D3 "protocol moves by zero bytes" property this ADR established for the deferral touch holds here too, for a different reason (nothing to serialize rather than nothing new to declare).

**Mechanism.** Two multipliers are held apart rather than folded into one counter, `orielPoll.ts:60` (`BACKOFF_CAP = 8`) and `:84` (`RAMP_CAP = 4`), because they answer different questions and each resets the other: the backoff says the server is failing, retreat, and doubles on every error; the ramp says nothing is urgent here, relax, and steps linearly. `stride()` at `orielPoll.ts:140-142` takes `Math.max(poll.backoff, poll.ramp)`, so a server that starts erroring during a long quiet stretch retreats at the backoff's rate rather than compounding with the ramp's, and `fire()` at `:151-200` spends both multipliers as skipped ticks against one interval per region rather than as a second timer.

**The run of four is a measurement, not a taste, and this is the most useful thing this amendment records.** The naive mirror, one linear step per single success, was written first and broke three existing assertions about the declared cadence (the `RAMP_CAP` docblock recorded this before the comment trim, `../oriel-vue3/src/composables/orielPoll.ts:62-83@6781749`). A whole declared interval is the smallest step this tick-multiplier machinery can express, so adding one on the very first success is a doubling, where the consumer's own `delay += 1000` stretches by roughly a fifth per poll against its own base. `RAMP_AFTER = 4` (`:37`) spreads one step across a run of four successes instead, which is how the same doubling-only machinery says a fifth rather than double, and with it those three tests pass unchanged (`../oriel-vue3/tests/orielPoll.test.ts:254-273`, "holds the declared cadence for a run of successes before it relaxes at all").

**It also resets when the reader returns to the tab**, which is the one moment the client knows the data is being looked at. The existing `visibilitychange` listener already reset the skip counter on return; `onVisibility()` (`orielPoll.ts:301-313`) now drops `poll.ramp` and `poll.settled` too, so a region that had relaxed to a quarter of its declared rate while nobody was watching answers at its declared rate again the moment they come back.

**A comment corrected rather than left standing.** The `RegionPoll` docblock promised that a region "refreshes at least as often as it declared." That was already false of an erroring server, since the backoff has always stretched the interval up to eightfold, and the ramp now makes it false of a healthy one too. The corrected text, `orielPoll.ts:108-114`, states the honest property: the declared interval is the FLOOR on how often a region is fetched, never a guarantee of how often it is, and both multipliers are bounded and both reset.

**The four ADR-0059 stops are untouched, and this is a structural claim rather than an assertion of intent.** The ramp is listed apart from them in the source (`orielPoll.ts:46-56`) because it is the opposite sign: the four answer whether a tick should fire at all (hidden tab at `visible()`, `:147-149` and `:152-154`; in-flight at `:157-159`; unmounted region via `onScopeDispose`, `:319-325`; errors via the backoff itself, `:191-195`), and the ramp never stops a poll and never ends one. Its fields (`ramp`, `settled`, `skipped`) live only inside `RegionPoll` and are touched only inside `fire()`; the interval-scheduling machinery in `schedule()` and `release()` (`:202-232`) is unchanged, so the terminal stop this record already shipped (an interval resolving to nothing, per the ADR-0071 amendment) is structurally unaffected.

**Verification followed Rule 9** (`../oriel-vue3/CLAUDE.md`, rule 9): every assertion in `../oriel-vue3/tests/orielPoll.test.ts:241-344` counts calls to `router.reload` rather than reading anything rendered, because the server answers identically whether the client ramped or not, and a DOM assertion would pass on a ramp that never ramped (`../oriel-vue3/tests/orielPoll.test.ts:241-245`). Two mutation checks were run against the committed code, one that removes the ramp step entirely and one that removes `RAMP_CAP`'s clamp, and both went red at the request cadence rather than at any rendered output.

This closes the "Filed, not built" row named *a success side poll ramp* here and in the election record, and leaves the terminal stop (already closed by the ADR-0071 amendment) and `wire:poll.visible` as the only rows still open from D4b's original filing.

## References

Inertia v3 verified against installed `inertiajs/inertia-laravel` v3.1.1 (`ResponseFactory::defer`, `DeferProp`, `OptionalProp`, `PropsResolver::{resolveProps, excludeFromInitialResponse, excludeIgnoredProp, collectDeferredPropMetadata, buildMetadata}`) and `@inertiajs/core` / `@inertiajs/vue3` 3.6.1 (`loadDeferredProps`, `doReload`, `mergeProps`, `deepMergeObjects`, `mergeRescuedProps`, `Deferred`, `WhenVisible`). Filament verified against v5.7.6 (`filamentphp/filament`, `e220b31`): `packages/support/src/Concerns/CanBeLazy.php`, `packages/support/resources/views/components/loading-section.blade.php`, `packages/widgets/src/Widget.php`, `packages/schemas/src/Components/Concerns/CanPoll.php`, `packages/schemas/src/Components/Component.php:179`, `packages/tables/src/Table/Concerns/CanDeferLoading.php`. The consumer was read only, at its HEAD of the day.

Builds on ADR-0039 (the region this defers, its R4b deferral this closes, and the R3 no wrapper rule kept), ADR-0059 (the poll this composes with, its D2 stop discipline inherited, and its D2 comparison table corrected above), ADR-0021 (the page and its envelope prop), ADR-0048 (the reactive round trip, and the two defects D5 found in its interplay with regions), ADR-0068 (the non navigating save that needed nothing, and the coalescing contrast this record's brief had backwards), ADR-0069 (the saved view whose namespaced spelling D5 pins), ADR-0014 (the chrome rule this departs from, with reasons), ADR-0002 (the open `props` object that made the protocol touch free), and ADR-0016 (the checkpoint protocol).

## Amended by ADR-0147 (2026-10-20)

The consequence at line 108 no longer holds. ADR-0147 D41 serves the viewport trigger through an anonymous subclass of Inertia's `OptionalProp` that implements `Rescuable`, so a `whenVisible()` region that throws is reported, named in `rescuedProps` and drawn with the same contained error and retry as the load trigger. The renderer draws the error in place of `WhenVisible` while `page.rescuedProps` names the region's path and goes back to the observer once the rescue clears. The two triggers now fail the same way.

## Amendment (2026-12-10): a drawn region keeps its content on a visit to the same page

This record never chose the skeleton for a revisit. D4a had the renderer wear Inertia's `<Deferred>` and `WhenVisible` as shipped, and both draw their fallback whenever the region's prop is absent, which a full visit's response makes true: it replaces the page props and omits every deferred prop until its group loads. So a page filter changed on a page with deferred regions sent every drawn region back to its skeleton until the group arrived (ten regions, about 85 ms, about 600 px of document height measured), where the same change on a page that deferred nothing swapped the content in place. The difference was accidental, and the maintainer's instruction is that deferred widgets behave as lazily loaded widgets do in v5, where a filter change updates a loaded widget in place (the claim is the maintainer's, not re-read from v5's source here).

**Decision.** A deferred region that has drawn content keeps it while a visit to the same page (the same page component and the same path, only the query or the props differing) answers without its prop, and swaps to the new content when its group arrives. While it waits the region adds the skeleton's own `role="status"` and `aria-busy="true"` status with its sr-only label beside the kept content, as a sibling, because a wrapper would add a box to every settled region (the ADR-0039 R3 rule stays). The table draws skeleton rows while it reloads and does not dim them, so there is no dimming treatment to reuse and none was added. The skeleton is drawn when nothing is kept: the first load, a visit from another page or component, and a path change (Inertia keeps the component instance across a preserveState visit whichever page answers, so the region compares the page it drew on). A failed reload names the region in `rescuedProps` and draws the failure and retry; the kept content is forgotten, so a later visit draws the skeleton. A partial reload that names the region already replaced its content in place and is unchanged.

**Where it lives.** Renderer only: `OrielRegion` remembers the nodes it last drew, with the page component and path, and draws them through the same keyed fragment as arrived content, so the swap patches in place instead of remounting. No PHP API, no option and no wire change. The load mode no longer wraps Inertia's `<Deferred>` (D4a for that mode): its fragments are keyed by state and would remount the content at the swap, and its whole job here was a three line switch on arrival and `rescuedProps`, which the visible mode already made. `WhenVisible` stays, since it owns the observer; its fallback slot draws the kept content. This changes the wording of D4a, not its reason: nothing here owns a second state machine for the two prop types.

**Tests.** Red first: renderer `tests/region-revisit.test.ts` (both triggers: kept and busy then swapped in place, the skeleton on the first load, another path and another component, the failure not the kept content, a named partial unchanged), and playground `ShopDashboardTest` "keeps the drawn widgets, marked busy, while a filter change reloads them, and swaps them in place" (a MutationObserver installed before the change sees no skeleton, the old rate stays until the held reload is released).

**A reload that ends without its prop.** The kept content must not outlive a reload that never lands. Read from the installed `@inertiajs/core` (3.11): a request that ends without delivering a prop changes no prop and sets no rescue, whatever the cause. A dropped network is rejected and reported through the `networkError` event, an error page that is not an Inertia response through `httpException`, and a request cancelled by a newer visit is aborted; every one of them then fires the router's `finish` event, whose visit is flagged `cancelled` or `interrupted` in the cancelled cases, and nothing else is told to the page. The region therefore listens to `finish`. A finished request that names the region in `only` (the deferred group's follow up, the visible mode's observer request, a retry), was not cancelled and left the prop absent turns a region that had drawn content into the failure state with its retry, and forgets the kept content, exactly as a rescued region does. A cancelled request is ignored, so a newer visit that interrupts an older one leaves the content kept until the newer group lands. A page visit (no `only`) finishing is ignored too, because the group's own request follows it. A `start` of a page visit or of a request naming the region clears the failure, so a retry or a later visit draws the skeleton. A region that never drew content keeps its skeleton, as before. The network drop and the error page cannot be told apart at this layer and need no distinction. Red first: `tests/region-failed-reload.test.ts`, which reaches the `finish` shapes of all three cases through a stub of the router's events, not a real dropped connection.

**The first member of a visible band.** The first member of a lazily revealed band (it watches the viewport and the others wait for its answer) was drawn inside Inertia's `WhenVisible` while its content was kept, and as a bare list once the content had arrived, so the content was remounted at the start of a revisit and again on arrival, where every other member patched it in place. The first member's observer now sits beside its content until the content arrives, and the content is the same keyed fragment throughout. Red first: `tests/region-band-arrival.test.ts`, which asserts element identity for every member across the start of a revisit and the arrival.
