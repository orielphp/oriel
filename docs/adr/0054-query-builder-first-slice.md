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

## Alternatives weighed

**Riding the Builder field.** Rejected once the guard above was read. It would mean exempting the rule tree from a refusal ADR-0043 took deliberately, to reuse machinery whose shape does not fit — a Builder row's `{type, data}` wrapper and a repeater level that carry nothing here.

**Per-rule refusal, keeping valid siblings.** Rejected as the silent-widening shape with a log line attached.

**Matching v5's silent skip.** Rejected under "parity is the floor, not the ceiling".

**A JSON blob in one query parameter.** Rejected: it adds a decode step, which is a new parsing surface in front of the security boundary, and leaves the dialect ADR-0051 established.
