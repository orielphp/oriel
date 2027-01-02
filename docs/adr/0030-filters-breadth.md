# ADR-0030: Filters breadth

Status: accepted

Date: 2026-07-24

## Context

ADR-0012 D3 shipped exactly one filter type: a `SelectFilter` expressing strict equality on a real column, guarded by a filter key whitelist and a per option value whitelist, with everything closure driven deferred. The parity report names the gap plainly: Filament has four filter families (`SelectFilter`, `TernaryFilter`, arbitrary `Filter::query()` closures, and the composable `QueryBuilder`), Oriel had one. This record is bundle 1 of the elected parity roadmap (README, Planned, 2026-07-24) and closes the first three of those families' load bearing subset: the base `Filter` with a query closure, the `TernaryFilter`, and `SelectFilter`'s `multiple()` and `relationship()` breadth, plus the `deferFilters()` delivery posture. `QueryBuilder` stays out of scope as the multi week subsystem the parity report records.

Every Filament behavior named below was verified live against `filamentphp/filament` at 5.x source and the 5.x documentation, not from memory: the base `Filter`'s default checkbox form and its `query()` evaluation (`packages/tables/src/Filters/Filter.php`, `Concerns/InteractsWithTableQuery.php`, where the closure is evaluated with the named injections `query`, `data`, and `state`, `data` and `state` being the same array carrying `['isActive' => bool]`), `TernaryFilter`'s `nullable()` and `queries(true:, false:, blank:)` composition and its `'1'`/`'0'`/blank select state (`packages/tables/src/Filters/TernaryFilter.php`), `SelectFilter::multiple()` applying `whereIn` and `relationship(string $name, string $titleAttribute, ?Closure $modifyQueryUsing = null, ...)` (`packages/tables/src/Filters/SelectFilter.php`, `Concerns/HasRelationship.php`), the spatie/laravel-query-builder comma convention for multi value filters (which has no escaping story: the package swaps the delimiter rather than escaping a comma), and the PHP falsy `'0'` pitfall (`empty('0')` is true while Laravel's `filled('0')` is true, so resolution below compares strings strictly and never consults truthiness).

Two research findings corrected the working assumptions and shaped the elections. First, Filament v5 filters are deferred by default: changes buffer client side and apply on an explicit Apply button, and `deferFilters(false)` is the opt out into live application. Second, Filament renders a multi value filter's active indicator as one combined chip (`Status: Draft & Reviewing`), not one chip per value.

The decisions were locked at a maintainer checkpoint under protocol v3 (Round 1: F1 to F2 doctrine, Round 2: F3 to F4 types, Round 3: F5 to F7 delivery), with one follow up round resolving the deferred default as a labelled breaking change.

## Scope

Three new author facing surfaces on the existing `filters([])` registration: `Filter::make()->query(Closure)` (with `toggle()` and `default()`), `TernaryFilter` (attribute mapping, `nullable()`, `queries()` customization, labels and placeholder), and `SelectFilter` breadth (`multiple()`, `relationship()`, `default()`). One delivery change: filters apply deferred behind an Apply button by default, `deferFilters(false)` restoring live application. The wire stays additive except for that default flip, which changes rendered behavior without changing any serialized byte of an existing fixture. `searchable()` and async option loading on `relationship()` are explicitly deferred to bundle 2, where the endpoint contract lives. `QueryBuilder`, filter form layout, and session persistence stay deferred per the parity report.

## Decision

### D1: The base `Filter` and the request-time closure category

`Filter::make(string $name)` lands beside `SelectFilter`: `->label()`, `->query(Closure $callback)`, `->toggle()`, and `->default(bool $default = true)`. The query closure is required; `Table::filters()` rejects a base `Filter` without one at registration, a construction time guard in the ADR-0016 spirit. `toggle()` swaps the rendered control from a checkbox to a switch, presentation only. On the URL the filter is `filter[name]=1`, and only the literal `'1'` activates it, the same single token doctrine the ternary vocabulary extends in D2.

The closure is a new, third closure category, named here: the **request-time closure**. ADR-0013's closures run at construction (global defaults), ADR-0017's run once at serialization (deferred prop values). A filter query closure runs at request resolution, inside `HasFilters`' application path, every time the application reconstructs the table for a request, at render through `serializeQuery()` and at bulk resolution through `filteredQuery()`. It is never serialized and never reaches the wire; the wire filter object carries only presentation (type, label, UI shape, applied value). This works in SDUI because of the reconstruction insight ADR-0021 and ADR-0022 built: a stateless Inertia cycle reconstructs the table definition on every request (`getTable()`, the shared factory, a `Page::content()`), so the closure exists server side at exactly the moments it is needed, and the JSON boundary only ever needs to carry the filter's name and value. Bulk `mode='all'` inherits every new filter type by construction, because `filteredQuery()` is the one shared applier ADR-0022 D2 refactored for; there is no second resolution path to teach.

Evaluation reuses the ADR-0017 `EvaluatesClosures` machinery with the Filament exact injection names, verified against v5: `query` (the `Builder`), `data` (the filter's state array), and `state` (the same array under its alternate name). For a base filter `data` is `['isActive' => true]`, matching Filament's checkbox field key, so a Filament user's `fn (Builder $query, array $data) => ...` ports verbatim. The closure runs only when the filter is active, matching Filament's `$data['isActive'] ?? true` guard. A closure returning a `Builder` chains it; a closure returning anything else (mutating the builder in place, the common Laravel idiom) leaves the passed builder in effect.

### D2: The value doctrine per type

ADR-0012 D3's two whitelists (declared key, declared value) extend per type, and the resolution posture stays ignore and fall back, never throw, on request input:

- **Base filter**: the literal string `'1'` activates; any other value is out of vocabulary and reads as absent.
- **Ternary**: the vocabulary is `'1'` (true), `'0'` (false), absent (blank), matching Filament's own select state encoding. `'0'` is a real value: resolution compares strings strictly (`$raw === '0'`), never `empty()` or truthiness, which would swallow it (the PHP falsy `'0'` pitfall, handled explicitly and unit pinned).
- **Multiple select**: the URL carries the spatie comma convention, `filter[roles]=admin,editor`. Resolution splits on the comma, drops unknown members, and applies the valid remainder as a `whereIn`; an empty remainder reads as absent. The elected graceful degradation (over all or nothing) means one stale bookmarked value does not silently void an otherwise valid filter, and the security pin asserts the drop.
- **Single select**: unchanged, the declared option whitelist.

Absence semantics gain one refinement for `default()` (D4): a key that is absent from the URL falls back to the filter's default when one is declared, while a key that is present with an empty value (`filter[role]=`) reads as explicitly cleared and overrides the default. This explicit-clear dialect extension exists because stateless SDUI has no Livewire component to remember that the reader cleared a defaulted filter; the URL must say so. A filter without a default never emits the empty form, so existing URLs are untouched.

The universal page reset rule (ADR-0012) and the chip vocabulary (ADR-0012 A2) apply to every new type: any filter change returns to page 1, every active filter is visible as a removable chip, and search stays out of the chip vocabulary.

### D3: TernaryFilter

`TernaryFilter::make(string $name)` ships the full elected subset: `->attribute(?string)` (the column, defaulting to the name), `->nullable()`, `->queries(Closure $true, Closure $false, ?Closure $blank = null)`, `->trueLabel(?string)`, `->falseLabel(?string)`, `->placeholder(?string)`, `->label(?string)`, and `->default(?bool)`.

Both column mappings ship, matching v5 exactly. The default mapping is the boolean column: true applies `where($attribute, true)`, false applies `where($attribute, false)`. `nullable()` swaps to the nullable column mapping: true applies `whereNotNull($attribute)`, false applies `whereNull($attribute)`, which is the documented `email_verified_at` shape the playground demonstrates. `queries()` replaces the mapping wholesale with the three named closures, each evaluated with the D1 injections (`query`, `data`, `state`, where `data` is `['value' => bool]`); the `blank:` closure, when given, runs when the filter is unset, matching Filament's composed closure which always evaluates and routes blank state to the blank branch. A ternary with no `queries()` customization applies nothing when unset, exactly as today's select filter.

The labels are node owned translatable defaults (ADR-0014): `trueLabel` defaults to `oriel::tables.boolean_true` (Yes), `falseLabel` to `oriel::tables.boolean_false` (No), reusing the ADR-0024 icon column keys, and `placeholder` to the new `oriel::tables.ternary_placeholder` (Any). They resolve through `trans()` at serialization into the wire object, so the renderer never owns them beyond tolerance fallbacks.

Internally `TernaryFilter` extends the shared filter base directly rather than extending `SelectFilter` as Filament does; Filament's inheritance exists to reuse the select form field, which Oriel does not have, and inheriting `options()` would put an API on the ternary that its wire shape rejects. The divergence is internal topology only; the author facing API is v5 shaped.

### D4: SelectFilter breadth

`multiple(bool $condition = true)` switches application from `where` to `whereIn` (v5 verified) and the wire value from a string to a string list. The URL joins values with the spatie comma; because that dialect has no escaping story, `Table::filters()` rejects a `multiple()` select filter whose declared option values contain a comma, a registration time guard that keeps the encoding unambiguous rather than inventing an escape the reference dialect lacks.

Active chips render one per selected value, each with a per value remove that narrows just that value, an elected and recorded divergence from Filament's single combined indicator (`Status: Draft & Reviewing`): the per value form matches Oriel's existing chip removal vocabulary and gives removal the same granularity as application. The trigger badge counts active filters, not active values (a multiple filter with three values contributes one), matching the popover's control count and Filament's indicator count semantic.

`relationship(string $name, string $titleAttribute, ?Closure $modifyQueryUsing = null)` is the v5 signature's load bearing prefix. Options resolve at serialization: the related model's `titleAttribute` is plucked keyed by its primary key, through the Eloquent relationship the name declares on the table's model, with `modifyQueryUsing` (a request-time closure, injected with `query`) applied to that options query and to the application query alike. This is preload by construction: Oriel's wire carries the options, so a relationship filter is always preloaded, and Filament's `searchable()` / async loading pair is explicitly deferred to bundle 2, where the endpoint contract for async option search lives. Application is a `whereHas` on the related key: `whereHas($name, fn ($q) => $q->whereIn($q->qualifyColumn($keyName), $values))`, single or multiple alike. `relationship()` and `options()` are mutually exclusive at registration, and the relationship name must resolve to a real Eloquent relation, checked when options resolve (a serialization time failure is loud, not silent, because a misdeclared relation is an authoring bug).

`default(mixed $default)` lands on every filter type with the v5 verified shape: a bool for the base filter and ternary (cast to the `'1'`/`'0'` vocabulary), a string or a list of strings for the select (a list requires `multiple()`, guarded at registration). A defaulted filter serializes its default as the applied value whenever the URL carries no verdict for it, and the explicit-clear dialect (D2) is how a reader turns a defaulted filter off. The wire object carries `hasDefault: true` for a defaulted filter so the client knows to write the explicit-clear form (`filter[name]=`) instead of deleting the parameter; a filter without a default keeps today's delete-the-parameter behavior and today's URLs.

### D5: Deferred filters by default (breaking)

Filters now apply deferred: the popover buffers changes client side and a localized Apply button fires one navigation carrying every pending change. `Table::deferFilters(bool $condition = true)` exists to spell the default, and `deferFilters(false)` opts a table back into live application, matching v5's API exactly, including its default.

This is the elected breaking change of this record, presented and resolved at checkpoint per protocol v3 rather than executed silently. The old behavior applied every control change immediately, which in SDUI is a full request, serialization, and query per checkbox tick; the new `multiple()` checkbox group would have made that a request storm (three ticks, three loads, two wasted), which is exactly why Filament flipped its own default. The breaking cost was weighed at its lowest possible point: pre release, no external consumers (ADR-0023), and the migration for a table that genuinely wants live filters is the one line `deferFilters(false)`. The playground's existing filter browser coverage was updated in the same session, and the parity row now reads full for the deferred surface rather than annotating a divergence.

The Filament nuance rides along: deferral scopes to the popover only. A chip's per value remove, the chip row's clear all, and the filtered empty state's reset each express one complete intent and apply immediately, matching Filament's indicator removal. The search input keeps its own live debounced application; search is not a filter.

On the wire the table node emits `liveFilters: true` only when `deferFilters(false)` was called, following canonical minimisation's omit-when-false convention with the boolean oriented so the default (deferred) is the omitted state. Existing fixtures carry no `liveFilters` key and therefore render deferred, which is the intended reading of the new default.

### D6: Popover composition, chrome, and i18n

The popover composes per type from the already vendored inventory, no new vendoring: the base filter renders as a checkbox row (or a switch row under `toggle()`), the ternary as a three option select (placeholder, true label, false label, backed by the existing vendored select with the `__any` sentinel pattern), a `multiple()` select as a checkbox group (vendored checkbox per option), and the single select stays the existing select control. The Apply button (D5) sits at the popover's foot beside the existing reset; the reset keeps its ADR-0012 D6 scope (search and filters together).

The count badge on the trigger counts active filters (D4). Unknown filter `type` values on the wire follow the ADR-0002 tolerance rule: a dev build warns and skips the filter's control, and the chips ignore it.

The i18n inventory: `boolean_true` and `boolean_false` are reused as the ternary label defaults, resolved server side into the wire object (D3), as is the new `ternary_placeholder` key (Any). One new chrome key lands in the translations bag: `filters_apply` (Apply), emitted as `filtersApply` alongside the existing filter cluster whenever filters are declared and deferred application is in effect (a `deferFilters(false)` table omits it, per the emit-what-renders rule of ADR-0014). The existing `remove_filter` template serves the per value chips unchanged, interpolated with the chip's own `Label: Value` text.

### D7: Wire shape, fixtures, and testing doctrine

Each filter object in the existing `filters` array gains an optional `type` discriminator: `'ternary'`, `'base'`, or omitted for the select, the v1 default, so every frozen fixture stays byte identical. A select filter object gains `multiple: true` when multiple (its `value` becomes an ordered list of applied values), a ternary object carries `trueLabel`, `falseLabel`, and `placeholder` and no `options` array (its `value` is `'1'` or `'0'`), a base object carries `toggle: true` under `toggle()` and `value: true` when active, and any defaulted filter carries `hasDefault: true`. The table node gains the optional `liveFilters` (D5). All additive within protocol v1; the schema's open `props` object needs no edit (verified pattern per ADR-0017 D6).

A new fixture, `nodes/table-filters.json`, carries the new filter shapes a deterministic records() fixture can express (a base filter with toggle, a ternary, a multiple select with a default) plus the new chrome keys, and is the filters spec, following the node-only precedent of the bulk and grouped action fixtures. A relationship filter cannot appear in a fixture because its options resolve from a live model; it is covered by unit tests and the playground. The fixture trips the `BuilderParityTest` coverage guard until its builder path exists, the intended fail then pass. Every other frozen fixture stays byte identical, except one enumerated additive touch: the three fixtures that declare filters (`nodes/table-interactive.json`, `nodes/table-grouped-actions.json`, `pages/table-interactive.json`) each gain the `filtersApply` key in their translations bag, the direct consequence of D5's deferred default emitting the Apply chrome, following the ADR-0022 precedent of additive translation touches. The additivity of the new filter props themselves is proven by the byte identity of everything else.

The testing doctrine per part. Core unit: each type's application (`whereIn`, ternary true, false, and blank on a boolean and on a nullable column, `queries()` closure invocation with the injection names asserted, `whereHas` with and without `modifyQueryUsing`), the D2 value doctrine (unknown multi member dropped and remainder applied, out of vocabulary ternary token ignored, base non-`'1'` ignored, explicit-clear beating a default, absent falling back to a default), and the registration guards (missing `query()`, comma in a `multiple()` option value, `relationship()` with `options()`, a list default without `multiple()`). Render equals resolution holds by construction and is asserted: the serialize side active set and the resolution side applied set both derive from the one `resolveFilters()` and the one applier `filteredQuery()` wraps, and a test pins that a table serialized under a filter state and `matchingKeys()` under the same request agree. The playground carries the security pins (unknown member dropped while the remainder applies, fabricated keys and values change nothing) and the bulk inheritance pin: a `mode='all'` count feature test with a custom query closure filter active, proving D1's by-construction claim. The mutation honesty check for this record: removing the unknown member drop from multiple resolution must red the security pin.

The in-memory matcher (`matchingKeys()` on a `records()` array table, ADR-0022 D2) extends to the shapes it can honestly express: single and multiple select equality and membership, and the ternary attribute mappings (boolean and nullable). A closure backed surface (a base filter's query closure, a ternary `queries()` customization) and a relationship filter are Builder bound by nature; `matchingKeys()` on an array table that declares one throws an `InvalidArgumentException` naming the filter, loud rather than silently over-matching a bulk `mode='all'` set. An array table still renders deterministically (ADR-0011 D2), so this boundary is a resolution time statement only.

## Alternatives considered

- **Adopting spatie/laravel-query-builder for the widened parsing** was not reopened; ADR-0012 D1's grounds (throwing posture, dependency footprint) are unchanged by breadth.
- **All or nothing multi value resolution** (any unknown member voids the filter): rejected for the valid remainder election, which degrades gracefully under stale bookmarks while the security pin still proves the drop.
- **A `true`/`false` ternary URL vocabulary**: rejected for `'1'`/`'0'`/absent, which matches Filament's own select state and the base filter's activation token, keeping one boolean token vocabulary in the dialect.
- **Per type parallel wire arrays** (`ternaryFilters` beside `filters`): rejected for the `type` discriminator, which preserves declared interleaving order and keeps one ordered surface.
- **Combined multi value chip** (Filament fidelity): rejected for per value chips; removal granularity matches application granularity, and the divergence is recorded rather than accidental.
- **Deferring `default()`** to avoid the explicit-clear dialect: rejected; the dialect extension is one narrow rule (present but empty means cleared) scoped to defaulted filters only.
- **Opt in `deferFilters()`** (additive, Oriel default stays live): rejected at the follow up checkpoint round for the breaking deferred default, on the performance argument (a request per control change is the wrong SDUI posture and the checkbox group makes it acute) and the near zero migration cost pre release.
- **`TernaryFilter extends SelectFilter`** (Filament's internal topology): rejected; the inheritance exists for form field reuse Oriel does not have, and it would surface `options()` on a type whose wire rejects it.
- **Silently skipping unsupported filters in the array path matcher**: rejected for the loud throw; a silent skip would over-match a bulk `mode='all'` selection.

## Consequences

Filter expressiveness reaches three of Filament's four families with the whitelist posture intact: everything the request can say is still checked against what the author declared, per type, and everything else is ignored. The one applier property from ADR-0022 pays off exactly as designed: no new resolution machinery was needed for bulk inheritance, only new appliers behind the one path.

The deferred default is a rendered behavior flip for every existing table with filters, executed as an elected breaking change with its migration (`deferFilters(false)`) documented. No serialized byte of an existing fixture changes.

The request-time closure category makes the closure taxonomy three tiered (construction, serialization, request), and the reconstruction insight is now load bearing doctrine: any future capability that needs server logic per request (async option search in bundle 2, closure driven search) can ride the same pattern without touching the wire's closure free boundary.

The renderer's popover grows from one control kind to four and gains the pending buffer; the chips grow per value granularity. Both stay inside the existing internal components (`OrielTableToolbar`, `OrielTableFilterChips`) and the internal composable, so no new public renderer surface ships.

## Deferred

- `SelectFilter::searchable()` and async or lazy option loading for `relationship()`, to bundle 2 (Select breadth), where the option search endpoint contract lives.
- `QueryBuilder` composable constraint groups, filter form layout (`filtersFormColumns`, custom filter schemas), and session persistence, per the parity report's standing rationale.
- Closure driven search (`searchable()` query customization), a natural second consumer of the request-time closure category.
- Rendered search and filters on a `records()` array table, carried forward from ADR-0022.
- Individual per column search, carried forward from ADR-0012.

## References

- ADR-0011 (D3 security boundary), ADR-0012 (filter doctrine, whitelists, page reset, chips), ADR-0014 (node owned translatable defaults, the translations bag), ADR-0016 (concern topology, registration guards, protocol v3), ADR-0017 (EvaluatesClosures, the closure categories this record extends), ADR-0021/ADR-0022 (the reconstruction insight, `filteredQuery()` as the one applier), ADR-0023 (pre release breaking posture).
- Filament v5, verified live at source: `packages/tables/src/Filters/Filter.php`, `TernaryFilter.php`, `SelectFilter.php`, `Concerns/InteractsWithTableQuery.php`, `Concerns/HasRelationship.php`, `Concerns/HasDefaultState.php`; docs `tables/filters/*` including the `email_verified_at` ternary example and the deferred-by-default Apply behavior.
- spatie/laravel-query-builder v6 docs: the comma multi value convention and the delimiter (not escape) customization.

## Amendment 2026-09-23: D4's per-value chips are reversed (ADR-0097 D2)

D4 gave a `multiple()` filter one chip per chosen value, with per-value removal, as a recorded divergence from v5's combined indicator. The 2026-09-23 checkpoint elected to REPLACE the renderer's chip derivation with v5's server-authored indicators (BREAKING), and v5's `SelectFilter` writes ONE chip for a multiple filter, its labels joined with ", " and a final " & " (`SelectFilter.php:54-107` at v5.8.4), whose removal clears the filter. The divergence therefore ends: a multiple filter now reads `Role: Admin & Member`, and ADR-0097 D2 records the change and its test migration.

## Amended by ADR-0147 (2026-10-20)

The filter base gains the component members v5's base filter has. ADR-0147 D36 makes every filter configurable (`configureUsing()`), adds `hidden()`/`visible()` (a hidden filter leaves the wire, the URL whitelist, the query, saved views and the chips) and `columnSpan()`/`columnSpanFull()` in the shared grid vocabulary, sent only when it differs from the type's default. A custom filter that called the protected `withDefaultMarker()` calls `withSharedWire()`.

## Amendment (2027-01-01): an explicit clear survives Laravel's middleware

D2's explicit clear (`filter[name]=`) was read as an empty string only. Laravel's global `ConvertEmptyStringsToNull` cleans the query bag too, so in an application the key arrives holding null, and the table read that as an absent parameter and restored the default. A present key holding null or an empty string now means cleared, and an absent key still takes the default, the rule ADR-0098 already set for `group=`. A saved view and the session store the clear as an empty string, so neither brings the default back. Falsifiers: `tests/FilterSchemaTest.php` runs the query through the middleware, and `tests/TableSessionStateTest.php` reads the stored state and the restored page.
