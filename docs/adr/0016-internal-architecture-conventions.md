# ADR-0016: Internal architecture conventions

Status: accepted

Date: 2026-07-16

## Context

By ADR-0015 the builders and the reference renderer had grown enough that their internal shape, not their wire contract, had become the maintenance cost. `Table.php` was a 688 line class conflating eight capabilities (columns, filters, record actions, sorting, search, pagination, empty state, and the data source) with the serialization spine. Node owned chrome emission (ADR-0014), the canonical minimisation ternaries (ADR-0002), and a mutually exclusive setter guard were each spelled out at many sites. The renderer's `OrielTable.vue` held four unrelated visual regions in one file, and the confirmation dialog subtree was copied between the standalone action and the group.

None of this is a protocol question. This record captures the internal architecture conventions adopted in a behavior frozen refactor: the fixtures stayed byte identical, the wire output and the public API were unchanged, and the existing test suites (the ADR-0009 layers) were the oracle throughout. The precedent is ADR-0015's own `useOrielAction` extraction, described there as a renderer internal refactor with no wire effect whose existing suite stays green without amendment. This record generalises that discipline into standing conventions.

The PHP facing vocabulary continues to follow Filament, retargeted this session from the 4.x source that ADRs 0008 and 0015 cite to the current stable 5.x line, verified live against `filamentphp/filament` at `ref=5.x`. Filament v5 composes each builder (Table, Schema component, Action, Column) from a long list of capability concern traits over a thin base, with `Can*` traits for toggleable behaviours and `Has*` traits for owned slots and collections. Oriel adopts that topology as its ubiquitous language without copying Filament's Livewire runtime or its closure evaluation machinery.

## Decision

### Concern traits group capabilities; they do not hide a god class

A builder's fluent configuration is grouped into Filament named capability traits. Table specific traits live under `Schema/Components/Table/Concerns/` (`HasColumns`, `HasFilters`, `HasRecordActions`, `HasEmptyState`, `CanSortRecords`, `CanSearchRecords`, `CanPaginateRecords`, `HasQuery`); traits shared across builder families live under the existing `Schema/Concerns/` (`Configurable`, `HasLabel`, `HasPlaceholder`). A trait owns its properties, its fluent setters, and the request to query step of its capability.

The test of a trait is that it groups a real capability, not that it shrinks a file. PHP inlines a trait into the using class at compile time, so a trait method resolves against `$this` with the same private visibility as if written inline; grouping therefore has zero wire or call cost. What must not move into traits is the serialization spine: `Table` keeps `resolveProps()`, the `serialize*` methods, `translations()`, and with them the ADR-0011 D3 security boundary (a row exposes only declared column keys plus `_key`, sorting is confined to sortable columns, the page and page size are clamped). The spine is the composition root that legitimately reads every capability; fragmenting it across files would scatter the security boundary for no gain.

This is bounded by anti ceremony rules that are binding for this codebase: no repositories, service layers, or event buses; no interface without at least two concrete implementers; no new abstraction without an existing second consumer; and if a proposed change amounts only to adding indirection, the default answer is no. Concretely, the request state that `serializeQuery()` reads is applied inline through the capability traits rather than through a request state collaborator, because a stateless resolver would be a banned service layer and a stateful one would break the closure free value object rule below, and either would have exactly one consumer.

### Construction invariants are validated at construction and fail fast

Invariants are enforced where the value is set, in `make()` or in the fluent setter, and a violation throws `InvalidArgumentException` (a structural guard recurses through children, as the `{key}` placeholder guard in `HasRecordActions` does through a group). A guard lives with the capability it protects. `Table::make()` rejects an empty id, and this session extends the same discipline so `Field::make()` rejects a null or empty name, the state path that binds the form value, the request rule key, and the error bag together. This is the one behaviour this refactor added; it is covered by a test and changes only the previously accepted nameless field misuse.

### Builders stay closure free value objects; canonical form is assembled through shared helpers

A builder holds plain values only and reads the request at serialization time (`resolveProps()` / `toNode()`), never at construction, so it serialises the same as a tree root or nested in a container, and the global configuration timing of ADR-0013 is preserved (`configureUsing` closures apply inside `make()` after construction sugar, ancestors first, and never reach the wire). Canonical minimisation (ADR-0002) stays mandatory and is expressed through shared `Component` helpers: `prop()` sets a value, `propUnless()` sets it unless it equals its wire default (the omit when default half of the ternary idiom, used for a `post` method and a `primary` color), and `chrome()` resolves a node owned translatable string (ADR-0014) through the `oriel::` namespace. The boolean opt in ternaries stay written inline, per the house idiom that a builder mirrors the existing ternary setter shape.

### Renderer decomposition is internal only

`OrielTable.vue` and the action adapters decompose into internal child single file components (a toolbar, an active filter chips row, a row actions cell, a pagination bar, and a shared confirmation dialog). These children are not registered in `registry.ts` and not exported from `index.ts`, so they add no public surface: the registry API, the package barrel, and the single built `dist` entry are unchanged. A region is extracted only when its region specific logic moves with it; a template only split that leaves the logic in the parent and threads it down as props is indirection and is not done. The vendored `components/ui/**` stay byte identical (ADR-0003), the Tailwind class literals must survive verbatim into `dist/index.js` (the host scans `dist` for classes), and the internal composables `useOrielTableState` and `useOrielAction` stay internal and may be reshaped freely.

### Rigor levels

Core static analysis is raised to PHPStan level 9 with a zero baseline (the empty baseline include is removed); the playground stays at level 7. The policy is no suppression: no `@phpstan-ignore`, no baseline entries, no inline `@var` overrides, and no casts added only to silence. Where level 9 meets an inherently mixed serialization boundary the value is narrowed with a real guard, not silenced; the one consequence, recorded as an approved exception, is that `TextColumn::format()` now returns a value unchanged when a formatter cannot apply to it (a non date value for `date()`, a non numeric value for `numeric()`) rather than coercing or erroring, a path no fixture or test reaches and confirmed against the byte frozen fixtures. Core adopts a `pint.json` pinning the laravel preset plus `declare_strict_types`, enforcing the convention the builders already followed. The renderer keeps TypeScript `strict` on and adds `noImplicitReturns`, `noFallthroughCasesInSwitch`, `noUnusedLocals`, `noUnusedParameters`, and `noUncheckedIndexedAccess`, the last being the most relevant flag for a renderer that reads a wire tree by key.

## Consequences

Adding a new table capability or column type now touches a focused concern trait rather than the whole class, and the serialization spine reads it through one method. `Table.php` drops from 688 to roughly 311 lines with the capabilities grouped, and the renderer's largest view sheds its unrelated regions, without any change a consumer can observe: the fixtures are byte identical, the parity and coverage guards stay green, and the playground browser suite (both modes, serious level axe) stays green. Session level metrics are recorded in the session report, not here.

## Deferred

- Unifying the two options map normalisers (`Select` and `SelectFilter`): the shared surface is small and `SelectFilter`'s wire frozen string cast diverges from `Select`'s type preserving behaviour, so consolidation carries more risk than value until a third consumer appears.
- Renaming the identity getters `TextColumn::key()`, `SelectFilter::name()`, and `SelectFilter::column()` toward the Filament v5 `getName()` / `getAttribute()` vocabulary: these are public getters, so the rename is a public surface change; the `SelectFilter::attribute()` / `getAttribute()` subset is the higher value part and is deferred with the rest.
- Removing the inert `hasConfigFile()` / `hasViews()` / `hasMigration()` package scaffolding: unlike the empty `Oriel` class, its facade alias, and the no op command removed this session, these registrations touch the consumer publish surface and were left for a deliberate owner decision.

## Rejected

- Splitting the `Component` base into `HasChildComponents` / `HasSlots` / `HasKey` traits: each would have exactly one consumer (the base itself), so it is indirection hiding the same class rather than grouping a shared capability.
- A request state resolver or per request state object for the table: a service layer the anti ceremony rules forbid, and it would break the closure free value object rule.
- Unifying `default()` across the field hierarchy into a single `default(mixed)`: the three field families keep genuinely different minimisation rules (omit the empty string, omit false, never omit), and the per type signatures are stronger than Filament's `mixed`; only the wire identical `Checkbox` and `Toggle` were consolidated, under a shared `BooleanField` base.
- Extracting the eight boolean opt in ternary setters into a helper: the inline ternary is the documented house idiom, and the win is limited to the byte identical `method()` and `color()` pair, which `propUnless()` already covers.
- Collapsing `OrielActionGroup`'s `itemVariant` into the shared `surfaceColor()` mapping: the vendored `DropdownMenuItem` accepts only `default` or `destructive`, a deliberately narrower codomain, so sharing would widen it for no behavioural gain.
- Enabling `exactOptionalPropertyTypes`, `noImplicitOverride`, or `noPropertyAccessFromIndexSignature`: each would force either edits to the byte frozen vendored `ui/**` or excluding vendored code from type checking, both worse than the status quo.
- Standing up an ESLint stack in the renderer: its high value rules are delivered by the TypeScript compiler flags above with no new dependency and no permanent ignore for the vendored files.

## Amendment 2026-07-16: Column base abstraction

`TextColumn` was the only column type since ADR-0011, so nothing in the column hierarchy had ever needed a shared base. ADR-0017 (record aware `formatStateUsing`) is the second consumer: it belongs on every column type, present and future, not on `TextColumn` alone. `Column`, an abstract class under `Schema\Columns`, was introduced ahead of that record to carry the properties and behaviour every column shares (`label`, `sortable`, `searchable`, `key()`, `toArray()`); `TextColumn extends Column`, keeping its own `make()` (a base `make()` calling `new static()` was tried and rejected: PHPStan level 9 flags it as an unsafe use of late static binding for a class with no fixed constructor contract across subclasses) and its own formatting behaviour.

`Table`'s column collection, `HasColumns`, and the docblocks referencing it widen from `list<TextColumn>` to `list<Column>`. This is additive API widening only: every call site that constructs a `TextColumn` today continues to; nothing observes the difference until a second concrete column type exists. `TextColumn::toArray()`'s output, and therefore every column-bearing fixture, is byte identical. PHPStan stays at level 9 with a zero baseline; Pest and Pint stay green.

## Amendment 2026-07-17: Checkpoint protocol and breaking change policy

From the effects and modals work (ADR-0018) onward, design decisions that need the maintainer's input are batched. A checkpoint presents every open decision in one message as a numbered sheet: each item states the question, two or three labelled options with a one line trade off each, a recommendation with its reasoning, and any cross dependency stated outright, so that if one answer moots another the sheet says so. The maintainer replies once with a batched verdict. If an answer is ambiguous or two answers conflict, every follow up is asked together in one message rather than one at a time. The locked sheet is recorded in the ADR the checkpoint belongs to. This keeps the decision surface legible and the round trips few.

Additive change stays the default before 1.0, but a superior design is no longer contorted to preserve additivity in silence. When live verified Filament v5 practice or a demonstrably better shape conflicts with an existing ADR, the wire protocol, or a shipped API, the conflict is surfaced at the checkpoint as a labelled breaking option carrying three things: exactly what breaks, the migration cost in this workspace (fixtures, tests, docs, playground), and the ADR supersession or amendment plan. It is never executed silently, and Filament's shape is the default tiebreaker between two otherwise equal designs. Frozen fixtures stay byte identical unless a checkpoint approved breaking option says otherwise.

## Amendment 2026-07-17 (protocol v3): dependency grouped checkpoint rounds

This supersedes the single sheet rule of the checkpoint amendment above. Presenting every open decision at once, as ADR-0018 did, forces the maintainer to answer questions whose right answer depends on a decision still unmade elsewhere on the same sheet, and to hold those dependencies in their own head. Protocol v3 groups decisions by dependency and resolves them in rounds instead.

A checkpoint opens with the round plan, stating how many rounds there are and which decisions fall in each (for example "Round 1: D1 . Round 2: D2 to D3 . Round 3: D4 to D7"), so the maintainer sees the full decision surface and how many touches remain before answering anything. Within a round, every decision that does not depend on an unanswered decision is batched into that round's single message. Across rounds the checkpoint asks serially: a later round is sent only once the earlier round's verdict is in, and its questions are adapted to that verdict, dropping an option an earlier answer mooted and adding one it newly unlocked.

Each decision is still a question with two or three labelled options, a one line trade off each, and a recommendation for the maintainer to elect. If a verdict leaves a sub question of a decision unanswered, that sub question is restated once in the next round; if it is still unanswered after that, the checkpoint proceeds with its recommendation and records the chosen default in the governing ADR. Everything else from the superseded amendment stands unchanged: the breaking change policy, Filament v5 as the default tiebreaker, and byte frozen fixtures unless a checkpoint approved breaking option says otherwise.

## References

Filament v5 concern topology verified live against `filamentphp/filament` at `ref=5.x`. Builds on ADR-0002 (canonical form), ADR-0009 (the test layers that are the behavior freeze oracle), ADR-0011 and ADR-0012 (the table and its security boundary), ADR-0013 (global configuration timing), ADR-0014 (node owned chrome), and ADR-0015 (the `useOrielAction` internal refactor precedent).
