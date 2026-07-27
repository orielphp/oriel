# ADR-0040: Selection as a capability, and the modal breadth

Status: accepted

Date: 2026-07-27

## Context

This record began as a feature bundle and turned into an audit. Thirteen rows across the two parity domains, `Tables: actions and selection` and `Actions and modals`, rested on one annotation: that they were "convenience sugar over primitives Oriel already has". The parity scorecard called that cluster the largest untested "additive" prediction in the document. Nothing had ever tested it. The primary deliverable of this session was therefore a verdict on that annotation, per row, against current Filament source, with the features descopable behind it.

Every claim below was re-verified against Filament v5.6.7 rather than inherited (the "research decays, decisions keep" doctrine line). Two of those re-verifications corrected the record rather than confirming it, and both are recorded here even though neither shipped a feature.

## The audit

Thirty-four rows were read. Seventeen already read `full` or `oriel-only` and needed no verdict. The thirteen the annotation covered resolved as follows.

**Nine held.** `selectCurrentPageOnly`, `deselectRecordsAfterCompletion`, `extraModalFooterActions`, `cancelParentActions`, `closeModalByClickingAway`, the `selectable()` plus `accessSelectedRecords()` pairing, `headerActions()`, `modalContent()`, and `slideOver()` all compose from shipped primitives. Two of the nine carry a caveat the annotation missed: `slideOver()` needs a newly vendored primitive rather than only a flag, and `headerActions()` needs a table header region that does not exist (below).

**Four did not.** They divide cleanly, and the division is the finding.

`authorizeIndividualRecords()` and `chunkSelectedRecords()` are not Oriel's to build. In v5 both live inside the action pipeline, the code that INVOKES the handler: `authorizeIndividualRecords()` filters the selection inside `getIndividuallyAuthorizedSelectedRecords()` and reports the skipped records through `sendFailureNotification()`; `chunkSelectedRecords()` swaps the collection the handler receives for a `LazyCollection` from `lazyById()`. Oriel's action is a URL to an application route, and Oriel never calls the handler, so there is no seam for the sugar to sit on. These are not unbuilt, they are the application's own three lines, and the parity rows now say so with an example rather than promising a feature.

`checkIfRecordIsSelectableUsing()` looked like a serialized boolean, and half of it is. The other half is that a PHP predicate is not SQL, which v5 resolves by giving up: `canTrackDeselectedRecords()` returns false whenever a predicate exists, so v5's cheap select-all tracking mode and its selectability feature never meet. That is a resolution-semantics decision, not a flag, and it is the substance of S2 below.

ActionGroup nesting depth is a second portalled overlay with its own focus and keyboard model. The annotation filed it under "built on the modal prop and Effect channel", which has nothing to do with it. It stays deferred, re-annotated as a renderer feature.

**The pattern.** Every failure is a row where the work happens inside a runtime Oriel does not own. The annotation was produced by reading v5 method names and asking "could Oriel express this?" The question that predicts correctly is "where does v5 do the work, and does Oriel own that place?" Sugar is only sugar when Oriel owns the seam it sits on.

### Two corrections the audit forced

The row reading `Selection clears on search/filter change | not documented as automatic | oriel-only` is wrong. v5 ships `deselectAllRecordsWhenFiltered(bool|Closure)` defaulting to **true** (`Tables/Table/Concerns/HasFilters.php:42`), applied on search (`Concerns/CanSearchRecords.php:33,56`) and on filters (`Concerns/HasFilters.php:71`). The behaviour is parity, not an Oriel invention, and the row moves to `full`. The opt-out is a genuinely missing API and is filed.

`headerActions()` is not "just a second named slot". v5 renders header actions inside `.fi-ta-header`, beside the table's heading and description. Oriel's `Table` has no header chrome at all: it exposes `emptyStateHeading()` and `emptyStateDescription()` and nothing else. The slot is the easy half; the row actually needs a table header region, which is its own unfiled gap. Re-annotated, not built.

## Scope

Shipped: selection as a capability of its own (`selectable()`, `accessSelectedRecords()`), the per-record selectability predicate in both halves, the two selection flags, and six modal capabilities (`slideOver()`, `closeModalByClickingAway()`, `closeModalByEscaping()`, `cancelParentActions()`, `modalContent()`, `modalContentFooter()`, `extraModalFooterActions()`).

Not shipped, by verdict rather than by bandwidth: per-record authorization and chunked processing (the application's job, now documented), ActionGroup submenus (deferred, re-annotated), and `headerActions()` (blocked behind a table header region, re-annotated).

## Decision

### S1: selection is a capability, not a side effect of a bulk action

`Table::selectable(bool|Closure|null)` enables the checkbox column on its own, and `Action::accessSelectedRecords(bool)` lets a PLAIN toolbar action receive `{records, mode, deselected}` exactly as a bulk action does. Left unset, `selectable` is null and selection is inferred from a visible bulk action, which is ADR-0019 D2 unchanged.

This pairing is v5's own model rather than an Oriel invention: `accessSelectedRecords()` is declared on the base `Action` (`Actions/Concerns/InteractsWithSelectedRecords.php:35`), and `BulkAction::setUp()` merely calls it for you. It is deliberately NOT the `action` node with a `bulk: true` flag that ADR-0019 D5 rejected. The distinction survives: a `bulk-action` node is REVEALED by a selection, while an `action` that opts in stays mounted at all times and is merely disabled while the selection is empty. One node type, one behaviour, plus a payload.

On the wire, `selectable: true` is emitted only when selection is enabled and no bulk action already makes it inferable client side. That is canonical minimisation doing real work: every table shipped before this record serializes byte-identically, and the renderer keeps its existing inference rather than replacing it.

Guards. `accessSelectedRecords()` requires `action()` and refuses `url()`, since navigation cannot carry a selection. It is refused outright on a `BulkAction`, which already carries one; v5 reaches the same place silently through `setUp()`, and saying it out loud avoids a redundant wire flag implying that a bulk action without it does not carry the selection. A table declaring `selectable(false)` beside a bulk action throws at serialization, because that bulk action could never be reached.

The selection translation cluster's gate widens from `hasBulkAction()` to `isSelectionEnabled()`, and the "Bulk actions" menu label keeps the narrower gate, since it is the one string that genuinely belongs to the actions rather than to the selection.

### S2: per-record selectability, in both halves or not at all

`Table::checkIfRecordIsSelectableUsing(?Closure)` takes a record-aware closure under the ADR-0017 evaluation rules. A row it refuses carries the reserved `_selectable: false` and renders no checkbox at all, matching v5, whose blade has no `@else` branch for a non-selectable record rather than a disabled input (`tables/resources/views/index.blade.php:1189`). The reserved row keys widen from `{_key, _url}` to `{_key, _url, _selectable}`, and the ADR-0011 D3 security pin widens with them. Only a refused row carries the key: selectable is the default, so silence is the common case.

The renderer enforces the same answer in three more places, because a checkbox that is merely absent from the template is not a boundary. The predicate goes into the selection composable, so a refused key cannot be selected programmatically, header select-all skips it, and it reads unselected even in all mode, where the default answer is "selected unless excluded".

**The load-bearing half.** `matchingKeys()` evaluates the same closure server side over the resolved set, on both the query path and the array path. A `mode=all` bulk action therefore cannot reach a record the reader had no checkbox to tick. This extends the property ADR-0022 established for search and filters, render equals resolution, to selectability. On the query path the predicate is PHP rather than SQL, so the resolution loads models instead of plucking keys; `lazyById` keeps that memory bounded rather than materialising the matching set.

`filteredQuery()` deliberately does not know about this, and says so in its own docblock. It returns a raw `Builder` precisely so a large set can stream, and a PHP predicate cannot ride a builder. A route resolving a selection on a table that declares a predicate comes through `matchingKeys()`. The playground's own users route was reading `filteredQuery()` and moved, which is the change that turned this from a doc note into a demonstrated defect.

Divergence from v5, recorded: v5 does not filter its select-all query at all. It disables deselect tracking whenever a predicate exists (`Tables/Table/Concerns/HasBulkActions.php:165-176`) and eagerly materialises the selectable keys instead, so the two features never coexist. Oriel keeps both, which is strictly more capable and costs the `filteredQuery()` caveat above.

Header select-all mirrors v5: it toggles only the rows it can tick, and reads fully checked when every such row is ticked, because v5's header checkbox scans rendered checkboxes and a refused row renders none.

### T2: the two selection flags

`Table::selectCurrentPageOnly(bool|Closure)` withholds the ADR-0022 banner's "Select all :total" offer.

Divergence, recorded: v5's getter reads `evaluate($this->selectsCurrentPageOnly) || (! $this->hasQuery())`, so an array-backed table opts in implicitly. Oriel does not, because ADR-0022 D2 deliberately gave the `records()` path full `matchingKeys()` support and a hidden rule would contradict it.

`Action::deselectRecordsAfterCompletion(bool)` is the opt-in inverse of the ADR-0019 D2 persist default, matching v5's name and its `false` default. It is meaningful only on an action that can see a selection, and is refused elsewhere.

Divergence, recorded: v5 deselects inside `Action::call()`'s `finally`, so it fires on a failed action too. Oriel clears on Inertia's success branch only, so a validation failure or a 500 leaves the reader's selection to retry with. That matters more in a stateless model, where the resubmit would otherwise post an empty set. It reaches a bulk FORM modal through a new `succeeded` hook on the modal context, called before the close decision so it also runs under `keepOpen()`.

### M1: the modal's presentation and lifecycle flags

`slideOver()` renders the modal as an edge-anchored panel. In v5 this is the same markup with different CSS; in Oriel it swaps the vendored `dialog` for the vendored `sheet`, which wraps the identical reka `DialogRoot`, so the focus trap, the dismissal guards, the exit transition, and the ADR-0018 close timing are shared rather than forked. The sheet was CLI-vendored per rule 2, byte-identical, with zero new package dependencies; its `showCloseButton={false}` avoids the vendored edit `DialogContent`'s hardcoded close label once forced. `slideOverPosition()` is not ported, and the sheet's width tokens needed a second spelling because the vendored content pins its own width behind a `data-[side]` variant that a plain `sm:max-w-*` cannot outrank.

`closeModalByClickingAway(bool)` and `closeModalByEscaping(bool)` are v5's paired dismissal opt-outs, both defaulting to true. The single in-flight guard ADR-0018 A5 introduced splits into one guard per event, so an author's opt-out and a submit on the wire stay independent reasons to refuse a dismissal.

Recorded at the checkpoint: the recommendation was to port `closeModalByClickingAway()` only and to reject `closeModalByEscaping()` as an accessibility defect, on the reasoning that a keyboard user must always be able to leave a dialog and the in-flight guard already covers the case the flag is usually reached for. The maintainer elected exact v5 parity, so both ship and the accessibility cost is the author's to take deliberately.

`cancelParentActions(bool)` closes this modal and its ancestors together on a successful submit. In v5 this pops the Livewire mounted-action stack inside `unmountAction()`; in Oriel the close is already client driven (ADR-0018 A1), so it is a wire flag that reaches the host rather than a server effect, which makes it sugar over the shipped `Effect::closeAllModals()`. v5's string form, popping to a NAMED ancestor, is not ported: Oriel's stack entries are keyed by a generated id, so it would need a modal identity concept that does not exist and that nothing has asked for.

### M2: modalContent is reframed, not ported

v5's `modalContent()` takes a `View | Htmlable | Closure`. Oriel cannot, and the parity report's own prediction, a security-reviewed `v-html` escape hatch, was rejected on sight. The row is reframed instead: `modalContent(array $components)` puts an arbitrary list of ordinary shipped nodes in the modal body. That makes "view a record in a modal" expressible through an Infolist and needs no escape hatch at all, which is why a row annotated as blocked turned out to be pure composition.

Content and a form coexist. That is v5's semantics rather than an Oriel choice: `action-modal.blade.php:54-70` renders `getModalContent()`, then the schema, then `getModalContentFooter()`, and Oriel renders them in the same order. `modalContentFooter(array)` is the same mechanism below the form, and carries v5's current name (its `modalFooter()` is deprecated in favour of it at v5.6.7). Content alone, with no schema, is a legal read-only modal, which the previous guard forbade.

The three slots ride the node's `slots` map (`modal-content`, `modal-content-footer`, `modal-footer-actions`), so the form fields keep the default slot and the protocol does not move. A `BulkAction`'s ADR-0026 D2 reserved-key guard extends over `modalContent()` too, since a field placed in the body would submit with the rest of the form.

### M3: extra footer actions, and nesting stays deferred

`extraModalFooterActions(array)` puts Action nodes in the modal's footer, after the submit button, which is v5's submit-then-extras-then-cancel order. Only a plain `Action` is accepted: v5 also allows an `ActionGroup` there, and Oriel refuses it for the same reason submenus stay deferred, namely that a dropdown inside a dialog is a second portalled overlay with its own focus model. A `BulkAction` is refused because a footer button is not a selection's dispatch site. The registration placeholder scan and the placeholder scope both recurse into footer actions, exactly as they recurse into a group's children.

ActionGroup nesting depth stays deferred, with the ADR-0015 D2 reasoning restated: a submenu is a renderer feature, not sugar. See the ADR-0015 amendment of this date for the correction to what v5 actually does.

### T3: delivery

Four new fixtures, chosen so each reads as one story: `table-selection.json`, `action-modal-content.json`, `action-modal-footer-actions.json`, and `action-slide-over.json`. No frozen fixture was touched, verified by the byte check. The widened translation gate emits the identical bag for every table shipped so far, which is what kept that true.

The demos spread by fit rather than by convenience. Projects gets S1, because it declares no bulk action at all, so the checkbox column there exists only because the table asked for one. Users gets S2, because the mode=all machinery the predicate has to agree with lives there, and that is the one place real churn to an existing suite was accepted. Notifications gets both T2 flags, because `selectCurrentPageOnly()` on the users table would have suppressed the ADR-0022 offer the existing pins assert. The actions page gets the modal breadth.

Two existing playground pins legitimately moved and are listed rather than quietly edited. The projects table's `td:nth-child(1)` became `nth-child(2)`, because a selection column now precedes the name. The actions page's standalone-action counts grew, because the page grew a section. One pin caught a real regression rather than moving: declaring `toolbarActions()` on a resource opts out of the `ListRecords` DEFAULT create action, so the projects table silently lost its "New project" button until the resource restated it.

## Consequences

Selection is now a capability with three setters, a predicate, and its own wire contribution, held in a `HasSelection` concern rather than inside the toolbar concern it used to be a side effect of. The reserved row keys grew for the third time, and the D3 pin grew with them. `matchingKeys()` gained a responsibility that `filteredQuery()` explicitly declines, which is a seam an integrator has to know about, and the docs now say so at the point of use.

The parity dashboard moves for two different reasons this session, and the split is the audit's headline: some rows moved because something shipped, and some moved because the row was wrong. A reader of the report can now tell which.

## Rejected

- `authorizeIndividualRecords()` and `chunkSelectedRecords()` as Oriel features: v5 implements both inside the pipeline that invokes the handler, and Oriel has no such pipeline. Documented as the application's own code, with an example, rather than promised.
- `closeModalByEscaping()` as a divergence: recommended for rejection on accessibility grounds, elected for exact v5 parity at the checkpoint.
- An `ActionGroup` inside `extraModalFooterActions()`: a second portalled overlay inside a dialog, the same reason submenus are deferred.
- `cancelParentActions('name')`, the string form: needs a modal identity Oriel's generated-id stack does not carry.
- `slideOverPosition()`: a second decision with no demand.
- An implicit `selectCurrentPageOnly` for `records()` tables: contradicts ADR-0022 D2's deliberate full array support.

## Deferred

- ActionGroup submenus, behind the explicit marker ADR-0015 reserved.
- `headerActions()`, behind a `Table` header region (heading and description chrome) that does not exist yet.
- ~~`deselectAllRecordsWhenFiltered(false)`, the opt-out for a behaviour Oriel already has as its only mode.~~ Shipped 2026-07-27, see the amendment.
- Selection-aware `fillForm()` prefill for a bulk form (ADR-0026 D3, unchanged).

## Amendment (2026-07-27): the S2 caveat becomes a guard, and the filter opt-out ships

Two corrections to this record, both made while ADR-0041 was being researched.

**`filteredQuery()` now refuses rather than warns.** S2 left the seam as a documented caveat: `matchingKeys()` applies the selectability predicate, `filteredQuery()` cannot, and the docs said so at the point of use. That put a silently wider result set on a write path behind nothing but a doc note, which is the shape of defect this project has already paid for twice. `filteredQuery()` now throws a `LogicException` naming `matchingKeys()` when the table declares `checkIfRecordIsSelectableUsing()`. `LogicException` rather than the repo's usual `InvalidArgumentException` because no argument is wrong: the call itself is unanswerable, which is the same reason `Envelope` reaches for it. Everything inside the table (`matchingKeys()`, `serializeQuery()`) reaches the filtered builder through a private `searchedAndFilteredQuery()`, so the guard is a boundary on the public call and costs the render nothing. A table with no predicate is unchanged, and ships a positive control beside the refusal per the doctrine line.

**`deselectAllRecordsWhenFiltered(false)` ships.** T2 shipped v5's default (Oriel drops the selection when the search or a filter changes) and deferred the opt-out. The opt-out is now a wire flag, and the flag is POSITIVE: `keepSelectionWhenFiltered: true`, not a false-valued mirror of the setter. The `closeByClickingAway: false` shape from M1 does not transfer, and the reason is the substrate rather than taste. The table's renderer declares its wire props through Vue's `defineProps`, and Vue coerces an ABSENT boolean prop to `false`, so a `deselectAllWhenFiltered` prop would have read as an opt-out on every table that never asked for one; the modal flag escapes this only because it rides inside a nested object rather than as a declared prop. The setter keeps v5's name. It rides only when selection is enabled and only when the author asked for it, so every shipped table fixture stays byte identical. Declaring it on a table with no selection throws, because there is no selection for it to preserve.

## References

Filament v5.6.7, verified live at `filament/filament` on 2026-07-27:

- `Tables/Table/Concerns/HasBulkActions.php`: `selectable()` (109), `isSelectionEnabled()` (116), `checkIfRecordIsSelectableUsing()` (66), `isRecordSelectable()` (90), `selectCurrentPageOnly()` (73), `selectsCurrentPageOnly()` (131), `canTrackDeselectedRecords()` (165).
- `Tables/Concerns/HasBulkActions.php`: `getAllSelectableTableRecordKeys()` (97), `getSelectedTableRecordsQuery()` (284).
- `Tables/Table/Concerns/HasFilters.php`: `deselectAllRecordsWhenFiltered()` (77), defaulting true (42).
- `Tables/Table/Concerns/HasHeaderActions.php`: `headerActions()` (32); `HasToolbarActions.php`: `toolbarActions()` (20); `bulkActions()` deprecated in favour of it.
- `Actions/Concerns/InteractsWithSelectedRecords.php`: `accessSelectedRecords()` (35), `getIndividuallyAuthorizedSelectedRecords()` (72).
- `Actions/Concerns/CanDeselectRecordsAfterCompletion.php`; `Actions/Action.php:667` (the `finally`).
- `Actions/Concerns/CanFetchSelectedRecords.php`: `chunkSelectedRecords()` (25).
- `Actions/Concerns/CanOpenModal.php`: `slideOver()` (165), `modalContent()` (281), `modalContentFooter()` (291), `extraModalFooterActions()` (223), `getModalFooterActions()` (356), `closeModalByClickingAway()` (101), `closeModalByEscaping()` (108).
- `Actions/Concerns/HasParentActions.php`: `cancelParentActions()` (13); `Actions/Concerns/InteractsWithActions.php:726` (`unmountAction()`).
- `Actions/ActionGroup.php:454` (`toEmbeddedHtml()`, the submenu-versus-flat decision).
- `tables/resources/views/index.blade.php:1189` (no checkbox for a non-selectable record), `232-267` and `302-710` (the header and toolbar regions).

Builds on ADR-0011 D3 (the row whitelist), ADR-0015 (action groups, nesting), ADR-0017 (record-aware closures), ADR-0018 and its amendments (the modal prop, the lifecycle, `keepOpen`), ADR-0019 (bulk actions, the POST contract, the selection model), ADR-0022 (select-all-matching, render equals resolution), ADR-0026 (bulk form modals, the reserved-key guard), ADR-0033 (cell links), and ADR-0039 (regions).
