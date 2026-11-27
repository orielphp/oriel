# ADR-0160: The actions bundle

Date: 2026-11-26
Status: accepted and built (2026-11-26). Framework lane of the showcase rebuild (maintainer decision of 2026-11-26: feature parity with the Filament demo). One section per member, in the order built; choices nothing settled were defaulted to v5's shape and are listed under Defaulted.

## Context

The Filament demo's Shop pages use a set of small action capabilities Oriel lacked: a row action whose label, tooltip or disabled state follows its record, a row click that opens a row action's modal, a modal icon, import and export in a page header, a read only view modal, options routes for selects in header action modals, the create page's "Create & create another", and two leftovers of ADR-0159. Each is a member below.

## Member 1: per-row action chrome

**Where v5 does the work (re-read 2026-11-26 at `5.x`).** `label(string|Htmlable|Closure|null)` (`actions/src/Concerns/HasLabel.php`), `icon()` (`support/src/Concerns/HasIcon.php`), `tooltip()` (`actions/src/Concerns/HasTooltip.php`), `color()` (`support/src/Concerns/HasColor.php`) and `disabled(bool|Closure)` (`actions/src/Concerns/CanBeDisabled.php`) evaluate with the action's record injected. The table clones each record action per row (`$reduceVisibleRecordActions($record)` in `tables/resources/views/index.blade.php`), so every closure is asked against the row's record as the row draws. `mountAction()` refuses a disabled action, so a disabled row's modal never opens.

**Decision.** A row action's `label()`, `icon()`, `tooltip()`, `color()` or `disabled()` closure that asks for `$record` (by name or a model type) is left off the action's node and resolved for each row onto the row's reserved `_actionProps`, a map from the action's key to the resolved props, merged over the node's props by the renderer. Only what leaves its default travels: `color` not when `primary`, `disabled` only as `true`, an empty icon or tooltip never, and a row that resolves nothing carries no key. An action the row hides is left out, as for `_actionUrls`. Such an action needs a key (`key()` or a literal label), refused at registration like per-row visibility. A closure that does not read the record resolves once on the node, as before; an action holding a record (a record page header) resolves it against that record. `Action::isDisabledForRecord($record)` asks a per-row `disabled()` of a record, and `isDisabled()` counts it as enabled while no record is held. A per-row `disabled()` makes a row modal name its row, and the page refuses to open the modal of any action disabled for the record it was lent (v5's `mountAction()` refusal, now asked of every action the page answers); a row's options search refuses it too, and the table's options route, asked with no row, leaves such an action's selects to the row route, as it does an action hidden per row (verification, 2026-11-26).

**Divergences.** None in behaviour. The wire sends a per-row map instead of v5's per-row clone.

**Tests.** Red first: `tests/TableRowActionRecordChromeTest.php` (5 of 6 failed before the change: a `TypeError` from the record closure, and no refusal of an unkeyed per-row label; the mount refusal test failed until the page asked `isDisabled()`). Two earlier tests that pinned the old refusal (`ApiReviewActionsTest`, `ApiReviewRoundThreeActionTriggerTest`, "keeps refusing a chrome closure that asks a row action for its record") now assert the per-row answer. Renderer: `tests/table-action-props.test.ts` (both failed before the change).

## Member 2: the record action

**Where v5 does the work.** `recordAction(string|Closure|null)` (`tables/src/Table/Concerns/HasRecordAction.php`) is evaluated per record with the record injected; the table draws each cell as a link when `getRecordUrl()` resolves, else as a `wire:click` button mounting the named action when `getRecordAction()` does (`tables/resources/views/index.blade.php:1301-1320`, v5.9.0), so a url wins. `ListRecords` and the relationship table (`InteractsWithRelationshipTable`) default it to the first of the `view` and `edit` actions not hidden for the record and with no url.

**Decision.** `Table::recordAction(string|Closure|null)` names a row action by its key; the table resolves it per row onto the reserved `_recordAction`, only on a row with no `_url` whose named action is drawn (visible, its groups visible) and enabled for the record. A key no row action carries is refused at serialization. `Table::defaultRecordAction()` applies v5's default unless `recordAction()` was called; the list page and every relation manager apply it. The renderer draws the cell that would hold the record link (the same eligible column) as a real button firing the action through `OrielAction`, named by the action's label, and a click elsewhere in the row clicks that button, so pointer and keyboard take one path; the row gets the record url's pointer cursor and hover. `Action::hasUrl()` answers whether a click navigates.

**Divergences.** No action class name and no Livewire method name: the string is a row action's key. The button's accessible name is the action's label (the cell action's convention), where v5's button is named by the cell's content. A row whose columns hold no eligible cell draws no button, so its row click does nothing, where v5 makes every cell clickable; the record url's anchor has the same placement rule.

**Tests.** Red first: `tests/TableRecordActionTest.php` (an undefined method before the change), renderer `tests/table-record-action.test.ts` (both failed with the source change stashed).

## Member 3: the modal icon

**Where v5 does the work.** `CanOpenModal::modalIcon(string|BackedEnum|Htmlable|Closure|null)` and `modalIconColor(string|array|Closure|null)` (`actions/src/Concerns/CanOpenModal.php:166-181`); `getModalIcon()` falls back to the confirmation triangle when confirmation is required, and `getModalIconColor()` to the action's colour, then `primary` (`:776-793`). The delete, force delete, restore, detach and dissociate presets set their own glyph. The modal view draws it in a tinted circle in the header.

**Decision.** `modalIcon(string|Closure|null)` and `modalIconColor(string|Closure|null)` on every action (the `CanOpenModal` concern), held in the modal chrome as `icon` and `iconColor` and resolved with the rest of it; null clears either. Both count as modal capabilities, so an action with no modal refuses them, and a colour with no icon is refused, as `badgeColor()` is. The colour default is the renderer's (the action's `color`, then `primary`), so a default travels as nothing. The renderer draws a decorative (`aria-hidden`) tinted disc, the callout tint behind the coloured glyph, in the header of a confirmation (button, group item, bulk action) and of a form modal or slide-over.

**Divergences.** No default icon: v5's confirmation triangle and the presets' glyphs are not applied, since each changes every confirmation fixture (`fixtures/**` are the spec) and the look of every confirmation; listed for the maintainer. An item action's confirmation inside a repeater or builder does not draw the icon. A `BackedEnum` or `Htmlable` icon and an array colour are not accepted, as for `icon()`.

**Tests.** Red first: `tests/ActionModalIconTest.php` (4 failed before the change), renderer `tests/modal-icon.test.ts` (2 of 3 failed with the source change stashed; the third is the positive control).

## Member 4: import and export in the page header

**Where v5 does the work.** `ExportAction`'s action reads `$livewire->getTableQueryForExport()` when the Livewire component is a table (`HasTable`), else the exporter's model query, so on a list page an export in `getHeaderActions()` exports the list table as the reader sees it. `ImportAction` needs no table. The demo's list pages put both in `getHeaderActions()`.

**Decision.** A list page hands its header actions to the list table (`Table::pageHeaderActions()`, internal), which answers their export and import routes as it answers its own header's: it wires each one's route and visible columns, finds it on the export, import, upload and example routes, and refuses a key it shares with a table export. The page draws them; the table does not. The list page passes the instances it wired to `withHeader()`, which now takes them, so they are the ones drawn. The four `ListRecords` routes bind their request (`Page::bindRequest()`) and hand `getHeaderActions()` to the table they rebuild. The export carries the page's query string, which already holds the table's state, so a header export submits the reader's search, filters, sort and tab.

**Divergences.** Only a resource list page wires them; an export in an application page's header beside a table names its own `action()`, as before. An export in any other page header has no table to export, where v5 falls back to the exporter's model query.

**Tests.** Red first: `ExportTest` "wires an export action in the list page's header" (failed with the source change stashed) and `ImportTest` "wires an import action in the list page's header" (a 500 before the change).

## Member 5: the read only ViewAction

**Where v5 does the work.** `ViewAction` (`actions/src/ViewAction.php`): key `view`, label "View", gray, `modalSubmitAction(false)`, a Close cancel control, `disabledSchema()` and `fillForm()` from the record's attributes. A relation manager configures its schema as `infolist(defaultInfolist(form(defaultForm($schema))))` (`RelationManager.php:387`), so the infolist wins when declared, else the form is drawn disabled. `RelationManager::isReadOnly()` is true on a resource view page by default (`hasReadOnlyRelationManagersOnResourceViewPagesByDefault()`), and its authorization denies create, edit, delete, attach, detach, associate, dissociate, the soft delete family, replicate and import there, while ViewAction stays. The demo's comments manager draws `ViewAction::make()` over its `infolist()`, and its rows open it on click (member 2's default record action).

**Decision.** `ViewAction`, a preset under v5's name: key `view`, label "View" (`actions.view`), gray, no submit, a Close control. `schema()` takes entries and draws them in an `Infolist` as the modal's content, read against the record the modal is lent: the row's in a table, fetched on the modal's mount pass (the action carries an internal mount, and the page exempts a ViewAction from the refusal of a root `mountUsing()`, since its mount only fetches the row), and the page's record in a record page's header. `RelationManager::infolist(Infolist)` (empty by default) and `RelationManager::viewAction($resource, $parent)` (and `OwnedRelationManager::viewAction()`) build one over the manager's entries, drawn for a row the `view` policy allows; an empty `infolist()` is refused. `getTable($parent, readOnly: true)`, which `ViewRecord::relationTable()` calls, now hides every write action the manager's factories return while `table()` runs, as v5's view page denies them; the routes stay open for the edit page, as before. `Infolist::getComponents()` is added, as Form's.

**Divergences.** No modal heading naming the record (v5's "View {title}"), no eye icon on the row or group trigger, and no `mutateRecordDataUsing()`. No fallback to the form drawn disabled when no infolist is declared: `viewAction()` refuses an empty `infolist()`, and `ViewAction::schema()` takes entries. A hand built action and an `ImportAction` in a read only manager's header are not hidden on a view page, where v5 denies them by class. The parity row is `partial` on these.

**Tests.** Red first: `tests/ViewActionTest.php` (both failed before the class existed, then the root mount refusal failed them until the exemption), `RelationManagerReadOnlyTest` "hides the write factories table() declares when drawn read only" (failed with the source change stashed).

## Member 6: options routes for header action modals

**Where v5 does the work.** Every action modal is a Livewire schema, so a searchable select in any action's modal (a table's header action or a page's header action) searches through the component's own `getSearchResultsUsing()` round trip; nothing is scoped to row or toolbar actions.

**Decision.** A table's options route now answers the async selects of its header actions' modals, beside its row and toolbar actions' (`actionSchemaSelects()` and `findAsyncSelect()`), and of a list page's header actions handed to it (member 4); so a relation manager's header action with a select of its own searches through the manager's options route. On a page registered through `Page::route()`, an action outside any form or table (a page header action, or an action in the page's content) is an options source of its own: `Action::prepareAsyncOptionUrls()` points its modal's async selects at the page's options endpoint, and `Action::findAsyncSelect()` answers them against the action's record, refusing a hidden or disabled action or field. A nested action's selects are answered by the outer action.

**Divergences.** A header action on a resource's own pages (list, create, edit, view) still gets no options url: the resource's options route is static and cannot tell which page's header asked, so such a select needs its own `optionsUrl()`, as before. Listed as a gap.

**Tests.** Red first: `RelationManagerOptionsTest` "points a header action modal's own async select" and `tests/PageHeaderActionOptionsTest.php`, both failing with the refusal of a `getSearchResultsUsing()` with no options route.

## Member 7: create another and Cancel on the resource pages

**Where v5 does the work.** `CreateRecord::getFormActions()` returns the create action, the create another action when `canCreateAnother()` (`static::$canCreateAnother`, default true) and the cancel action; `createAnother()` creates, notifies, empties the form and stays. `EditRecord::getFormActions()` returns save and cancel. The cancel action links to `$previousUrl`, the `url()->previous()` read as the page mounted, else to the resource's index (`getCancelFormAction()`).

**Decision.** `Form::createAnotherLabel(string|Closure|null)` and `Form::cancelUrl(?string $url, string|Closure|null $label = null)` (label "Cancel" by default). The renderer's existing second submit, which a select's create option modal already drew, now works on a page form too: it adds `_oriel_another: true` (`Form::ANOTHER_KEY`, the renderer's `ANOTHER_KEY`) to the body and resets after success, and Cancel is a real link drawn as an outline button, an Inertia visit on a plain click. `CreateRecord` draws both with v5's `$canCreateAnother` and `canCreateAnother()`, and its store, on that key, redirects to the create page with the Created notification instead of the record page. `EditRecord` draws Cancel. The modal create flow is unchanged.

**Divergences.** Cancel links to the list; v5 links to the previous url it read as the page mounted (`url()->previous()`), else the list. No `disableCreateAnother()`, and no `mod+shift+s` key binding on create another. The page returns to the create page through a redirect, where v5 empties the form in place.

**Tests.** Red first: `ResourceTest` "draws Create & create another and Cancel" and "stores and returns to a fresh create page" (both failed before the change), renderer `tests/page-form-actions.test.ts` (both failed with the source change stashed).

## Member 8: the two leftovers of ADR-0159

**Where v5 does the work.** An action is the same object in a dropdown as on a button (`ActionGroup` draws each entry's `toGroupedHtml()`), so a state writing closure runs the same way from a menu item. An action inside a repeater item's schema evaluates against that item's state.

**Decision, first leftover (built).** A state writing item of an action group (`writesState` on the item) now takes the form's reactive pass naming it, after its confirmation, as its button does, or the item action context around it, as a button does (an item action takes no group, so that is only a group drawn under an item action); it used to fall through to a url visit with no url. Renderer only: the server's call lookup already walks into groups.

**Second leftover (not built).** A section header action inside a repeater item still has no `callAction` in the item's forwarding context. Routing the click is one line, but the call must also name the item, and the server's lookup finds the first state writing action with that key and evaluates it with no item scope, so every item's header action would write the first item, or the root. It needs the call to carry the field and item (as an item action's does) and the server to answer it inside that item's expanded schema: S to M, core and renderer together. Left for the next bundle.

**Tests.** Red first: renderer `tests/state-writing-actions.test.ts` "sends the round trip from a state writing item in an action group" (no request before the change).

## Defaulted

Each choice nothing settled, defaulted to v5's shape unless noted, for the maintainer:

- v5's default modal icons (the confirmation triangle, the delete, restore and detach glyphs) are not applied, since each changes every confirmation fixture (not v5's shape).
- The page refuses to mount every disabled action, not only one disabled per row.
- The default record action applies on list pages and on every relation manager, so existing manager rows become clickable.
- `relationTable()` hides the write actions the manager's factories return.
- Cancel goes to the list (not v5's shape, see member 7).
- A `ViewAction` is exempt from the refusal of a root `mountUsing()`.

**Amendment (2026-11-27, ADR-0163).** A confirmation's icon now defaults to `triangle-alert`, and the delete, force delete, restore, detach and dissociate presets draw their own glyph; `modalIcon(null)` returns to the default.
