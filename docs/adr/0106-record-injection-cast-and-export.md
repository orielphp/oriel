# ADR-0106: `$record` in schema closures, the numeric cast, and export

Status: accepted

Date: 2026-09-26

## Context

Position 9 of the 1.0 gap sequence (`docs/gap-to-one.md`), the large singletons: import and export, ModalTableSelect, FusedGroup, CodeEditor, RichEditor's extension seam, and nested resources, each filed at L. Two riders led the session. The first was the closure-injection row's one priced member, `$record` in form and modal closures, in two halves: the page's record (S) and a table row's record in its row action's modal (M). The second was the numeric-string cast filed by ADR-0105 as its F7: `"1e2"` passes `numeric` and reached `validated()` as a string.

All six member cells had been truncated mid-sentence, so each member was re-derived at source before any was built, against current v5, Oriel at HEAD, and the consumer's code (read only).

## Research decay: Filament v5, re-verified

Current stable is **v5.8.4**, commit `168ecae`, cloned fresh on 2026-09-26.

- **Closure injection.** `packages/schemas/src/Components/Component.php:82-95` resolves `context` and `operation`, `get`, `livewire`, `model`, `parentRepeaterItemIndex`, `rawState`, `record`, `set` and `state` for every schema component, and `$component` through `evaluationIdentifier` (`:76`).
- **Numeric state.** v5's `TextInput::numeric()` and `integer()` make the input a `number` (`getType()`, `:258-259`), derive the `numeric` or `integer` rule (`:95`, `:144`), and cast the state through `NumberStateCast` (`getDefaultStateCasts()`, `:314`), which runs on the Livewire component's state. Oriel has no step between the request and `validated()` where a field's cast could run, so the cast sits in the composed request.
- **Export.** `packages/actions/src/Concerns/CanExportRecords.php` builds the column picker (`:120-177`: a checkbox and a label input per column, the label disabled while unticked and required while ticked, `verticallyAlignCenter()`, and `selectAll`/`deselectAll` nested actions), and dispatches `Bus::chain([Bus::batch([PrepareCsvExport]), CreateXlsxFile, ExportCompletion])` (`:316-317`). The jobs sit in `packages/actions/src/Exports/Jobs`, the signed download in `Exports/Http/Controllers/DownloadExport.php`. The actions package requires `anourvalar/eloquent-serialize`, `league/csv` and `openspout/openspout` (`packages/actions/composer.json:12-18`). The action's own `csvDelimiter()` (`:457`) is stored and never read: every job reads `Exporter::getCsvDelimiter()`.
- **The other members**: `ModalTableSelect.php` is 993 lines and `extends Field` (`:34`); `FusedGroup.php` is 458 lines; `CodeEditor.php` is 86 lines over a thirteen-case `Language` enum; `RichEditor.php` exposes `plugins()` (`:673`) and `tools()` (`:689`); nested resources live in `packages/panels/src/Resources/ParentResourceRegistration.php` and the pages' `InteractsWithParentRecord`.

## Decisions

The checkpoint ran three rounds. Every verdict elected the recommendation.

### D1: `$record` reaches every schema closure

`ReactiveContext` carries a record beside the state and the operation, and its named bag hands it to every closure as `$record`, by name or by a declared model type. A component's `evaluate()` merges that bag under the caller's own values, so every closure a component evaluates gets it, the affixes and the other closures once evaluated bare included.

- **A page's form.** `Form::record()` sets it. A resource's edit page hands its form the record it edits and its header actions the page's record, through an action group too.
- **Validation sees the same record.** The store and update handlers put the operation and the record on the request (`Form::REQUEST_CONTEXT`), and a composed FormRequest validates against what the page rendered with, so a rule that reads `$record` agrees between the render and the save. A form that sets its own record or operation keeps them.
- **A relation container's fields** get the related record, and its condition gets the parent and `$get`. Each item of a relationship Repeater gets its own record, as v5 gives each item its model.
- **An action's modal** gets `Action::record()`.
- **A defect found beside it and fixed:** the resource create and edit pages handed their form no operation, so `visibleOn(Create)` hid on create and `visibleOn(Edit)` hid on edit.

### D2: a row modal that reads `$record` is fetched on open (round 1: "Fetch on open")

A table serializes one modal for every row, so a record-reading modal cannot be drawn for all of them at once. A row action whose modal reads `$record` is sent without its fields and with a `record` prop. The renderer substitutes the row's key into it, opens the modal on its loading state, and the modal's first round trip names the row; the page finds the record through the table's own query, so a row the reader's search or filters exclude is not found, and answers with the modal drawn against it. Every later round trip names the row too. The modal's content and footer actions are withheld with its fields and drawn from the same answer, and its submit is not offered until they arrive. A row its action is hidden on is not answered, as v5 refuses to mount a hidden action. A `records()` table cannot find a row by key, and a modal with no form or on a table no page serves has nothing to fetch with; each is refused at build. The alternative, drawing first with a null record and re-evaluating on open, drew a wrong first frame and fails outright on a closure typed with a non-nullable model.

### D3: a numeric field casts its posted string

A field says whether its state is a number (`castsStateToNumber()`): a `number` TextInput and a Slider do. `validated()` and `safe()` on a composed request cast each such field's number as v5 casts its state, `intval()` for an `integer()` input and `floatval()` for every other numeric field, a posted number as well as a numeric string, walking repeater and builder rows by their own item schema so a block's field decides for its block alone. The conversion belongs to the field, not to the rule, so a Currency amount stays a string under an application's own `numeric` rule, and a value that is not a number passes through untouched for the rules to refuse. TextInput gains v5's `numeric()` and `integer()`, whose exclusion had rested only on the missing cast. The renderer already posts a number for a `number` input, and a test pins the request body.

### D4: export as v5 builds it (round 1: "Export first", "v5's shape", "Both, required"; round 2: "eloquent-serialize, as v5", "Resource route + helper"; round 3: "Store the links as data")

Import and export split at the checkpoint, each about L, and export was elected on demand: the consumer's exports are queued, spread over 81 files, and reuse one column picker on four screens, while its imports are fixed-heading CSVs with no mapping form.

- **The classes are v5's**: `Exporter`, `ExportColumn`, `ExportAction`, `ExportBulkAction`, the `Export` model and its publishable migration, and the four jobs.
- **The work is queued as v5 queues it**: a chain of the prepare job's batch, the XLSX job and the completion job, on the application's queue connection, so `sync` runs an export inside the request. The query reaches the prepare job through `eloquent-serialize`, as in v5, which serves a resource table, a relation manager and an application page alike. `league/csv`, `openspout` and `eloquent-serialize` are required.
- **The rows are the reader's.** `ExportAction`'s submit carries the page's query string, so the export writes the rows as searched, filtered and sorted; `ExportBulkAction` exports the selection, resolved through the table's own row key (a pivot key on a relation manager's pivot rows) and in the reader's sort. Neither is led by the table's grouping, which v5 does not apply to an export.
- **The route.** A resource registers an export route for its list table and a relation manager one for its child table. An application's page calls `Table::export()` from its own route. The download route is the application's to register, `OrielExports::routes()`, behind its authentication.
- **The completion.** A stored database notification carries no actions, so a queued export's signed download links are stored as data under a documented `downloads` key, which the reader table draws as links; a synchronous export's toast carries them as buttons.
- **The download** is signed and belongs to the export's reader, compared as v5 compares it, model and table as well as key, unless an `ExportPolicy` `view()` says otherwise; a guard named in the link is honoured only when the link is signed.

**Departures, each deliberate.** The modal has no select all and deselect all links: they are server closures on nested actions, and Oriel's actions post to routes. `enableVisibleTableColumnsByDefault()` reads the columns the table declares visible, because the column manager hides a column in the browser only. The action's `csvDelimiter()` is not ported, because v5's never reaches the file; the exporter's is.

**Defects found while building, each fixed red first.** A modal's re-evaluation serialized the export action without its table, so the route the table filled in at render was missing and the modal was refused (`exportUrlUsing()` now applies at once). A live field in the modal posted a Precognition validation to the export route, which ran the whole handler and started an export; `startExport()` now answers a precognitive request as the middleware would, validating only the asked-for keys. A bulk action's form guard serialized every component to read its field names, running every closure before any context existed, so no bulk action could declare a reactive form; it now walks the names. A table serialized with no page around it cannot wire the picker's reactive label, so its modal is drawn plain and validated the same way.

### D5: the members that did not ship

- **Import (L), carried.** The import slice alone: importer classes, the column-mapping form, CSV validation and casting, relationship import, and the failed-row file. The queue convention and the spreadsheet dependency it would have needed are now paid. The consumer has no column-mapping demand, so the mapper is the half an election could refuse to bring import forward.
- **ModalTableSelect (L), carried as BUILD.** Held at L: v5's field owns its own relationship lifecycle, and Oriel has no way for a modal's submit to set the value of the field that opened it. Two design questions open the build: a dedicated Effect member or an event-name convention, and composition over Select, Action and Table or a new node.
- **FusedGroup (L), refused today.** Its only demand is two legacy screens not yet migrated to Oriel.
- **CodeEditor (L), refused today.** The consumer has no code-editing surface, and the map's falsifier had compared CodeMirror with EasyMDE's adapter delta rather than its weight: computed on ADR-0056's own table, CodeMirror 6 with one language (189,870 bytes gzipped) is half as heavy again as EasyMDE (126,633), so L holds.
- **RichEditor's extension seam, dissolved as a member.** A seam with no consumer would be dead code under the no-unbuilt-affordance rule, so it rides the first consumer, merge tags (M), the one residue member with measured demand. Mentions and custom blocks are refused today; private image delivery waits on a maintainer read; the polish members are deferred.
- **Nested resources (L), refused today.** The consumer has no child record page under a parent URL. The design questions are named in the map: how a child page names its parent (the subheading, since the header breadcrumb is refused), how deep nesting goes, and how a URL names the parent.

### D6: a live field's validation never writes, and a manager's modal is drawn under its route's operation

Both were found by the adversarial review, the first predating this session. A `live()` field validates on blur with a Precognition request to its form's action. The resource and relation manager store, update and attach handlers resolve their FormRequest inside the method, so without Laravel's `HandlePrecognitiveRequests` middleware the request ran the whole write and saved the record on blur, and with it the middleware's dispatcher answered success without validating. Those routes and the export routes now exclude the middleware and answer a precognitive request themselves (`Oriel\Oriel\Http\Precognition`): only the asked-for keys are validated, a failure is a 422, a pass a 204, and nothing is written.

D1 made the manager's store and update validate under Create and Edit, while its modals were still drawn under no operation, so a `visibleOn(Create)` field was required by the save and never shown. A modal posting to a manager's store or update route is now drawn under that route's operation, as v5 draws a create or edit action's form; any other modal is drawn under none.

## Adversarial review

One reviewer probed the riders and the export with executed probes, all deleted afterwards. Fourteen findings, each confirmed by a red test before its fix and each fix mutation-checked (31 mutants over the fixes, all killed):

1. **Blocker, predating the session:** a live field's Precognition request saved the record, or passed without validation under the middleware (D6).
2. A row modal was drawn for a row its action is hidden on, leaking what its closures read.
3. A row modal whose content or footer actions read the record failed the page render.
4. Closures evaluated without an explicit bag, the affixes among about 120, got an empty model instead of the record, and did not withhold a row modal.
5. A relationship Repeater's items read the form's record instead of their own.
6. The options route handed a search closure an empty model; it now gets null, and the page's record there is recorded as residue.
7. A manager's modal and its save disagreed on the operation (D6), a regression from D1.
8. A bulk export on pivot rows read pivot keys as model keys and exported the wrong records.
9. A download compared only the owner's id, so another guard's user with the same id downloaded the file.
10. A bulk export ignored the reader's sort.
11. A grouped table's export was led by the grouping.
12. A record-reading row modal on a table no page serves loaded forever.
13. A row modal's submit was live while its fields loaded.
14. `numeric()` cast `"3"` to the integer 3 where v5 casts to 3.0.

What held under probing: a key outside the table's query or a soft-deleted row resolves nothing, namespaced tables read their own parameters, grouped and pivot-keyed row modals resolve, a sibling parent's key is refused, a forged selection is dropped, formula neutralization and XLSX writing match v5, and the numeric cast is right through simple repeaters, dotted names, hidden containers and visibility-gated fields.

## Consequences

- `ImportAction / ExportAction` moves `missing` to `partial`, its residue import. `Closure utility injection` stays `partial`: its `$record` member shipped, and v5 injects six more names into every schema closure (`$state`, `$rawState`, `$model`, `$context`, `$component`, `$parentRepeaterItemIndex`), which an Oriel component's own closures refuse as unresolvable, probed on a field's `helperText()`. That residue was never priced; it is S. Beside it, the async options route rebuilds the form without a record, so a search closure's `$record` is null where v5's has the page's. The gap stays at 20 rows, 7 missing and 13 partial.
- Five premises failed at source and are corrected in the map: the CodeEditor falsifier's quantity, nested resources' "the child side's parent scoping exists" (true of relation managers alone), the closure row's single member, an older size table's S-M for ModalTableSelect, and "zero demand for the mapper", which held for import only.
- The named export layout (M), the consumer's reusable column picker, now rides the shipped export rather than an unbuilt row.

## Verification

Rule 6 owed live clicks on every new write path, since both Pest layers run inside Laravel's CSRF exemption. The row modal's fetch and a task edit were clicked on the live site with the edit written and restored. The export's submit and its download were clicked live on the maintainer's approval to migrate the local database for the `exports` table, with the export's rows, files and notification deleted afterwards and the empty table kept. The visual pass covered the row modal, the export modal and the completion toast in both modes. After the review's fixes, a live field's blur on a project's edit page was clicked on the live site: the renderer's Precognition request carried the CSRF token and was answered 204, and the project's `updated_at` did not move.

The whole browser suite then found two things, both passes. A test's axe scan ran with the pointer resting on the footer's summary row, whose hover tint laid over the footer's muted background took its labels to 4.46:1; a summary row is not interactive, so the renderer now gives it no tint, and the test hovers the row on purpose. And the task edit modal, which reads its row's record, is drawn by a round trip that posts its prefilled rows, so its repeater's `itemLabel()` now labels each row from its state, as Filament's does, where the test had pinned the positional fallback the unfetched modal drew.

## Amended by ADR-0145 (2026-10-19)

D4's `csvDelimiter()` departure is reversed: the setter is on the shared export trait, it takes one character or a closure, and it wins over the exporter's `getCsvDelimiter()` for the header, chunk and XLSX files. An application page registers its export route with `OrielExports::tableRoutes()`.

## Amended by ADR-0146 (2026-10-20)

Oriel's own routes that answer Precognition inside their controller (resource and manager store, update, export and import, `OrielExports`, `OrielImports`) exclude `HandlePrecognitiveRequests` with `withoutMiddleware()`. That exclusion is now also the marker the render time check reads (the review's D17): a route that excludes the middleware is taken to answer Precognition itself, so a page whose form or action posts there still renders.

## Amendment (2026-11-26): a passing answer is a Precognition response

D6's "a pass a 204" was true of the status and false of the response. A FormRequest resolved under a `Precognition-Validate-Only` request aborts 204 itself once it passes (Laravel's `Precognition::afterValidationHook()`), and that abort carries `Precognition-Success` alone. Without the middleware, nothing added `Precognition: true`, so the escaped abort reached the client as a non Precognition response, which the client discards: a resource create page's wizard reported every passing step unchecked. `Oriel\Oriel\Http\Precognition::answer()` now catches that 204 abort and answers its own 204 with `Precognition`, `Vary` and `Precognition-Success`, which repairs every route that answers through it (resource store and update, relation manager store, update and attach, the create option route, export and import). Any other HTTP exception is rethrown. `RecordInjectionTest` and `RelationManagerTest` assert the header and were red first. The Shop's `CreateOrder::store()` override can be deleted.

**Amendment (2026-11-30, a formless row modal and a records() row).** Two refusals above came from a missing mechanism, not a choice, and both mechanisms now exist. A table's own row action with no form whose modal content or footer reads `$record` (a confirmation or a content modal) is withheld as a mounter's is (`opensAfterMount`, `record: "{key}"`) and drawn on its mount pass against the row, as v5 draws it with the mounted record; so a footer action's `url(fn ($record) => ...)->postToUrl()` resolves per row (`tests/ActionPostToUrlTest.php`, `tests/RecordInjectionTest.php`). A formless action nested in another modal keeps being lent its opener's row. A `records()` table's row is found by its drawn key on the call route (ADR-0170 amendment of 2026-11-30); a row modal reading `$record` on such a table is still answered only on that route, not on the modal's round trip.

## Amendment (2026-12-02): each relationship item has its record on every request

The decision's "each item of a relationship Repeater gets its own record" held only on the request that drew the page, the only one that filled the repeater from its relation. The save's FormRequest, the Precognition pass, the reactive pass and the item call route build a fresh form, so every item kept the parent's record and model: `unique()`, `exists()`, `scopedUnique()` and `scopedExists()` with no table checked the parent's table, and a `visible()` reading the item's record dropped the reader's edit (code review finding C1-04). `Repeater::itemFor()` now gives a keyed row the related record its `__key` names, read once per request through the relation's scoped query, and a keyless row and the template no record with the related model, as v5 does (`packages/forms/src/Components/Repeater.php:873`, `->model($relationship ? $records[$itemKey] ?? $this->getRelatedModel() : null)`). BREAKING for an author whose item closure read the parent as `$record` on a new row: it now reads null, as in v5 (`tests/RepeaterRelationshipTest.php`).
