# ADR-0107: Import, the six closure utilities, and the record-seeing search

Status: accepted

Date: 2026-09-26

## Context

ADR-0106 split import and export at position 9 of the 1.0 gap sequence and shipped export, carrying import at L. Its re-derivation named the half an election could refuse to bring import forward: the column mapper, which the consumer never uses (its imports are fixed-heading CSVs behind a bare uploader). This session built import, opened by one checkpoint on the mapper, with two riders the same record priced: the six closure utilities v5 injects into every schema closure beyond `$get`, `$set`, `$operation` and `$record` (S), and whether an edit page's async select search should see the record being edited (a checkpoint question).

## Research decay: Filament v5, re-verified

Current stable is still **v5.8.4**, commit `168ecae`, confirmed through `git ls-remote` and cloned fresh on 2026-09-26.

- **There is no `CanImportRecords` concern.** The session brief named `packages/actions/src/Concerns/CanImportRecords.php`; v5 keeps import in `packages/actions/src/ImportAction.php` (725 lines), with the family under `packages/actions/src/Imports` (3,171 lines in all, the generator commands included).
- **The mapper is small in v5.** It is the file field's `afterStateUpdated()` guess (`ImportAction.php:95-142`, `$set('columnMap', ...)` over each column's `getGuesses()`) and a `Fieldset` of one `Select` per column over the file's headers (`:147-180`), about 105 lines. Livewire makes it cheap there, and Oriel's reactive modal (ADR-0102) and live FileUpload make it cheap here.
- **A row is validated against its columns, never against a form.** `Importer::__invoke()` remaps, casts (`castData()`), resolves, then validates each mapped column's own `rules()` (`validateData()`, `Importer.php`). The brief's "imported values pass the same composed validation" does not describe v5.
- **v5's numeric cast strips.** `ImportColumn::castNumericStateItem()` is `floatval(preg_replace('/[^0-9.-]/', '', $state))`, so `1e2` becomes `12.0` and `abc` becomes `0.0`, and the cast runs before the rules can refuse either.
- **The failed rows file neutralizes formulas only on request.** `CsvImportFailureContentGenerator` applies the export column's own rule when `Importer::shouldPreventFormulaInjection()` is on, off by default because the file is meant to be corrected and uploaded again.
- **The upload cap is Livewire's.** v5's file rules are `extensions:csv,txt` and a duplicate-header closure; the 12 MB ceiling is Livewire's default temporary upload rule (confirmed through context7 against `livewire/livewire` 4.x, `docs/uploads.md`).
- **The download is owned as the export's is**: `DownloadImportFailureCsv` resolves the guard from a signed link and compares `$import->user()->is($user)`, unless an `ImportPolicy` `view()` exists.
- **Both records can belong to a polymorphic user.** `Import::polymorphicUserRelationship()` and `Export::polymorphicUserRelationship()` swap `user()` to a `MorphTo` (`Import.php:145`, `Export.php:139`). ADR-0106 ported the export "as v5's" without it.
- **Hooks include trait hooks.** `CanCallHooks::callHook()` calls the importer's own hook and then one per trait, named hook plus trait basename.
- **The six closure utilities.** `packages/schemas/src/Components/Component.php:82-95` resolves `context`, `model` (a class string), `parentRepeaterItemIndex`, `rawState` and `state` by name, and `$component` through `evaluationIdentifier` or a type the component is an instance of.

## Decisions

The checkpoint ran one round of three independent decisions.

### D1: the mapper (verdict: "A: full v5 shape (Recommended)")

Two shapes were priced at the clone. (A) v5's whole shape, upload, mapper, queued rows and failed rows file: L, with the mapper itself S. (B) the mapper refused, every column matched to a header by v5's own guesses and a file refused when a required column has none: still L, about 85 to 90 percent of A, saving the S and one untested composition (an upload the server reads inside a reactive modal). The recommendation was A, on three premises: the mapper is S rather than the half the record implied; B's guess matching ships anyway, as the path for a modal no page wires; and 1.0's bar is feature completeness against v5, where a refused mapper would have left the row short.

### D2: import as v5 builds it

`Importer`, `ImportColumn`, `ImportAction`, the `Import` and `FailedImportRow` models with their publishable migrations, the `ImportCsv` chunk job, the three events and `RowImportFailedException` are v5's. What Oriel adds is the transport v5 gets from Livewire.

- **The upload.** The action answers three routes under its `action()` url: the submit, `/upload` and `/example`. The upload route validates before storing (`required`, `file`, `extensions:csv,txt`, v5's content-sniffed `mimetypes` over its accepted types, the cap, the author's `fileRules()`, a readable header without duplicates) and parks the file in Oriel's temporary store under a signed token bound to `oriel-import:<Importer>`, so no other upload field's token passes and an import token passes no other field.
- **The mapper.** The file field is live. Its hook reads the headers of the file its token names and sets each column's select to v5's guess; each select lists the file's headers, required where the column's mapping is. The submit validates through the same selects, so a mapped header the file lacks is refused by the option rule. A modal no page wires draws no selects, and its submit maps each column by the guess, refusing a file with no header for a required column.
- **The queue.** v5 dispatches a batch whose `finally` closure notifies; Oriel's batch runs the same `finally` through an invokable, `ImportCompletion`, which the batch stores in place of a serialized closure (a chain after the batch, as the export's, would have serialized every chunk into its first job). A file with no rows completes at once, since an empty batch never runs its `finally`. The rows stream from the reader into the chunk payloads, serialized and read back with `allowed_classes: false`, and the temporary file is deleted once they are queued.
- **The routes.** A resource registers the three for its list table (`{slug}.import`, `.import-upload`, `.import-example`, named so as not to collide with wayfinder's variants); a relation manager registers them beneath its parent (`getUrl($resource, 'import', $parent)`); an application page registers its own and calls `Table::import()`, `receiveImportUpload()` and `importExample()`.
- **The completion.** As the export's: a synchronous import flashes a persistent toast with a download button, a queued one stores the signed failed rows link as notification data under `downloads`.
- **The download** is owned exactly as the export's, `user()->is()` or an `ImportPolicy` `view()`, the guard honoured only from a signed link; an import made under a guard whose user is not the configured users model is refused unless the relationship is polymorphic.
- **A hidden or disabled action answers nothing**: none of an import action's three routes, and no export route, as v5 refuses to mount or call such an action.

### D3: departures from v5, each deliberate

- **The numeric cast.** A numeric cell passes the same helper a numeric field's state does (`NumberCast`, shared with the form cast of ADR-0106 D3), so `1e2` is 100. A cell that is not a number keeps v5's clean-up of currency symbols and separators when that leaves a number (`$1,234.50` is 1234.5), and otherwise stays as written for the column's rules to refuse, where v5 writes `12` and `0`.
- **The token is bound to its importer**, a property Livewire's temporary uploads get from the component that owns them.
- **The example file is a route**, where v5 serves it from a server closure on a nested modal action; its link sits in the modal's content slot, left under the heading.
- **The mapper's selects stack their labels**, because Oriel has no `inlineLabel()` (its own `missing` row).
- **The file field's label is hidden as v5 hides it**, and its drop zone carries its own prompt rather than v5's placeholder string.
- **The cap is configuration**, `oriel.imports.max_file_size` at 12288 kilobytes, where v5 inherits Livewire's.

### D4: soft deletes

Record resolution runs through the model's own scopes, as v5's does. A soft-deleted record is not found: v5's default key lookup skips the row, and an importer's `firstOrNew()` inserts beside it. The trashed record stays exactly as it was; an importer that means to restore or update one asks for `withTrashed()` in its own `resolveRecord()`. v5 counts a row whose record resolves to nothing as successful, and so does Oriel.

### D5: the six closure utilities

Every schema component's closures now get `$context` (the operation, v5's other name), `$model` (the record's class, else the form's model class), `$component` (by name, or by a type the component is an instance of), `$parentRepeaterItemIndex` (the innermost row index in the component's path, `0` outside a repeater), and `$state` with `$rawState`. A field's `$rawState` is its value in the form's state, its fill or default where the form keeps none, and its `$state` is that value cast as validation casts it; a layout component gets the state of the container it sits in, an entry its own value. The state is read only for a closure that asks for it, since a field's cast evaluates closures of its own. Outside a form that knows its state, a closure asking for `$state` is still refused by name. A caller's own values, a hook's `$state` among them, win over the bag.

### D6: the record-seeing search (verdict: "Yes, page and row modals")

The recommendation was the edit page alone (XS to S); the maintainer elected both surfaces. The resource options route keeps its name and widens to `/options/{field}/{record?}`: an edit page's selects carry the record's key, resolved through `Resource::resolveRecord()`, the edit page's own query, so a forged, foreign or scope-excluded key 404s as the page would. A row action's modal select, once its modal is fetched on open, carries `?action=` and `?row=`; the route resolves the row through the table's own query and refuses a row the action is hidden on, as the modal would refuse to open. Search, label and options closures receive the record through the existing bag. Measured M. A relation manager's own form has no options route at all, so `getSearchResultsUsing()` stays refused there; that residue joins the `RelationManagers` row at S.

### D7: a correction to ADR-0106

The export shipped without `polymorphicUserRelationship()`, a member of v5's `Export` model. It ships now on both records, and the download's owner comparison holds across models holding the same id.

## Adversarial review

One reviewer probed the import's write, ownership and upload path and the record-seeing search with executed probes, all deleted afterwards. Eight findings were confirmed; each was re-shown red here before its fix and each fix was mutation-checked (11 mutants, one survivor chased to a new test).

1. **Major:** a hidden or disabled import action, or one in a hidden group, answered all three of its routes, so an import gated the v5 way (`hidden(fn () => ! $user->can(...))`) still took uploads and wrote rows. A hidden export action exported the same way, a defect predating this session. Both are refused now, as v5 refuses to mount or call a hidden or disabled action and as Oriel's own reactive endpoint already refused it.
2. **Major:** an import or export made under a guard whose user is not `auth.providers.users.model` belonged to that model's record holding the same id: its rows ran as that user, and that user downloaded the failed rows while the real owner was refused. v5 shares the weakness in its worker. Such a request is now refused, naming `polymorphicUserRelationship()`.
3. **Minor:** a row search answered for a hidden row action or one in a hidden group; the row finder skips them now, as the modal endpoint does.
4. **Minor:** a file named `.csv` was accepted whatever its bytes, and stored under the extension its content sniffed as. v5's content-sniffed `mimetypes` rule over its accepted types now joins the extension rule.
5. **Minor, inherited from v5:** the submit held every row at once. The reader now streams into chunk payloads, and the batch runs v5's `finally` through an invokable (`ImportCompletion`) rather than a chain whose first job serialized the whole batch: a 12 MB file of three million one-byte rows peaks at 257 MB at the default chunk of 100, where it peaked at 1,588 MB. The jobs are still all built before the batch dispatches, as in v5, and `maxRows()` still defaults to none.
6. **Nit:** a file with a header and no rows never completed, since an empty batch never runs its `finally` (v5's too); it completes at once.
7. **Nit:** `1e999` cast to infinity and was written; a number too large to represent is now left as written for the rules, in the form cast and the import cast alike.
8. **Nit, recorded:** an option field's value reaches `$options` as the validated request carries it, a string `'1'` for a posted toggle, where Livewire hands v5 a boolean. The export's options behave the same.

What held under probing: download ownership across readers, guards and polymorphic owners; a token replayed after its import (the file is gone, so it is refused), another importer's token, and a foreign token posted to the reactive endpoint (no headers drawn); forged, nested and unknown `columnMap` entries; extra posted keys (never reaching `$options`); precognitive submits (nothing written); an Excel byte order mark on the header row (still guessed); a relation manager's live, soft-deleted and missing parents; filter parameters on the options route (they only narrow). Also confirmed as unchanged v5 behaviour: an unmapped sensitive column stays in the failed rows file, a relationship's count check can be passed by duplicates, and the default resolution looks up the raw `id` header.

## Verification

Rule 6 owed live clicks: the upload and the submit carry CSRF, which both Pest layers skip, and the in-process browser server drops multipart files outright, so the browser tests answer the upload at the transport with a token the endpoint mints and the upload itself is proven in Feature tests and live. On the maintainer's approval to migrate the local database, the `imports` and `failed_import_rows` migrations ran, and a two-row CSV was imported on the projects list twice, before and after the review's fixes: the upload, the mapper's round trip and the submit each answered 200, the worker ran the batch, one row was written with `1e2` stored as a budget of 100 and its owner found by email, one row failed on its status, the completion notification stored its failed rows link, and the download answered 200 with the byte order mark to its uploader and 403 to another reader. Everything the imports wrote was deleted afterwards and every table re-read to its starting count (projects 12, notifications 7, job batches, jobs, imports and failed rows 0); the empty tables stay. The visual pass covered the empty modal, the mapper and the notification in both modes, and moved the example link to its own width under the heading.

The whole browser suite ran in both modes with the axe verifier after each: 847 tests, 841 passed and 6 skipped, the 7 documented exceptions all still matching.

## Consequences

- `ImportAction / ExportAction` moves `partial` to `settled`: both halves ship, and the one refused member is the export picker's select-all and deselect-all links. `Closure utility injection` moves `partial` to `full`. `RelationManagers` stays `partial` and gains the manager form's options route. The board reads 256 rows, 171 full, 11 partial, 7 missing, 24 rejected, 18 settled and 25 oriel-only; the gap is 18 rows, 7 missing and 11 partial.
- Six premises failed at source and are corrected: the `CanImportRecords` path, the mapper as half of the size, the composed validation of imported rows, the export as v5's without its polymorphic user, the playground CI's red commit (`2beffac` on main since 2026-09-18, where `b223f14` is a Dependabot branch), and the gap map's import falsifier, whose premise held (the mapper drew as an ordinary reactive form with no endpoint of its own).

## Amended by ADR-0145 (2026-10-19)

`OrielImports::tableRoutes()` registers the three import routes of a table on an application's own page as one group that takes middleware together.
