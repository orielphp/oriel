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

`ReactiveContext` carries a record beside the state and the operation, and its named bag hands it to every closure as `$record`, by name or by a declared model type.

- **A page's form.** `Form::record()` sets it. A resource's edit page hands its form the record it edits and its header actions the page's record, through an action group too.
- **Validation sees the same record.** The store and update handlers put the operation and the record on the request (`Form::REQUEST_CONTEXT`), and a composed FormRequest validates against what the page rendered with, so a rule that reads `$record` agrees between the render and the save. A form that sets its own record or operation keeps them.
- **A relation container's fields** get the related record, and its condition gets the parent and `$get`.
- **An action's modal** gets `Action::record()`.
- **A defect found beside it and fixed:** the resource create and edit pages handed their form no operation, so `visibleOn(Create)` hid on create and `visibleOn(Edit)` hid on edit.

### D2: a row modal that reads `$record` is fetched on open (round 1: "Fetch on open")

A table serializes one modal for every row, so a record-reading modal cannot be drawn for all of them at once. A row action whose modal reads `$record` is sent without its fields and with a `record` prop. The renderer substitutes the row's key into it, opens the modal on its loading state, and the modal's first round trip names the row; the page finds the record through the table's own query, so a row the reader's search or filters exclude is not found, and answers with the modal drawn against it. Every later round trip names the row too. A `records()` table cannot find a row by key and is refused at build. The alternative, drawing first with a null record and re-evaluating on open, drew a wrong first frame and fails outright on a closure typed with a non-nullable model.

### D3: a numeric field casts its posted string

A field says whether its state is a number (`castsStateToNumber()`): a `number` TextInput and a Slider do. `validated()` and `safe()` on a composed request convert each such field's numeric string the way PHP converts one, walking repeater and builder rows by their own item schema so a block's field decides for its block alone. The conversion belongs to the field, not to the rule, so a Currency amount stays a string under an application's own `numeric` rule, and a non-numeric string passes through untouched for the rules to refuse. TextInput gains v5's `numeric()` and `integer()`, whose exclusion had rested only on the missing cast. The renderer already posts a number for a `number` input, and a test pins the request body.

### D4: export as v5 builds it (round 1: "Export first", "v5's shape", "Both, required"; round 2: "eloquent-serialize, as v5", "Resource route + helper"; round 3: "Store the links as data")

Import and export split at the checkpoint, each about L, and export was elected on demand: the consumer's exports are queued, spread over 81 files, and reuse one column picker on four screens, while its imports are fixed-heading CSVs with no mapping form.

- **The classes are v5's**: `Exporter`, `ExportColumn`, `ExportAction`, `ExportBulkAction`, the `Export` model and its publishable migration, and the four jobs.
- **The work is queued as v5 queues it**: a chain of the prepare job's batch, the XLSX job and the completion job, on the application's queue connection, so `sync` runs an export inside the request. The query reaches the prepare job through `eloquent-serialize`, as in v5, which serves a resource table, a relation manager and an application page alike. `league/csv`, `openspout` and `eloquent-serialize` are required.
- **The rows are the reader's.** `ExportAction`'s submit carries the page's query string, so the export writes the rows as searched, filtered and sorted; `ExportBulkAction` exports the selection.
- **The route.** A resource registers an export route for its list table and a relation manager one for its child table. An application's page calls `Table::export()` from its own route. The download route is the application's to register, `OrielExports::routes()`, behind its authentication.
- **The completion.** A stored database notification carries no actions, so a queued export's signed download links are stored as data under a documented `downloads` key, which the reader table draws as links; a synchronous export's toast carries them as buttons.
- **The download** is signed and belongs to the export's reader, unless an `ExportPolicy` `view()` says otherwise; a guard named in the link is honoured only when the link is signed.

**Departures, each deliberate.** The modal has no select all and deselect all links: they are server closures on nested actions, and Oriel's actions post to routes. `enableVisibleTableColumnsByDefault()` reads the columns the table declares visible, because the column manager hides a column in the browser only. The action's `csvDelimiter()` is not ported, because v5's never reaches the file; the exporter's is.

**Defects found while building, each fixed red first.** A modal's re-evaluation serialized the export action without its table, so the route the table filled in at render was missing and the modal was refused (`exportUrlUsing()` now applies at once). A live field in the modal posted a Precognition validation to the export route, which ran the whole handler and started an export; `startExport()` now answers a precognitive request as the middleware would, validating only the asked-for keys. A bulk action's form guard serialized every component to read its field names, running every closure before any context existed, so no bulk action could declare a reactive form; it now walks the names. A table serialized with no page around it cannot wire the picker's reactive label, so its modal is drawn plain and validated the same way.

### D5: the members that did not ship

- **Import (L), carried.** The import slice alone: importer classes, the column-mapping form, CSV validation and casting, relationship import, and the failed-row file. The queue convention and the spreadsheet dependency it would have needed are now paid. The consumer has no column-mapping demand, so the mapper is the half an election could refuse to bring import forward.
- **ModalTableSelect (L), carried as BUILD.** Held at L: v5's field owns its own relationship lifecycle, and Oriel has no way for a modal's submit to set the value of the field that opened it. Two design questions open the build: a dedicated Effect member or an event-name convention, and composition over Select, Action and Table or a new node.
- **FusedGroup (L), refused today.** Its only demand is two legacy screens not yet migrated to Oriel.
- **CodeEditor (L), refused today.** The consumer has no code-editing surface, and the map's falsifier had compared CodeMirror with EasyMDE's adapter delta rather than its weight: computed on ADR-0056's own table, CodeMirror 6 with one language (189,870 bytes gzipped) is half as heavy again as EasyMDE (126,633), so L holds.
- **RichEditor's extension seam, dissolved as a member.** A seam with no consumer would be dead code under the no-unbuilt-affordance rule, so it rides the first consumer, merge tags (M), the one residue member with measured demand. Mentions and custom blocks are refused today; private image delivery waits on a maintainer read; the polish members are deferred.
- **Nested resources (L), refused today.** The consumer has no child record page under a parent URL. The design questions are named in the map: how a child page names its parent (the subheading, since the header breadcrumb is refused), how deep nesting goes, and how a URL names the parent.

## Consequences

- `ImportAction / ExportAction` moves `missing` to `partial`, its residue import. `Closure utility injection` stays `partial`: its `$record` member shipped, and v5 injects six more names into every schema closure (`$state`, `$rawState`, `$model`, `$context`, `$component`, `$parentRepeaterItemIndex`), which an Oriel component's own closures refuse as unresolvable, probed on a field's `helperText()`. That residue was never priced; it is S. The gap stays at 20 rows, 7 missing and 13 partial.
- Five premises failed at source and are corrected in the map: the CodeEditor falsifier's quantity, nested resources' "the child side's parent scoping exists" (true of relation managers alone), the closure row's single member, an older size table's S-M for ModalTableSelect, and "zero demand for the mapper", which held for import only.
- The named export layout (M), the consumer's reusable column picker, now rides the shipped export rather than an unbuilt row.

## Verification

Rule 6 owed live clicks on every new write path, since both Pest layers run inside Laravel's CSRF exemption. The row modal's fetch and a task edit were clicked on the live site with the edit written and restored. The export's submit and its download were clicked live on the maintainer's approval to migrate the local database for the `exports` table, with the export's rows, files and notification deleted afterwards and the empty table kept. The visual pass covered the row modal, the export modal and the completion toast in both modes.
