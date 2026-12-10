# ADR-0152: The readability pass

Date: 2026-10-29
Status: CLOSED 2026-11-05. All ten recommendations were elected as written on 2026-10-29, and the nine built items are done: the comment trim (T1 to T6), M1 to M7 in core, R1 to R8 and question 8, and V1 to V7 in the renderer, with session 9's corrections and the red-first tests for the three real survivors (renderer `4bdcb1d`, `45e398c` and `560ec4f`) and the V5 test tail (`0f04a24`). Election item 10, the shared reverting-sortable composable, was elected as its own slice after V7 and was built under ADR-0153 (renderer `d6e539b`, `db3a243`, `d4c1430` and `825b69d`), which closes it. The standing guards it leaves are the DocsGuard tests, `ProtocolReservedNamesTest`, `NoGlobalUseTest` and PHPStan's `checkMissingOverrideMethodAttribute` toggle in `phpstan.neon.dist`. A DECIDE record under the checkpoint protocol (ADR-0016 amendment of 2026-07-17), accepted 2026-10-29. Every number below was measured on 2026-10-29 at core `6c60893a`, renderer `ab7facd` and playground `2d19572` by four read-only surveys, and every claim the brief carried was checked at source (refutations are marked).

## Context

The maintainer asked for three things after the privacy rewrite: trim the comments, modernise core to its floor (PHP 8.5, Laravel 12), and refactor for readability, with a decision checkpoint before anything structural and the public API frozen unless elected. ADR-0151 is the oracle every one of these commits passes. This record is the survey, the ranked list, the refusals and the order.

## The comment census

Comment lines by kind: delimiter or blank docblock line, typed tag (code to PHPStan, never trimmed), prose docblock line, inline comment, template comment. PHP is counted by the tokenizer; TypeScript, Vue and CSS by a string-aware scanner.

| Repository and area | Files | Delimiter | Typed | Prose | Inline | Template | Total |
| --- | --- | --- | --- | --- | --- | --- | --- |
| core src | 410 | 6,922 | 2,279 | 8,200 | 1,028 | 0 | 18,429 |
| core tests | 248 | 1,013 | 546 | 1,116 | 4,201 | 0 | 6,876 |
| core config, lang, dev, bin, database | 23 | 90 | 28 | 38 | 224 | 0 | 380 |
| core CI workflows and other | 15 | 2 | 0 | 0 | 195 | 0 | 197 |
| renderer src (vendored ui excluded) | 209 | 2,023 | 8 | 3,189 | 2,821 | 724 | 8,765 |
| renderer tests | 175 | 288 | 0 | 514 | 3,156 | 0 | 3,958 |
| renderer styles, CI, other | 10 | 80 | 0 | 0 | 360 | 0 | 440 |
| playground tests | 174 | 881 | 218 | 1,161 | 5,510 | 0 | 7,770 |
| playground app | 172 | 919 | 236 | 1,069 | 907 | 0 | 3,131 |
| playground config and routes | 16 | 136 | 0 | 0 | 777 | 0 | 913 |
| playground database, resources/js, bin, CI, other | 278 | 141 | 11 | 105 | 442 | 19 | 718 |

Totals: core 25,882, renderer 13,163, playground 12,532. The vendored renderer tree holds 37 more comment lines and stays byte-identical.

The audit-trail subset (comment lines naming `ADR-0NNN`, `v5`, `election`, `amendment`, a date or an em dash): core 2,167 (src 1,722), renderer 683, playground 251. It is almost all `v5`: 2,076 core lines, 1,658 of them prose in src. `ADR-0NNN` is 85 core, 59 renderer and 57 playground comment lines. `election` has no hit in any comment. Refuted on the way: "1,801 v5 references in core src prose" is the raw count over code and strings too (1,772 occurrences sit in comments); "ADR references: core 69, playground 189" are line counts that include test names and UI strings (the comment lines are 85 and 57; 129 of the playground's are `it()` names).

## The ranked list

Ranked by value over risk within each phase. Sizes: XS under 20 lines, S 20 to 80, M 80 to 200, L over 200.

### Phase 1: the trim

| # | Slice | Comment lines in scope | Size | Notes |
| --- | --- | --- | --- | --- |
| T1 | core src, then config, lang, dev, bin, database | 18,429 + 380 | L | the top files are `RelationManager.php` (732), `Table.php` (591), `Page.php` (525), `Component.php` (438), `Resource.php` (356) |
| T2 | core tests | 6,876 | L | 4,201 inline; `BuilderParityTest.php` alone has 680 |
| T3 | renderer src | 8,765 | L | `OrielForm.vue` 549, `OrielTable.vue` 540; never `src/components/ui/**` |
| T4 | renderer tests and styles | 3,958 + 209 | M | `fixture-rendering.test.ts` has 826 lines, 7 of them prose; styles ship raw (ADR-0151 hole) |
| T5 | playground app, tests, database | 3,131 + 7,770 + 313 | L | script inside PHP strings is reviewed by hand (ADR-0151 hole) |
| T6 | CI workflow comments, all three | 200 | S | YAML is not provable by the tool; one hand-reviewed commit per repository |

The rule for every slice is the one the 2026-09-25 trim used: a comment stays only where it says what the code cannot (a reason, a constraint, a trap), in the fewest words; history, decision numbers, dates and session narration go to the records, which already hold them. Typed tags never change in a trim commit. The trim closes with a sweep over every tracked file for `ADR-0[0-9]{3}`, em dashes, `\belection\b` and `\bamendment\b` in comments, since scoping by directory missed `config/` and `resources/lang/` last time.

### Phase 2: modernisation (core)

| # | Item | Sites | Size | Risk | Public surface |
| --- | --- | --- | --- | --- | --- |
| M1 | `array_find`, `array_any`, `array_all` for pure first-match, any and all loops | 53 by a token scan (corrected 2026-11-02 from 50): 33 any, 4 all, 11 finds (the 7 claimed, all confirmed, and 4 more) and 5 find-then-transform (one `array_find_key`); 51 rewritten (46 in session 4, 5 in session 5), leaving `Component::recordConditionsHold`, `SelectColumn::acceptedValue`, `Upload::decode` and `NeighbourWindowExpression::column` | M | low | none |
| M2 | `final readonly class` for the three import events, `TestableExport` and `src/Uploads/Rules/SignedUpload.php` | 5 (13 promoted properties, none written after construction); the survey's sweep missed `SignedUpload`, whose one promoted property is already `private readonly` | XS | very low | none |
| M3 | `new X()->method()` without the wrapping parentheses | 13 in src by a token scan, by form: 3 `(new X(args))->` on one line, 3 paren-less `(new X)->` on one line, 5 whose chain continues on the next line (4 of them paren-less, one past a comment line), and 2 with a dynamic class (`(new $class)->`, `(new (expr))->`) | XS | nil | none |
| M4 | `clone ($this, [...])` at `src/Schema/Components/Fields/Select.php:1109@9b74bf61` | 1 clean; `src/Schema/Components/Table/Concerns/HasRecordNavigation.php:127@c2b766a528` is a marginal second (nested bindings) | XS | low | none |
| M5 | `value()`, `Arr::only` and `Arr::except`, first-class callables for pass-through lambdas | 6 + 5 + 8 by a scan (corrected 2026-11-02 from 3 + 3 + 3): `value()` 6, `Arr::only` and `Arr::except` 5 (3 over `array_flip`, 2 over a literal key map), pass-through lambdas 8; 5 + 4 + 8 rewritten | XS | low | none |
| M6 | `array_first` and `array_last` for `$list[0] ?? null` on list-typed values | 13 `[0] ?? null` reads (corrected 2026-11-02 from about 11), 6 of them on a list by PHPStan's type or the docblock, 5 rewritten; one `array_last` candidate, refused by PHPStan | S | low | none |
| M7 | `#[\Override]` on overriding methods | 467 marked on 2026-11-05 by reflection over `src/` (by `dev/override-census.php`, deleted in session 8 once PHPStan took over as the guard): 388 override a non-private parent method, 39 implement an interface method (two of them in anonymous classes, judged by the class and interfaces they name), 40 implement an abstract trait method. The 2026-10-29 count was 460 at `696f1e40` (388, 37, 35): 461 had also counted `InheritsColumns::columnsWireDefault`, a method declared in a trait, and 462 the constructors of `MarkdownFaker` and `RichContentFaker`, which PHP rejects over a concrete parent constructor; `9caeba3f` since added five abstract trait methods, and the two anonymous classes were unreached. Left unmarked, each proven by a probe: 21 class methods that replace a concrete trait method (PHP sees no parent method there, a fatal error), constructors other than over an abstract or interface constructor, and the 1,206 methods declared in traits (by reflection over the 132 traits in `src`, every method whose declaring class is the trait, abstract and private included). The last is a choice, not a PHP rule: PHP accepts the attribute on a trait method when every class using the trait has the parent or interface method, and some trait methods do override when used. By reflection over `src` in session 9, 83 override in some `src` class that uses the trait (67 in every such class, 16 in some, `ResolvesChrome::chrome` in 1 of 10 and `CanLimitItemsLength::getMaxItems` in 2 of 4 among them), where a method overrides in a using class when that class's parent has a non-private method of its name (one the parent took from the same trait included) or one of its interfaces declares it, and a using class is any `src` class that uses the trait directly or through another trait. They stay unmarked because the traits are public, so a consumer class using one without that parent method would fatal, and PHPStan's rule skips trait scope. The 12 overriding properties (3 `Model::$guarded`, 7 `Column::$type`, `PruneUploadsCommand::$signature` and `$description`) were marked in session 8, since PHP 8.5 accepts the attribute on a property. PHPStan 2.2.16's `checkMissingOverrideMethodAttribute` listed the same 467 methods, and is on in `phpstan.neon.dist` since session 8 as the standing guard: with it on, PHPStan also checks properties on PHP 8.5, and removing one method or property attribute fails analysis with its name | L, a session of its own | low | none, but a sweep of attributes; see question 6. Done 2026-11-05 in one commit, applied by the script rather than by hand |

The claim "one `clone with` site" is partly refuted: `RichContentRenderer.php` already uses the form three times. `ComponentHatchTest`'s class scan now reads `final readonly class` (fixed 2026-10-29), though no component can be readonly while `Component` is not.

### Phase 3: refactors

Core, every helper private and in its own class (no trait move, no new public or protected method, no wire change):

| # | Method | Length now | Cut | Moved | Size | Verdict |
| --- | --- | --- | --- | --- | --- | --- |
| R1 | `Page::actionScope` | 135 (27 lines at depth 5 or more, the most of any method in src) | first-match lookup and an early return; `lendPinnedRecords`, `visibleAlongChain`, `inheritRecord` | about 55, and 110 lines lose a level | S | recommend; the order lend, row record, lend along, visibility, inherit must hold |
| R2 | `Page::prepareReactiveForms` | 130 | `reactivePayloadScopes`, `reactiveFormsIn`, `keyedReactiveActions` | about 60 | S | recommend; the routed-endpoint check stays in the parent |
| R3 | `Form::relationshipFields` | 38 | a recursive private method returning its list instead of a closure capturing `&$walk, &$found` | XS | XS | recommend (also removes by-reference capture) |
| R4 | `ImportCsv::handle` | 55 | `importRow()`; the transaction returns its counts instead of capturing them by reference | S | S | recommend |
| R5 | `CanSaveToRelationship::saveRelationship` | 83 | `existingByKey`, `claimedKeys`, `refuseUnmatchedRows` | S | S | recommend; check every using class for a private name clash |
| R6 | `QueryBuilder::summarise` | 58 | `summariseOr`, `summariseRule` | S | S | recommend |
| R7 | `Action::resolveProps` | 169 | `prefillChrome()` only | XS | XS | recommend |
| R8 | `Table::resolveProps` | 425 | `prepareForSerialization` (statement order kept, the first throw is observable), `filtersProps` with `filterWire`, `recordActionsProps`, `toolbarActionsProps`, `groupingProps`, `emptyStateProps`; every fragment spread back at its position so key order holds | about 275 | M | checkpoint (question 7) |
| R9 | `Table::serializeQuery` | 218 | a `match` over three pagination modes returning an eight-value shape | about 120 | M | checkpoint; the eight-tuple weakens the gain |
| R10 | `EvaluatesClosures::evaluate` | 78 | `typedArgument()` | S | S | checkpoint; it runs for every closure |

Renderer, internal only (`src/index.ts` keeps its 62 export statements and 69 names; nothing below is registered or exported), in the survey's order:

| # | Extraction | Moved | Size | Risk |
| --- | --- | --- | --- | --- |
| V1 | `lib/tableClasses.ts` from `OrielTable.vue` (class helpers and constants) | about 89 | XS | low |
| V2 | `lib/gridClassTables.ts` from `lib/gridClasses.ts` (the four literal tables) | about 530 | XS | low |
| V3 | `lib/richToolbarData.ts` from `OrielRichEditor.vue` (icon and label maps) | about 160 | XS | low |
| V4 | `lib/fileUploadRules.ts`, `composables/orielRichToolbar.ts`, `composables/orielTableDeferred.ts`, `composables/orielTableFilterBuffer.ts`, `lib/formScan.ts`, `composables/orielFormPrecognition.ts` | about 600 | S each | low to medium (hook order, the filter buffer's shared reactive) |
| V5 | `fields/OrielFileUploadRow.vue` and `editor/OrielRichGridPanel.vue`, the two children whose logic moves with them | about 300 | M | low |
| V6 | the created-option channel shared by `OrielSelect.vue` and the editable cell, then `table/OrielTableEditableSelect.vue` | about 490 | L | medium |
| V7 | table column reorder, row reorder and groups composables; form autosave and defer hold | about 760 | M each | medium |

Every renderer extraction keeps network calls behind `lib/nonVisit.ts` (the seam guard reads `src/**`), keeps class literals reaching `dist/index.js`, keeps string-named template refs as top-level bindings, and calls a composable at the position of the code it replaces, since hooks and immediate watchers run in registration order.

## Refusals

- **Moving `Table.php`'s data-source cluster into a trait** (8 methods, 208 lines, not the claimed 190): it fails ADR-0016's second-consumer test, since `Table` is its only user and the `ResolvesSelection` calls are inside `Table`; `serializeDataSource` is spine by name; `runDataSource` calls the ADR-0011 D3 clamps, which travel with their caller. Same ground as the 2026-09-04 refusal.
- **Splitting `Table::translations`** (251 lines): a flat checklist of 22 guards at depth 3 at most. Splitting adds indirection only.
- **The two `routes()` methods, Form, Select, `guardRegionIdentity`, `guardDeferredNode`**: no method in Form or Select passes 72 lines, and the depth in the others is `sprintf` and route-call continuation, not nesting.
- **A shared base for `RelationManager` and `Resource`**: they share 19 public static names (refuted: not 22), 8 with the same signature and 3 with the same body. The relation manager versions add a parent or resource scope, which is a real difference, and v5 has no shared base either. A design item if a third owner type ever appears, not a cut.
- **The pipe operator**: 19 depth-three sites were measured (the claimed 11 is refuted as a count), and every one has a step that takes a callback or a second argument, which PHP 8.5's `|>` can only reach through a wrapping closure longer than the nested call.
- **`once()` for `??=` memos**: four marginal sites gain nothing over one line, and `SearchRegistry`'s cache has a `flush()` that `once()` cannot give per instance.
- **Native types**: already native. 0 of 4,018 named functions lacks a return type; the 11 untyped parameters and 5 untyped properties are forced by Laravel parent signatures, where adding a type is a fatal error.
- **`#[\NoDiscard]`**: fluent setters return `$this` after mutating in place, so discarding the result is correct, and `failOnWarning` would turn every such call red.
- **Property hooks for builder setters**: a hook is an assignment, not a chainable call, and the setter names are Filament's. Hooks are already used where they fit (13 properties).
- **Asymmetric visibility beyond `Column`**: new public read surface, which needs an election.
- **`Arr::wrap` for `is_array($x) ? $x : [$x]`**: `Arr::wrap(null)` is `[]` where the ternary gives `[null]`; refused unless a site is shown never to see null.
- **Renderer template children before their logic** (`OrielTableHead`, `OrielTableBody`): about 25 props each and string-named refs, and they break the rule that a region is extracted only with its own logic. The form's reactive lane and submit path (about 650 lines) and the editor instance (about 330) wait for a slice of their own.
- **Splitting the playground's long `content()` and `table()` methods**: 18 methods over 60 lines, all declarative demos; splitting adds indirection to a demo app.

## The order and the sessions

The trim goes first because it shrinks every file the later phases read, then modernisation, then refactors, each phase a run of commits that each pass ADR-0151 (D1 for the trim, D2 after).

1. **Session 1**: T1, core src and the small core areas, directory by directory, one commit per batch with its `code-unchanged` line, `remap-citations` over the batch, and the D1 checks once at the end. Before it, the bare citations that name files in the batch are rooted or pinned (question 5).
2. **Session 2**: T2 and T3, core tests and renderer src, the renderer batches checked by the dist md5 as well.
3. **Session 3**: T4, T5 and T6, the closing sweep across all three repositories, and the CI comment commits.
4. **Session 4**: phase 2, M1 to M6, one commit per item.
5. **Session 5**: phase 3 core, R1 to R7 and whatever R8 to R10 the maintainer elects.
6. **Session 6**: M7, `#[\Override]` at its 461 sites, as its own commit (re-sized from phase 2, see the corrections below).
7. **Session 7**: phase 3 renderer, V1 to V5, then V6 and V7 as the session allows.

## Open questions

1. Do `v5` references stay where they name the behaviour the code mirrors? Recommendation: yes. A reference stays when it is the reason (a reader would otherwise "fix" a deliberate v5 behaviour) and goes when it is a citation or a version stamp.
2. Are test names in scope? Recommendation: no. `it()` names are output, and 129 playground names carry an ADR number; they change when the test changes.
3. Is the playground's framework-default config and routes commentary in scope (913 lines)? Recommendation: no. It matches the Laravel skeleton, which keeps upgrades a diff against upstream.
4. CI workflow comments: one hand-reviewed commit per repository at the end of the trim? Recommendation: yes; YAML is outside the tool.
5. Bare citations (555 bare file names, 689 bare `:line` continuations): root or pin the ones naming core files before the trim moves their lines? Recommendation: yes, per batch, for the files the batch touches.
6. `#[\Override]` (M7): elect? Recommendation: yes, as its own commit after M1 to M6, since a removed parent method then fails loudly; it adds no surface.
7. `Table::resolveProps` (R8): elect? Recommendation: elect `prepareForSerialization`, `filtersProps` with `filterWire` and the two action helpers; leave `serializeQuery` (R9) and `evaluate` (R10) refused for now.
8. `ResolvesSelection` calls five (corrected 2026-11-03) private `Table` methods it does not declare. Declare them abstract private on the trait? Recommendation: yes; it costs five lines (corrected 2026-11-03) and no surface.
9. Rector: install it for M1 and M7? Recommendation: no; both are mechanical by hand under the oracle, and it would be a new dev dependency.
10. A shared reverting-sortable composable for the four renderer files that repeat the pattern (and two more that use `useSortable` alike)? Recommendation: after V7, as its own slice.

## Election (2026-10-29)

The maintainer elected all ten recommendations as written. What that settles for the sessions:

1. A `v5` reference in a comment stays only where it is the reason the code mirrors v5; citations and version stamps go.
2. Test names are outside the trim.
3. The playground's framework-default config and routes comments are outside the trim.
4. CI workflow comments are trimmed in one hand-reviewed commit per repository, at the end of T6.
5. Each trim batch first roots or pins the bare citations that name the files it touches.
6. M7, `#[\Override]`, is elected as its own commit after M1 to M6. Measured at 461 sites, it is re-sized to a session of its own after session 5 (see the corrections below).
7. R8 is elected in part: `prepareForSerialization`, `filtersProps` with `filterWire`, `recordActionsProps` and `toolbarActionsProps`. The other R8 helpers, R9 (`serializeQuery`) and R10 (`evaluate`) stay refused for now.
8. `ResolvesSelection` declares the five (corrected 2026-11-03) `Table` methods it calls as abstract private methods, in session 5 with the core refactors.
9. Rector is not installed; M1 and M7 are done by hand under ADR-0151.
10. The shared reverting-sortable composable is elected as its own slice after V7. Built and closed 2026-11-05 by ADR-0153.

Session 1 is T1, as the order above sets it.

Extended 2026-10-30: the maintainer elected the playground's starter-kit comments in app, resources/js and database into T5's scope (playground c98062a); point 3 still keeps the framework-default config and routes commentary out.

## Corrections (2026-10-30)

An audit of this record against source, before the trim started, refuted six of its numbers. Each is corrected in place above; this list says what changed and how it was measured.

- **Depth.** The metric is brace nesting: a code line counts when five or more `{` are open before its first token (the class body is depth 1 and a method body depth 2, so depth 5 is three levels of nesting inside a method; comments and blank lines do not count). By it, src has 583 such lines, 117 of them in `Page.php`, and `Page::actionScope` has 27, the most of any method (`Table::resolveProps` is next with 23). The survey's "19 lines" and its totals reproduce by no method; the other candidate, a line indented 20 spaces or more, gives 780 lines and 99 in `Page.php`, but it counts array and chain continuations as nesting and ranks `actionScope` fifth, so it is not used.
- **Test names.** 129 playground `it()` names carry an ADR number, not 134.
- **M2** is five classes: `src/Uploads/Rules/SignedUpload.php` is the fifth.
- **M3** is 13 sites by a token scan, not 6, listed by form in the table. A first count of 12 missed `src/Schema/Concerns/Display/RendersHtmlState.php:144@9b74bf61`, whose chain continues past a comment line between `)` and `->`; `src/Support/PurposeEncrypter.php:23@9b74bf61` is the one next-line site with constructor arguments.
- **M7** is 461 sites by reflection, not 100 to 200, so it is larger than L and moves from session 4 to a session of its own after session 5. The 461 in the order and the election above is the ADR's 2026-10-29 count; the true count then was 460 (see the M7 row). Session 7 marked 467, and session 8 turned on the PHPStan guard.
- **Foreign commit tokens.** The DocsGuard commit test keys 75 tokens of other repositories (26 renderer, 15 playground, 2 playground pull request heads, 17 Filament, 1 Filament panels, 13 bundle fingerprints, 1 unverified); of the 41 stale sibling tokens the replacing commit names, 40 were replaced (39 by subject and author date, one by a pull request head) and one, a deleted branch head, is listed as unverified.
- **Phase 2 counts (2026-11-02).** Session 4 re-counted every M item before its commit: M2 (5 classes, 13 properties), M3 (13 in src) and M4 (1 clean, 1 marginal) held; M1 is 53 shaped loops, not 50, M5 is 6 + 5 + 8, not 3 + 3 + 3, and M6 is 13 reads with 6 on lists, not about 11, each corrected in the table, with every site left out and its reason in the item's commit.
- **The M4 commit body (2026-11-03).** `7fe8bbbd`'s message names `Select::modifiedWhenResolved()`, which is no method: the clone it rewrote sits in the private `modifiedForState()`, and the public setter is `modifyWhenResolvedUsing()`. The code change is as described; only the name in the body is wrong, and history is not rewritten for it.
- **The M1 tail (2026-11-03).** `91025999`'s body left out `Operator::setting`, both `HasSavedConfigurations` finds and `CanSearchRecords`' extra targets because a typed callback could throw on a lookalike element. That reason does not hold: an untyped callback adds no runtime check and PHPStan infers its parameter from `array_find`'s `TValue`, and `Operator::settingNames()` already types the same property. Those four and `HasGlobalSearch::getGlobalSearchResultUrl` (an `array_find` then a null guard, two statements) are rewritten in session 5, `Operator::setting` with a typed callback and the other three untyped.
- **Phase 3 core (2026-11-03).** Session 5 built R1 to R7, R8 as elected and question 8, one commit each, every helper private in its own class. Measured from the function line to the closing brace, before and after: R1 `Page::actionScope` 135 to 80 (`lendPinnedRecords` 15, `visibleAlongChain` 9, `inheritRecord` 32); R2 `Page::prepareReactiveForms` 130 to 62 (`reactivePayloadScopes` 26, `reactiveFormsIn` 20, `keyedReactiveActions` 35); R3 `Form::relationshipFields` 38 to 4 (`relationshipFieldsWithin` 36, not `relationshipFieldsIn`, which `Form`'s `FindsSelectFields` trait already declares privately); R4 `ImportCsv::handle` 55 to 44 (`importRow` 20); R5 `CanSaveToRelationship::saveRelationship` 83 to 60 (`existingByKey` 16, `claimedKeys` 14, `refuseUnmatchedRows` 13); R6 `QueryBuilder::summarise` 58 to 6 (`summariseOr` 24, `summariseRule` 34); R7 `Action::resolveProps` 170 to 154 (`prefillChrome` 19; the table's 169 counts one line fewer); R8 `Table::resolveProps` 424 to 220 (`prepareForSerialization` 120, `filtersProps` 19, `filterWire` 38, `recordActionsProps` 32, `toolbarActionsProps` 12). R8's key order is proven by the raw output, not the fixtures: `BuilderParityTest` compares JSON with object keys sorted, so the unchanged fixtures cannot see a moved key; the unsorted `json_encode()` of all 225 fixture builders is byte-identical before and after. Question 8 named three private `Table` methods, and `ResolvesSelection` calls five (`searchedAndFilteredQuery`, `matchingRecordKeys`, `resolveDataSource`, `dataSourceItems`, `keyedDataSourceRows`), the same five at `6c60893a`; all five are declared abstract private. One mutation per item went red on committed work, except R6's first: the parentheses around a nested multi-group OR block below the top level (`$depth > 1`) survive a change to `$depth > 99`, so no test reached that branch; session 6 adds the red-first test.
- **R3's wording (2026-11-04).** `930b66ba`'s subject says `Form::relationshipFields` walks "not a by-reference closure", which is true of that method and stays as history. It does not mean none is left: five by-reference walks (`&$walk` with `&$found`) remain in `Form.php`, at `src/Schema/Components/Form.php:463`, `:515`, `:569`, `:603` and `:633`, and one (`&$walk`) in `src/Schema/Components/Table.php:2445`.
- **Phase 3 renderer (2026-11-05).** Session 8 built V1 to V7, one commit each (`e3219c2`, `f58e88b`, `783c613`, `f9ec9a7`, `675f81f`, `2e366c6`, `dcc8952`), each a D2 refactor with the vitest, vue-tsc and eslint counts unchanged. The V rows above name destinations only; what each moves is the 2026-10-29 renderer survey's extraction table, which is the rows' spec. That survey is the output of a read-only agent on 2026-10-29 and is not in any repository; its IDs carry a `survey-` prefix here because they collide with this record's own row IDs. V1 is survey-T1 less `ariaSort`, which reads the sort state and stays. V2 is survey-G1. V3 is survey-R1: the icon and label maps plus `TABLE_TOOLS`, `GRID_PRESETS` and `BREAKPOINT_LABELS`. V4 is survey-U1, survey-R2, survey-T6, survey-T2, survey-F1 and survey-F2. V5 is survey-U2 and survey-R5. V6 is survey-E2 then survey-E1. V7 is survey-T3, survey-T4, survey-T5, survey-F3 and survey-F4. The survey's other proposals (survey-R3, survey-R4, survey-R6, survey-U3 to survey-U5, survey-F5 to survey-F7, survey-T7, survey-T8, survey-E3 and survey-G2) were not elected and were not built.
- **Where the build departs from the survey (2026-11-05).** survey-F1's walks return a new Map or Set rather than filling one passed in, in the same insertion order. survey-F3 leaves `saveTriggerFor` in the form beside `liveTriggerFor`, whose shared doc covers both. survey-T4 leaves `bodyRef` a binding of the table and passes it in, since vue-tsc counts a destructured ref named only by a template string ref as unused. survey-E1 runs the select setup (async options, the combobox, the option watches) only in select cells, where it used to run in every editable cell; pair routing is unchanged, since the token registry is global. survey-F4 writes the submit path's `dropQueued` through a setter.
- **V5's regression (2026-11-05).** V5 moved the columns panel's six choices into the panel and mounted it under `KeepAlive`, which sat inside the panels wrapper's `v-if`, so closing the panel discarded the cache and a half-made choice reset to the defaults; before V5 the choices lived in the editor and survived. An independent review of the V commits found it, no test did. `9f134e0` restores it: the editor holds the choices as one draft, the panel works on its own refs seeded from it and synced back by a synchronous watch (a `defineModel` binding lags until the parent re-renders, which broke the preset and clamp handlers in the browser suite on a first attempt), and a new test fails at `dcc8952` and passes before V5 and after the fix.
- **V1 to V7 measured (2026-11-05).** A mutation went red on committed work for every item. The moved toolbar data (V3), the column refocus and the row step (V7) are reached only by the browser suite, where their mutations went red. Three mutations survive at the parent commit as well, so the moves did not open them: the editable select committing its empty sentinel raw, the create url without the row key substituted, and the defer hold releasing without a send when nothing could be asked; session 9 adds a red-first test for each. A fourth, the select not clearing its submit extras on release, is struck: it is an equivalent mutant, since `../oriel-vue3/src/components/OrielSelect.vue:407-409` runs only before the reassignment at `:383` or on unmount after the field unregisters, so no observable state differs. Line counts from `674f08f` to `9f134e0`: `OrielTable.vue` 2,218 to 1,581, `OrielForm.vue` 1,959 to 1,437, `OrielRichEditor.vue` 1,426 to 1,084, `OrielFileUpload.vue` 1,059 to 827, `table/OrielTableEditableCell.vue` 980 to 247, `OrielSelect.vue` 816 to 772 and `lib/gridClasses.ts` 915 to 379. The renderer citations in these docs were remapped once over the range in `b564062d`, and the DocsGuard commit test lists the nine renderer commits named here (35 renderer tokens, 85 in all at `49170823`). The remap reaches only citations rooted at `../oriel-vue3/`, so bare ones whose line moved over the range were left: two in standing docs, `security-audit.md:74` and `gap-to-one.md:413`, fixed by hand in session 9 (the first rooted at HEAD, the second pinned at the renderer head of the day core `e08cbbc0` wrote it); one more in a standing doc, `gap-to-one.md:162` (`OrielTable.vue:335`, a 2026-09-15 row); and fifteen in dated records, kept as records: ADR-0071:192, ADR-0077:127, ADR-0083:69, ADR-0084:54, ADR-0087:25, ADR-0099:87, :101, :110, :127, :132 and :264, ADR-0102:26, ADR-0103:27, ADR-0151:59 and the ADR index at line 1002.
