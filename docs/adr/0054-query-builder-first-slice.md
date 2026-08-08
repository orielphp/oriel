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
