# ADR-0052: Global search, and the cross-resource registry it forces

Date: 2026-08-01

Status: Accepted

## Context

The fourth election's first bundle, and the one item that had been in contention across two elections without being placed. The reason it stayed unplaced was never its size: it was that the thing which owns enumeration in Filament is the Panel, and this project records the Panel as rejected. So the bundle carried a design question before it carried a feature, and the question was whether rejecting the shell also rejected the list.

The substrate was already shipped. Resources exist (ADR-0029). The async read transport exists (ADR-0031 D1/D3). Term splitting exists (ADR-0051 D4). Host-mounted components exist and had shipped twice, as the toaster (ADR-0007) and the modal host. What was missing was the seam between them.

## Filament v5.7.5 verified

Version obtained from `api.github.com/repos/filamentphp/filament/releases/latest` (`tag_name: v5.7.5`, published 2026-07-31); every path below was read at that tag.

- Enumeration is the Panel's. `DefaultGlobalSearchProvider::getResults()` calls `Filament::getResources()`, sorts by `getGlobalSearchSort()`, skips a resource failing `canGloballySearch()`, and buckets the rest under `$resource::getPluralModelLabel()` (`packages/panels/src/GlobalSearch/Providers/DefaultGlobalSearchProvider.php:14-33`).
- The provider contract is one method, `getResults(string $query): ?GlobalSearchResults` (`packages/panels/src/GlobalSearch/Providers/Contracts/GlobalSearchProvider.php:7-10`), swappable through `Panel::globalSearch()` and resolved from the container (`packages/panels/src/Panel/Concerns/HasGlobalSearch.php:31-41`, `:138-151`).
- The per-resource surface lives in a trait, not on `Resource` itself (`packages/panels/src/Resources/Resource/Concerns/HasGlobalSearch.php`). `getGloballySearchableAttributes()` defaults to the record title attribute or `[]` (`:53-62`); `getGlobalSearchEloquentQuery()` defaults to `getEloquentQuery()` (`:257-260`); `canGloballySearch()` is `$isGloballySearchable && count(attributes) && canAccess()` (`:34-48`), where `canAccess()` is `canViewAny()` (`Resource/Concerns/HasAuthorization.php:28-30`).
- The limit is PER RESOURCE and defaults to 50 (`:24`, `:123-126`), applied as `->limit(...)->get()` (`:138-140`). There is no cross-resource cap.
- Term splitting is on by default (`shouldSplitGlobalSearchTerms()`, `:166-169`); a dot attribute compiles to `whereHas`/`orWhereHas` (`:219-252`).
- The debounce default is `500ms` (`Panel/Concerns/HasGlobalSearch.php:110`), which is NOT the 1000ms the async select uses. v5 sets the two separately.
- **There is no default keybinding.** `protected array $globalSearchKeyBindings = []` (`Panel/Concerns/HasGlobalSearch.php:23`). cmd+k is documentation, opt-in per panel, wired through Alpine's `x-mousetrap` (`packages/panels/resources/views/livewire/global-search.blade.php:36`). This was checked because the brief said to check it rather than assume it, and the assumption would have been wrong.

### The accessibility finding

`global-search.blade.php` contains **zero** `aria` attributes and no `role`, verified by grepping the whole template at v5.7.5. There is no combobox pattern, no `aria-expanded`, no `aria-activedescendant`, and no live region announcing the result count. Result navigation is Alpine focus moves (`:34`, `:58-59`). The only affordance present is a visually-hidden label (`:15-17`).

### Inert or broken v5 controls not reproduced

**None found**, and this is the first bundle in fifteen to report that. Every setter in both global-search concerns was traced to a read site: `globalSearchFieldSuffix()`, `globalSearchFieldKeyBindingSuffix()`, `globalSearchKeyBindings()`, `modifyGlobalSearchQuery()`, `globalSearchSort()`, and `globalSearchResourceOptIn()` are all consumed. The streak of fourteen stands unchanged rather than growing.

## Checkpoint verdicts

### D1 — per-Resource opt-in with discovery (elected: over the recommendation)

The recommendation was an explicit manifest handed to route registration, mirroring ADR-0037. The maintainer elected discovery, which is closest to v5's own posture, and that is the same fidelity reading every prior election has taken.

The load-bearing question was not which of the three shapes to build but whether ANY of them re-opens the Panel rejection. It does not, and the reasoning is worth stating precisely because "we rejected the Panel" is exactly the sort of premise that quietly grows past what it decided. The rejection names two things: a PHP-owned app shell, which Inertia's persistent Vue layout already owns, and a Panel that owns a URL namespace and retroactively scopes every route through it. A list of classes is neither. The design is therefore held to a **manifest-not-shell test** with three parts, and passes all three: it renders nothing, it owns no URL namespace (the application registers the endpoint itself), and it claims no navigation.

The objection recorded against discovery when it was presented was opacity: an application cannot see what is searchable without running the scanner. That objection is answered rather than accepted, by keeping v5's OTHER half too, since v5 has both `discoverResources()` and `resources([...])`. An explicit list in `config/oriel.php` short circuits discovery entirely. These are not two mechanisms for one concept, which this codebase refuses; they are the same pair v5 ships.

Discovery SKIPS what it cannot use (abstract bases, unrelated helpers sitting in the same folder); the explicit list THROWS on the same input. The asymmetry is deliberate: a directory scan sees whatever the application put there, and a scanner that refused an abstract base would make an ordinary file layout unusable, whereas every entry in the list is something an author typed on purpose.

### D2 — a host-mounted component, and no keybinding by default (elected: recommendation)

The brief framed a host-mounted component as "a new class of surface, the first Oriel component that lives outside the envelope". That is false, and correcting it changed the verdict's risk rather than its direction: `OrielToaster` (ADR-0007) and `OrielModalHost` are both exported and mounted by the host layout already. This is the third, not the first.

An in-envelope node was refused. A per-page search box cannot outlive its page, which is most of what makes global search global.

The consequence to state plainly is that `OrielGlobalSearch`'s PROPS ARE A PUBLIC CONTRACT, in the way a node's shape is for everything else. Host applications hold this component directly, so its props are documented as carefully as a node and are as expensive to change.

The keybinding default is none, matching v5's verified default. The component owns the global listener when one is opted into, because it is the thing mounted exactly once.

### D3 — the wire, the limit, and the security boundary (elected: recommendation)

The endpoint rides the ADR-0031 transport (a read-only `GET` with `?search=`, through the non-visit seam) with a grouped payload rather than option pairs, so there is one non-visit dialect instead of two. The limit is server-side and unreadable from the request: a client cannot ask for the table.

ADR-0031 deferred a generic non-resource resolution endpoint on the grounds that it would need its own security boundary. **This endpoint is that case**, so the boundary is stated rather than inherited.

The finding that shaped it: **Oriel `Resource` carries no authorization surface at all** — no `canViewAny()`, no policy hook, nothing. v5's `canGloballySearch()` bottoms out in `canAccess()` → `canViewAny()` → a Laravel policy, and there is nothing here for it to bottom out in. The gate therefore ports under v5's name with a `true` default and no policy behind it, which is only defensible because two deliberate acts sit in front of it (the resource must declare searchable attributes, and it must be discovered or listed) and because the route's middleware is the application's own.

So the boundary is three layers, and the middle one is the one applications will get wrong:

1. Route middleware, the application's, on the route the application registered.
2. `canGloballySearch()`, per resource, per request.
3. `getGlobalSearchEloquentQuery()`, per row.

The docs say in those words that a resource which does not scope its search query exposes every row of that model to anyone who can reach the endpoint, whatever the resource's own pages do, because the table's query and the search query are separate.

**Amendment, 2026-08-06 (ADR-0053 Part 0c): the `true` default is KEPT, deliberately, and this is where it changes.** Re-read while the next bundle was being planned, and nothing about the reasoning above has moved: layer 2 still has no policy floor to bottom out in, and the two deliberate acts in front of it plus the application's own route middleware are still what carry the boundary. Recorded so the default is a decision with a date rather than an unexamined inheritance. **If a resource authorization layer ever lands in this project, `canGloballySearch()` is its FIRST wiring point** — its default becomes `canViewAny()` (v5's own shape, `Resources/Resource/Concerns/HasAuthorization.php:28-30`), and the `true` here becomes the fallback for a resource that declares no policy rather than the answer for every resource. Nothing else in this record moves when that happens, because layers 1 and 3 are already the application's.

One v5 order is copied deliberately and named rather than absorbed: the limit is applied BEFORE unroutable records are filtered out, so a resource whose records mostly have no URL returns fewer rows than its limit.

### D4 — the per-Resource surface under v5's names (elected: recommendation)

Ported: `getGloballySearchableAttributes()`, `getGlobalSearchResultTitle()`, `getGlobalSearchResultDetails()`, `getGlobalSearchResultUrl()`, `getGlobalSearchEloquentQuery()`, `modifyGlobalSearchQuery()`, `canGloballySearch()`, `$globalSearchResultsLimit` (at v5's 50), `$globalSearchSort`, `$isGloballySearchable`.

Reshaped: the opt-in. v5 derives the default attribute list from `$recordTitleAttribute`, which Oriel has no equivalent of, so the default is `[]` and declaring the attributes IS the opt-in. `getGlobalSearchResultUrl()` walks the pages the resource DECLARES, honouring ADR-0036's view-over-edit precedence, where v5 walks view then edit gated on policies.

Not ported: `getGlobalSearchResultActions()`, tenant scoping, `globalSearchResourceOptIn()`. Term splitting is not re-implemented; it reuses ADR-0051's rule.

### Round 3 verdicts

Demo: `UserResource` with details and a custom result URL, `ProjectResource` without details and carrying the scope. Fixtures: **none, and no node exists** — see below. Mutation: the scoped query mutated to unscoped, staged across two records.

## Rule 10 mapping, line by line

| Capability | Where v5 does the work | Verdict |
| --- | --- | --- |
| Enumerating resources | `Filament::getResources()`, Panel state | RE-SHAPED. Config-driven discovery plus an explicit list. The Panel owned this, but only as a list, and the list is separable from the shell. |
| Serving results | Livewire component + provider, resolved per panel | RE-SHAPED. A plain controller on an app-registered route. Oriel owns the non-visit seam outright. |
| Searchable attributes, titles, details, query, limit, sort | Static methods on the resource | PORTS unchanged. Oriel owns `Resource`. |
| Per-resource gate | `canGloballySearch()` → `canAccess()` → policy | PARTIALLY PORTS. The method ports; its policy floor does not exist here, so the default is `true` and the application supplies the meaning. |
| Term splitting | `shouldSplitGlobalSearchTerms()` | PORTS, by REUSING ADR-0051's rule rather than adding a second one. |
| Result actions | Closure returning live `Action` instances, re-defaulted per result | DOES NOT PORT. The callback receives a live component-bound instance, the seam already refused for `createOptionAction()` and `manageOptionActions()`. Filed `rejected`. |
| Tenant scoping of results | A model global scope registered at `Panel::boot()` | DOES NOT PORT. Downstream of the Panel rejection, exactly as the multi-tenancy row records. |
| `globalSearchResourceOptIn()` | Panel flag + reflection on the declaring class | DOES NOT PORT, and needs no replacement: the registry IS the opt-in. |
| The search UI | Livewire component in the Panel's topbar | RE-SHAPED. A host-mounted component, because there is no topbar for Oriel to own. |
| Keybinding | Alpine `x-mousetrap`, empty by default | PORTS as a prop, with v5's empty default preserved. |

## Consequences

**The protocol did not move, and this time nothing even came close.** No node exists, no fixture changed, and none was added. That is a real consequence of D2 rather than an accident: a host-mounted component is not addressed by the wire at all, so global search is the first feature in this project to ship with a zero-byte protocol footprint. Seven elected bundles have now passed through ADR-0002's envelope without moving it.

**The registry question turned out to be smaller than two elections had assumed, and the reason is worth keeping.** It was unplaced twice because "it needs the Panel" was allowed to stand as a blocker. It never needed the Panel; it needed a LIST, and the rejection had never been about lists. The general lesson is the one rule 10 already encodes and this record pays for again: a rejection names specific work, and inheriting it as a category refusal quietly grows it.

**A critical accessibility defect was introduced and caught by the playground layer, not by the unit tests that were written for it.** The panel carried `role="listbox"` on its outer element, so the loading and empty states were a listbox containing no options, which axe fails as `aria-required-children` at critical. Twenty-two renderer unit tests passed over it, including one that asserted the listbox role directly, because they only ever examined the state that HAS results. The fix moves the listbox inside the panel where it renders only alongside options, and the unit test now asserts the absence too. The lesson is the layered-testing one this project keeps rediscovering: a test written from the same mental model as the code inherits its blind spot, and a state-machine's failure modes live in the states nobody pictured.

**One inert control was nearly shipped, by Oriel rather than by v5.** `promptMessage` was declared as a prop and never read. It was removed rather than wired, because a project that refuses fourteen of v5's inert controls cannot ship its own.

**The details-absent branch is exercised by an ordinary resource, not only by a unit test.** Canonical minimisation makes a details-free result the common case, so `ProjectResource` declares none deliberately.

**Pint mangles `class-string<Resource>`.** The `phpdoc_types` fixer lowercases it to `class-string<resource>`, colliding with PHP's built-in `resource` type, because `Resource` is a reserved-ish type name. The docblocks use the fully-qualified name so the fixer cannot reach them. Worth knowing before the next class named after a primitive.

## Rejected

- An explicit manifest as the only registry shape, per D1: it was the recommendation, and the maintainer elected discovery on v5 fidelity. Its visibility advantage is kept as the explicit-list escape hatch rather than lost.
- Service-provider registration, per D1: global mutable state, and it separates what is searchable from where the endpoint is, so two declarations must agree.
- An in-envelope search node, per D2: a per-page search box cannot outlive its page.
- Vendoring shadcn-vue's `command` primitive: it would have brought reka Combobox semantics for free, and the maintainer elected the inline v5 shape on the vendored surface already present. The ARIA is hand-written instead, which the ADR-0031 D7 precedent had already done once for the filter combobox and for the same reason: a portalled focus scope fights an `aria-activedescendant` combobox over focus.
- The vendored `Popover` for the results panel, per the above: same focus-scope reason, and v5's own panel is a plain positioned element.
- `getGlobalSearchResultActions()`: filed `rejected` in the inventory with its reason, as a row of its own rather than as an unstated omission inside a `full` cell.
- A default cmd+k: it is not v5's default, and a host-mounted component must not seize a global shortcut the application may already bind.

## References

Filament v5.7.5: `packages/panels/src/Resources/Resource/Concerns/HasGlobalSearch.php:24`, `:34-48`, `:53-62`, `:123-126`, `:128-160`, `:166-169`, `:219-252`, `:257-260`; `packages/panels/src/GlobalSearch/Providers/DefaultGlobalSearchProvider.php:14-33`; `packages/panels/src/GlobalSearch/Providers/Contracts/GlobalSearchProvider.php:7-10`; `packages/panels/src/GlobalSearch/GlobalSearchResult.php:9-44`; `packages/panels/src/GlobalSearch/GlobalSearchResults.php:10-36`; `packages/panels/src/Panel/Concerns/HasGlobalSearch.php:18`, `:23`, `:31-41`, `:108-118`, `:138-151`; `packages/panels/src/Resources/Resource/Concerns/HasAuthorization.php:28-30`; `packages/panels/resources/views/livewire/global-search.blade.php:15-17`, `:34-36`, `:58-59`, `:66-78`; `packages/panels/src/Livewire/GlobalSearch.php:14-31`.

Builds on ADR-0029 (the Resource the registry enumerates), ADR-0031 D1/D3 (the async-read transport and the ADR-0018 D3 containment it inherits), ADR-0037 (the app-registers-its-own-routes precedent), ADR-0051 D4 (term splitting, reused), ADR-0036 (view-over-edit URL precedence), ADR-0007 (the host-mounted precedent). Answers the security-boundary follow-up ADR-0031 filed. Adds no protocol surface to ADR-0002.

## Amended by ADR-0145 (2026-10-19)

Resources gain `$isGlobalSearchForcedCaseInsensitive`, which folds case through `LikeTerm` on the driver of the query being constrained, relation paths included.

## Amended by ADR-0146 (2026-10-20)

The `true` default that the 2026-08-06 amendment kept at line 71 is replaced by the first wiring point that amendment named. The review's D9 made `canGloballySearch()` also ask the model's `viewAny` policy, as v5's `canAccess()` does: with no policy, or a policy with no `viewAny` method, it asks only a refusing `Gate::before()`, so `true` remains the answer for a resource that declares no policy, and a resource whose policy refuses `viewAny` drops out of the search for that reader. An application that wants the old answer overrides `canGloballySearch()` without the clause.

## Amended by ADR-0154 (2026-11-25)

The manifest-not-shell test (`docs/adr/0052-global-search-and-the-registry.md:39`) keeps two of its parts: the registry renders nothing and owns no URL namespace. Its third part, "it claims no navigation", no longer holds: the same list feeds navigation through a gate of its own (`viewAny`, `shouldRegisterNavigation()`, nested resources and resources with no registered routes excluded), while search keeps its own gate. The navigation is drawn by a Vue component outside the envelope, so the Panel rejection the test protected is unchanged.

D2's keybinding default (`:53`) and the Rejected entry "A default cmd+k" (`:124`) stand for a bare `OrielGlobalSearch` mounted outside the shell, which still claims none. D2 is amended for the shell: it claims two shortcuts by default, upstream's Cmd or Ctrl plus B (yielded to editable fields), and Cmd or Ctrl plus K passed to its global search (`meta+k`, `ctrl+k`), which a host overrides or clears through the shell's `search` prop (ADR-0154 Q8 (b)). `OrielGlobalSearch` gains an exposed `focus()` and `resultsMinWidth`, the results panel's minimum width, both additive and public contract under D2. The decision text above stays as written.

Answered 2026-11-25 (ADR-0154 S1): the shell's Cmd or Ctrl plus K opens the search from anywhere, a field included, except when the focused field itself used the key, which the event shows by arriving default prevented (the markdown editor's link command). It does not yield to every editable field as Cmd or Ctrl plus B does. The same rule holds for a bare `OrielGlobalSearch` with key bindings of its own.

Corrected 2026-11-25 after ADR-0154's stage 2: the width member drafted above as "a results panel width prop" was built as `resultsMinWidth`, a CSS length applied as the panel's minimum width; the paragraph above now names it.

## Amendment 2026-11-28: the list fallback

`getGlobalSearchResultUrl()` now takes v5's whole order: after the view and edit pages, the list with the row's view or edit action opened from the address (ADR-0168), so a resource without record pages is no longer left out of the results.

## Amendment 2026-12-02: no registered component is exported (the maintainer's D4, round 23)

D2's line that a host-mounted component's props are a public contract is now the whole rule for the renderer's package root: it exports the eight components a host mounts (`OrielRenderer`, `OrielNodeRenderer`, `OrielPage`, `OrielSimplePage`, `OrielToaster`, `OrielModalHost`, `OrielGlobalSearch`, `OrielShell`) and no component the registry resolves from a node type. The full code review (R5-05) found 44 registered components exported beside them, each a public contract by accident; the maintainer chose "Stop exporting". A host reaches a registered component through `createDefaultRegistry().resolve(type)`. BREAKING: the 44 exports are removed (release notes). Falsifier: the renderer's `tests/public-exports.test.ts` (the exported components are the eight, and none of them is one the default registry resolves).

## Amendment (2026-12-02, code review R1-05)

The global search panel closes on a pointer press outside it and when focus moves to an element outside it (v5 `global-search.blade.php`, `x-on:click.away`), keeping what was typed. It closed on Escape and on choosing a result only, so it hung over the page after the reader moved on. Tabbing to the browser's own chrome (a null `relatedTarget`) keeps it open until the next click. Tests: renderer `tests/global-search.test.ts`, playground `OrielGlobalSearchTest` 'closes the results panel on a click away and on Tab away, keeping what was typed, and not on a click inside it'.
