# ADR-0168: A record action addressed by URL

Date: 2026-11-28
Status: accepted and built (2026-11-28). The Filament demo's Departments, Post Categories and Authors link their global search results to the list with the View modal open; the playground could not.

## v5, read at source (5.9.0)

`packages/actions/src/Concerns/InteractsWithActions.php:66-79` binds `tableAction`, `tableActionRecord` and `tableActionArguments` to the query string; `filament/resources/views/components/page/index.blade.php:140-142` mounts that action on load with `getDefaultTableActionUrlContext()` (`:111-118`: the record key and `mountedFromUrl`). `mountAction()` (`:140-240`) unmounts silently when the action does not resolve (a missing record included), is disabled, or, mounted from the URL, has no modal ("a crafted link" must not run it). `filament/src/Resources/Resource/Concerns/HasGlobalSearch.php:85-122` `getGlobalSearchResultUrl()`: view page when `canView`, edit page when `canEdit`, else the list with `tableAction=view` when `canView`, else `tableAction=edit` when `canEdit`, else null.

## Decision

- Where v5 does the work, the Livewire page mounting from the query string, Oriel's equivalent seam is the table's serialization: a table without a query string identifier (the page's own) reads `tableAction` and `tableActionRecord` and answers `mountedRecordAction: {action, row}` only when the row action resolves, is visible for the record, inside no group hidden for it, not disabled for it, the record is one the table returns (`Table::findRecord()`, the list's scoped query), and the action has a modal body (children or modal slots). The row is the table's own serialization of that record, so its per row action props, urls and modal text are the ones a click would carry. No new route: the list GET answers it, behind its `viewAny` gate.
- The renderer (`useOrielTableMountedAction`) opens that action's modal once per answer, as the row's click would, and when it closes removes the two parameters with `history.replaceState`, keeping Inertia's history state, so a reload does not reopen it and nothing navigates.
- `getGlobalSearchResultUrl()` takes v5's whole order, the two list fallbacks included. A resource without view and edit pages now appears in global search results for a reader who may view or update the record, where it was left out (behaviour change, v5's).

## Divergences

- A confirmation-only action is not opened from the address: Oriel draws a confirmation inside the clicked button, not on the modal stack. An action whose modal opens after a mount pass is not opened either. Both open nothing, which says nothing false.
- `tableActionArguments` is not read.

## Tests

Core `tests/TableActionFromUrlTest.php` (8): the answer for a record and its action, nothing for a missing record, a record outside the table's query, an action hidden for the record, an unknown action, a confirmation, or no record; the search result url's view, then edit, then null order. Renderer `tests/table-mounted-action.test.ts` (3): the modal opens once for the answered row, nothing opens without an answer, for an action without a modal or for an unknown key, and closing it takes the two parameters off the address with the history state kept (mutation checked: dropping the `replaceState` turns it red). Owed browser proof: on the list page, a visit with both parameters opens the dialog, and closing it leaves the address without them and no request sent.

## Amendment 2026-11-28: an action opened after its mount pass

The integrator's browser check found the divergence above blocking the feature's main case: the core `ViewAction` reads its record on a mount pass, so a resource without record pages linked its global search results to `?tableAction=view`, and a list whose view action is the preset opened nothing, while v5 opens it. The renderer now sends that action's mount pass, as its click does, and opens the modal on the answer (renderer a812d1d, `tests/table-mounted-action.test.ts` red first). The server's answer is unchanged. A confirmation-only action is still not opened from the address. Browser proof: the playground's `BlogTest` opens a post category's View modal from the address and checks that closing it leaves the address without the parameters and sends no request.
