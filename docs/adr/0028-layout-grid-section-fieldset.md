# ADR-0028: Layout — Grid, Section, Fieldset, and columnSpan

Status: accepted

Date: 2026-07-21

## Context

ADR-0004 settled vertical stacking as the container default and explicitly deferred the horizontal layout vocabulary (a Grid with alignment and responsive behavior) to a later record. This is that record. The parity report's schema/layout section carried the gap rows since ADR-0011: no Grid, no `columns()`, no `columnSpan()`, no Section chrome, no Fieldset, no collapsible state. Every shape below was verified live against Filament v5 (`filamentphp/filament` at `ref=5.x` source, and the 5.x documentation) and against the Tailwind v4 default theme, per the ADR-0016 discipline.

The verified Filament v5 shapes: `Filament\Schemas\Concerns\HasColumns::columns(array|int|Closure|null $columns = 2)` stores a non array as `['lg' => $n]` over an implicit `['default' => 1]` base; `Filament\Support\Concerns\CanSpanColumns::columnSpan(array|int|string|Closure|null)` stores a non array as `['default' => 1, 'lg' => $span]`, and `columnSpanFull()` as `['default' => 'full']`; `Grid::make(array|int|null $columns = 2)`; `Fieldset::make($label)` is a labelled, bordered container whose `setUp()` applies `columns(2)`; `Section::make($heading)` carries `description()`, `collapsible()`, `collapsed()`, and a session persisted `persistCollapsed()` keyed off the heading with an `id()` override; children on all of them are supplied through `schema()`. The breakpoint vocabulary is exactly `default`, `sm`, `md`, `lg`, `xl`, `2xl`, matching the Tailwind v4 default theme's responsive prefixes.

The checkpoint (protocol v3) ran as Round 1: L1 to L2, Round 2: L3 to L5, Round 3: L6. Every recommendation was elected. The one breaking option, L4, is recorded below with its executed migration.

## Decision

### L1: The bounded span and breakpoint contract

The layout vocabulary is bounded by construction. Column counts are integers 1 through 12. Spans are integers 1 through 12 or the string `full`. Breakpoint keys are exactly `default`, `sm`, `md`, `lg`, `xl`, and `2xl`. A construction guard on every setter throws `InvalidArgumentException` for a value or key outside this vocabulary; the guard is the boundedness. A `null` value inside a breakpoint array is dropped as unset rather than rejected, mirroring Filament's `?int` tolerance without widening the wire.

The contract is bounded because Tailwind cannot mint classes from runtime JSON. The host compiles its stylesheet at build time by scanning class literals, including the renderer's shipped `dist` through the `@source "../dist"` directive in `@orielphp/vue3/oriel.css` (published as `@orielphp/vue3` since 2026-11-06; written as `@oriel/vue3`, see ADR-0001:33) (ADR-0010). A class the scanner never saw is a class that does not exist at runtime, so the renderer maps wire values through literal class tables (every column count and span crossed with every breakpoint, written out as string constants in source and surviving verbatim into `dist/index.js`), and the builder guard guarantees the wire never carries a value outside those tables.

Wire encoding (elected: int shorthand plus object, canonically minimised). `columns` and `columnSpan` each ride as an ordinary prop whose value is either a bare value or a breakpoint keyed object. A bare value carries Filament's non array semantics (elected: Filament fidelity): it applies from `lg` upward over a base of 1 below, so `"columns": 2` is exactly `columns(2)` and `"columnSpan": "full"` is exactly `columnSpan('full')`. An object maps breakpoint keys to values, applied mobile first, for example `{"md": 2, "xl": 4}`. Canonical minimisation collapses the equivalent forms to one serialization: `null` entries are dropped, a `default` entry equal to the implicit base (1 for both props) is dropped, and an object left with only a `lg` key collapses to the bare value, so `columns(['lg' => 2])` and `columns(2)` serialize identically. `columnSpanFull()` serializes as `{"default": "full"}`, the one object form with no bare equivalent, because a bare `full` means full from `lg` upward per the fidelity rule.

Per node type defaults minimise too: a `grid` omits `columns` when it equals 2 (the `Grid::make()` default), a `fieldset` omits `columns` when it equals 2 (its Filament `setUp()` default), and a `section` omits `columns` when it equals 1. The renderer applies the same defaults from the other side, so an omitted prop and an explicit default render identically.

### L2: `columnSpan` lives on the base component

`columnSpan()` and `columnSpanFull()` land in a new cross builder concern, `Schema/Concerns/CanSpanColumns` (the Filament name), used by the `Component` base, so any component placed inside a grid context parent may carry a span, exactly Filament's shape. Outside a grid context the emitted `col-span-*` classes are CSS inert (`grid-column` has no effect on an element that is not a grid item), so a span on a stacked child is ignored; this is documented behavior, not an error. Both setters accept a `Closure` per ADR-0017: evaluated once, server side, at serialization, with an empty named bag, and the construction guard re-runs against the resolved value.

### L3: Grid and Fieldset

`Grid::make(array|int $columns = 2)` is construction sugar over the shared columns concern (`Schema/Concerns/HasColumns`, shared with Section and Fieldset), children via `schema()`, wire type `grid`. `Fieldset::make(?string $label = null)` is the labelled, bordered group, wire type `fieldset`, with Filament's two column default applied renderer side and omitted from the wire per L1. The renderer renders a fieldset as a real `<fieldset>` with a `<legend>`, the semantically honest element for the shape Filament styles.

### L4: Section supersedes Card (BREAKING, executed)

Elected: one container primitive. Filament has no Card; its Section is the card surface, a bordered group with a heading, a description, and optional collapse. Oriel's `Card` (ADR-0004) predated Section and offered only a bare surface with a component array header slot. Keeping both would mean two overlapping container primitives and permanent ambiguity about which to author, and an alias was rejected as the same ambiguity with none of the savings.

`Section::make(?string $heading = null)` carries `heading` (also settable via `heading()`), `description()`, the columns concern, and the L5 collapse flags, children via `schema()`, wire type `section`. The heading and description are ordinary translatable strings and accept closures per ADR-0017. The renderer maps a section onto the vendored `Card`/`CardHeader`/`CardContent` primitives (which stay vendored and byte identical; only the `OrielCard` adapter dies), with the heading rendered as an `<h2>`.

The executed migration: core deletes `Card.php` and its docs page; the four card bearing page fixtures (`basic-page`, `contact-form`, `profile-form`, `actions`) reshape their root card (each was a card with a single level 1 heading in the header slot) into a section with a `heading` prop; the affected core tests move to Section; the renderer deletes `OrielCard.vue`, its registry entry, and its barrel export; the playground's four card using pages migrate; every docs reference re-points. The wire type `card` is gone. Pre 1.0, no external consumers; this is the ADR-0016 breaking policy followed to the letter (surfaced at checkpoint, elected, executed whole).

### L5: Collapsible, client only

`collapsible(bool|Closure $condition = true)` and `collapsed(bool|Closure $condition = true)`, the v5 names. `collapsed()` implies collapsible: the builder sets both flags, so the wire stays explicit and the renderer infers nothing. Open or closed is pure client state, initialised from the wire `collapsed` flag. Persistence across visits is deferred: the column manager (ADR-0025) already established a `localStorage` carve out this could reuse (`persistCollapsed()` would be the Filament name), but no demand exists yet, and shipping a persistence contract ahead of demand is how APIs calcify. The collapse trigger is the section header button whose accessible name is the heading itself, with `aria-expanded` and `aria-controls` carrying state and target and a chevron as the visual affordance, so no new i18n chrome strings are needed (enumerated: none).

### L6: Fixtures, demo, and responsive verification

Three new node fixtures (`grid`, `section`, `fieldset`, one per type per the coverage guard's fixture to builder mapping) plus one new page fixture, `layout`, exercising nesting (a section containing a grid containing a fieldset) and spans including `columnSpanFull`. The only edits to existing fixtures are the four L4 card reshapes; every other fixture stays byte identical.

The playground profile form becomes the flagship: a two column grid, full width tags and key value fields via `columnSpanFull()`, sections grouping the halves, one fieldset. The users page gains a Section wrapper if the visual pass judges it reads well (elected: try it, back it out if it crowds the table chrome).

Responsive verification (elected: both layers): renderer unit tests assert the literal class strings per breakpoint shape, and the playground browser suite uses the Pest browser plugin's `->resize(width, height)` (verified present) to assert the computed `grid-template-columns` column count at a desktop width and the stacked count at a narrow width, so a class table typo and a scan or generation break both fail a suite. The rule 3 visual pass still covers narrow and wide in both color modes.

## Alternatives considered

- Always object wire encoding, or verbatim authored shape. Rejected at checkpoint: verbose, or two serializations for one semantics against ADR-0002.
- A bare int meaning all breakpoints. Rejected: diverges from verified Filament semantics and loses the automatic mobile stack.
- `columnSpan` on a curated subset of components. Rejected: the curation line is arbitrary and un-Filament.
- Card and Section coexisting, or Card as an alias. Rejected at checkpoint per L4.
- Runtime class construction (`grid-cols-${n}`) or inline `grid-template-columns` styles instead of literal tables. Interpolation cannot survive the host's build time scan at all; inline styles would bypass the scan but also bypass the breakpoint variants, forcing a hand rolled matchMedia layer for what Tailwind already does.
- `columnStart()` / `columnOrder()`. Out of scope this wave; the parity rows stay open.

## Consequences

The horizontal layout deferral that ADR-0004 opened is closed. Any component can span inside a grid context, three container builders share one columns concern, and the bounded vocabulary means the renderer's class tables are provably complete against everything the builder can emit. The `card` wire type is gone, which is breaking for any tree that carried it; the workspace migration shipped in this session. The parity rows for Grid, Fieldset, Section chrome, `columnSpan`, and collapsible state move to shipped (client only for collapse persistence); Tabs and Wizard stay annotated as deferred (Tabs is pure client state; Wizard is blocked on per step validation).

## Deferred

- `persistCollapsed()`: the `localStorage` precedent exists (ADR-0025), no demand yet.
- `columnStart()` and `columnOrder()`: same bounded literal table mechanism when needed.
- Container query breakpoints (`@md` style), which Filament v5 also supports: waits on real demand.

## References

Filament v5 verified live: `packages/schemas/src/Concerns/HasColumns.php`, `packages/support/src/Concerns/CanSpanColumns.php`, `packages/schemas/src/Components/{Grid,Fieldset,Section}.php` at `ref=5.x`, and the 5.x schemas documentation (layouts and sections pages). Tailwind v4 default breakpoints and `grid-cols-*` / `col-span-*` utilities verified against the current tailwindcss.com documentation. Builds on ADR-0002 (canonical form), ADR-0004 (the deferral this closes), ADR-0010 (the `@source` scan), ADR-0016 (checkpoint and breaking policy), ADR-0017 (closures), ADR-0025 (the persistence precedent cited by L5).
