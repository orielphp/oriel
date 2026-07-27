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

## Amendment (2026-07-27): selection reconciliation, designed and filed rather than half-built

D4 recorded the phantom-key wrinkle and deferred the fix as "a separate future record". It has since been the longest-standing filed item, and ADR-0040 S2's selectability predicate gave it a second failure mode, so it was re-opened this session to be either shipped or written down properly. It is written down. The reason is below, and it is not bandwidth.

**The defect, exactly.** A bulk action's visit is `preserveState: true`, so the client's selection survives it unless `deselectRecordsAfterCompletion()` is set. After the action completes the client may therefore hold keys for records that no longer exist (a bulk delete), or records that still exist but are no longer selectable (an action that flips the attribute `checkIfRecordIsSelectableUsing()` reads). The banner's count is then wrong, and the next bulk action posts keys the server has to discard.

**The obvious client-side fix is wrong, and so is the near-miss.** Pruning to what the client can see was already rejected in D4 because a selection legitimately spans pages. Intersecting the selection with the keys the REFRESHED PAGE OR REGION contains fails for the identical reason and is worth naming separately, because it reads like server authority and is not: a page is a slice of the matching set, so a reader who selected forty rows across four pages and then ran an action would come back holding only the ten the current page happens to render. The authoritative set is not the page. It is `matchingKeys()`, which is the whole matching set with the search, the filters, and the ADR-0040 S2 selectability predicate all applied, and which already exists for exactly this class of question.

**The design, which the next session executes rather than re-derives.**

- *Who computes.* The server, through `matchingKeys()`. Survivors are the client's submitted keys intersected with it. A non-existent key drops because it is not in the matching set; a newly non-selectable key drops because the predicate is applied inside `matchingKeys()`. Both named failure modes fall out of one intersection.
- *Where the client's keys come from.* They are already on the server: the bulk action POST carries the ADR-0022 D5 envelope (`records`, or `mode` plus `deselected`). No new request is invented, and no GET has to carry a selection, which is the transport wall that ADR-0026 D3 and ADR-0041 P2 both hit.
- *How the survivors get back.* The action's response is a redirect, so the survivors cannot ride its body. **RESOLVED 2026-07-27 (maintainer): they ride a TABLE-SCOPED prop, not the shared `oriel` bag.** This paragraph originally proposed the bag, keyed by the ADR-0037 table identifier, and that was the wrong channel for two reasons that the keying papers over rather than fixes. The bag is page-global and ONE-SHOT: it is built for a notification, something consumed once and then gone. A reconciled selection is neither. It is STATEFUL, it is what the table's banner keeps reporting until the reader changes it, and a one-shot channel means the survivors are correct for exactly one render and then unavailable to anything that re-reads them. And it is PER-TABLE by nature, which ADR-0037 already settled for the general case: two tables on a page need distinct namespaces, and a shared bag with a key inside it is a namespace bolted onto a channel that does not have one, rather than a channel that is scoped. A table-scoped prop is both stateful and namespaced by construction, so neither property has to be re-established by convention. The next session executes this without re-deciding it.
- *Who calls it.* The application, because the handler is application-owned and Oriel registers no routes. The surface is one call beside the work the handler already does, in the same family as `matchingKeys()` and `filteredQuery()`, and the documentation presents it as part of the bulk-action recipe rather than as an optional extra.
- *The two modes are not symmetric, and this is the part that is easy to get wrong.* In `all` mode the count is `total - |deselected|` and `total` refreshes from the server on the redirect, so the count largely self-heals; what reconciliation owes that mode is pruning a deselected key that no longer matches, so the exclude list cannot quietly grow forever. `explicit` mode is where the phantom keys and the wrong count actually live. A fix that only proved itself against `all` mode would prove nothing.
- *Honesty of the count.* The banner reports the survivors, not the submitted set, and it never reports a number the server did not stand behind.

**Why it is not this session's work.** It is a new server-to-client channel, a new core call, renderer adoption keyed by table identity, and coverage in all three repos, for a capability with two asymmetric modes. That is a bundle, not a housekeeping item, and half of it (say, the core call with no channel) would leave the defect exactly where it is while looking addressed. It is filed as its own roadmap row with this design attached.

D4 stands otherwise: the selection still persists after a successful bulk action, matching v5's default, and the wrinkle remains a documented limitation until the row above ships.
