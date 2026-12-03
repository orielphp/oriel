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

## Amendment 2026-07-18: PHP 8.5 baseline, property hook conventions, and the Alignment enum (checkpoint M1 to M3)

Round 1 of the protocol v3 checkpoint for the 8.5 baseline session. Three dependency grouped modernization decisions, each carrying a labelled breaking option where the shape conflicts with a shipped constraint. The maintainer elected all three.

M1 (floor and range). The `php` floor stays `^8.5` (the maintainer's stated "latest and greatest" lean, and 8.5 buys `clone with` and `#[\NoDiscard]`, both useful to an immutable fluent builder), and the Laravel range drops the out of support window Laravel 11 to `illuminate/contracts` `^12.0||^13.0`, with `orchestra/testbench` narrowing to `^11.0.0||^10.0.0`. This is a labelled breaking option: a consumer pinned to Laravel 11 can no longer install, and the migration cost in this workspace is zero because the playground already runs Laravel 13. `run-tests.yml` drops the Laravel 11 and testbench 9 cells and moves the prefer lowest floor onto Laravel 12 with testbench 10; the installation requirement line becomes "Laravel 12 or 13". Toolchain verified before electing the wave: PHPStan 2.1+ with Larastan 3.x analyse property hooks and asymmetric visibility at level 9 (through PHP-Parser 5.2+), and Testbench 10 and 11 run the suite on PHP 8.5. The one caveat is Pint: its PHP-CS-Fixer core parses both constructs without choking but does not pretty print them and has a known mis indent bug for hooks inside promoted constructor parameters, so the convention below prefers standalone hooked properties, and Pint runs clean on the wave as written.

M2 (property hook conventions). Fluent setters remain the sole mutation API, and chaining is impossible through a property write, so the rule 1 Filament named surface is untouched. Getter methods retire in favour of public read state: `public protected(set)` for a plain value (a column's `sortable` and `searchable`), a promoted `public readonly` for a write once value (a column's `key`), and a get only virtual property where a read computes rather than stores (a column's `type`, whose subclasses override the hook). Closure valued properties keep their explicit `evaluate()` paths, and a raw read of such a property returns the stored `Closure` unevaluated by design. Wave scope: the Column family carried the only public getter surface in the package, so it is where the retirement is observable; the Field, Action, BulkAction, ActionGroup, and Table concern families already mutate through fluent setters over private state and read through internal predicate helpers, so the convention formalises their existing shape with no public change. The `Envelope`, the `Component` serialization spine, and the ADR-0011 D3 security boundary stay method based. Behavior frozen: assertion expected values are unchanged and every fixture is byte identical. The listed call shape updates, all internal to the package except two test lines, are `->key()` to `->key`, `->isSortable()` to `->sortable`, `->isSearchable()` to `->searchable`, and `->type()` to `->type`, across `Table`, `HasColumns`, `CanSearchRecords`, `CanSortRecords`, `ImageColumn`, and `ColumnDisplayTest`.

M3 (Alignment enum). A new backed enum `Schema\Enums\Alignment` mirrors the verified Filament v5 `Filament\Support\Enums\Alignment` member set (Start, Left, Center, End, Right, Justify, Between). `alignment()` now accepts `Alignment|string|Closure|null`, mirroring Filament's own signature: a bare string normalises through `Alignment::tryFrom()` and an unknown string still throws at construction, so the hand rolled `in_array` guard retires in favour of enum membership while the tolerant string API of ADR-0024 D4 is preserved. The wire still emits the backed string, so every column bearing fixture is byte identical; the reference renderer maps start, center, and end, and the remaining members ride the wire and degrade per the ADR-0002 tolerant runtime until a renderer maps them. `color()` deliberately stays a free string per ADR-0008's tolerance rationale (an open, renderer mapped, named palette where an unknown value warns rather than throws), recorded here as the deliberate non conversion. The enum candidates scan: alignment converts, color stays a string, and the HTTP method, the icon and image size, and the sort direction stay strings for now. Defaulted sub questions recorded per protocol v3: the enum carries all seven Filament members even though the renderer maps three, the sugar methods stay `alignStart()`, `alignCenter()`, and `alignEnd()`, and `VerticalAlignment` is out of scope.

## Amendment (2026-08-18, the refactoring pass): what the conventions measured against the code

A whole-codebase measurement pass ran the conventions in this record against
`src/**` rather than the other way round. The topology held: 75 traits, none dead,
and NOT ONE case of a trait's logic also written out inline in a class that does
not use it — the failure mode the "concern traits group capabilities" section was
written to prevent did not occur. 39 of the 75 have a single consumer and every one
of those mirrors a Filament v5 concern name or a v5 base capability, which is the
shape this ADR intends and not indirection. What the pass found instead was
duplication ABOVE the trait layer, in classes that had never grouped a shared
capability at all, plus two claims in this record that the code had drifted from.

**Five extractions, all behaviour-preserving, all proven by the existing suite
holding at 2632 tests.**

1. `fieldName()` was declared privately and identically on Repeater, Builder and
   FileUpload, while `CanSaveToRelationship` called `$this->fieldName()` and
   declared nothing — a trait resting on an implicit contract three classes
   happened to satisfy. It moves to the `Field` base every field extends. Select
   keeps a variant narrowing the return to a non-null string for message
   interpolation.
2. minItems, maxItems, collapsible, collapsed and cloneable were byte identical on
   Repeater and Builder, differing only in whether a docblock said "item" or
   "block". They become three concerns named from v5's own source read on the 5.x
   branch: `CanLimitItemsLength`, `CanBeCollapsed`, `CanBeCloned`. `reorderable()`
   stays written out on both, because v5 keeps it on the class and there is no v5
   name to mirror, which makes rule 1's naming half the binding one.
3. The two `TableColumn` twins (ADR-0064, ADR-0036) shared 95 byte-identical body
   lines. They now share `Schema\Concerns\HasTableColumnHeading` and stay two
   classes, which is what ADR-0064 decided; the per-surface differences are handed
   in as a subject noun and an extra key, so the wire key order is unchanged.
4. Four pairs of methods that ADR-0049 Part B's display concerns were meant to own
   sat on the Column and the Entry instead. See the ADR-0049 note of the same date
   for the false claim that kept the text pair duplicated.
5. Three vocabulary enums' translated-options loops collapse onto one helper on the
   `Constraint` base.

**Two drifts from this record, corrected in opposite directions.**

The Rejected section of this ADR says the `propUnless()` win "is limited to the
byte identical `method()` and `color()` pair, which `propUnless()` already
covers". Text and Badge were still hand-rolling that exact ternary; they now call
the helper, so the claim is true.

The Decision section names three protections that must not move into a trait,
keeping them with the serialization spine: "a row exposes only declared column
keys plus `_key`, sorting is confined to sortable columns, the page and page size
are clamped". Two of the three had drifted. The page and page-size clamps
(`resolvePage()`, `resolvePageOption()`, `pageSizeFor()`) move back onto `Table`
beside `serializeQuery()`, their only caller. `isSortableColumn()` deliberately
STAYS in `CanSortRecords`, and this amendment narrows the rule rather than the
code: its only caller is `requestedSort()`, which is called only from the sort and
group concerns and never from the spine, so the whole chain sits inside "the
request to query step of its capability" that the same paragraph grants a trait.
The rule the two cases share is that the boundary travels with its CALLER: a check
the spine performs belongs on the class, and a predicate a concern performs on its
own request state belongs with that concern. Moving a nine-line predicate away
from its only caller would scatter the boundary, which is what the rule exists to
prevent.

**The suite's assertion count is not purely a behaviour metric, and a refactor
session needs to know that.** `DatabaseNotificationTest`'s migration sweep runs one
`expect()` per `.php` file under `src/`, so adding or removing a source file moves
the assertion total while the test count stands still. Four new files this session
moved it 5358 to 5362. Proven rather than assumed, by adding two throwaway files
and watching that one test go 238 to 240.

## Amendment (2026-09-04, the refactoring five): the chrome seam gains a replacement, and three hierarchies gain the seam

The eighth election's third bundle executed the refactoring pass's filed
conditions. Two of the five moved code; the rest are dispositioned below. This
amendment records the one real decision, which is the shape of the `chrome()`
seam.

**The seam takes a replacement array.** `chrome(string $key, array $replace = [])`
replaces `chrome(string $key)`. The parameter is not sugar: it is what makes the
seam reachable at all for an interpolating string, and its absence was the
structural cause of the bypass the condition was filed about. `RuleBuilder`
builds its `translations` bag with eleven consecutive `$this->chrome(...)` calls
and one direct `trans()`, and the one is direct only because it carries a
`:count`. Verified additive before the change: all 190 existing call sites pass
exactly one argument, so no caller's behaviour moves. The loud-miss guard still
catches a missing key when a replacement is present, because Laravel
interpolates into the line it found and a missing key has no line.

**The seam goes onto `BaseFilter`, `Constraint` and `Page`, and deliberately NOT
onto `RelationManager`.** `chrome()` lived on exactly two classes, `Component`
and `Column`, so four hierarchies that emit node-owned strings had no seam to
route through. Three of them now do, and 17 sites moved. The fourth is refused
on this ADR's own anti-ceremony rule: `RelationManager` carries 63 static
methods against one instance method, because a relation manager is addressed as
a type and never held as an object, and all 29 of its direct calls sit in static
methods. `chrome()` is an instance method, so the trait would have arrived with
no reachable consumer. The refusal is recorded in the class's own docblock.

**A THIRD ROOT CAUSE, which the filing and the election both missed: a static
context.** The condition named two causes, the missing seam and the missing
replacement parameter. Measuring found a third, and it is the largest: 32 of the
78 direct calls sit in a static method, which no instance seam can reach at any
width. Whether `chrome()` should become static, making that bucket reachable, is
filed as a decision rather than taken here — it would change the shape of a
helper 207 call sites now depend on.

**THE COUNT WAS WRONG IN BOTH RECORDS, and the reason generalises.** The filing
measured 67 direct sites and the election 76; the real figure is 78. Every
count was produced by searching for a single-quoted `trans('oriel::`, which
cannot see an interpolated call, and the two missing sites are both
double-quoted (`Constraint.php`). One of them, `operatorLabel()`, is a public
instance method whose own docblock calls its value node-owned chrome — a
routable site that three passes over this condition never saw. **A census whose
pattern encodes a quoting style is measuring its own pattern.** This is the
doctrine line about a tool that cannot see a thing not checking it, in a new
place: the grep was the tool, and the quote was the blind spot.

**The 74 "no-seam" sites were never one bucket.** The election's split was 2
bypasses against 74; the measured shape is four buckets. 2 are genuine bypasses.
15 were seamless and node-facing, `TernaryFilter` and `Constraint` saying so in
their own docblocks, and are now routed. 32 are static-context. 29 are not
chrome at all and stay as they are: 11 are the ADR-0070 D3 shared bags, whose
departure from ADR-0014 is argued in source, and 18 are `ValidationException`
and `AuthorizationException` messages resolved at request time, which a helper
contracted to resolve a node-owned string at serialization has no business
touching.

**The other three conditions, dispositioned with today's evidence.** The
`Table.php` decomposition is REFUSED-TODAY at zero lines moved: the file is 1597
lines, of which 991 are the serialization spine this ADR keeps on the class, and
the entire growth since the condition was last measured is one commit (ADR-0075)
landing in query composition and a new URL-state cluster, both of which compose
five to seven capability traits each and are therefore the composition root by
this ADR's own test. Both filed candidates, 122 lines between them, still fail
the second-consumer test, and `CanPaginateRecords.php` forecloses the pagination
third by name through the ADR-0011 D3 clamp boundary. The two translation call
FORMS stay refused as the election refused them, premise re-verified: all 18
`__('oriel::` sites are throw-bound and none of the 58 `trans('oriel::` sites
is, so the two forms are a convention carrying a signal rather than an
inconsistency. Collapsible unification is untouched: it needs a decision about
where `persistCollapsed()` belongs and how `Table\Group`'s non-Closure
signature reconciles, which is design work rather than a behaviour-preserving
refactor.

Behaviour preservation was the contract and the suites are its oracle: 2981 core
tests and 6146 assertions before and after, 1482 renderer tests, and the wire
fixtures byte-identical throughout, which for a serialization change is the
gate that matters.

## Amendment 2026-09-08 (the ninth election, verdicts 8 and 9): chrome() goes static, and one CanBeCollapsed replaces four

Two members of the ninth election land in this record because both are internal architecture rather than protocol: the chrome seam's own signature, and the concern trait behind `collapsible()`.

### chrome() becomes static (verdict 9)

**`ResolvesChrome::chrome()` went from `protected function` to `protected static function`** (`src/Schema/Concerns/ResolvesChrome.php:44@620a24e7`). The change is source compatible with all 207 existing `$this->chrome(...)` call sites, because PHP resolves a static method through `$this->` without complaint, and chrome()'s body reads no instance state at all, there is no `$this` anywhere in it.

**The point is reach, not style.** 32 direct package translation calls sat in static methods and so could not route through the loud miss guard the 2026-09-04 amendment above built: 29 on `RelationManager`, which carries 63 static methods against one instance method because a relation manager is addressed as a type and never held as an object, plus `DateConstraint::tenseOptions()` (2 calls) and `Constraint::translatedOptions()` (1 call). `RelationManager` now does `use ResolvesChrome;`. Its docblock previously read "THIS CLASS DELIBERATELY DOES NOT USE ResolvesChrome" and ended with the exact filed question this amendment answers, "Whether `chrome()` should become static so this cluster becomes reachable at all is filed as a decision, not taken here." That paragraph is replaced rather than deleted, so the decision stays legible where it was deferred. All three files, `RelationManager`, `DateConstraint` and `Constraint`, carried comments naming the static context as the cause of the bypass, and all three are replaced in step.

**A correction to the election's own arithmetic.** The election said "32 of the 78 direct package translation calls". The live count today is 61, not 78, because 17 sites were already migrated by the 2026-09-04 amendment above, which recorded "17 sites moved, 190 to 207 chrome calls". The 32 static subset is unchanged and reconciles exactly, 29 plus 2 plus 1.

**Behaviour preservation was measured, not assumed.** The fixture tree hashes to 8f5f6941 before and after this swap. fixtures/nodes/rule-builder.json was the one file at real risk, since the two constraint sites serialise into it. Two tests pin the capability, tests/RelationManagerTest.php and tests/QueryBuilderTest.php, each removing only the keys its own site reads and leaving the rest of the group loaded. WORTH RECORDING: both were first written to blank the whole translation namespace, and that form is vacuous, RuleBuilder's own fourteen chrome() calls, and the sibling calls inside an attach action, throw before the site under test is reached, so the assertion passes with nothing swapped at all. The mutation check caught it. Each test now goes red when its own site is returned to `trans()` and green when restored.

### One CanBeCollapsed replaces four (verdict 8)

**A new shared trait at src/Schema/Concerns/CanBeCollapsed.php carries `collapsible()` and `collapsed()`.** Section, Repeater and Builder all use it. The old src/Schema/Components/Fields/Concerns/CanBeCollapsed.php is deleted.

**Four implementations became one, on v5's own factoring.** v5 keeps its `CanBeCollapsed` in `Schemas\Components\Concerns` and composes it into exactly three classes, Section, Repeater and Builder, verified at v5.8.0 with a grep that finds exactly those three as its own positive control.

**The old trait's docblock recorded two reasons it stopped at the two compound fields, and only one survives.** The first, that v5 scopes its equivalent to every schema component, is falsified by v5's own trait. The second, that handing Repeater and Builder a `persistCollapsed()` they have no use for would be worse than the duplication, is not falsified, and is why this ships narrower than the election's verdict worded it.

**The verdict was returned to the maintainer at the checkpoint and narrowed, on evidence.** The verdict read "three way unify including `persistCollapsed()`" and the pool entry called the unification behaviour preserving. Measured, it is not: `persistCollapsed` appears only in `OrielSection.vue` in the renderer, collapsible appears in all three as the positive control. Per item persistence needs an item identity stable across visits, which Oriel has not got, an item's id is a per mount counter (orielItemCollection.ts:381) and the record key covers only rows already backed by a record (:14), so a new unsaved row has none. Shipping `persistCollapsed()` on the two compound fields would serialise a prop nothing reads, the inert control the doctrine refuses. The maintainer elected to unify the two reaching setters and keep `persistCollapsed()` on Section until the filed per item work ships its renderer half.

**`Table\Group` is excluded on v5's own factoring rather than on the cost of reconciling it**, which corrects the verdict's clause that its non Closure signature would be "reconciled (three lines)". v5's `Tables\Grouping\Group` does not use the shared trait either, it declares its own `protected bool $isCollapsible` with a plain bool setter and a getter that never evaluates. Oriel's Group mirrors that one for one already, so widening it to accept a Closure would have moved past v5 for no consumer.

**`Columns\Layout\Component` is excluded for a harder reason: by ADR-0034 L2 it is its own hierarchy extending nothing, so it cannot reach `propUnlessResolved()` at all.** A citation correction goes with it: the election cited "src/Schema/Component.php:664@620a24e777" for this, which is the base src/Schema/Component.php:660, src/Schema/Columns/Layout/Component.php is only 233 lines. The exclusion holds more firmly than the citation suggested.

**A second citation correction:** the election cited Table/Group.php:158 for the raw bool getter. It is at src/Schema/Components/Table/Group.php:156@620a24e777.

**Behaviour preserving and measured as such.** The suite was unchanged at 2997 before the new tests, and the fixture tree hashed identically either side. The two `collapsed()` bodies wrote their props in opposite orders and that could have moved a fixture byte, it did not, because every fixture carrying both already writes collapsible first and none exercises `collapsed()` on a compound field.

## Amendment (2026-12-02, round 26): one tree walk, with named stops

Core had about thirty hand written walks over a component's children and named slots, each deciding afresh where a form, an action or a relation container ends, and rounds 24 and 25 had added "stop at an action" to several of them one at a time. `Component::walk()` (and `walkComponents()` over a list already in hand) is now the one place that says where a walk ends. A boundary is skipped whole and unvisited: `STOP_AT_FORM` (a form inside this one posts its own state) and `STOP_AT_ACTION` (an action's modal posts outside the form that holds the action). A leaf is visited and not entered: `STOP_AT_FIELD` (a field's slots are not form state) and `STOP_AT_RELATION_CONTAINER`. A visitor returning false stops below that one component, for a rule the walk does not name, such as visibility. `subtreeComponents()`, the page's `withheldSubtree()`, the form's relationship walks (containers, fields saved outside containers, repeaters, saved relations, the names under an operation), its fill walk and its field list, the validation attribute and message walk, an action's state keys, relationship repeater names and save trigger refusal, the three select finders and the relation container's own field walk are filters over it, each written down with the stop set it already had and converted in its own commit.

The one behaviour change: `withheldSubtree()` stopped descending into an action's modal, so a deferred container no longer refuses a deferring table or a modal table select drawn in the modal of an action it holds. Falsifier: `tests/PageDeferLoadingTest.php` ("accepts a deferred table in the modal of an action inside a deferred container"). The walk's own rules are in `tests/ComponentWalkTest.php`.

Not converted, because the walk carries state down or looks elsewhere than children and slots: `Form::relationshipFieldsWithin()` (a contained flag, and it enters a field's slots), `resolveSelectsUsing()` (the model), the validation walks `unwritablePaths()` and `collectRules()` (a concealed flag inherited by every field below), the form's call lookup (an owner per slot), `Action::slotDrawn()` (a record question per layout), `saveTriggerCount()` and the reactive and seed walks (item templates and owned state), and the table's walks over its action groups (C2-09, a different tree). Whether the relationship walks of the form should stop at a field as the validation walks do is open: they enter a field's slots today.

## Amendment (2026-12-02, round 27): the relationship walks stop at a field, and the manager's repeater check at an action and a container

The question the round 26 amendment left open is answered: the form's relationship walks (`relationshipFields()`, the containers' field names under an operation, `relationshipRepeaters()`, `savedRelations()` and the container search) now stop at a field with `STOP_AT_FIELD`, as the validation walks and the renderer already did. The seed walk and the declared and savable names still enter a slot, which no rule or write reaches, because a body is cut to the validated keys. A relationship Select, Repeater or container placed in another field's slot (`belowErrorMessage()` and its siblings) was synced and listed as saved while no validation rule reached it; it is now left alone in every walk. This is the narrow, behaviour changing reading: v5 enters those slots (`getFlatComponents()` visits every child schema), so a slot field there is real form state, and the maintainer is asked in the round 27 return whether to follow v5 by making the validation walks and the renderer enter slots instead. `Action::relationshipRepeaterNamesIn()` matches its docblock: it stops at a nested action, whose modal posts to its own url, and at a relation container, which refuses a repeater itself. Falsifiers: `tests/RelationshipSyncTest.php` ("keeps the relationship writes of a field's slot out of the form") and `tests/ApiReviewRoundTwoResourcesTest.php` ("does not hold a modal to the relationship repeater of a nested action's own modal").

## Amendment (2026-12-03, round 28): a field in another field's slot is form state

This replaces the interim rule of the round 27 amendment above, which left a field in another field's slot (`belowErrorMessage()` and its siblings) out of every walk. The maintainer chose to follow Filament (decision D16): in v5 `Schema::getFlatComponents()` visits every child schema of a component (`HasComponents.php:343-351`, `foreach ($component->getChildSchemas($withHidden) as $childSchema) { $childComponents[] = $childSchema->getFlatComponents(...) }`), a field's extra content positions are such child schemas (`Field::belowErrorMessage()` calls `childComponents($components, static::BELOW_ERROR_MESSAGE_SCHEMA_KEY)`), and `getChildSchemas()` returns none for a hidden component, so a slot field is real form state that a hidden owner takes out. Oriel now enters a field's slots in every walk that decides what a form's state is. `Component::STOP_AT_FIELD` is renamed `STATE_SLOTS_ONLY`: it enters a field through `stateSlotComponents()`, every slot but the three that post elsewhere (a Select's `create-option` and `edit-option` option forms and the `template` of a Repeater or Builder, whose rows the owner expands itself). The walks, each of which entered no slot of a field before: the validation rules and the unwritable paths of `CanBeValidated` (a slot field is hidden with its owner, so a hidden owner excludes it), the field list behind the literal defaults, the trust scan, the numeric cast and the unique name check, the validation attributes and messages, the fill, the seed and with it `declaredFieldNames()` and `savableFieldNames()` (the seed walk used to enter a Select's option forms too, so an option form's field was listed as a field of the form; it no longer is), the form's five relationship walks (`relationshipFields()` enters a relationship field's own slots as well, `relationshipRepeaters()`, `savedRelations()`, the container search and the names under an operation, undoing the stops of round 27), an action's state keys and relationship repeater names. An action's modal stays a boundary in all of them: a field in a slot of a field inside a modal belongs to that modal's form (`Action::modalSchemaForm()`), not to the form that holds the action, and so do a nested form and a relation container as before. Falsifiers: `tests/FieldSlotStateTest.php` (the 422 under the slot field's name, the save, the hidden owner, the fill, the declared names, the modal boundary, the unvalidated save), `tests/RelationshipSyncTest.php` ("syncs the relationship writes of a field's slot as the form's own, and applies their rules"; this replaces the round 27 test that pinned the interim rule) and `tests/ComponentWalkTest.php`. BREAKING for an author who relied on a slot field being ignored: it is now validated and saved. Known limit: `relationshipRepeaters()` stops at a Repeater whatever it holds, so a relationship Repeater in the slot of a Repeater is not listed.

## Amendment (2026-12-03, round 33): the renderer's ESLint stack exists, and it gates three type aware rules

ESLint (flat config, typescript-eslint, eslint-plugin-vue) now exists in the renderer, and since 2026-12-03 (decision D26) it runs a type aware gate of exactly three rules, `no-floating-promises`, `no-misused-promises` and `switch-exhaustiveness-check`, on `src/**/*.{ts,vue}` and `tests/**/*.ts`, with no suppressions file; the stack refusal in the Rejected list above is superseded for lint only, and the vendored `ui` tree stays unlinted. The gate cost four fixes the compiler could not see (a dropped promise in `OrielModal` and in the table state's column search writer, an async function passed where tiptap expects a void `onStart`, and a switch over `node.type` that left `undefined` to its default), none of which a reader could meet, and five unawaited calls in tests. Lint went from a median 4.6 s to 14.9 s.

## References

Filament v5 concern topology verified live against `filamentphp/filament` at `ref=5.x`. Builds on ADR-0002 (canonical form), ADR-0009 (the test layers that are the behavior freeze oracle), ADR-0011 and ADR-0012 (the table and its security boundary), ADR-0013 (global configuration timing), ADR-0014 (node owned chrome), and ADR-0015 (the `useOrielAction` internal refactor precedent).
