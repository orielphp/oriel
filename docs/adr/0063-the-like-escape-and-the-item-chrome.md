# ADR-0063: the LIKE escape, and the item chrome

Status: accepted. B1 (the escape) shipped whole. B2 (the item chrome) shipped four of six members; two were built, found visually broken, and shed at the ladder's own first two rungs — and then SHIPPED WHOLE by the same-day follow-up session, along with the D5 defect's fix and the shared-default invariant (see the execution section at the end). B3's design is decided and NOT built, and the reason is a blocker the checkpoint's own options did not surface.
Date: 2026-08-13
Amends: ADR-0061 V2/V4 (the escape posture, corrected), ADR-0062 (five entries in its rule-10 table, and its clone-scope claim), ADR-0051 (the table search appliers), ADR-0054 (TextConstraint's escaping)

Filament v5 re-verified at **v5.7.6, commit `e220b31`**, confirmed still current stable by querying packagist's version list (top non-dev entry is `v5.7.6`) and re-reading the clone at that tag. Same reference ADR-0056 through ADR-0062 cite.

## B1 — one escape, and the clause that can read it

### The defect was wider than filed, and wrong in two directions

ADR-0062 filed this as three surfaces. There are **five compilers over six authoring surfaces**, and they failed in two different ways:

| Compiler | Serves | Before |
| --- | --- | --- |
| `OptionSearch` | form Select, SelectFilter, relation-manager picker | escaped, **no ESCAPE clause** |
| `TextConstraint` | QueryBuilder text rules | escaped, **no ESCAPE clause** |
| `CanSearchRecords` | a table's own search | **unescaped** |
| `HasGlobalSearch` | the global search palette | **unescaped** |

The fourth was named by nothing: the filing was written from the three surfaces the select and the table between them own, so the palette was invisible to it. `TextConstraint` was equally unnamed and carried the identical shipped defect.

Unescaped, a reader searching `%` matched every row. Escaped with no clause, the same search matched **nothing on SQLite**, which has no default escape character — so the "fix" ADR-0061 V2 shipped made a live select search silently return no options for any term containing `%` or `_`, on the engine the playground runs. MySQL, MariaDB and Postgres take backslash as their own default, which is why the defect was invisible to anyone reading only the MySQL behaviour.

A sixth surface, the in-memory `records()` twin, has always matched literally, so the two data sources **disagreed** on a metacharacter term. They now agree, and a test pins them together.

### Three tests asserted the defect as the feature

`SelectBreadthTest`, `QueryBuilderTest` and `RelationManagerTest` each carried a test named for escaping that expected an **empty result** — and none could tell a correct implementation from the broken one, because no fixture row held a metacharacter, so `[]` was also the right answer. Rule 11's shape one level out, three times over. All three are rewritten with decoy rows, so a literal `%`, the wildcard expansion, and an empty result are three distinguishable outcomes.

### D1 — the fix shape

**Elected: one template, escape character `!`.** `LikeTerm` owns the term and `LikeExpression` owns the predicate, so the escape and the clause that reads it are emitted together or not at all.

**Why not `\`, which was the obvious candidate and the research's own recommendation.** `Grammar::quoteString()` wraps without escaping, so a backslash escape emits the single byte `'\'`. SQLite requires exactly that and rejects the doubled form outright; MySQL and MariaDB treat backslash as special *inside a string literal*, where `'\'` is an escaped quote and the literal never terminates. One byte is a syntax error on two drivers and two bytes is a runtime error on another, so a backslash cannot be one portable literal — it needs a per-driver switch. `!` is not special in any of the five drivers' string literals and is a LIKE metacharacter on none of them, so ONE template serves all five, which is ADR-0045's own one-shape-no-driver-branch posture.

**The grammar per driver.** One template, plus exactly one conditional that mirrors the framework rather than inventing a dialect: `PostgresGrammar::whereBasic()` casts the operand of any LIKE to text, so the predicate carries `::text` on Postgres or it would silently drop something the fluent form applies today.

The clause is raw because Laravel has no fluent `ESCAPE` affordance on any grammar (verified at v13.24.0; `whereLike()` neither escapes wildcards nor emits the clause). It is **not** raw about the column: `Grammar::wrap()` is the same call `whereBasic()` makes, so each driver keeps its own JSON arrow compilation — `json_extract` on SQLite, `json_unquote(json_extract())` on MySQL, `->>` on Postgres, `json_value` on MariaDB and SQL Server. The filing expected a raw clause to cost the dotted-path branch its arrow form; reusing `wrap()` is what keeps it, and the whole template is asserted **byte-identical to the fluent form on all five drivers**.

`addcslashes()` cannot be reused whatever the escape character is: its charlist selects which characters are escaped but the escape it writes is always a backslash. The replacement uses `strtr()` with a map rather than `str_replace()` with two arrays, because `str_replace()` applies its replacements in sequence over the previous result, so a term already carrying the escape character would have this call's own escapes escaped again.

**D1b — SQL Server's `[`.** Elected and shipped: `[` and `[^]` are LIKE metacharacters on SQL Server and on none of the other four, so an unescaped `[` was a live wildcard there. It is escaped **conditionally on the grammar**, because an escape before a non-wildcard is documented only for SQLite (verified: discarded, no error) and SQL Server (cited: the same), and is unverified on the other three — escaping it everywhere would rest on behaviour nothing here established.

**The test matrix.** SQLite **live at the results surface** on all six authoring surfaces; the other four drivers at the compiled SQL through `DB::build()`, which produces a real Connection and Grammar from a config array without opening a PDO handle. That is the mechanism ADR-0045 established for exactly this question, and reusing it was the bar this fix had to meet.

**The boundary.** `LikeExpression` is the third place Oriel composes SQL rather than binding it, and it is a named type for the reason `AggregateExpression` and `SubqueryExpression` are. Exactly one thing reaches the SQL: the column, already grammar-wrapped, from an author-declared key every caller resolved through `RelationPath`, `qualifyColumn()` or the JSON-or-refuse branch. The reader's term is bound. A column carrying a `?` is refused at construction, mirroring SubqueryExpression's bindings guard: it would add a placeholder with no binding behind it and shift every later binding in the query.

## B2 — the item chrome

The chrome both compound fields draw around their expanded items now lives in one shared concern, `HasItemChrome`, because v5 declares **every member of it twice** — once on `Repeater`, once on `Builder`, with near-identical bodies and no common trait. Declaring them twice here would be the per-surface fork ADR-0049 exists to prevent. The concern also absorbs the `addActionLabel()` that was duplicated verbatim on the two classes, which is the ADR-0060 placement lesson applied.

### Five corrections to ADR-0062's own rule-10 table

The table's cites were eight days old and were re-read rather than inherited. Five entries moved:

1. **`truncateItemLabel()` is Repeater-only.** The Builder's equivalent is spelled `truncateBlockLabel()` (`Builder.php:733`). The capability is a PAIR of setters, not one.
2. **`itemHeaders()` is Repeater-only.** The Builder's is `blockHeaders()` (`Builder.php:1269`). Also a pair.
3. **`blockPickerWidth()` DERIVES itself** from the picker's column count when undeclared — 2 to `md`, 3 to `2xl`, 4 to `4xl`, 5 to `6xl`, 6 to `7xl` (`Builder.php:1192-1214`). The table did not record this, and it is not cosmetic: without it the columns lever renders a multi-column grid in a menu sized for one.
4. **`addBetweenAction()` is NOT inert on the Builder.** ADR-0062 refused it "twice over", the second reason being a hardcoded `->visible(false)`. That is `Repeater.php:322` only; `Builder.php:299` is `visible(fn (Builder $c) => $c->isAddable())`. So inserting a block between two blocks is a **live v5 affordance Oriel lacks** — a filed gap, not a refusal. The closure-seam refusal for *customising* the action stands.
5. **Two more unnamed Builder members**: `blockLabels()`, and `blockNumbers()` carrying the same inert-gating defect as `itemNumbers()` (its only reader sits inside `if ($hasBlockLabels)`).

Structural note: **`Builder` does not extend `Repeater` in v5.** Both extend `Field` independently, which is why every shared-looking member is actually two parallel declarations.

### What shipped

- **`truncateItemLabel()` / `truncateBlockLabel()`** — purely additive, and the checkpoint priced it wrongly in the maintainer's favour: both renderers already carried `truncate` unconditionally, so Oriel's shipped default ALREADY matched v5's and only the `false` case was new.
- **`itemHeaders(false)` / `blockHeaders(false)`** with a guard v5 does not ship. v5 removes the header div and relocates nothing (`Repeater.php:1641` AND-gates the block at `:1660`), so the grip, the collapse toggle, the clone and the delete control all go with it — and v5 permits `itemHeaders(false)` beside `reorderable()`, leaving a repeater whose reorder state exists in Alpine and whose handle is undrawable. Oriel **refuses** that combination at construction, checked against resolved props because either call may be a closure. Removal is the one control that goes quietly, Oriel having no `deletable()` to turn it off with; the docs name the coherent use, a fixed-length list where `minItems` equals `maxItems`.
- **`addActionAlignment()`** on both fields, from the concern. **Bounded** to the three members that mean something for one button: v5 accepts its whole seven-case `Alignment` enum and emits a class for it, but a single control cannot be justified or spaced between, so `justify` and `between` are refused at construction — the ADR-0051 D2 precedent. `left`/`right` normalise to `start`/`end`, which v5's own block-picker placement match already treats as one intent.
- **D5's KeyValue-at-depth coverage**, carried three times and closed. See below.

### What was shed, and why

**`blockPickerColumns()` and `blockPickerWidth()` were built, then shed at the ladder's first two rungs.** Both passed core tests, renderer tests, and a browser test asserting the resolved `grid-template-columns` track count, the computed `display`, and the derived `max-width`. The **rule-3(b) visual pass** then showed the menu is broken: the "Choose a block type" label becomes a grid cell and wraps to three lines, the entry labels overlap and clip, and the menu is ~128px wide because a `max-width` is a bound and not a width, so the tracks have no room. `w-md` is not a class this build generates, so there is no one-line fix; making it right needs a real width mechanism, a `col-span-full` on the label, and a stronger assertion than track count. The code was reverted whole rather than half-shipped.

Two lessons worth keeping. **A geometry assertion can still be the wrong geometry**: track count and max-width both passed on a menu no reader could use, so the assertion a picker grid needs is the *painted width of a track*. And `gridColumnsClasses()` returns the track classes only — every consumer supplies its own `display: grid`, which the browser layer caught and the class-level renderer test did not.

### D5 — KeyValue at depth, and a correction to ADR-0062's clone scope

Verified again at the tag: v5 nests a `KeyValue` inside a Repeater or Builder **nowhere** in its tests, its demo app, or its docs, in either direction. The assertions therefore define the contract rather than mirroring one. Coverage ships at TWO layers, core (wire shape, fill at depth, per-item independence, a blank wildcard template) and renderer (a blank map commits `{}`, and a duplicated row's map is its own).

**The playground demo was written, and reverted, because it found a defect this session could not isolate.** Putting a `KeyValue` in the project form's checklist repeater turned the browser suite red in eleven places with one message, `The checklist_items.0.meta field must be an array`. Measured, in this order:

- a **top-level** `KeyValue` on the profile form submits `{}`, and the same field **inside a repeater item** submits `""`;
- a text input inside an item is unaffected, because `""` is already its correct empty value, which is why no existing demo could have surfaced this;
- `rowFromNodes` over a `key-value` node seeds `{}` correctly against the real default registry (asserted in isolation), and mounting the real `OrielRepeater` with a blank `key-value` child commits `{title: "", meta: {}}` correctly too;
- the built playground bundle does contain the `key-value` resolver, and the playground registers no registry override;
- the server sends the node as `key-value` with no `default` prop, and the request accepts an ABSENT `meta` while rejecting both `""` and `null`.

So the renderer is right in isolation and the running app is wrong, and the step between them is not yet identified. Filed at S with those measurements attached. It is a real defect in a shipped compound-field path rather than a demo problem, which is why the demo is not merely made to pass with a tolerant rule: `['nullable', 'array']` would have turned the suite green while persisting `""` into the column.

**This is what D5 was for.** The gap was carried three times on the argument that nothing exercised the combination; the first thing that exercised it found a defect.

**ADR-0062's clone-scope claim is FALSE and the check is what showed it.** That record said a repeater escaped the clone defect on depth and warned that "the moment a repeater row grows a nested value it would have joined the builder". Building exactly such a row and then reverting `deepCloneRow` to the shallow `{...row}` leaves the new test **green** while all three builder tests go red. The distinguishing property was never the value's shape, it is the **write path**: `addressOf()` resolves `items.0.meta` to the one-segment path `['meta']`, so a repeater's write replaces at the row's top level whatever the value's shape is, while `content.0.data.text` resolves to `['data','text']` and descends into the shared object. A repeater item's field can never carry more than one segment, because `bindItemFields()` refuses a dotted name at construction. **The immunity is structural, not luck and not depth.**

Filed, not fixed: `registry.fieldDefault()` hands the WIRE NODE's own default object or array by reference to every added row, so two rows can share one object. Not live — no field mutates `model.value` in place, verified across all of them — but it is the same family as the defect ADR-0062 paid a session for, and the invariant protecting it is unwritten.

## B3 — the Repeater's relationship(), and the blocker the checkpoint missed

**D2's verdict: BUILD**, elected over the refusal this session recommended. The refusal's premise was re-verified and holds as far as it goes: v5's `relationship()` registers `afterStateHydrated`, `loadStateFromRelationshipsUsing` and `saveRelationshipsUsing` and sets `dehydrated(false)` (`Repeater.php:962-990`), so the field's state never submits and the component persists it out of band across a Livewire round trip.

But that framing missed the real blocker, and it surfaced only when the build started. **Oriel's items are index-keyed by design** (ADR-0043 N2) and the wire carries no per-item record key — `itemFor()` emits a `RepeaterItem` with a schema and an optional label and nothing else. So there is nothing to match a submitted row to an existing row of the relation. v5 can update in place because Livewire holds each item's uuid server-side between requests; Oriel has no such moment.

**Elected shape (recorded, not built): a per-item record key with a membership check.** Each expanded item carries its related record's key; a submitted key is a CLAIM accepted only if it exists in the relation's own authored, scoped query, which is ADR-0054's boundary posture and closes the ADR-0061 V4 defect class before it can open. Reconciliation is then update-existing / create-new / delete-absent, with the order column written per position.

Explicitly refused: **delete-and-recreate**, which needs no identity and destroys real data — related primary keys, timestamps, soft-delete state, and every foreign key referencing them change on each save of an unchanged form.

One divergence is already decided: `dehydrated(false)` is **not** reproduced. Oriel's wire is stateless, so the rows must submit; what is new is the persistence step that consumes them, not the disappearance of the value.

`orderColumn()` rides with it. v5's `relationship()` also calls `reorderable(false)` unconditionally, and `isReorderable()` never consults the order column, so an author must re-enable reordering by hand there.

## Rule-10 mapping

| Row member | Verdict | State |
| --- | --- | --- |
| `truncateItemLabel()` + `truncateBlockLabel()` | PORT | **shipped** |
| `itemHeaders(false)` + `blockHeaders(false)` | PORT with a guard v5 lacks | **shipped** |
| `addActionAlignment()` | PORT to a shared concern, bounded | **shipped** |
| KeyValue at depth (D5) | BUILD coverage | **shipped**, and it corrected the clone-scope claim |
| `blockPickerColumns()` | PORT | built, **shed** on the visual pass; **shipped** same-day (execution below) |
| `blockPickerWidth()` | PORT | built, **shed** with it; **shipped** same-day (execution below) |
| `relationship()` / `orderColumn()` | BUILD | design decided, **not built** |
| `addBetweenAction()` (the Builder's button) | newly FILED | v5-live, Oriel lacks it |
| `blockLabels()`, `blockNumbers()` | newly named | filed |
| `simple()`, `table()` | PORT | bundle 9c, untouched here |

## Inert or broken v5 controls not reproduced

Four, all re-confirmed at this tag: `addBetweenAction()`'s hardcoded `visible(false)` on the **Repeater only**; `itemNumbers()`'s sole reader nested inside `if (filled($itemLabel))`, and `blockNumbers()`'s inside `if ($hasBlockLabels)`; `getMinItems()` with no reader outside its own trait, so v5's delete button never stops at the floor where Oriel's does; and the block picker's complete absence of keyboard navigation, where Oriel's has had pointer and keyboard selection since ADR-0043.

## Execution, 2026-08-13 (bundle 9b follow-ups, same day)

The three open filings above were executed by a follow-up session the same day this record was written. Each closed with a mechanism or a correction this record could not yet name.

**V1 — the compound-at-depth defect is fixed, and the un-isolated step is named.** The `""` is born in the FORM's own seeding path: `repeaterRows()`/`builderRows()` (the registry's fieldDefault resolvers) seeded a server-expanded item's default-less field with a hard-coded `() => ""` fallback, ignoring the per-type resolvers — and `seedFromWire()` then ADOPTS the parent form's non-empty array as the truth (the branch that exists for prefilled modals), discarding the component's own correctly-resolved rows. That is why every measurement above passed: the component path resolves per type (`emptyValueFor`), the repeater suite stubs the form context with EMPTY state so the adopt branch never fires, and the old rowFromNodes pin passed the registry resolver as the fallback where production passed `() => ""` — the test isolated the function with the right argument while the call site shipped the wrong one. The fix widens `OrielFieldDefault` to `(node, registry)`, so a compound resolver seeds its children through the same per-type resolution the components use and the two seeding paths cannot diverge again. The blank-TagsInput-in-a-Builder sibling was predicted AFFECTED by the mechanism and pinned beside the KeyValue: both contracts assert at the full-OrielForm mount and, per rule 9, at the browser layer's SUBMITTED payload — an untouched map submits `{}` (braces, not brackets, not a string) beside a stored-map positive control, an untouched tags list inside a block submits `[]`. The reverted demo is restored whole, rules and feature tests included.

**V3 — the shared-default invariant is now written in code, not left as a landmine.** `rowFromNodes` wrote `node.props.default` BY REFERENCE into every row built from a node, and `useForm`'s live state is a shallow spread, so a top-level compound field's model was the wire node's own object too. `deepCloneRow` now runs at both hand-offs (the row write and the form's top-level seed), and the pins' mutant is literally the shared reference: two rows from one template, one mutated in place, the sibling AND the wire node's own `props.default` asserted unchanged.

**V2 — the levers shipped whole, on the mechanism the shed build lacked.** The vendored menu panel's real width is `w-(--reka-dropdown-menu-trigger-width)` — sized to the small Add trigger — so the shed build's `max-w` bounded nothing: that is the whole anatomy of "max-width-as-width". v5's own device is `w-screen` UNDER the `max-w-{token}` (dropdown/index.css pairs `w-screen max-w-[14rem]!` with `fi-width-*` overrides), and that is what shipped: bounded literal width classes on the panel (tailwind-merge collapses the vendored width class to ours, verified through the vendored cn), the entry grid on a wrapper holding ONLY the entries so the label is structurally outside any track, and the derivation SERVER-side over the re-verified v5 table (`Builder.php:1185-1214` at the tag; `blockPickerColumns()` speaks GridVocabulary, `blockPickerWidth()` the Width enum, exactly as ADR-0062's rule-10 table sized them). The assertion this record demanded is in the browser layer: a TRACK's painted width (218px each in a 448px panel at lg for `blockPickerColumns(2)`, and the same ratios re-measured at 390 where the panel goes full-bleed single-column), the label spanning ABOVE the grid, and the open settled picker as its own axe target in both modes. One fixture added (`nodes/builder-picker.json`), pre-flagged; no frozen fixture moved.

Two v5 findings recorded with V2, neither reproduced: v5 flows picker entries COLUMN-major (CSS multi-column via `--cols-*` custom properties, `grid.css:102-117`), where Oriel's grid flows row-major — a deliberate divergence that keeps the shipped keyboard selection and the pinned ADR-0028 class vocabulary; and v5's `getBlockPickerColumns()` carries an unreachable default (`Builder.php:1136-1145`: the property initialises to `[]`, never `null`, so its elaborate six-key `??` fallback is dead code and the effective one-column default comes from `ComponentAttributeBag::grid()` instead). The four inert controls in the list above were not re-counted; nothing here changes that list.

## Amendment (2026-09-27): the header guard after the flags

"Removal is the one control that goes quietly, Oriel having no `deletable()`" no longer holds: ADR-0112 ships `deletable()`. Under `itemHeaders(false)` / `blockHeaders(false)` the default reorder and the default remove now go quietly, as in v5, and the guard refuses a DECLARED reorder (`reorderable()` or `reorderableWithButtons()`), `collapsible()`, `cloneable()`, and on a Builder `blockIcons()`. The guard no longer resolves closures: ADR-0112 D5 refuses only literal values on both sides and folds a control a closure enables off the wire, because refusing on a closure's result threw for exactly the readers it enabled.
