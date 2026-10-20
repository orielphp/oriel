# ADR-0054: The query builder, first slice

- Status: Accepted
- Date: 2026-08-07
- Filament v5 verified live at **v5.7.6** (`e220b31a3eb29e6e2ce2f19d86e94be10bdc5703`), confirmed current stable against packagist and `git ls-remote --tags`, and read from source rather than inherited from the depth election that cited the same commit earlier the same day.

## Context

The depth election's bundle 2. Every earlier record filed the query builder as a multi-week subsystem; the election halved that estimate and asked for a first slice rather than the whole.

Two things make this record different from the wave records around it. The constraint and operator vocabulary is genuinely new but genuinely repetitive, so it is not where the design lives. The compilation boundary is: a client supplies a tree, and the server turns it into a query. That is the most security-sensitive surface Oriel has added since ADR-0011 D3, and it is what this record is mostly about.

### The election's own premise was half false

The election collapsed the estimate on this reasoning: v5's `RuleBuilder extends Builder`, so its query builder IS the Builder/Repeater recursion ADR-0043 shipped.

The first clause is true. The second is not, and the correction is load bearing.

v5 nests three levels: `RuleBuilder` → an `or` `Block` → a `Repeater('groups')` → a nested `RuleBuilder('rules')` (`packages/query-builder/src/Forms/Components/RuleBuilder.php:50-72`). That is a Builder inside a Repeater inside a Builder. Oriel refuses exactly that shape, deliberately and with tests: `ExpandsItemSchemas::guardNoNestedSubtreeState()` throws `InvalidArgumentException` on any `OwnsSubtreeState` descendant of a Builder block or Repeater schema, and `tests/BuilderFieldTest.php:285-314` pins all four permutations, including one buried inside a Grid. The guard's own message states the reason: index-stable error routing across two levels was unverified, so it was refused rather than guessed at.

ADR-0043 shipped a **flat** Builder. The recursion the election counted on had never been built.

What is worth keeping from that is narrower than "re-verify Filament". The claim that failed was about **Oriel's own code**, and it was taken from an ADR's summary rather than from the guard the ADR ships. Standing rule 10 asks where v5 does the work and whether Oriel owns that seam; this asks the same question of a seam Oriel was believed to own already.

The estimate survived anyway, because the weight was never the tree. A rule tree is one recursive value object. The weight is the operator vocabulary, which is repetitive, and the boundary, which is one class.

## Decisions

### D1 — the slice boundary

**Elected: the scalar core plus OR-group nesting.** Five constraint families ship whole: `TextConstraint` (contains, startsWith, endsWith, equals), `NumberConstraint` (isMin, isMax, equals), `BooleanConstraint` (isTrue), `DateConstraint` (isAfter, isBefore, isDate, isMonth, isYear), `SelectConstraint` (is), plus the shared `isFilled` on any constraint marked `nullable()`. Fourteen leaf operators. Self-nesting OR groups, bounded.

The election's literal slice was ONE constraint family. That was refused against the coherence bar: a query builder that can only ask about text columns is a demo of one. The scalar core is a documented, useful feature an author can ship.

**Filed with sizes:** `RelationshipConstraint` with `HasMin`/`HasMax`/`Equals`/`IsEmpty` and the opt-in `IsRelatedToOperator` (M, the slice-2 head, and the piece carrying all the query complexity: `has`, `doesntHave`, `whereHas`); v5's relative-date mode on `isAfter`/`isBefore`, 27 named presets plus a custom tense/value/unit group, and `DateConstraint::time()` with it (S/M); `NumberConstraint`'s relationship aggregates via `CanAggregateRelationships` (S/M, meaningless without a relationship attribute); `SelectConstraint`'s async option surface over the ADR-0031 `optionsUrl` contract (S); per-rule indicator removal (S).

The date cut is the largest inside a shipped family and is worth naming. v5's after/before operators carry a second mode that is most of the family's weight and none of its shape. The five operators ship in their absolute form; a rule naming a `mode` setting is refused by the boundary like any undeclared key, so the cut cannot be crossed silently from the client.

### D2 — the compilation boundary (never-descope)

**Elected: refuse the whole tree, loudly.**

#### THE TRUST STATEMENT

The tree on the wire is a **claim**, not an instruction. Before any part of it reaches a query, the whole tree is validated against the **authored** constraint set:

- every rule's `type` names a constraint the author declared;
- its `operator` names an operator that constraint offers, with v5's `.inverse` suffix as the only permitted decoration;
- its `settings` keys are **exactly** the ones that operator declares, no more and no fewer;
- every value satisfies that setting's declared kind, and a select value must be a member of the constraint's own `options()`;
- the shape holds at every level: a list where a list belongs, an array where an array belongs, no key the shape does not define;
- depth and leaf count are bounded **before** recursion, by default.

A tree failing any of these is **refused whole**: `InvalidRuleTree` (a 422, not a 500 — a refused tree is traffic, not a bug), and no rule from it touches the query.

The reason for whole-tree refusal rather than per-rule is the decision the record turns on. **A dropped rule makes the result set larger.** Silently discarding one condition from an AND-list returns rows the request asked to exclude, and says nothing about it in the response. That is a data-exposure shape, not a cosmetic one, and it is invisible to the caller exactly when it matters most.

The column is the one thing the tree never supplies. A rule names a constraint and the constraint names the column, so no client string reaches a column position. A constraint also serializes its label and operators but never its `attribute()`, so the page source describes the vocabulary and not the schema.

#### What v5 trusts that Oriel does not

All verified at v5.7.6 by reading both of v5's compilers, `Filament\QueryBuilder\Models\Scopes\QueryBuilderScope` (the stored-tree model scope) and `Filament\Tables\Filters\QueryBuilder` (the table-filter path, 533 lines and not a shim).

1. **An unrecognized constraint or operator is silently skipped.** `if (! $constraint) { return; }` and `if (! $operator) { return; }` in both (`QueryBuilderScope.php:115-131`). That is the widening above, and it is the one behaviour this record deliberately does not reproduce.
2. **The tree's shape is read unguarded.** `$rule['type']`, `$rule['data'][RuleBuilder::OR_BLOCK_GROUPS_REPEATER_NAME]`, `$orGroup['rules']` and `$rule['data'][OPERATOR_SELECT_NAME]` all resolve with no `??` in both compilers — while the **sibling traversals in the same files**, `rulesExceedLimits()` and `countTreeRules()`, do guard them with `?? []` and `is_array()`. The asymmetry is inside one class.
3. **Depth and count are unbounded by default.** `exceedsRuleLimits()` opens with `if (($maxRules === null) && ($maxNestingDepth === null)) { return false; }`, and both properties default to `null`. The `Security:` comment directly above it describes a DoS bound that is off until an author turns it on. Oriel's defaults are 25 rules and 3 levels, and an author raises them deliberately.
4. **A select value's membership is unchecked.** `IsOperator::apply()` passes the submitted value straight into `whereIn`/`where` (`SelectConstraint/Operators/IsOperator.php:102-121`). Oriel checks it against the declared options, which is the ADR-0033 D2 precedent one level out.
5. **LIKE wildcards in a submitted value pass through.** v5 builds `"%{$text}%"` verbatim, so a value of `%` matches every row and a contains-rule doubles as a match-anything. Oriel escapes them.

Every one of those is defensible where v5 stands: its tree is Livewire component state behind an authenticated session. Oriel's arrives in a query string. Same code shape, different threat model, which is why the boundary is written out rather than ported.

What Oriel takes from v5 unchanged is the part v5 got right: the column comes from the authored constraint, never from the tree.

### D3 — the authoring surface

**Elected: both surfaces** — the one verdict taken against the recommendation.

- `QueryBuilder::make()->constraints([...])` is a filter, v5's shape and v5's default name `queryBuilder`.
- `RuleBuilder::make('rules')` is a schema component an author can place in an ADR-0051 `Filter::schema([...])` with their own `query()` closure.

The recommendation was the filter alone, on the objection that a second door bypasses the boundary unless it carries its own copy of it. The verdict was taken with that objection resolved rather than waived, on the ADR-0031 shape: **one compiler behind two authoring surfaces.** `RuleTree` validates and compiles; `RuleBuilder` is the only thing that calls it; the filter composes a `RuleBuilder` internally. The hand-composed door reaches the identical parser through a new `ParsesFilterState` contract, which lets a schema component own a state slice the ADR-0051 scalar whitelist cannot describe. There is no third path from a tree to a query, and a test asserts both doors compile to identical SQL and both refuse the same crafted payload.

**Rule-10 mapping.** Ports by name: `QueryBuilder::make()`, `constraints()`, `maxRules()`, `maxNestingDepth()`, `RuleBuilder::make()`, `Constraint::make()`, `attribute()`, `label()`, `icon()`, `nullable()`, `NumberConstraint::integer()`, `SelectConstraint::options()`/`multiple()`. Re-shaped: `Constraint::operators()` takes operator **names** rather than instances or class-strings, because no slice-1 operator has an author-facing class name and one vocabulary across PHP, the wire and the URL beats two; v5's only author-named operator, `IsRelatedToOperator`, belongs to the filed relationship slice and its authoring shape is that slice's decision. `Constraint`'s label derivation is v5's `ucfirst` of the spaced kebab, not Oriel's usual `Str::headline`, so `created_at` reads "Created at" as it does in Filament. Refused as inert in v5: `NumberConstraint::reportAggregateAlias()` and `isExistingAggregateAlias()` (the setter is the only writer of `$existingAggregateAliases` and nothing calls it, so the predicate always returns false — re-verified by repo-wide grep), and `translateLabel()` on `Constraints\Concerns\HasLabel` (no Constraint call site anywhere). That takes the inert-control streak from sixteen to **nineteen**.

### D4a — the wire encoding

**Elected: a canonical list, field-keyed under the ADR-0051 dialect.** `filter[q][rules][0][type]=name&filter[q][rules][0][operator]=contains&filter[q][rules][0][settings][text]=api`, with an `or` node carrying `groups[n][rules]`.

Two deliberate divergences from v5's stored shape. v5 keys each rule by `Str::random(4)` because Livewire needs stable DOM keys, which means two identical trees produce different URLs; Oriel's renderer owns its own stable ids, so the wire is a plain list and a bookmark is comparable. And v5 wraps each rule's contents in a `data` key because a Builder row **is** `{type, data}`; Oriel's rule tree is not a Builder, so the wrapper carries nothing and is dropped, as is the repeater level inside an `or` node.

### D4b — the incomplete rule

**Elected: never on the wire, refused if it arrives.** An incomplete rule is local UI state and the client omits it from the submitted tree; it can, because each operator's settings schema rides the wire. The server then has one rule with no exceptions: complete and authored, or the whole tree is refused. There is no third "drop it quietly" category, which is what keeps D2's guarantee total. Deferred Apply, the ADR-0030 default, means a half-built rule fires no request in the first place.

v5 has the third category: `ruleSchemaPassesValidation()` skips a rule whose settings fail their own form schema. Not reproduced, on D2's reasoning.

### D5 — interplay pins

Elected: four, including the select-all pin. Shipped in this session: the nested-OR SQL asserted as a whole string; the crafted-payload refusal with its corrected-tree positive control, at both authoring surfaces; the default depth and count bounds. Not shipped: the deferred-Apply request pin and the select-all-matching pin, both of which need the renderer and the playground (see Consequences).

### D6 — the demo

Elected: the playground Projects table, which already carries one column per slice-1 family. Not shipped this session.

## Consequences

The feature is **server-complete and not yet reachable in a browser.** The core ships with 33 tests covering the boundary, the compiled SQL, both authoring surfaces and every construction-time author error; the renderer adapter for the `rule-builder` node type and the playground demo are carried whole to the next session, and with them the browser-layer pins, the axe scans of the tree's settled states, and the rule 3 visual self-review.

That is a real gap and it is named rather than smoothed: an author reading the docs page can declare a query builder today, and its filter will serialize a `rule-builder` node the shipped renderer has no adapter for. The docs page ships with the feature per rule 5, and the parity row reads `partial` rather than `full` for the whole feature, so nothing in the record claims more than the code does.

`BaseFilter::wireValue()`'s return contract widened from `array<string, string|list<string>>` to `array<string, mixed>`, additively: no existing filter produces anything else, and the rule tree is the first value that is neither a scalar nor a list of them.

The protocol schema needed no change: it declares a node's `type` as an open string rather than an enumeration.

## Amendment, 2026-08-08: the renderer and the demo

The half this record left owed. Filament v5 re-verified at **v5.7.6** (`e220b31a3eb29e6e2ce2f19d86e94be10bdc5703`), confirmed still current stable against packagist and `git ls-remote --tags`, and read from a fresh checkout rather than inherited from the section above.

The feature is now reachable in a browser: the `rule-builder` adapter ships, the playground demo ships at `/oriel-query-builder`, and both interplay pins the Consequences section listed as not shipped are pinned.

### D1 — icons in the picker

**Elected: extend the curated registry**, taken against the recommendation and on the screenshot rather than in advance, which is what the checkpoint asked for. The picker was built with no icons first and reviewed that way.

The five slice-1 families cost **four** new registry entries, not five: v5's boolean glyph is `CheckCircle`, which the registry already carried as `circle-check` for the boolean icon column, so it is reused rather than duplicated under a second name. The four are `type`, `hash`, `calendar` and `chevrons-up-down`, mapped from v5's own `Language` / `Variable` / `Calendar` / `ChevronUpDown` (`packages/query-builder/src/Constraints/*.php`, v5.7.6).

D3's no-server-default stands unchanged: `Constraint::icon()` stays opt-in, the registry entries exist to give an author names to opt in WITH, and the demo is what opting in looks like. A sub-question the verdict left open — whether the icon shows only in the picker (v5's placement) or on the rule as well — was **defaulted to the recommendation and is recorded here**: both, so the thing you chose and the thing you then read look alike, decorative in each place (`aria-hidden`, the label carries the meaning).

### D2 — the incomplete rule

**Elected: excluded from serialization, with a per-rule marker AND a count beside Apply.** D4b is unchanged — an incomplete rule never reaches the wire — and this amendment decides only what the reader sees, which D4b did not.

Two corrections to the shape the question was asked in. First, the operator now **defaults to the constraint's first**, which is v5's own (`Constraint::getOperatorSelectOptions()` feeds a Select carrying `->default(array_key_first(...))`). That deletes the "constraint picked, no operator" state outright, so the only incomplete state left is a required setting still blank. Second, an `or` node left with fewer than two non-empty groups is **flattened** into the surrounding AND-list rather than dropped, because dropping a condition widens the result set and flattening only narrows it — the same asymmetry D2 turns on, one level up.

Apply is NOT disabled, which is v5's shape, so three good rules stay applicable while a fourth is being written. What is not v5's shape is the telling: verified at v5.7.6, an incomplete rule is kept in state, Apply stays enabled, **nothing at all is shown**, and the rule is skipped silently at compile time (`ruleSchemaPassesValidation()`, `packages/tables/src/Filters/QueryBuilder.php:494-507`, whose `catch (ValidationException)` fires before Livewire's own error-bag conversion, so no message, badge or border ever appears). Silence there is the client-side twin of the widening the boundary refuses, so it is the one thing not reproduced. Streak of inert-or-broken v5 controls not reproduced stays at nineteen; the one new confirmation this session (`NumberConstraint::reportAggregateAlias()` / `isExistingAggregateAlias()`, zero callers repo-wide) is the pair D3 already recorded.

### D3 — chips, per-rule removal, and a dead chain of our own

**Elected: the client builds the chip text, and the server's summary chain is deleted.**

The filed reasoning is CONFIRMED against the real component. Chips are built client-side in `OrielTableFilterChips.vue`, and the client holds everything needed: the tree is the filter's value, and every constraint label, operator label, inverse label and option rides in the rule builder's node under `filter.schema`. So **per-rule removal ships here**, at the size it was filed (S) and at v5's own granularity — one chip per TOP-LEVEL node, individually removable, a leaf inside an OR group summarised into its group's chip (`HasIndicators::getIndicators()` keys by rule; `HasFilters::removeTableFilter()` unsets that one key). The filed row moves out of the remainder list.

The renderer work also surfaced a defect in this record's own code, and it is recorded rather than quietly fixed. `QueryBuilder::summaryFor()` had **no caller in any of the three repos**, and with it `RuleTree::summary()`, `Rule::summary()` and `OrGroup::summary()`, one of which `tests/QueryBuilderTest.php` tested. Tested, and unreachable. That is precisely the category the doctrine refuses in Filament, so it is refused here too: the four methods and their test are deleted. The client's summary is also strictly better, because it resolves a select value through the constraint's own option labels ("Status is Planned") where the server held only the coerced value ("Status is planned").

One more defect, in the renderer and older than this record. `useOrielSelection`'s query signature flattened a filter's field map one level and joined array members with `,`. A rule tree is a list of OBJECTS, so it stringified to `"[object Object],[object Object]"` and two different queries produced the identical signature — the exact defect ADR-0051 already shipped once and fixed one level shallower. The flattening is now structural and shared with the URL writer, so a value shape that is new to one is never new to only one.

### D4 — nesting at depth three

**Elected: number the groups and step the indent.** Measured before: the outer group 928px wide at left 176, the inner 902px at left 189 — 13px of nesting, with both headers reading the identical string "RULE GROUP". Measured after, at 390 where the tree is widest: 27px of step, an accent rule per alternative, headers reading "Rule group 2" and "Rule group 2.1.1", and no horizontal overflow (`scrollWidth` 390 against `clientWidth` 390). Every remove control's accessible name carries the same path, which also retires the duplicate "Remove rule 1" that appeared once per level. The default of three levels stands; it was the presentation that was wrong, not the bound.

### D5 — the demo

**Elected: a named seeder, run locally.** `/oriel-query-builder` renders a Projects table with one constraint per slice-1 family, `filtersLayout(AboveContent)` because a tree cannot be read in a popover beside the rows it produces, and `selectable()` with a bulk action. `QueryBuilderSeeder` adds four rows chosen so `name contains "api" AND (budget >= 90000 OR status is planned)` returns three and its FLATTENED form returns one — staging the demo and the mutation check share, because a check staged on data where AND and OR agree passes on a serialiser that has lost the OR.

The table lives in a shared `QueryBuilderProjectsTable` factory rather than on the page, and that is load bearing: the bulk endpoint re-resolves a tracking-mode selection through the SAME definition, and a handler pointed at the projects resource instead would have ignored the rule tree in the ride-along and acted on rows the reader had filtered away.

### D6 — the fixture

**One key, not zero.** `fixtures/nodes/rule-builder.json` gains `translations.incompleteRules` and `translations.incompleteRule`, because D2's marker is user-facing text and ADR-0014 binds. Interpolated rather than pluralised, matching `tables.selected_count` and `resources.bulk_deleted`: the count is only known on the client and no plural engine ships there. Nothing else in the wire moved.

## Alternatives weighed

**Riding the Builder field.** Rejected once the guard above was read. It would mean exempting the rule tree from a refusal ADR-0043 took deliberately, to reuse machinery whose shape does not fit — a Builder row's `{type, data}` wrapper and a repeater level that carry nothing here.

**Per-rule refusal, keeping valid siblings.** Rejected as the silent-widening shape with a log line attached.

**Matching v5's silent skip.** Rejected under "parity is the floor, not the ceiling".

**A JSON blob in one query parameter.** Rejected: it adds a decode step, which is a new parsing surface in front of the security boundary, and leaves the dialect ADR-0051 established.

## Amendment, 2026-08-09: the relationship family, and the boundary's first question for the database

The remainder this record filed, and with it the QueryBuilder row's stated gate. Filament v5 re-verified at **v5.7.6** (`e220b31a3eb29e6e2ce2f19d86e94be10bdc5703`), confirmed still current stable against packagist (released 2026-08-05) and read from a fresh checkout.

**Recorded as an amendment rather than as its own ADR, and the reason is a test this session applied to itself.** A trust-boundary extension that adds a new decision CLASS earns its own record; one that extends the claim-validation pattern already written here does not. The relationship family extends it: the tree is still validated whole against the AUTHORED declaration, still refused whole, still has no quiet third category. What is genuinely new is narrower than a class — the SOURCE of one declaration. Every slice-1 kind answers from the request and the author's literal declaration alone; a related key can only be answered by a query. That is one new sub-decision inside the existing pattern, and it belongs beside the pattern rather than in a record of its own.

### What shipped

`RelationshipConstraint` with v5's four count/existence operators (`hasMin`, `hasMax`, `equals`, `isEmpty`) and the opt-in record picker (`isRelatedTo`), each behind the gate v5 puts it behind. Two of the three filed tuners with it: v5's relative-date mode and `time()` on the date family, and `NumberConstraint`'s relationship aggregates. The rule-builder adapter needed **no changes at all** — every new setting serializes as a `text-input`, `select` or `date-picker` node the node registry already carried, which is the rule-row settings mechanism from the 2026-08-08 amendment turning out to be general rather than a special case. The renderer's only change in the whole slice is ONE curated-icon entry, `waypoints`, and D3 below is why.

### D1 — the slice, and the one rider refused

`SelectConstraint`'s async option surface is **not** shipped, and it was re-filed at **M rather than the S this record filed it at**. The correction is the reason it was cut. This record's own SelectConstraint docblock already saw the problem — "a set that is not fully known at serialization cannot carry the membership check" — but sized it as though it were plumbing. It is not. A plain select's async options come from an author-supplied URL the server cannot re-resolve, so shipping it means either dropping the membership check for async-sourced selects (an explicit hole in D2's point 4, which is the posture this record refused in v5) or inventing a second options channel that serves the route AND answers the boundary. That is a decision, not a port.

The relationship picker does not have this problem and is why it can ship in the same breath: its options come from a relation the AUTHOR named, so the server can always re-derive the accepted set without the client's help.

### D2 — THE TRUST EXTENSION

A submitted related **key** is a claim, and it is accepted only if it exists in the constraint's own authored, scoped query — `modifyOptionsQueryUsing()` shapes the picker's options and the accepted set with one closure, because a scope that shaped only the options would be a suggestion the boundary still ignored. A key list is resolved in ONE round trip and refused WHOLE if any member is unknown, on the same asymmetry the tree turns on one level up: dropping a member of a `whereIn` widens the set it matches.

**The count operators are bounded too.** A `count` must be a whole number of at least 1 — which is the minimum v5's own control declares (`->numeric()->required()->minValue(1)`) and never enforces at compile time, its `getNumericSetting()` accepting any numeric string. So a tampered `count` of `0` or `-1` reaches `has()` unchallenged there.

**Relationship rules may sit inside or-groups**, and what that does to compilation was verified rather than assumed: Eloquent's `Builder::where(Closure)` hands the closure a MODEL builder (`Illuminate/Database/Eloquent/Builder.php:356`, Laravel 13.24), so `has()` and `whereHas()` compose inside a nested group and land inside its parentheses rather than beside them. Pinned as a whole SQL string.

**What v5 trusts that Oriel does not**, continuing the five this record already numbered:

6. **A submitted related key is unchecked.** `IsRelatedToOperator::apply()` passes the value straight to `whereKey()` after a shape-only filter that exists to prevent a `TypeError`, not to answer a question (`IsRelatedToOperator.php:183-221`, v5.7.6). A nonexistent key silently matches zero rows, which cannot widen a result set — but it lets a client probe the related table's key space by reading row counts, and that is point 4 one level out.
7. **A relationship count is unbounded.** The `minValue(1)` above is form-only.

### D3 — the authoring surface, and a v5 defect avoided by construction

`RelationshipConstraint::make('tasks')->multiple()->emptyable()->selectable('title')`. **The name IS the relationship path**, dots included for nesting, and `attribute()` is refused by name.

**Rule-10 mapping.** Ports by name: `make()`, `multiple()`, `emptyable()`, `selectable()`, `optionsLimit()`, `label()`, `icon()`, `NumberConstraint::attribute()` with v5's dotted `relation.column`, `DateConstraint::time()`. Re-shaped: `selectable()` takes the TITLE ATTRIBUTE where v5 takes an `IsRelatedToOperator` instance, because no Oriel operator has an author-facing class name for a title attribute to hang off (D3's original divergence, now load-bearing). Refused: `nullable()` on the relationship family, because a relation is empty rather than null. Refused as inert in v5: `IsRelatedToOperator::$isStatic`, declared and read nowhere — one hit repo-wide, its own declaration — which takes the streak from nineteen to **twenty**. Also newly confirmed inert, though not reproduced because the surface it sits on was refused: `SelectConstraint::getOptionLabelFromRecordUsing()` is plumbed to the field's setter but can never fire, since `IsOperator::getFormSchema()` never puts that Select into relationship mode and every reader of `getOptionLabelFromRecord()` lives inside a `relationship()`-installed closure.

**The defect this shape avoids.** v5's `IsRelatedToOperator` does not override `applyToBaseQuery()`, unlike its four siblings. So the moment a constraint's attribute is dotted — which `Constraint::relationship($name, $titleAttribute)` does for you — the base class wraps the rule in `whereHas($relationship, …)` and the operator's own `apply()` opens a SECOND `whereHas($relationship, …)` inside it, looking for an `author` relation on the `Author` model. Oriel has no column half to be mistaken for one.

**Two v5 flags collapsed into one.** v5 carries `RelationshipConstraint::$isMultiple` (which gates the count operators, names the settings key `value` vs `values`, and picks the label wording) and `IsRelatedToOperator::$isMultiple` (which drives the actual multi-select) as separate properties that nothing syncs, so setting one and not the other yields a field named `values` rendered as a single select. One flag here, and a to-many relation therefore gets a multi picker.

### D4 — the picker

Options are resolved from the scoped query at serialization and bounded by `optionsLimit()` (v5's default 50). **The cap is a display bound and not the boundary's**, deliberately: a key past it that is genuinely in scope is still accepted, because refusing one would make the set a request may name depend on how many rows happened to serialize.

### The date family: v5's mode becomes three operators

v5 spells relative dates as a `live()` `Select('mode')` whose value HIDES its siblings. That cannot ride this wire: D2 accepts exactly an operator's declared settings, no more and no fewer, so a settings list that changed with another setting's VALUE would make "exactly" conditional on a value — the one thing the whole-tree refusal depends on not being. So the mode is split into operators with fixed settings lists: `isAfter` (absolute), `isAfterRelative` (a named preset), `isAfterOffset` (v5's `custom` tense/value/unit group, all three always visible), and the same three for `isBefore`. Same capability, no conditional settings, and the mode select becomes part of the operator select the reader already uses.

**A correction to this record's own numbers.** The D1 filing said "27 named presets". Counted from `getPresetOptions()`: **23** offered unconditionally plus `custom`, and six more only when `time()` is on — so **29** named presets, or 24 / 30 entries including `custom`. Neither figure was 27.

### The aggregates: v5's blank mode gets a name

`NumberConstraint::attribute('tasks.estimate')` grows a required `aggregate` setting over five members. Four are v5's (`sum`, `avg`, `max`, `min`); the fifth, `any`, NAMES the mode v5 reaches by leaving its aggregate select blank — which is not "no filter" but "at least one related row satisfies", a different question from "the sum satisfies", switched by an unlabelled empty option. Required rather than optional for D2's reason above. Nested aggregate paths are refused at bind time, where v5 accepts one and then calls `$model->{'owner.team'}()` as a method.

### D3 (icons) — taken on the screenshot, and it found a real defect

The family was built with NO icon and reviewed that way, as the decide-by-looking protocol asks. The picker put "Tasks" alone at the LABEL column while every sibling's label sat one slot right of its glyph, so the only unillustrated row read as a section HEADING rather than as a choice. The icon is alignment before it is decoration, which is not what the question anticipated.

One new registry entry, and the one glyph in that block NOT mapped from v5's own. v5 defaults `RelationshipConstraint` to Heroicon `ArrowsPointingOut`, the four-corner "expand" glyph, which says nothing about a relation and would read as a resize control sitting under a list of attributes. `waypoints` is lucide's connected-nodes glyph — the same reads-as-what-it-is reasoning that put v5's `Language` on `type` in the 2026-08-08 amendment.

The comparison compiles through Laravel's own sub-select spelling (`Query\Builder::where()` routing a queryable column through `createSub()`) rather than v5's hand-built `whereRaw("({$sql}) {$op} ?", [...])`, and the new `SubqueryExpression` refuses a sub-select carrying bindings rather than trusting that none ever will.

### Model binding

A constraint that reaches a relation cannot serialize or parse until it has the table's model, so `HasFilters::prepareFilters()` binds it — the same seam, at the same moment, that already resolves a `SelectFilter`'s relationship options, and it refuses loudly on a `records()` table for the same reason. Both authoring doors arrive through one `BaseFilter::ruleBuilders()`, the filter overriding it because it composes its rule builder privately.

### A defect in this session's own work, and the guard that now catches it

The operators shipped before their translations. Every relationship and aggregate label serialized as its own key, so the picker would have read `relationship.has_min.label` where "Has minimum" belonged — and nothing failed, because a missing translation key is a string and an operator label is a string, so every structural assertion still passed. Found by the playground, not by the core. The fix is the translations; the guard is a test asserting the PROPERTY that broke (no serialized label on any family is a dotted token with no spaces), proven to fail with the block removed.

## Amendment 2026-09-23: D3's client-built chip text moves back to the server (ADR-0097 D2)

D3 deleted the server's summary chain as dead code and built each rule's chip text in the renderer, where the vocabulary already was. That reasoning held while the renderer derived every chip. ADR-0097 D2 replaced the derivation with v5's server-authored indicators (BREAKING, elected 2026-09-23), so the query builder now writes its own chips server side: one per top-level rule, `removeField` naming the rule's index, a select setting read through its option labels exactly as D3's client summary did, and no filter-label prefix, which is v5's `getRuleSummaries()` shape. The client's `summariseNode()` had no caller left and was deleted with its tests, on D3's own ground. Per-rule removal is unchanged: the renderer still splices the named rule and writes the rest back whole.

## Amended by ADR-0147 (2026-10-20)

Three passages are superseded by ADR-0147 D37. D3's rule 10 mapping: `Constraint::relationship()` now ports, and every scalar family reads across a relationship through a dotted `attribute()`, compiled as v5's `whereHas` with the operator inside, nested paths included. D4's picker: `RelationshipConstraint::searchable()` and `preload()` search the scoped related query through the table's options route, and a picked record past the first page keeps its label; the cap stays a display bound. The aggregates paragraph: the comparison no longer compiles through `createSub()` with `SubqueryExpression` refusing bindings. It compiles as v5's bound `(sub-select) op ?`, so a scope closure's bindings travel, and `SubqueryExpression` is deleted. The picker's option values now serialize as strings, matching the rule draft, which holds every setting as a string.
