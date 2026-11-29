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

## Amendment 2 (2026-11-28): a confirmation, the arguments and the fixture

A confirmation-only action now opens from the address. v5's `mountAction()` refuses only an action with no modal, and a confirmation is a modal in v5 (`CanRequireConfirmation::isConfirmationRequired()`), so the divergence above is withdrawn. The server answers `mountedRecordAction` for an action whose `isConfirmationRequired()` is true (a new public reader under v5's name); the renderer's `useOrielTableMountedAction()` hands the substituted node back as `confirming`, and `OrielTable` draws it with `OrielAction` under a `hidden` wrapper and its new `opened` prop, which opens the confirmation on mount and emits `confirmationClosed`; the dialog portals out, the action posts only on the reader's confirm, and closing takes the two parameters off the address. An action whose confirmation reads its record on a mount pass sends that pass first, as its click does.

`tableActionArguments` is read where v5 reads it, but not trusted as v5 trusts it. v5 binds it with `#[Url(as: 'tableActionArguments')]` (`InteractsWithActions.php:76-79`) and mounts the action with those arguments as given, so every closure of the action reads the link's values as `$arguments`: v5 trusts the link. Oriel's arguments are the author's, sealed to the action's request (ADR-0123), so a link-chosen value would let a reader pick something the author did not offer. The address opens the action only when the parameter is an array whose every member is an argument the action declares with `arguments()`, compared as strings; an extra member, another value or a scalar opens nothing, and absent opens as before. The values are never handed to the action.

The prop gets its fixture, `fixtures/nodes/table-mounted-record-action.json` (a list answering record 2's `view` action), built in `tests/BuilderParityTest.php`.

Tests: core `tests/TableActionFromUrlTest.php` (a confirmation answered; arguments matching or absent answered; undeclared, another value, an extra member or a scalar refused); renderer `tests/table-mounted-action.test.ts` (the confirmation handed back substituted, the address cleared on its close), `tests/actionArguments.test.ts` (`opened` opens the dialog, posts on confirm, emits once), `tests/table-row-actions.test.ts` (the table draws it with no trigger in view and drops it on close, mutation checked). Owed browser proof: a visit naming a confirmation action opens its dialog with focus inside, cancelling leaves the address without the parameters and sends no request, and an axe scan of that dialog in light and dark.

## Amendment 3 (2026-11-29): the link's arguments reach the action

The maintainer decided on 2026-11-28 to trust `tableActionArguments` as v5 does ("Trust them like Filament"), and ADR-0170 gives a closure an `$arguments` to receive them. Amendment 2's matching check is replaced. v5 mounts the link's values as the mounted action's arguments (`InteractsWithActions.php:76-79`, the page view's `mountAction(..., defaultTableActionArguments, ...)`) and `getMountedAction()` merges them over the action's declared ones (`InteractsWithActions.php:622-623`, `mergeArguments()`), so the link's value wins. Its own safeguards are the ones `mountAction()` already applies to the address (the action resolves for a record the table returns, is not disabled, has a modal), and they stand here unchanged.

Now `Table::mountedRecordActionProp()` merges the link's map over `getArguments()` and adds it to `mountedRecordAction` as `arguments`, sealed to the action's request (`Action::sealArguments()`), only when the link names some; the table's own node keeps the declared arguments for every other row. A parameter that is not an array, an array with a positional member (arguments are a map of names, which the seal refuses), or one holding bytes that are not UTF-8 (the seal is JSON), opens nothing, where v5 would fail on it. The renderer's `useOrielTableMountedAction()` puts that seal on the opened node, so the modal's submit or the confirmation's post carries it, and the handler opens it: `argumentsFromRequest()` on an application's route, the call route for a closure (ADR-0170). The docs say the author validates them.

Divergence: the opened modal's own closures (its fill, heading and visibility, asked when the page draws it or on its mount pass) read the declared arguments, not the link's; only the submit carries the link's.

Tests: core `tests/TableActionFromUrlTest.php` (the merged and sealed arguments with the table's node unchanged and no `arguments` without a link, a hostile value reaching a closure that validates it and refuses, then a valid one written, a positional parameter and one that is not UTF-8 opening nothing; the three matching check cases removed), red before the change. Renderer `tests/table-mounted-action.test.ts` "carries the link's sealed arguments on the action it opens", red before the change. No fixture: the seal is keyed by the application's key, so a fixture cannot hold it; the member is optional and absent from the existing fixture. Owed browser proof: a link with `tableActionArguments` opening a confirmation whose confirm posts the sealed arguments (the request asserted, rule 9).

