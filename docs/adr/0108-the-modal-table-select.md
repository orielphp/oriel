# ADR-0108: The modal table select, and a relation manager's own options route

Status: accepted

Date: 2026-09-26

## Context

ADR-0106 held ModalTableSelect at L and carried it unbuilt with two named design questions: how a modal's submit sets the value of the field that opened it (a dedicated Effect member or an event-name convention), and whether the field composes Select, an Action and a Table or is a new node. This session opened on those two questions, re-derived at the fresh v5 clone, and built what the verdicts elected. It carried one rider: ADR-0107 D6 left a relation manager's own form with no options route, so `getSearchResultsUsing()` stayed refused there.

## Research decay: Filament v5, re-verified

At v5.8.4 (`168ecae`, still the latest stable tag on 2026-09-26 by `git ls-remote`, fresh clone):

- `ModalTableSelect` is 993 lines and `extends Field` (`packages/forms/src/Components/ModalTableSelect.php:34`). Its modal is the field's own: `setUp()` registers `getSelectAction()` on the field (`:79-81`), and that action's `->action()` sets the field's own state (`:119`). Nothing is saved until the form is. The action is a slide-over headed by the field label with a "Select" submit, a PencilSquare icon after the label, a link while empty or multiple and an icon button once filled (`:108-134`).
- The table is a Livewire component mounted with the modal (`TableSelect/Livewire/TableSelectLivewireComponent.php`). It applies the configuration class's static `configure()` (`:74`), then strips header, record, toolbar and empty state actions, makes the table selectable at a cap of one in single mode, keeps the selection across filtering and never persists it to the session (`:78-90`), and replaces the query with the relationship's (`:92-128`). `WithoutUrlPagination` keeps its state out of the URL.
- The relationship lifecycle is the field's own: fill for BelongsTo, BelongsToMany, HasMany, HasOne, HasOneOrManyThrough and BelongsToThrough (`:429-579`), save by `associate()` for BelongsTo with a guard for a new record whose key is already set, by sync with pivot data for BelongsToMany, by rewriting other records' foreign keys for HasOne and HasMany, and a no-op for the through types (`:581-686`).
- Validation derives its values from the relationship query with `modifyQueryUsing` applied (`:818-837`); v5's docs call the table's own narrowing "presentational" and the relationship query the security boundary (`packages/forms/docs/03-select.md`, the danger aside under table arguments). v5's tests pin it as "scope enforcement" (`filament/tests/src/Forms/Components/ModalTableSelectTest.php:242-283`).
- At a cap of one v5 still draws the row checkbox, draws no select-page checkbox and no selection indicator (`packages/tables/resources/views/index.blade.php:787, :934, :1272-1287`), and a tick replaces the selection (`packages/tables/resources/js/components/table.js:144-147`).
- A non-confirmation modal defaults to width `4xl` (`packages/actions/src/Concerns/CanOpenModal.php:672`).
- `BelongsToThrough` is `staudenmeir/belongs-to-through`, required only by the monorepo's own root `composer.json`, never by a package.

## Premises that failed at source

- ADR-0106 said the field would share Select's relationship machinery. Oriel's `Select::relationship()` only supplies options: it has no fill and no save, and no Oriel field saves a relationship. v5's Select and CheckboxList both sync a BelongsToMany (`Select.php:964, :1430`; `CheckboxList.php:291, :376`), so the two parity rows that read `full` rested on a seam v5 owns and Oriel did not (standing rule 10). Both are corrected to `partial`.
- ADR-0106 said the consumer had "one live screen" of this shape. A read of the consumer found none exact: one single pick saved by its own request from a dropdown rather than a table, and one multiple pick with a search and six filters that writes into no form.
- The map's falsifier, "if Select's relationship machinery cannot resolve a label for a known key without a search round trip, composition collapses", does not fire: `Select::resolveSelectedOptions()` labels every current key at serialization with zero fetches (`src/Schema/Components/Fields/Select.php:615-657`). A key picked in the modal is new and nothing labelled it, which the row label below answers.
- `useOrielSelection` claimed v5 draws no checkbox at a cap of one. It does; what v5 does is replace the selection on each tick, which Oriel did not, so a reader could tick two rows at `maxSelectableRecords(1)`.

## Decisions

The checkpoint ran two rounds. Round one put the two filed questions and two the re-derivation surfaced; round two restated the sub-question the Q2 verdict left open and put the split Q3 made necessary.

### D1: the field owns its modal (verdict: "Field owns its modal (Recommended)")

Neither an Effect member nor an event: the slide-over is drawn by the field's own adapter, and "Select" writes the field's own state in the browser, which is v5's structure. No new route, request or addressing scheme exists, so no new CSRF-bearing path either. The slide-over is drawn inside the field's component tree rather than on the shared modal stack, whose entries hold a snapshot of the node taken at open: a table state visit updates the page's props, and only a modal drawn from those props sees the update. The same tree carries the page's deferred-loading registry to the table.

### D2: composition (verdict: "Compose Select + Action + Table"), against the recommendation

No new node type. `ModalTableSelect` serializes as a `select` node carrying one `action` in a `select-action` slot, the action's `modal-content` holding an ordinary `table`. The renderer composes what it has: OrielSelect's frame and label cache, the vendored sheet and dialog behind the action's chrome, and OrielTable. The table rides the existing table wire with one addition, a sixth reserved row key `_label` carrying each row's option label, set only on a picker's table, so a new pick is labelled with no round trip. The initial value is labelled on the server as Select labels its own.

### D3: the collapsed state (verdict: "Value display + trigger (Recommended)")

The composed select draws no dropdown: the value's text, or a badge under `badge()`, else the placeholder, with v5's link while empty and pencil button once filled, and no trigger while disabled. The group is named by the visible label (`aria-labelledby`) and the label points at no control.

### D4: relationship types (verdict: "All of v5's types") and the split (verdict: "Single mode whole now (Recommended)")

All of v5's types pushed the build past L, so it split along the brief's own ladder. Single mode shipped whole:

- A BelongsTo named for its foreign key rides the record's attributes. One named otherwise is filled from the relation and associated after the record saves, keeping v5's guard for a new record whose key is already set.
- A HasOne is filled from its child and re-parented after the record saves: every in-scope child is released, then the picked one claimed. A MorphOne is saved the same way, past v5 (D7).
- A HasOneThrough, and a BelongsToThrough when that package is installed, is filled and never written, as v5's are read-only.

Multiple mode carries at M-L with its verdict: BelongsToMany with `pivotData()`, HasMany and HasManyThrough, and the members that only mean something there (`getOptionLabelsUsing()`, `minItems()`, `maxItems()`, `pivotData()`, `ignoreRelatedRecords()`). `multiple()` is refused by name until then.

### D5: the query is the scope (verdict: "Derive from the query (Recommended)")

One query: the relationship's related-model query with `modifyQueryUsing` applied, or the configured table's own query without a relationship. It feeds the table, labels the value, validates the submitted key (a rule that fails as `in` does) and bounds the HasOne writes, so the table never offers a record validation refuses. This departs from Select's recorded stance that an async select never creates trust, because this field's option set is a query the server can re-derive.

### D6: defaults stated in the checkpoint, none contested

- The picker's table is deferred: its records load when the slide-over opens, through ADR-0099's follow-up.
- Its state visits carry the table's own parameters and pass `preserveUrl` and `replace`, so the address bar and the history never move, as v5's picker keeps no URL state.
- Its saved views, actions and record URL are stripped, as v5 strips them from the same shared configuration class.
- `tableArguments()` reaches `configure()` through the new `Table::arguments()`; a closure sees the record but no other field, since the table's requests carry no form state.
- A picker inside an action modal, a repeater item, a builder block or an option form is refused: those are drawn from a node no page visit redraws. One inside a deferred container or region is refused, since its table would wait for that follow-up first. One saving through its relation inside a relation container is refused, since the container writes only the related record's attributes.
- The cap-of-one defects are fixed for every table, red first.

### D7: departures from v5, each deliberate

- The table's query carries the field's `modifyQueryUsing`; v5's table ignores it, so v5 can offer a record its own validation refuses.
- A BelongsTo to a custom owner key keys the table's rows by that key; v5's rows carry the primary key, which it then writes into the foreign key.
- A HasOne is read and written by the related model's key; v5 uses the parent's local key name, which is right only when both are `id`.
- A MorphOne is filled and saved, its claim writing the morph type with the key, an Oriel extension: v5 accepts a MorphOne and never saves it, since its save branch tests HasOne and HasMany (`ModalTableSelect.php:588`) and a MorphOne is neither.
- A HasOneThrough in single mode fills a scalar; v5's through branch fills a list into a single field.
- A MorphTo, a nested relationship name, a dotted field name and `tableSelect()` are refused by name. v5 accepts the first two and breaks on them; the third modifies a TableSelect component Oriel has no equivalent of, since its members are this field's own.
- A select action setting chrome the slide-over does not draw, or a URL, an action, a confirmation or a form save, is refused rather than ignored.

### D8: the manager's options route (the rider)

`RelationManager::routes()` registers `GET {record}/{relation}/options/{field}` beside the mutations, named `{slug}.{relation}.options`, and `getTable()` points the table's action selects at it; the table re-injects at serialization, so a create or edit modal added after `getTable()` is covered too. The parent resolves through the resource and a `?row=` child through the parent, so another parent's child and a forged key are 404s. A row action declared in `table()` keeps its gate: the row resolves through the table's query and a row the action is hidden for is a 404, the path the resource options route takes, now shared as `Table::searchRowOptions()`. An action key `table()` does not declare falls to the manager's form under Edit, whose authority is the same parent-scoped child the update route accepts.

## Found beside the member

- `Table::modifyQueryUsing()` is a v5 member no parity row inventoried (`packages/tables/src/Table/Concerns/HasQuery.php:36`, used throughout v5's resource docs). It is filed as its own `missing` row. Without it a configuration cannot narrow the picker's table by its arguments, v5's own `tableArguments()` example.
- At a cap of one Oriel drew the select-page checkbox, which ticked the whole page, and a selection banner v5 draws nowhere. Both fixed with the replace-on-tick fix.

## Adversarial review

One review ran on the picker's selection and write path and on the rider's route, confirming each finding by a probe it ran. Ten findings, all fixed red first and each fix killed by a named mutant:

1. **Blocker.** A resource's create and update built their save-side forms without `model()`, so a form holding a relationship picker threw on every save (a 500 the demo, which calls `model()` itself, could not see). Both now carry the resource's model, and a manager's store and update the related model.
2. **Major.** `modifyQueryUsing` was applied ungrouped, so an `orWhere` in it bound looser than the key and parent constraints: a forged key passed validation, the release nulled another parent's child and the claim took a record nobody picked. It is now a global scope, which Eloquent groups apart from the constraints around it. v5 applies it ungrouped, so its writes carry the same widening.
3. **Major.** Both options routes answered a select inside a hidden action through the table fallback, which walked every action's schema. A table's action selects are now the visible actions' only, through groups. The resource route carried this before the session.
4. **Major.** A manager learned its resource from a map `routes()` filled, which a route cache never runs, so the parent page would 500 in production only. It now reads the manager's route from the route collection, first registration winning.
5. **Major.** `saveRelationships()` wrote a disabled, hidden or `dehydrated(false)` picker, re-parenting another parent's child from a posted value. Only a picker the form offers writes now, as v5 saves neither. Found beside it and filed separately: a disabled field's posted value still reaches `validated()` on resource writes, where v5's `disabled()` also stops the save.
6. **Minor.** A dotted picker name stored the key where its relation never reads it; it is refused.
7. **Minor.** The records claimed v5 writes a MorphOne's key alone. v5 never saves a MorphOne picker, so Oriel's save is an extension (D7 corrected).
8. **Minor.** The picker's table forgot its parameters on reopen, since they lived in state the slide-over unmounts. They now live on the field, forgotten when the page redraws the table for anything but its own visit.
9. **Minor.** Parameters already in the address bar were repeated on every visit. Until the table has visited they seed its state; after, the field's replace them.
10. **Minor.** A picker inside a deferred container or region was refused with a message naming a `deferLoading()` call the author cannot drop; the refusal now names the picker.

What held under probing: every forged value shape (arrays, nested arrays, booleans, decimals, a 5000-digit string, a trashed key); Precognition on the demo route validating without writing; a hidden picker's table staying withheld on the follow-up; re-parenting within an unwidened scope, an absent key keeping the child and `null` releasing it; the placement refusals under a Wizard in an action, a `simple()` repeater and an option form; a sibling table's visit carrying no picker parameter; a pick writing only the row key; the cap-of-one changes leaving bulk actions in the toolbar.

## Verification

- Final whole-run green bar: core 4148 tests (up 54 on the session's 4094), PHPStan clean, Pint clean; renderer 1950 tests and 1 skipped (up 15 on 1935), typecheck, lint and build clean; playground 583 tests (up 4 on 579) with Pint, Prettier, PHPStan, vue-tsc and ESLint clean; the browser suite whole, 854 tests with 848 passing and 6 skipped in both light and dark (up 7), the axe gate's verifier reporting its 7 documented exceptions all still matching over 397 scans in each mode.
- Fixtures: two additions, `nodes/select-modal-table.json` (the page's first render, the table withheld) and `nodes/select-modal-table-filled.json` (filled, badged, the table loaded with its row labels), both generated from the server's actual output and validated against the protocol schema; no existing fixture or the protocol schema changed.
- Mutation checks, each named in advance and applied by line number from a file backup against committed work: four on the rider, two on the cap-of-one fix, eight on the picker's core, four on its renderer, eight on the review's core fixes and four on its renderer fixes, all killed. The detached-visit options were also proven through the browser: the compiled literal counted 1, then 0 under the mutant in both the renderer's dist and the playground's bundle, with the browser test failing, then 1 again and passing.
- Transport: the picker's table visits are GETs and the pick rides the form's own submit, so no new CSRF-bearing path exists. The whole flow was still clicked through on the live site against its real middleware: the table's follow-up and its paging left the address bar and the history unchanged, the save answered 200 with the picked key and wrote it, and the row was restored exactly afterwards, `updated_at` included, and re-read.
- Visual review in both modes on the live site: the collapsed field, the slide-over at v5's width with its table, pager and footer, and the ticked row's inset bar. It found one demo defect, a status filter offering a status no project carries, fixed.

## Consequences

The board gains the ModalTableSelect row at `partial`, the RelationManagers row loses its options-route residue, Select relationship() and CheckboxList move to `partial` on the save they never had, and a `Table::modifyQueryUsing()` row is filed. Multiple mode is the member's remainder, carried at M-L with its verdict.

## Amendment 2026-09-27 (ADR-0109): multiple mode, and a latent edit-page defect

Multiple mode shipped on the relationship sync ADR-0109 builds for three fields, so D4's carried remainder is closed: BelongsToMany with `pivotData()`, HasMany and HasManyThrough, `getOptionLabelsUsing()`, `minItems()`, `maxItems()` and `ignoreRelatedRecords()`, and `multiple()` is no longer refused. A single picker now accepts a BelongsToMany, synced to the one record it holds, as v5's does. Found by execution: the resource edit page read the form's relations before it gave the form its model, so an edit page carrying a relationship picker threw; this record's tests saved through the resource and never rendered its edit page. The page now sets the model first. The review's finding 5 described a disabled field's posted value reaching `validated()`; ADR-0109 D0 fixed it.

## Amendment (ADR-0120): table query scopes are built

The filed `Table::modifyQueryUsing()` is built at M. Its falsifier, that every path already routes through one builder accessor, did not fire: the query was read at seven sites, now behind `scopedQuery()`. The grouped scope this record introduced for the picker (and ADR-0109 corrected) is one shared helper, `Schema/Support/GroupedScope.php`, which the table and the relationship fields both call. The table applies it eagerly to its own clone.

## Amendment (2026-12-22): the picker inside a repeater item or builder block

The refusal for items and blocks is lifted. Every row draws one table, keyed by the list, the field and the block (`items-product-table-select`), never by the row. The table's requests are `GET` state visits that carry no form state, so no table can differ between rows, and a per-row key would ask the server to build a table for a row that exists only in the browser. The template field is told the loaded set and every row's clone answers to it. The envelope counts identical copies of a picker table once. A `tableArguments()` closure and `ignoreRelatedRecords()` are refused inside a row because they would need a table per row. The option form stays refused. The renderer draws the slide-over from the page's current table of that id, since a row holds the node it was drawn from. The slide-over covers the list, so only the server or a script can move or drop the row beneath it: a moved row keeps its picker and takes the pick, a dropped row closes the picker and writes nothing.

## Amendment (2026-12-22): one table per row

The amendment above is superseded. A picker in a row posts for its own table (ADR-0103, amendment 2026-12-22), so `tableArguments()` closures, `ignoreRelatedRecords()` and `modifyQueryUsing` read the row, and the option form refusal is lifted. Validation reads the same per-row scope. The new non-visit call is `sendJson` in the field (ADR-0035 Part B): a failed request shows its message and keeps the last table, a stale answer is dropped by sequence, and each opening asks afresh. A page without an options route cannot serve a row's table and throws.

