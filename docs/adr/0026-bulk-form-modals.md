# ADR-0026: Bulk action form modals

Status: accepted

Date: 2026-07-18

## Context

ADR-0019 shipped bulk actions and, following the Filament shape of the time, guarded `BulkAction::schema()` to throw: a bulk action could confirm through a dialog but could not open a form modal to collect input. The Filament parity report records this as the one real divergence in the otherwise strong tables actions and selection domain. Verifying v5.1.1 live shows the guard is now wrong: `BulkAction extends Action` with no override of the schema or form machinery, so it inherits the full `HasSchema` trait, and a bulk action opening a form modal (`schema()` plus an `action()`, prefilled with `fillForm()`) is standard v5. So the divergence is a guard to retire, not a feature to invent, and the modal chrome and submission path already exist from ADR-0018.

The decisions were taken at the protocol v3 checkpoint (Round 3, B1 to B4). This record captures the locked round. Only the surrounding rounds' core shipped in the 8.5 baseline session; this record's implementation is the next step, noted in Consequences.

## Decision

### D1: schema() un-throws on BulkAction, inheriting the ADR-0018 modal rules

The ADR-0019 `schema()` guard on `BulkAction` is removed. A bulk action with a schema follows the ADR-0018 D2 modal action rules unchanged: a schema requires an `action` and forbids a `url`, the modal chrome is the unified `modal` prop, and the `:count` token stays available in `modalDescription` and is interpolated client side against the live selection. This supersedes the ADR-0019 guard.

### D2: The POST merges form data with the selection envelope, guarded against key collision

A submitted bulk form posts the form field data merged with the existing ADR-0019 and ADR-0022 selection envelope (`records`, `mode`, `deselected`). Because the two share one body, a construction time guard rejects a form field named `records`, `mode`, or `deselected`, so a form can never shadow a selection key. The application validates the form input and the selection independently, documented so an integrator does not assume one covers the other.

### D3: Selection aware prefill is deferred

Filament's `fillForm()` can prefill a bulk form from the selected records. Oriel defers this: the zero fetch default of ADR-0018 stands (a bulk form opens instantly on its schema defaults with no round trip), and a selection carrying GET that resolves a prefill from the selection is a future opt in. The parity row lands partial with this note rather than claiming full `fillForm` parity.

### D4: Selection persists after a successful bulk form action, with pruning deferred

After a successful bulk form action the selection persists, matching both Filament's default (`shouldDeselectRecordsAfterCompletion` is false) and Oriel's own ADR-0019 D2. The known wrinkle is that an action changing a filtered attribute (changing role while the table is filtered to a role) leaves the updated rows outside the current filter on refresh though their keys stay selected. Pruning those phantom keys correctly requires server reconciliation, because the client only sees the current page and a client only prune would wrongly drop genuine cross page selections. That reconciliation (the client sends its selection keys on reload, the server intersects them with the full matching set through the ADR-0022 `matchingKeys()` and echoes the survivors) is recorded as a scoped follow up rather than built now, so this session's selection behaviour is unchanged and the wrinkle is a documented limitation until it lands.

### D5: Demo and the parity edit

The playground grows a "Change role" bulk action (a role `Select`) as the end to end demo. When the feature ships, the parity scorecard's "one real divergence (bulk actions cannot open a form modal)" clause is deleted, since the divergence is closed.

## Consequences

The decisions are locked, but the implementation (the core un guard and reserved key guard, the additive bulk form fixture, the renderer bulk form modal, the "Change role" demo, and the feature and browser tests) is the deferred half, carried to the next session as the first descope of the 8.5 baseline session. The parity scorecard edit in D5 is deliberately held until the feature ships end to end, so the report does not claim a closed gap while the renderer cannot yet open a bulk form modal. The selection reconciliation of D4 is a separate future record.

## Rejected

Deselecting after a bulk form completes, rejected per D4 as inconsistent with ADR-0019 D2 and Filament's default. A client side selection prune, rejected per D4 because it breaks cross page persistence.

## References

Filament v5.1.1 verified live: `BulkAction extends Action`, the inherited `HasSchema::schema()`, `fillForm()`, and `CanDeselectRecordsAfterCompletion` (default false). Supersedes the ADR-0019 `schema()` guard. Builds on ADR-0018 (the modal action mode and D2 rules), ADR-0019 (bulk actions and the D2 selection persistence), and ADR-0022 (select all matching and `matchingKeys()`).
