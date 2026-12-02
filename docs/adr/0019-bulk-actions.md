# ADR-0019: Bulk actions

Status: accepted

Date: 2026-07-17

## Context

ADR-0011 opened the table with a note that bulk actions and row selection were deferred to a later record, and its feature triage listed `toolbarActions` and selection state under what waits. ADR-0012 added row actions and, in its A1 amendment, relaid the toolbar into a search input on the left and a right aligned group, calling that trailing group the declared home for the column visibility and bulk action controls it deferred, so their arrival would be a placement already reserved rather than another layout change. This record is that arrival: it adds a bulk action that operates on a set of selected rows, the selection model that feeds it, and the toolbar composition that presents it.

The PHP facing vocabulary follows current stable Filament, verified live at v5.6.8 against `filamentphp/filament` on the `5.x` line rather than from memory. Filament composes a bulk action from `Filament\Actions\BulkAction` (which `extends Action`), registers toolbar actions through `Filament\Tables\Table::toolbarActions(array)`, and auto injects the selection checkbox column whenever a visible bulk action exists. Oriel adopts those names and that behavior as its ubiquitous language while leaving Filament's Livewire runtime entirely out: Filament holds the selection in entangled Livewire component properties and resolves select all matching through a live `$wire` round trip, none of which has an analog in a stateless Inertia request. Oriel keeps only the state shape (a set of selected keys) and the record key concept, and sends the keys explicitly on the wire.

The two commitments that shaped every table record shape this one. Submission and state are Inertia native (ADR-0005, ADR-0011 D1): a mutation is an Inertia visit, and the ADR-0018 read only `useHttp` GET stays reserved for modal prefill alone. The builders are closure free value objects (ADR-0016): a bulk action holds plain values and reads nothing at construction, so it serializes the same wherever it sits.

The decisions below were locked at a maintainer checkpoint run under the ADR-0016 protocol v3 (dependency grouped rounds). Round 1 settled the author surface (D1), Round 2 the selection model and submission contract (D2, D3), and Round 3 the toolbar composition, wire shape, localization, and security stance (D4 through D7). Where the checkpoint verdict diverged from the recommendation on the sheet, the divergence is noted on the decision.

## Scope

The v1 surface is a bulk action that posts a set of selected row keys to an application route, the selection affordances that build that set (a renderer injected checkbox column, a per page select all with an indeterminate state, a count and clear control), and the toolbar composition that presents bulk actions alongside always visible plain actions. Selection persists across pagination and clears on a search or filter change, matching the verified Filament default. Select all matching records across every page is deferred with its reasoning recorded. Client side pluralization of the selection count is out of scope, recorded as a single template limitation.

## Decision

### D1: Author surface

`BulkAction::make(string $name)` extends the ADR-0008 `Action`, mirroring Filament v5 where `Filament\Actions\BulkAction extends Action`. It carries the same chrome as an action: `->label()`, `->color()`, `->requiresConfirmation()` driving the unified ADR-0018 modal chrome (`modalHeading`, `modalDescription`, `modalWidth`, `modalSubmitActionLabel`, `modalCancelActionLabel`), and `->action(string $url)` naming the route the selected keys post to. Two construction guards fail fast with an `InvalidArgumentException`, each protecting an invariant that is meaningless for a bulk action: `->url()` is rejected, because navigation cannot carry a selection and Filament's own `url()` returns null under a modal and never folds the selected set into an href, so a URL bulk action would silently ignore the selection; and a `{key}` placeholder anywhere in the action URL is rejected, because there is no single row in a bulk context, the keys travel in the request body (D3, D7).

`Table::toolbarActions(array $actions)` accepts the mix Filament v5 accepts, verified against `Filament\Tables\Table::toolbarActions` (the current name, not the pre v4 `bulkActions()` and not the page level `headerActions()`): a `BulkAction`, an `ActionGroup` of bulk actions, and a plain ADR-0008 `Action` may sit together in one array. A plain action renders always visible in the toolbar's right slot, which is what lets a modal mode "New user" toolbar button close the playground's create, edit, and act loop. Accepting plain actions is the Filament v5 reality and Filament shape is the checkpoint tiebreaker, so it is adopted over a bulk only acceptance set (Round 1 verdict).

A row action and a "same named" bulk action are two builders, not one node reused, because they differ where it matters: the row action targets one record through the `{key}` placeholder and a single record route, while the bulk action targets the selected set through the `records` body and a set route, so their routes, payloads, and handlers all diverge. What they share is chrome (label, color, confirmation, modal), which an author factors into a helper applied to both builders. This is exactly how Filament composes its separate `Action` and `BulkAction` classes from shared configuration, and the playground demonstrates the pattern.

### D2: Selection model

The selection checkbox column is renderer injected whenever the table carries at least one bulk action, and it is never authored, matching Filament v5 where `Table::isSelectionEnabled()` returns true as soon as a visible bulk action exists. The header checkbox selects the current page only and shows an indeterminate state when some but not all of the current page's rows are selected, matching Filament, whose page checkbox scans only the rendered rows and never reflects other pages. A selection count and a clear control accompany the selection.

Selection persists across pagination. The ADR-0011 D1 navigation is a `preserveState` visit, so a selection made on page one survives a move to page two and back rather than resetting on each page load. This is verified in the renderer suite by driving a mocked preserveState page change and asserting the selection ref survives, and in the playground by ticking a row on page one and a row on page two and reading a count of two. Selection is deselected when the search term or a filter changes, and is left intact when sorting or the page changes, matching the verified Filament v5 default, where a single `shouldDeselectAllRecordsWhenFiltered` flag governs search and filters while sort and pagination call only a page reset.

Selection persists after a bulk action completes. This matches Filament's actual default (`deselectRecordsAfterCompletion` defaults to false, verified against source), and in the SDUI redirect model it is also what falls out by construction: the bulk post is a `preserveState` Inertia visit, so the redirect back reloads the table props while the client selection state survives. The checkpoint offered deselect on completion as the recommendation, reasoning that the acted on rows are stale, and the maintainer elected strict Filament persistence instead (Round 2 verdict); the persisted keys that no longer match a loaded row are a benign edge, the same class Filament carries.

Select all matching records across every page is deferred. It requires resolving the selection against the filtered query on the server at invocation time. Filament offers two modes for this (an explicit include list, or a tracking mode that stores an exclude list evaluated against the live filtered query so unchecking one of a hundred thousand rows transfers one key rather than a hundred thousand), and both lean on a persistent component that keeps the current filtered query warm. A stateless Inertia cycle has no such component, so the feature needs a server page abstraction that can name and re-run the table's own query, which is its own planned record. v1 therefore selects within the loaded pages only, and the wire reserves the `mode` field (D3) so the feature lands additively.

### D3: Submission contract

A bulk action is a mutation, so it submits as an Inertia visit rather than the ADR-0018 read only `useHttp` GET: `router.post(actionUrl, { records: [keys], mode: 'explicit' })`, which keeps every mutation on the Inertia visit doctrine that ADR-0005 and ADR-0011 set. The body carries the selected row keys under `records`, which are the reserved `_key` values (D7), and a `mode` field. v1 emits only `mode: 'explicit'`, meaning the keys are the literal selection. The field is present from the first version so that the deferred select all matching feature (D2) adds its tracking mode and its filter state to the body additively, without reshaping it. The checkpoint offered a minimal `{ records: [keys] }` body extended additively later as the recommendation, and the maintainer elected to reserve the mode envelope now (Round 2 verdict), pre committing the shape so the future mode never touches it.

Confirmation reuses the hoisted ADR-0015 and ADR-0018 dialog, with a count aware description (D6). Success is the server's `back()` plus a Notification, and an app may raise ADR-0018 effects on top at its option. Partial failure, where some submitted keys are valid and some are not, is the application's concern: the framework transports the keys and the app's route decides how to report a mixed result. That is a docs note, not framework machinery.

### D4: Toolbar composition

The toolbar keeps the ADR-0012 A1 layout, a search input on the left and a right aligned group, and A1 reserved that right group for exactly these controls. Plain actions (D1) render always visible in the right group. The bulk affordances, meaning the bulk action buttons or their group, the selection count chip, and the clear control, are hidden until at least one row is selected, matching Filament v5, which hides its bulk actions behind a client condition on the selection count. A single bulk action renders as one button; several collect behind one `action-group` dropdown. The checkpoint offered hidden until selection against a disabled until selection alternative, and the maintainer elected hidden, the Filament behavior (Round 3 verdict).

### D5: Wire shape

A bulk action serializes as a distinct node type, `bulk-action`, and not as an `action` node carrying a `bulk` flag. The table gains a `toolbarActions` prop holding the ordered mix of `action`, `bulk-action`, and `action-group` nodes. The distinct type is chosen on three grounds that all favor it. Registry dispatch is a clean type to adapter mapping rather than a runtime branch inside the action adapter. ADR-0002 tolerance degrades an unknown `bulk-action` gracefully on an older renderer, which ignores it, rather than an `action` node with an unrecognized flag rendering as a broken always visible button. And a fixture reads self evidently as a bulk action from its `type` rather than from a boolean buried in its props. Grouping reuses the existing ADR-0015 `action-group` node with `bulk-action` children rather than introducing a new group type. The `bulk-action` node shares the action prop vocabulary (`label`, `action`, `color`, `modal`, `confirm`), so the renderer drives it through the same `useOrielAction` behavior with the selection payload as the only addition (Round 3 verdict).

New fixtures are additive and the frozen fixtures stay byte identical, verified by the byte check. The parity, coverage, and schema guards fail until the new `bulk-action` builder and its fixtures match, which is the intended fail then pass signal, not a regression.

### D6: Localization

The selection count reads `"{count} selected"`, shipped as a wire template and interpolated on the client, following the ADR-0014 `remove_filter` template precedent. The server cannot resolve a `trans_choice` for a count that exists only on the client after a selection is made, so the count is a client dynamic value substituted into a server provided template at render time. The single template is a recorded limitation: it does not pluralize, because a "1 item selected" against "2 items selected" distinction would need ICU plural rules shipped to and evaluated on the client, which is out of scope for v1. The checkbox aria labels (a select row label on each row checkbox and a select all on this page label on the header checkbox), the clear selection control label, and the count aware confirm description all resolve through the `oriel::` namespace at serialization, and the confirm description carries the same client interpolated `{count}` token, since the count is known only when the dialog opens.

### D7: Security and the request body

Only keys travel. The request body carries the selected `_key` values under `records` and the `mode` flag, and never any row data. The application's bulk route validates every key it receives, meaning that each key identifies a real record the current user is authorized to act on, and it never trusts a count: the framework does not vouch for the keys, it transports them, so a tampered body arrives at the route as untrusted input exactly as any request parameter does. This extends the ADR-0011 D3 boundary, where a row exposes only its declared column keys plus `_key`, to the return path, because the `_key` that went out is what comes back, and the route resolves it against its own query under its own authorization. The body key names `records` and `mode` are locked. The playground demonstrates the boundary, and a feature test pins it: an unknown key in the `records` payload is rejected by the route.

## Consequences

A table with a bulk action now renders a selection column with no extra authoring, a per page select all with an indeterminate header, and a right slot that reveals the bulk buttons, a count, and a clear control once a selection exists, sitting beside any always visible plain actions. A bulk action posts the selected keys as an Inertia visit, confirms through the shared dialog with a count aware message, and on success flashes a notification and lands back on the table with the selection preserved. The wire gains one node type (`bulk-action`) and one table prop (`toolbarActions`); everything else reuses existing action vocabulary, the `action-group` node, and the `_key` row key. Because plain actions are accepted in the toolbar, a create form can live there in modal mode, which closes the playground's create, edit, and act demonstration loop.

Select all matching records is the notable gap, deferred to a server page abstraction, and the reserved `mode` field is what keeps its arrival additive. Client side pluralization of the count is the recorded small limitation of the single template.

## Alternatives considered

A bulk only `toolbarActions` acceptance set was weighed against also accepting plain actions. It is a smaller surface, but it diverges from Filament v5, which accepts a mix, and it would leave the New user demo without a home. Filament shape is the tiebreaker, so plain actions are accepted (D1).

Deselecting the selection after a bulk action completes was the recommendation, on the reasoning that the acted on rows are stale. It was set aside for strict Filament persistence at the checkpoint (D2). A minimal `{ records }` body extended additively later was the recommendation for the submission shape; a reserved `{ records, mode }` envelope was elected instead, pre committing the shape so the deferred select all mode never reshapes the body (D3).

An `action` node with a `bulk: true` flag was weighed against a distinct `bulk-action` type. The flag adds no new type, but it conflates single row and set behavior in one adapter, reads less clearly in a fixture, and degrades worse on an older renderer, so the distinct type was chosen (D5).

## Rejected

- Porting Filament's Livewire selection transport: the entangled `$selectedTableRecords` and `$deselectedTableRecords` properties, the `$wire.set` and `$wire.mountAction` calls, the `getAllSelectableTableRecordKeys` round trip, and the Table to Livewire back reference are all Livewire runtime plumbing with no place in a stateless Inertia cycle. Only the state shape (a set of selected keys) and the record key concept are kept.
- A dedicated JSON bulk endpoint in the style of a table API: rejected for the same reason ADR-0011 D1 rejected one for table state, namely that a mutation stays an Inertia visit and the ADR-0018 `useHttp` GET is reserved for read only prefill.
- A new `bulk-action-group` node type: the existing `action-group` holds `bulk-action` children with no new concept, so a parallel group type would be indirection.

## Deferred to later records

- Select all matching records across every page, which needs a server page abstraction to resolve and re-run the table's filtered query at invocation time, and the tracking mode (an exclude list against the live query) that makes it cheap. The `mode` field is reserved for it.
- Client side pluralization of the selection count, which needs plural rules on the client.
- A bulk action form modal (a `BulkAction` with an inline `->schema([...])` that collects input applied to the whole selection, which Filament supports): a v1 bulk action is an action with an optional confirmation, and `BulkAction::schema()` fails fast so the untested path cannot ship silently.
- A per record selectable predicate (Filament's `checkIfRecordIsSelectableUsing`), a maximum selectable count, and the checkbox position enum, all author facing selection config Filament carries that no consumer needs yet.

## References

Filament v5 bulk action, toolbar, and selection API verified live at v5.6.8 against `filamentphp/filament` on the `5.x` line: `Filament\Tables\Table::toolbarActions(array)` and `Table::isSelectionEnabled()`; `Filament\Actions\BulkAction` extending `Action`, with `requiresConfirmation()`, `deselectRecordsAfterCompletion()` defaulting to false, and `url()` non functional under a modal; `Filament\Actions\BulkActionGroup` for grouping; the current page select all with an indeterminate state and the `shouldDeselectAllRecordsWhenFiltered` flag governing search and filters but not sort or pagination; and `HasRecords::getTableRecordKey()` resolving a stable string row key. Builds on ADR-0002 (canonical form and tolerance), ADR-0005 and ADR-0011 D1 (Inertia native submission and URL state), ADR-0008 (the action), ADR-0011 D3 and D5 (the security boundary and the reserved `_key`), ADR-0012 A1 (the reserved right slot), ADR-0014 (the localization pipeline and the `remove_filter` template precedent), ADR-0015 (action groups and confirm hoisting), ADR-0016 (the concern trait topology and the checkpoint protocol v3), and ADR-0018 (the unified modal chrome and the effects channel).

## Amendment (2026-07-17, ADR-0020)

The D4 placement of the selection affordances is superseded by ADR-0020, which aligns the table to Filament: the selection count and the clear control move into a banner directly above the table header, and the bulk actions collect behind one leading edge trigger rather than sitting in the ADR-0012 A1 right group. The selection model (D2), the submission contract (D3), the `bulk-action` node (D5), and the client interpolated count template (D6) are unchanged; only the placement moves.

## Amendment (2026-12-02, code review C2-07)

A table's selection is switched on by a VISIBLE bulk action, as v5's `isSelectionEnabled()` counts (`tables/src/Table/Concerns/HasBulkActions.php`, the loop over `getFlatBulkActions()` asking `isVisible()`). `hasBulkAction()` and `ActionGroup::containsBulkAction()` ignored visibility, so a reader whose bulk actions were all hidden (an authorization `visible()` closure) still got the selection translations, the group selection keys on a grouped table and the extra COUNT for `pagination.total`, with no checkbox drawn. Both now take a visible-only mode that the selection reads use. The construction time refusals (`selectable(false)` beside a bulk action, a bulk action in a header region) stay structural, so they do not depend on who reads the page. BREAKING for a reader with no visible bulk action: the table carries no selection translations, no `pagination.total` for the count and no group selection keys, and an explicit `selectable()` beside only hidden bulk actions now sends `selectable: true`, since no bulk action node is left to imply the checkbox column.

## Amendment (2026-12-02, round 24)

A bulk action, alone or in the bulk actions menu, that sets `modalCancelAction(false)` no longer draws a Cancel button in its confirmation, as v5 hides it. The three surfaces (group, bulk menu, lone bulk action) now take their confirmation props from one `confirmDialogProps()` in the renderer. BREAKING for a bulk confirmation that relied on the Cancel. Test: renderer `tests/bulk-confirmation-props.test.ts`.
