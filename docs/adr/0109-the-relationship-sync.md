# ADR-0109: The relationship sync, and the disabled field's write boundary

Status: accepted

Date: 2026-09-27

## Context

ADR-0108 shipped ModalTableSelect's single mode and carried its multiple mode at M-L with the verdict "All of v5's types". Its rule-10 correction moved Select relationship() and CheckboxList from `full` to `partial`, because v5 saves both through a BelongsToMany and Oriel's supplied options only. Its review filed one pre-existing, security-flavoured defect: a disabled field's posted value reached `validated()` on resource writes. This session took that defect first, red first, and then built one sync machinery with three consumers: the multiple picker, Select's save half and CheckboxList's relationship().

## Research decay: Filament v5, re-verified

v5.9.0 (`222ece3`) is the latest stable tag on 2026-09-27 by `git ls-remote`, replacing ADR-0108's v5.8.4 (`168ecae`). A fresh clone was diffed per path and against the whole tree: 186 files changed across the tag window, and none of `Select.php`, `CheckboxList.php`, `ModalTableSelect.php`, `TableSelect.php` or the disabled and dehydration concerns this record rests on. The one schema change touching state, `HasState.php:520-525`, gates a partial hydration's relationship reload behind a container flag and moves nothing here. The window's new capabilities are recorded for inventory, not built: full-width ToggleButtons and their button size, a customizable filter reset action, nested action parent data, Builder block picker search, the rich editor's block controls, strict hierarchical breadcrumbs, import and export testing helpers, content fakers, a CSP nonce for scripts, table content render hooks and configurable pagination keys.

At v5.9.0:

- `disabled()` makes a field unsaved (`packages/schemas/src/Components/Concerns/CanBeDisabled.php:25`), and `isDehydrated()` falls back to that (`HasState.php:777-786`: the explicit `dehydrated()` value, else `isSaved()`). A relationship save skips a disabled field unless `saveRelationshipsWhenDisabled()`, and a hidden one unless `saveRelationshipsWhenHidden()` (`BelongsToModel.php:43-58`). v5 still validates a disabled field (`isValidatedWhenNotDehydrated()` defaults true).
- Select's `relationship(name, titleAttribute, modifyQueryUsing, ignoreRecord)` (`packages/forms/src/Components/Select.php:790`) wires the options, the search, the labels, the fill (`:1180`) and the save (`:1333`): a HasOne or HasMany rewrites foreign keys, a BelongsTo is associated behind a guard for a new record whose key is already set, the through types are read-only, and a BelongsToMany detaches the in-scope records the value dropped and then syncs with `detaching: false`, through `syncWithPivotValues()` when `pivotData()` is set (`:1436`). Validation derives from the label query (`:1742`).
- CheckboxList's `relationship()` (`CheckboxList.php:188`) accepts a BelongsToMany only (`:465`), orders by the title attribute unless the query orders (`:258`), reads labels and descriptions off each record, fills (`:300`) and saves (`:344`) as Select's BelongsToMany branch does. Its `gridDirection()` defaults to Column (`:542`), and `descriptions()` comes from `HasDescriptions`.
- ModalTableSelect's `multiple()` (`ModalTableSelect.php:184`) shares Select's fill and save (`:429`, `:581`), badges by default, and passes `maxItems()` to its table as the selection cap. `ignoreRelatedRecords()` lives on TableSelect (`TableSelect.php:65`) and leaves a BelongsToMany's attached records out through a `whereNotExists` over the pivot (`TableSelect/Livewire/TableSelectLivewireComponent.php:103-129`). With deselect tracking off, the table's "Select all" fetches every selectable key into the selection (`packages/tables/resources/js/components/table.js:201`). The picker's `$ignoreRecord` parameter is accepted and never read.

## Decisions

The checkpoint ran two rounds: three decisions, then the one sub-question the third verdict left open.

### D0: the write boundary (red first, the filed chip superseded)

The crafted-post repro was the red test: a resource update carrying a disabled field's value wrote it, a relation container's disabled field included. One seam now decides it, `Field::isDehydrated()`, read by the rule walk, the trust scan, the non-navigating save and the relationship walk:

| The field | Its own rules | In `validated()` | Written to attributes | Written through its relationship |
| --- | --- | --- | --- | --- |
| hidden, or under a hidden container | skipped (`exclude`) | no | no | no |
| `dehydrated(false)` | skipped (`exclude`) | no | no | no |
| `disabled()` | skipped (`exclude`) | no | no | no |
| `disabled()->dehydrated()` | run | yes | yes | no, as v5 saves it only under `saveRelationshipsWhenDisabled()` |

`dehydrated()` is unset by default and follows `disabled()`, v5's own mechanism. MorphToSelect's key calls `dehydrated()` so clearing the type still clears the key; with no options only null passes. Divergence: a disabled field is excluded rather than validated, since its posted value is the browser's and a rule on it would judge a value that is thrown away. The chip ADR-0108 filed is superseded by this decision.

### D1: one machinery, three consumers

`InteractsWithRelationship` holds the lifecycle ModalTableSelect had alone: the relation resolved and gated by what the field holds, v5's fill and save per relation type, and one query. That query is the relation's own without its parent constraint, as v5's `RelationshipJoiner::prepareQueryForNoConstraints()` reads it, so the relation's declared wheres narrow the candidates; a BelongsToMany's pivot join and pivot wheres are sliced out with their bindings, since a candidate need not be attached. `modifyQueryUsing` is applied as a global scope whose wheres are rewrapped as one AND group, because Eloquent's own scope grouping nests a slice only when it holds an OR and gives the group the first where's boolean, which let a leading `orWhere` or a raw OR widen the constraints around it. That query labels the values, validates them (`InQuery`, which checks a list whole in chunks and refuses a list on a single field), and bounds every write again: the fill, the current set a sync detaches from, the attach set, the release and the claim. Select, CheckboxList and ModalTableSelect implement `CanSaveThroughRelationship`, and `Form::relationshipFields()` walks them for the fill and the save. A relationship fill runs with the record in its closures' context, which it did not have.

The nearest shipped sync, ADR-0047's attach and detach, is not reused as the write. Those are one-record mutations on a relation manager's own routes, each authorized and validated alone; a field owns a whole set and saves it as a difference from what the record holds. Its exclusion subquery is reused, for `ignoreRelatedRecords()`, because it is morph-safe and legal on a self-referencing relation.

### D2: every relationship Select validates against its query (verdict: "Every relationship Select (Recommended)")

BREAKING, narrowly: a relationship Select derived no membership rule before, so a composed FormRequest that posted a value outside the relationship's query now gets a 422. A foreign-key Select is checked too, closing a forged or out-of-scope key there. `ownRules()` still wins per key. `ignoreRecord` bounds validation as well as the options, where v5's label query ignores it.

### D3: a multiple picker offers page select only (verdict: "Page select only (Recommended)")

Oriel's select-all-matching is a server-resolved mode, every record except an exclude list, which a field's value, a list of keys with labels, cannot hold. The picker's table keeps its select-page checkbox and its selection count and draws no "Select all" offer. Divergence from v5, which fetches every selectable key.

### D4: the CheckboxList tail (verdict: "Build them now") and its flow (verdict: "v5's Column default (Recommended)")

`descriptions()`, `getOptionDescriptionFromRecordUsing()` and `gridDirection()` ship beside `relationship()`, so the row can reach `full`. BREAKING, visual only: `columns()` now flows down each column by default, as v5's does, and `gridDirection('row')` restores the old layout. No wire key moves for a list that sets nothing. A description is linked to its checkbox by `aria-describedby`, which Radio's does not do.

### D5: what each field holds

- Select and ModalTableSelect, single: BelongsTo (associated when not named for its foreign key), HasOne and MorphOne (claimed), BelongsToMany (synced to one record, as v5), and the through types (read-only). Multiple: BelongsToMany and MorphToMany (synced), HasMany and MorphMany (re-parented), HasManyThrough (read-only). Each refuses the other shape by name, and a MorphTo.
- CheckboxList: a BelongsToMany only, as v5's.
- Select gains v5's nullable name and title, `ignoreRecord`, `pivotData()` and `getOptionLabelFromRecordUsing()`; a searchable select labelled by the closure alone must name its search columns.
- The picker gains `multiple()`, `minItems()`, `maxItems()`, `getOptionLabelsUsing()` and `ignoreRelatedRecords()`, the last on the field because Oriel has no TableSelect. The multiple-only members are refused on a single picker, and `ignoreRelatedRecords()` off a BelongsToMany, where v5 ignores both.

### D6: interplay, stated

- ADR-0104's containers write the related record's attributes and nothing else, so a field saving through its own relation is refused inside one; a foreign-key Select there is fine.
- ADR-0067's relationship repeater saves each row's own attributes. Relationship fields inside repeater items and builder blocks were already unsupported, since rows carry no model to resolve against, and stay so.
- Soft deletes: a trashed related record is outside the query, so it is neither filled nor detached nor attachable; it stays attached, as in v5.
- The record scope: `modifyQueryUsing` and `pivotData()` receive the form's `$record` on the fill and on the save; the label and description closures receive the related record as `$record`, as in v5.

### D7: departures from v5

- `modifyQueryUsing` is grouped in every query, including the writes; v5 applies it ungrouped, so an `orWhere` in it widens v5's release and claim.
- A row a sync adds carries the relation's pivot equalities, so a `wherePivot()` relation does not duplicate its rows as v5's does; a pivot constraint no row can be written to satisfy is refused.
- A disabled sibling a closure reads through `$get` is the record's value on an edit, as v5 keeps it server side; Oriel reads it from the record because the posted value is the browser's.
- A MorphMany is re-parented with its morph type, an Oriel extension like ADR-0108's MorphOne.
- A disabled field is excluded rather than validated.
- `ignoreRecord` bounds validation; the picker does not reproduce v5's inert `$ignoreRecord`.
- A multiple picker offers no select-all-matching.
- A nested relationship name is refused on all three fields, as on the picker.

## Found by execution

- An edit page read the form's relations before the form had its model, so a resource with a relationship picker threw on its edit page. The picker's test saved through the resource and never rendered it. Pre-existing since ADR-0108; the page now gives the form its model first.
- A relationship fill ran with no record in its closures, so a `modifyQueryUsing` reading `$record` saw null.
- CheckboxList read the query's ordering before its scope had run, so a `modifyQueryUsing` that ordered was overridden by the title order.
- A relationship CheckboxList with no related records yet refused its own `searchable()` and `bulkToggleable()`, a guard meant for a static list with no options.
- Two mutants survived the first test pass and each became a test: the HasMany claim unbounded by the scope, and CheckboxList's title ordering (the seed's names sorted as its ids did). A test meant to pin the grouped scope used a trashed record as the widening vector, which Laravel's own scope grouping already neutralises, so it could not see ungrouping; two tests aimed at the relation's own constraints replaced it as the guard.

## Adversarial review

One review ran on the sync and write path in three lenses (the write boundary, scope and tenancy, the wire and transport), each confirming a finding only by a probe it ran and listing what held. Twelve findings, every one reproduced red by a test written before its fix and each fix killed by a named mutant:

1. **Blocker.** A relation manager's edit prefill built its form without a model, so any relationship Select or CheckboxList in its `form()` threw and the edit modal could not open. The session's wider walk exposed it; the prefill now gives the form the child's class.
2. **Major.** A leading `orWhere` or a raw OR in `modifyQueryUsing` widened every query, cross-parent writes included: Eloquent groups a scope's wheres only when they hold an OR, under the first where's boolean. The scope's wheres are now rewrapped as one AND group. The session's own test used `where()->orWhere()`, which Eloquent does group.
3. **Major.** The candidate query dropped the relation's own `where()`, so a field attached or claimed records its relation could never show or detach. It now reads the relation without its parent constraint.
4. **Major, pre-existing for the picker.** A scope reading a disabled sibling through `$get` saw the literal default on submit, so a key the reader was never offered passed and was synced, or every legitimate key was refused. Validation and the save now read the record's value.
5. **Major, pre-existing.** A non-navigating save handed back hidden, conditionally hidden and row-level disabled values straight from the request. It now drops every path the reader may not write, judged from the posted state as validation judges it.
6. **Major.** A dotted name on a field saving through its relation was mass-assigned into the attribute its first segment names while the relation was never synced. Refused.
7. **Minor.** `ignoreRecord` bounded validation but not the writes. The writes now read the same query.
8. **Minor.** A `wherePivot()` relation duplicated its rows on every save, since the attach did not write the constraint. The sync now writes pivot equalities, and refuses another pivot constraint.
9. **Minor, pre-existing, widened.** A manager modal drawing a sync field its `form()` does not declare was not refused, as a relation container's field is. Refused now.
10. **Minor.** A through relation's joined middle table overwrote the far record's columns in a record-labelled option list. The query now selects the far table.
11. **Minor.** Two of the session's tests were weaker than their names: the grouped-scope test used a widening Laravel neutralises, and a CheckboxList test's seed ordered by id as by name. Both were replaced before the review; the review's probes found the shapes they missed.
12. **Minor.** A mutant on a fix of finding 10 survived: qualifying the pluck key was redundant once the far table is selected, so it was deleted.

What held under probing: every forged value shape (nested, associative, `'01'`, `'1.0'`, `'1e0'`, booleans, 40001 keys over JSON answered 422 with no parameter error, a 1291-key sync and clear); every field state (disabled, hidden, `dehydrated(false)`, `disabledOn()`, `hiddenOn()`, `visible()` false); Precognition validate-only writing nothing on a resource and on both demo routes; a relation manager's store and update refusing an out-of-scope key; sync fields in a repeater item, a builder block or a relation container refused loudly; a MorphMany release confined to its own type; `pivotData()` confined to its parent; every client selection shape, `mode: all` with an exclude list included, refused by validation; no `v-html` in any changed component; no existing fixture changed; `gridDirection` absent from the wire for a list that sets nothing; CSRF on the demo routes; nothing new built at boot, so a cached route file answers as a fresh boot does. Unconfirmed and recorded: a detach over more than the database's parameter limit of in-scope rows, driven by the database rather than the request; a relationship Select whose `getSearchResultsUsing()` offers keys outside its relationship query, which validation then refuses, as v5 validates through its label query; an application FormRequest composing a manager's `relationshipForm()` must call `->model()`; a relation container inside a table action receives the table's model rather than the related one, as `actionSchemaSelects()` did before this session.

## Verification

- Final whole-run green bar: core 4214 tests (up 66 on the session's 4148), PHPStan clean, Pint clean; renderer 1958 tests and 1 skipped (up 8 on 1950), typecheck, lint and build clean, its two lint warnings pre-existing in `OrielImage.vue`; playground 587 tests (up 4 on 583) with Pint, Prettier, PHPStan, vue-tsc and ESLint clean; the browser suite whole, 860 tests with 854 passing and 6 skipped in both light and dark (up 6), the axe gate's verifier reporting its 7 documented exceptions all still matching over 401 scans in each mode.
- Fixtures: two additions, `nodes/select-modal-table-multiple.json` and `nodes/checkbox-list-relationship.json`, generated from the server's actual output with the dump's formatting first checked byte for byte against an existing fixture regenerated from its builder; no existing fixture or the protocol schema changed.
- Mutation checks, each named in advance and applied by line number from a file backup against committed work: five on the write boundary; twenty-three on the machinery, of which two survived their first pass and became tests (the HasMany claim's bound and the title ordering) and one first ran degenerate on a shell quote and was rerun; fourteen on the review's fixes, of which one survived and its code was deleted as redundant; five on the renderer, two of them through the browser with both builds rebuilt, the served literal `columnGap` counting 1, then 0 under the mutant in the renderer's dist and the playground's bundle with the browser test failing, then 1 again and passing.
- Rule 6, live: a sync is a CSRF-bearing write that deletes pivot rows, so each shipped save path was clicked on the live site against its real middleware, every POST carrying its `X-XSRF-TOKEN` and answering 200. The multiple picker saved three people picked across two pages, each row's role written as `viewer`; the relationship checkbox list attached two labels; the task's labels select added one beside the label it held, whose note survived. Each pivot table was re-read after the write and restored through the same forms, then re-read again: the second project's collaborator and label rows empty as before, the task's one label row intact with its id and note, the table totals as before. The tables' autoincrement counters moved; nothing else did.
- Visual review in light, dark and at 390 pixels on the live site: the badged collaborators with their link trigger, the open picker with its selection count and select-page checkbox and no select-all offer, the labels flowing down two columns with their descriptions, the chips select. No defect found.

## Consequences

The board moves Select relationship() and CheckboxList from `partial` to `full` and keeps ModalTableSelect `partial`, now for its placement alone, re-sized M-L to L in the gap map. 257 rows: 171 full, 12 partial, 7 missing, 24 rejected, 18 settled, 25 oriel-only. The map holds 19 rows, and its truncated-cell ceiling falls from 8 to 7 with one cell rewritten whole.
