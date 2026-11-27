# ADR-0163: Four defaults aligned with Filament

Date: 2026-11-27
Status: accepted and built (2026-11-27). Framework lane of the showcase rebuild. A set of deliberate default changes, each decided by the maintainer on 2026-11-27 knowing that existing pages send something different and that stored fixtures change: confirmation defaults ("Add Filament's defaults"), derived field labels ("Derive the label"), lazy widgets ("Lazy by default, as Filament") and lazy relation managers. A security extension of ADR-0162's drawn row gate rides along as Part 3. Choices nothing settled were defaulted to v5's shape and are listed under Defaulted.

## Context

Four defaults diverged from v5 by earlier decision: a confirmation read "Are you sure?" with no description and no icon (ADR-0008), an unlabelled field drew no label, widgets loaded with the page (ADR-0059, ADR-0161 member 4), and relation managers were eager, lazy ones fetching on mount (ADR-0162). The showcase rebuild draws the Filament demo's pages, where every one of these shows. Each member was verified against current `5.x` source on 2026-11-27 (the files read are named per member); the v5.9.0 copies matched on every default read.

## Member 1: confirmation defaults

**Where v5 does the work.** `actions/src/Concerns/CanOpenModal.php`: `getModalHeading()` is the custom heading else `getLabel()`; `getModalDescription()` falls back to `filament-actions::modal.confirmation` ("Are you sure you would like to do this?") when confirmation is required; `getModalSubmitActionLabel()` to "Confirm"; `getModalIcon()` to `Heroicon::OutlinedExclamationTriangle`; `getModalIconColor()` to the modal icon colour, else the action's colour, else `primary`. The presets' `setUp()` (`DeleteAction`, `ForceDeleteAction`, `RestoreAction`, the three bulk twins, `DetachAction`, `DetachBulkAction`, `DissociateAction`, `DissociateBulkAction`, `ReplicateAction`) and `resources/lang/en/*.php`.

| Action | Heading (v5) | Description | Submit | Icon (v5, Oriel name) | Icon colour | Oriel before |
|---|---|---|---|---|---|---|
| any `requiresConfirmation()` | its label | Are you sure you would like to do this? | Confirm | OutlinedExclamationTriangle, `triangle-alert` | action colour, else primary | "Are you sure?", none, Confirm, none |
| DeleteAction | Delete :label (record title) | the same | Delete | OutlinedTrash, `trash-2` | danger | "Are you sure?", none, Confirm, none |
| ForceDeleteAction | Force delete :label | the same | Delete | OutlinedTrash, `trash-2` | danger | the same as above |
| RestoreAction | Restore :label | the same | Restore | OutlinedArrowUturnLeft, `undo-2` | gray | the same as above |
| DeleteBulkAction | Delete selected :label (plural model label, title case) | the same | Delete | OutlinedTrash, `trash-2` | danger | the same as above |
| ForceDeleteBulkAction | Force delete selected :label | the same | Delete | OutlinedTrash, `trash-2` | danger | the same as above |
| RestoreBulkAction | Restore selected :label | the same | Restore | OutlinedArrowUturnLeft, `undo-2` | gray | the same as above |
| DetachAction | Detach :label | the same | Detach | OutlinedXMark, `x` | danger | "Detach :label" (model label), none, Detach, none |
| DetachBulkAction | Detach selected :label | the same | Detach | OutlinedXMark, `x` | danger | "Detach selected", none, Detach, none |
| DissociateAction | Dissociate :label | the same | Dissociate | OutlinedXMark, `x` | danger | "Dissociate :label" (model label), none, Dissociate, none |
| DissociateBulkAction | Dissociate selected :label | the same | Dissociate | OutlinedXMark, `x` | danger | "Dissociate selected", none, Dissociate, none |
| ReplicateAction | Replicate :label (no confirmation, a modal opens) | none | Replicate | none | n/a | no modal, posts at once |

**Decision.** A confirmation's chrome defaults to the table's first row on the server: heading the resolved label (a label-less action keeps "Are you sure?", `actions.confirm_heading`), description `actions.confirm_description`, submit and cancel as before, icon `triangle-alert`; the icon colour stays the renderer's default (the action's colour, then primary), so it travels as nothing. The record presets head per record with the record's model label (`Action::recordConfirmationHeading()`, v5's `getRecordTitle()` fallback) and their own label while no record is known; `Resource::deleteAction()`, `restoreAction()` and `forceDeleteAction()` head with `Resource::getRecordTitle()` per row, and a manager's delete, restore, force delete, detach and dissociate with the manager's record title (`recordHeading()`). Bulk headings name the plural model label in title case (`Str::ucwords`, v5's `getTitleCasePluralModelLabel()`), on the manager factories. A per row heading equal to the label is not repeated per row. An item control's confirmation (a repeater's or builder's `deleteAction()`, `cloneAction()`, `addAction()`) carries the icon too, and the renderer fills a heading defaulted to the control's label ("Remove item :position") with the row's position. New translation keys: `actions.confirm_description`, `actions.delete_title`, `actions.force_delete_title`, `actions.restore_title`, `actions.force_delete_selected_title`, `actions.restore_selected_title`, `resources.detach_selected_title`, `resources.dissociate_selected_title`. The renderer registers `trash-2`, `undo-2` and `x`.

**BREAKING.** Every confirmation an application draws today changes text and gains an icon: a bare `requiresConfirmation()` reads its label, the stock question and a triangle; the presets read "Delete project" and submit Delete; a manager's bulk heading reads "Delete selected Tasks". A description closure answering null now draws the stock question, as v5's does. To restore the old chrome set `modalHeading('Are you sure?')`, `modalSubmitActionLabel('Confirm')` and `modalDescription()` on the action, or override the translation keys above; there is no way to draw a confirmation without an icon, as in v5. Wire: the `modal` object of every confirming action gains `description` and `icon`, and the presets' `heading` and `submitLabel` change. Fourteen fixtures changed (commit e22a3c90).

**Divergences.** A label-less action keeps "Are you sure?" where v5 derives a label from the action's name. A bare bulk preset is headed by its own label ("Delete selected"), since it does not know its table's model, where v5 reads the table's plural model label; the manager factories name it. A per row label closure leaves the heading at the node's default. `ReplicateAction` is unchanged (see Defaulted). The presets' trigger icons (`tableIcon()`, `groupedIcon()`, the trash on Delete) are not part of this member.

**Tests.** Red first: core `ConfirmationDefaultsTest` (8 failed before the change), renderer `tests/itemConfirmation.test.ts` "fills a heading defaulted to the control's label" (failed before the change).

## Member 2: a field's label derived from its name

**Where v5 does the work.** `forms/src/Components/Field.php` `getLabel()` returns the base label, else `getDefaultLabel()`: `str($this->getName())->afterLast('.')->kebab()->replace(['-', '_'], ' ')->ucfirst()`, through `__()` under `translateLabel()`. There is no `_id` handling in a field's derivation (`customer_id` reads "Customer id"); a column's derivation (`tables/src/Columns/Concerns/HasLabel.php`) drops the last segment first (`beforeLast('.')`). `getValidationAttribute()` reads the label. A field shows no label through `hiddenLabel()` (`schemas/src/Components/Concerns/HasLabel.php`), which keeps it as the accessible name; `label(null)` means derive.

**Decision.** `Field::getLabel()` is v5's, emitted right after `name` on the wire, with `translateLabel()`. The derivation is one helper, `DerivedLabel::fromName()`, which columns, entries and export columns now call on their name less its last segment, so there is one chain (ADR-0035 recorded it). A `Hidden` field derives none. The validation attribute reads the same label. A `simple()` repeater's field keeps the label of its declared name, since its wire name ends in the row index. The refusals of a fused group member and a simple field without a label are removed, as every field now has one. `hiddenLabel()` is the way to draw no visible label.

**BREAKING.** Every unlabelled field gains a visible label. To keep one invisible, call `hiddenLabel()`; to name it otherwise, `label()`. Validation messages for an unlabelled field read the derived label ("The unit price field is required." where Laravel read "lines.0.unit_price"), and a repeater or builder now gives its own name to the attribute list. Wire: `label` on every field node that had none. Two fixtures changed (commit d3354fff).

**Divergences.** None in the derivation. The label sits right after `name` on the wire, a placement choice.

**Tests.** Red first: core `FieldDerivedLabelTest` (every case failed before the change; the Hidden case is the positive control).

## Member 3: lazy widgets

**Where v5 does the work.** `support/src/Concerns/CanBeLazyLoaded.php` (`5.x`): `protected static ?bool $isLazyLoaded = null`, read as `$isLazyLoaded ?? $isLazy`, with `$isLazy = true` deprecated in its favour; `widgets/src/Widget.php` uses it and passes `lazy: true` to Livewire, which draws a placeholder and loads the widget after the page. The opt out is `protected static ?bool $isLazyLoaded = false;` on the widget class.

**Decision.** Oriel has no widget class: a widget is a component in a page's `getHeaderWidgets()` or `getFooterWidgets()` band (ADR-0101). The seam is the band. `InteractsWithHeader` declares one load triggered `DeferredRegion` per lazy widget (`widgets-header-0`, ...) through a new `Page::widgetRegions()` hook merged before `regions()`, each under its own group so N widgets are N parallel requests, and draws a `Region` placeholder in the widget's grid place (`spanLike()` copies its span and start). The opt out is `lazyLoaded(false)` on the component, v5's `$isLazyLoaded` name as a fluent setter (it never reaches the wire). A stat band, a chart and a table widget are all covered, since each is a band member.

**BREAKING.** A page's header and footer widgets arrive after the page, each in its own request, instead of with it. To draw one with the page call `lazyLoaded(false)` on it. Wire: each lazy widget becomes a `region` node with `deferred: "load"` in the band, and the page's `regions` prop and `deferredProps` gain its entry. No stored fixture changed.

**Divergences.** Laziness reaches the bands, not a widget composed into `content()` (a region still defers that by hand). The band is rebuilt on each widget's request, so a widget's own queries are deferred only when its values are closures (`Stat::make('Revenue', fn () => ...)`); a value computed in `getHeaderWidgets()` runs on every request. v5's lazy widget loads on the viewport through Livewire's `lazy`; Oriel's loads once the page paints.

**Tests.** Red first: core `LazyWidgetsTest` (3 failed before the change; the `lazyLoaded(false)` case is the positive control).

**Amendment (2026-11-27, integration).** A list page's header stats stopped following the table's search, filters and tabs: a table state visit is an `only: ['envelope']` partial, which never asks for `regions`, so the widget kept its first answer, where v5's `InteractsWithPageTable` widgets re-render. A partial reload of the painted page that asks for the envelope now draws each lazy widget inline with it and declares no widget region (`Page::redrawsEnvelope()`), so laziness holds for the first paint only, as v5's lazy component loads once and then updates with its page. Defaulted over the two options the verification named (the renderer adding the widget regions to a table visit's `only`, or eager widgets beside a table): it needs no wire change and covers every envelope partial. Red first: `LazyWidgetsTest` "redraws the widgets with the envelope on a partial".

## Member 4: lazy relation managers, loaded when visible

**Where v5 does the work.** `panels/src/Resources/RelationManagers/RelationManager.php` uses `CanBeLazyLoaded`, so a manager is lazy unless `$isLazyLoaded = false`, and Livewire's lazy component loads when it enters the viewport.

**Decision.** `Table::deferLoading()` takes `whenVisible`, which withholds the rows with the `visible` trigger instead of `load`; the renderer's table asks for them when it enters the viewport, through the observer a withheld container already used, now one composable (`useOrielOnScreen`). `RelationManager::isLazyLoaded()` reads `$isLazyLoaded ?? true`, and a lazy manager's table uses `deferLoading(whenVisible: true)` unless `table()` declared its own deferral.

**BREAKING.** A relation manager's table arrives without rows and fetches them when it scrolls into view. To draw the rows with the page set `protected static ?bool $isLazyLoaded = false;`. Wire: a manager table carries `withheld: "visible"` and no rows on the first response. No stored fixture changed.

**Divergences.** None beyond ADR-0162's.

**Tests.** Red first: renderer `tests/deferred-loading.test.ts` "asks for its records only once it enters the viewport" (failed before the change); core `RelationManagerLazyTest` "lazy loads a manager that says nothing" pins the default.

**Amendment (2026-11-27, integration).** Pressing Save scrolls the managers below a page form into view, so their follow-ups ran on the server beside the submit; Laravel saves the whole session when a request ends, and a follow-up that started before the submit flashed its validation errors and ended after wrote them away, so the reader saw no message (the playground's repeater error tests failed under load). The renderer's deferred registry now keeps a page form's submit on its lane until the scope reloads in flight have landed, and holds a scope reload asked while a submit waits or runs. Inertia's own `Deferred` and `WhenVisible` requests (deferred regions, lazy widgets) are outside the registry and keep the hazard. Red first: renderer `tests/deferred-loading.test.ts` "sends a page submit only once the follow-up in flight has landed" and "holds a follow-up asked while a page submit is on the server".

**Amendment 2 (2026-11-27, the session race on the server).** Inertia's `Deferred` and `WhenVisible` requests (deferred regions, lazy widgets) and any other read reach the server beside a write the renderer cannot order, from the same tab or another. The server seam closes it. Laravel offers three: session blocking (`Route::block()`) serializes only routes that opt in, needs a lock capable cache and still lets a read landing between a submit and its redirect age the flash away; the precognitive request attribute skips the save but also changes validation and the `precognitive()` helper, an abuse of an unrelated switch; `Store::setHandler()` lets one save be dropped. Core registers `Http\SkipUnchangedSessionWrite` on all five routes `Page::route()` registers (so every resource and manager route), and it drops the end of request save of a request that changed nothing in a session it found established (more than the token) with nothing flashed, carrying the same id the request's cookie named, and that is a partial reload, a non Inertia XHR or a POST (a full GET has its URL stored after the comparison). Such a save would write back exactly what the request loaded, so dropping it loses nothing and can no longer clobber a concurrent write. It holds for the file, database, redis and cookie drivers alike, since all four write the whole payload on save (the cookie driver writes no cookie). Kept from the renderer: d8ce84c's lane. **Still open:** a read that starts while a flash is pending: it delivers the flash and must age it, so it saves as before. That is the window between a submit's own end and the redirected GET its XHR follows, and a read after a non navigating write's flashed notification. Closing it needs the server to tell a background read from a visit, which Inertia's requests do not say (Inertia's visit interceptors are internal API); a renderer marker header is the option left for the maintainer. Red first: `SessionReadRaceTest` "leaves a write that lands during a follow-up read in the store" (file and array drivers), with the positive control that a read which writes, or finds a flash, still saves.

## Part 3: the drawn row gate on the resource's routes and the prefill read

**Where v5 does the work.** `mountAction()` refuses an action hidden or disabled for its record, whatever page mounts it. For bulk actions v5 has no per row visibility: its per record checks are `isRecordSelectable()` (`tables/src/Concerns/HasBulkActions.php`, applied to every selection) and the opt in `authorizeIndividualRecords()` (`actions/src/Concerns/CanBeAuthorized.php`).

**Decision.** `EditRecord::destroy()`, `restore()` and `forceDestroy()` ask `Table::refusesRowWrite()` over the list table's row actions and the edit and view pages' header actions together (`InteractsWithHeader::headerActionsFor()`), so a write passes when any action targeting the route draws visible and enabled for the record, and is refused with a 403 when every one is hidden or disabled; a route no action targets is left to the policy, as ADR-0162's. The manager's prefill read (`show`) is refused with a 403 when every row action prefilling from it is hidden or disabled for the row (`Table::refusesRowPrefill()`). Bulk routes keep v5's check: the selection drops a row the table's `checkIfRecordIsSelectableUsing()` refuses, which it already did.

**Tests.** Red first: core `ResourceDrawnWriteTest` (2 failed before the change), `RelationManagerDrawnWriteTest` "refuses the prefill read" (failed before the change).

## Defaulted

- `ReplicateAction` keeps posting at once. v5's opens a modal headed "Replicate :label" with a Replicate submit and no description or icon; an Oriel modal with no form and no confirmation does not exist, so following v5 needs a decision on that modal (listed for the maintainer).
- Per widget laziness is the band, not `content()`.
- The bulk presets with no table model are headed by their label.

## Amended records

ADR-0008, ADR-0059, ADR-0099, ADR-0101, ADR-0147, ADR-0160, ADR-0161 and ADR-0162 carry a dated note pointing here.
