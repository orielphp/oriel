# ADR-0050: Bulk prefill from the selection, and ActionGroup submenus

Status: accepted

Date: 2026-07-31

## Context

Third election item 3 shipped in two pieces on 2026-07-29 (ADR-0044 for the table header region, the ADR-0026 amendment 2 for selection reconciliation) and left two behind: bulk `fillForm()` prefill from the selection, and ActionGroup submenus. This record closes both, and with them item 3.

The two arrived with very different shapes of debt. The submenu had been deferred three times, each time with the same reasoning restated (ADR-0015 D2, ADR-0040's audit, the parity row's 2026-07-27 re-annotation), and that reasoning was correct: a submenu is a second portalled overlay with its own focus and keyboard model, which is renderer work rather than sugar. Bulk prefill had been deferred once for a reason that was never about the feature at all. ADR-0026 D3 named the blocker as transport, ADR-0041 P2 confirmed it by catching the roadmap sizing it as a validation problem, and the parity row split the transport out as a blocker of its own so it could be scheduled without riding its consumer. Both halves therefore came in already designed as far as anyone had gone, and what remained was to elect the transport and to find out what a prefill over N records is supposed to SAY.

## Filament v5.7.5 verified

Verified against a shallow tag-clone of `v5.7.5`, the current stable release, published 2026-07-31T03:14Z. Every claim below carries its source path. Research decays, so this re-verifies rather than inherits, and it corrected two things this session was about to get wrong.

**`fillForm()` and what a bulk closure receives.** `fillForm(array | Closure | null $data)` wraps a `mountUsing` closure that calls `$schema?->fill($action->evaluate($data))` (`packages/actions/src/Concerns/CanBeMounted.php:33-42`). The closure resolves `$records`/`$selectedRecords` to `getIndividuallyAuthorizedSelectedRecords()` and `$recordsQuery`/`Builder` to `getSelectedRecordsQuery()` (`packages/actions/src/Action.php:573-574`, `:594-596`). It evaluates synchronously in `mountAction()`, before the modal opens (`packages/actions/src/Concerns/InteractsWithActions.php:186-191`).

**Select-all materializes.** One code path serves both modes: `whereKeyNot($deselected)` or `whereKey($selected)` (`packages/tables/src/Concerns/HasBulkActions.php:301-306`), then `$query->get()`, fully hydrated (`:283-285`). `chunkSelectedRecords()` is the only opt-out, and there is no select-all guard.

**v5 has no differing-values rule, anywhere.** `$schema->fill()` takes a flat array and nothing in the prefill path merges, intersects or uniques anything. The author's closure is the entire mechanism. This is the single most load-bearing finding in the record, because it moved D2 from "pick a merge rule" to "there is no merge rule to pick".

**`deselectRecordsAfterCompletion()`** defaults false (`packages/actions/src/Concerns/CanDeselectRecordsAfterCompletion.php:9`) and runs inside a `finally`, so it fires even through `Halt` (`packages/actions/src/Action.php:675-686`). It is a full reset, never a prune, and nothing in v5 prunes a stale selection. Oriel's ADR-0026 amendment 2 reconciliation therefore remains strictly past v5, and this record does not touch it.

**A bare nested ActionGroup is a submenu.** `hasDropdown()` defaults true (`packages/actions/src/Concerns/HasDropdown.php:9`), and `toEmbeddedHtml()` keeps such a group as a single entry rendered through its own `toHtml()`, producing an independent floating panel placed `right-top` (`packages/actions/src/ActionGroup.php:149`, `:494-512`, `:554-560`). Depth is unbounded, because that recursion has no limit. `dropdown(false)` instead appends the child actions to `$actionLists` as a bare block separated by a CSS divider, with **no heading**.

**v5's submenu has no keyboard or ARIA story.** The nested trigger emits icon, label and badge only, with no chevron (`packages/support/src/View/Concerns/CanGenerateDropdownItemHtml.php:102-155`). No `role` attribute appears anywhere in the dropdown views. The only keyboard hooks are `keyup.enter`/`keyup.space` on the trigger (`ActionGroup.php:538-540`), and `packages/support/resources/js/components/dropdown.js` is 101 lines with no submenu handling and no `ArrowRight` at all.

### The correction verifying bought

The first cut of `selectedKeys()` gated both modes by the search and filters unconditionally, and the test docblock asserted that v5 gated neither. Both were wrong, and checking the claim rather than shipping it is what found it. v5 applies `filterTableQuery($query)`, which is filters AND search (`packages/tables/src/Concerns/HasRecords.php:38-42`), to the selected-records query — but only `if ($table->shouldDeselectAllRecordsWhenFiltered())` (`HasBulkActions.php:323-325`), a flag defaulting to true (`packages/tables/src/Table/Concerns/HasFilters.php:42`). Selectability is applied in both branches regardless (`HasBulkActions.php:288-292`).

That conditional matters in Oriel because Oriel ships the same flag, as a client instruction: `deselectAllRecordsWhenFiltered(false)` emits `keepSelectionWhenFiltered` and the renderer keeps the selection across a query-state change. So on such a table the reader legitimately holds keys outside the current filter, and re-gating them server-side would resolve three keys for a banner honestly counting forty. The flag would have been a lie. `selectedKeys()` now honours it, matching v5's choice at v5's own place, while reconciliation keeps gating unconditionally because ADR-0026 amendment 2's whole point is that an action moving a record OUT of the current filter should drop it.

## Checkpoint verdicts

Two rounds, protocol v3. Round 1 batched D1 to D3; Round 2 adapted, and had to carry two sub-questions D3's verdict opened rather than defaulting them.

### D1 — the selection travels in the query string (elected: recommendation)

The prefill GET carries the ADR-0022 D5 envelope as query parameters: `mode=explicit` plus one `records[]` per key, or `mode=all` plus one `deselected[]` per exception. The table's own query string rides along, and the server re-resolves.

Two pieces of evidence decided this rather than the argument for it. First, the ride-along is not an invention: `fireOrielBulkAction` already does `props.action + window.location.search`, so a bulk request has always carried the table state. Second, the URL-length ceiling needed no new machinery to land in, because a failed prefill already has a settled state — `OrielModal` sets `status="error"` and raises an ADR-0035-classified toast. So the ceiling is STATED rather than defended: in `all` mode it is unreachable in practice, since the selection is described by its exceptions and stays a fixed handful of parameters however many rows are selected; in `explicit` mode a list long enough to overflow the server's request line is rejected into that existing failure state.

The prefill POST alternative was refused for breaking the ADR-0018 D3 read-only GET seam, needing a new `nonVisit.ts` entry, and walking into rule 6's CSRF blindness, whose precedent is the ADR-0033 cell edit that shipped green in both Pest layers while 419ing on every live click. The server-side-token shape was refused for inventing request-spanning state Oriel does not have.

**`Table::selectedKeys(Request)`** is the resolution half, and it closes a gap wider than the transport. All three playground bulk handlers hand-rolled the same lines, and every one of their explicit branches trusted the posted list after nothing but an `exists:` rule. So the two modes were held to different standards, and the weaker one was the one an author reached for first: `all` mode went through `matchingKeys()` and got existence, search, filters and the ADR-0040 S2 predicate, while `explicit` mode got none of them. `selectedKeys()` holds both to the all-mode standard, preserves the claimed order with duplicates dropped, and reads a missing or unrecognised mode as `explicit`, the narrower answer, on the same reasoning `tableState()` uses for a malformed query string.

Only `selectedKeys()` ships, not the `selectedQuery()` twin the recommendation floated. A second member can be added when a second consumer asks, per the standing rule on seams; today `matchingKeys()` and `filteredQuery()` already cover the streaming case the twin would have served.

### D2 — the author decides, and an omitted key is how disagreement is said (elected: recommendation, without the helper)

Research moved this decision before it was asked. Oriel's prefill endpoint is app-owned, so there is no Oriel code between the endpoint's JSON and the form that could impose a merge — and v5 has no merge either. So the contract is not a choice between merge rules, it is the mechanism by which "no common value" is expressible at all.

That mechanism already existed and is now named: `OrielForm` applies the prefill over the fields' registry defaults, so a key the endpoint OMITS leaves its field at its own default. Returning the key says "these records agree on this"; leaving it out says "they do not". Common-value-or-blank is therefore what an endpoint writes, not what Oriel imposes, and the documented recipe is four lines.

The optional common-value helper on `Table` was NOT elected, so no sugar ships. That keeps Oriel out of the business of deciding what a differing field should show, which is exactly where v5 stays too.

### D3 — a nested group is a submenu (elected: BREAKING, over the recommendation)

The recommendation was the additive path: `dropdown()` as the explicit opt-in marker ADR-0015 D2 reserved, leaving every shipped nested group a labelled section. The maintainer elected the labelled BREAKING option instead, for full v5 fidelity: a bare nested group IS a submenu, and the reserved marker was never needed.

So ADR-0015 D2 is superseded. Its forward-compatibility promise — that submenus would arrive as an opt-in so today's implicit sections stayed sections — is deliberately broken, with the trade named in the option before it was elected.

The migration is loud rather than silent, which is what makes this safe to execute. A nested group with a `label()` keeps working and becomes a submenu; a nested group with no `label()` now throws, because a submenu's entry is drawn from its label and nothing else; and a group wanting the old flat shape drops its label and calls `dropdown(false)`, which throws if the label stays. There is no configuration under which a group silently renders as something the author did not ask for.

One outcome was better than the option predicted: **both shipped nested-group fixtures stayed byte-identical.** A submenu takes its accessible name from its mandatory visible label, so it carries no `translations.openMenu` bag, exactly as the old section carried none. The same bytes now mean "submenu". Only the flattened reading needed a new key, `dropdown: false`, emitted solely as the explicit false in the true-defaulting form `RepeatableEntry::contained()` established.

`dropdown(false)` on a ROOT group throws. v5 renders such a group's actions inline with no trigger, which is a rendering mode Oriel has no node for, and accepting the call while keeping the trigger would reproduce exactly the kind of inert control the parity doctrine says not to.

### D3a — depth is unbounded (elected: over the recommendation)

The recommendation retargeted the old cap so a group inside a submenu threw, and filed depth as a rung of the descope ladder. The maintainer elected v5's own behaviour, which recurses without limit. `assertNoNestedGroup()` is deleted rather than retargeted, and the renderer's menu body is recursive, which is why it had to become its own component: the old two-level loop was only ever possible because a section could not contain a group.

### D3b — `dropdown(false)` is unlabelled (elected: over the recommendation)

The recommendation kept Oriel's labelled section alive behind `dropdown(false)`, preserving a capability the parity row already recorded as an extension past both v5 forms. The maintainer elected v5-literal: the flattened block carries no heading.

This DELETES a capability rather than rehoming it. A labelled block inside a menu is no longer expressible, and a label on a flattened group throws instead of being quietly dropped. Recorded here as a deliberate narrowing, because the parity row had counted it in Oriel's favour.

### D4 — reka's full submenu model (elected: recommendation)

The submenu is `DropdownMenuSub`, `DropdownMenuSubTrigger` and `DropdownMenuSubContent`, all three of which were **already vendored** in `src/components/ui/dropdown-menu/` and exported. So rule 2's exposure on this feature was nil: no CLI run, and therefore no whole-tree diff to audit and no repeat of ADR-0049's CLI bumping two dependencies and injecting a Google Fonts `@import` alongside the component that was actually requested.

Parity is the floor and v5 has no keyboard model here at all, so the floor is exceeded on four counts, each recorded in the divergences section of the parity report: `role="menu"`/`menuitem`, Right Arrow to enter with Left Arrow and Escape to leave, focus returning to the entry that opened the submenu, and the chevron the vendored trigger already draws. Hover-to-open comes with reka's trigger; suppressing it to match v5's click-only behaviour would have required a vendored edit, which is a rule 2 cost paid to match an implementation with nothing to match.

The ADR-0015 D4 hoisting still holds: a confirming item closes its menu and then opens the dialog, and that is unchanged for an item inside a submenu, because the dialog lives on the group rather than in the menu content.

### D5 — all five interplay pins (elected: recommendation)

Both selection modes asserted at the request level per rule 9, the reconciliation chain after a prefilled submit, the submenu-to-modal chain, and the prefill-versus-stale-verdict case. The descope ladder's tail was not taken.

The error-bag answer is worth stating because it is a property rather than an absence: a prefill is applied ONCE, into the form's initial data, so it is not a live source that could re-assert itself over a verdict. After a rejected submit the prefilled value and the error on the same field coexist, and the reader sees what was rejected rather than a field silently reset to the server's suggestion. The related consequence is that `keepOpen()` on a prefilled bulk action resets to the PREFILLED values rather than to blank, since reset means "back to initial data" and the prefill is part of that.

### D6 — demos and fixtures (recorded as the recommendation)

New fixtures, both additive and pre-flagged at the checkpoint: `fixtures/nodes/action-group-flat.json`, which carries a submenu, a second submenu level and a flattened block in one tree, and `fixtures/nodes/table-bulk-prefill.json`, a bulk action carrying the prefill marker. No existing fixture changed by a single byte.

## Consequences

Item 3 of the third election closes.

The wire moved by exactly one key. `dropdown: false` is the whole protocol delta, and bulk prefill added none at all: `modal.prefill` is the ADR-0018 A4 marker unchanged, and what makes it selection-aware is that the node is a `bulk-action`, so the client appends the envelope. That is worth noting against the election's own claim that no bundle in it touches the protocol — this one nearly did not either.

A latent no-op closed on the way. `BulkAction` inherits `prefill()` from `Action`, so it already serialized `modal.prefill` before today, and the renderer's bulk path passed `undefined` for the prefill URL and dropped it. An author could call `prefill()` on a bulk action and get silence.

The renderer lost a duplicate. `OrielActionGroup` and `OrielTableBulkActionsMenu` each carried their own copy of the section-versus-item loop, and the recursion D3a required is the kind of logic that must not exist twice. Both now render through one internal `OrielMenuItems`.

Two things are filed rather than built. The `selectedQuery()` twin waits for a second consumer. And the common-value helper D2 declined stays declined; if enough endpoints write the same four lines, that is the evidence for adding it.

## Rejected

- A prefill POST, per D1: it breaks the ADR-0018 D3 read-only seam, needs its own answer to that record's containment rule, and lands inside rule 6's testing blindness.
- Resolving the prefill from a server-side token, per D1: it invents request-spanning state Oriel does not have.
- A `Table` helper computing common-value-or-blank, per D2: not elected, and Oriel imposing a merge rule would go past where v5 stops.
- `dropdown()` as an additive opt-in marker preserving the labelled section, per D3: this was the recommendation, and the maintainer elected v5 fidelity over it.
- A one-level submenu cap, per D3a, and a labelled flattened block, per D3b: both recommendations, both elected against in favour of v5's behaviour.
- Suppressing reka's hover-to-open to match v5's click-only trigger, per D4: it costs a vendored edit to match an implementation with no keyboard model.

## Verdicts recorded after the fact (2026-07-31)

Three questions this record left open were revisited in the ADR-0051 session, and each verdict is recorded here rather than in that record, because each is a decision about this one.

- The toolbar-group refusal is KEPT. `toolbarActions()` takes a group and a group nests, so the refusal is headroom held back deliberately rather than a gap: nothing has asked for a third nesting site, and opening one adds a surface with no consumer.
- reka's 4px submenu offset is KEPT. It is the vendored default, it was measured rather than eyeballed, and overriding it would be a cosmetic vendored edit against a v5 implementation that has no offset of its own to match.
- The common-value helper still WAITS. The D2 reasoning is unchanged and the evidence bar is unmet: exactly one endpoint hand-rolls the four lines. A second consumer is what turns it into shared machinery, and the playground's ADR-0050 prefill route is still the only one.

## References

Filament v5.7.5, verified live at tag-clone: `packages/actions/src/Concerns/CanBeMounted.php:33-42`, `packages/actions/src/Action.php:573-574` and `:594-596` and `:675-686`, `packages/actions/src/Concerns/InteractsWithActions.php:186-191`, `packages/actions/src/Concerns/CanDeselectRecordsAfterCompletion.php:9`, `packages/actions/src/Concerns/HasDropdown.php:9`, `packages/actions/src/ActionGroup.php:149` and `:494-512` and `:538-540` and `:554-560`, `packages/support/src/View/Concerns/CanGenerateDropdownItemHtml.php:102-155`, `packages/support/resources/js/components/dropdown.js`, `packages/tables/src/Concerns/HasBulkActions.php:283-292` and `:301-306` and `:323-325`, `packages/tables/src/Concerns/HasRecords.php:38-42`, `packages/tables/src/Table/Concerns/HasFilters.php:42`, `packages/tables/src/Table/Concerns/HasQuery.php:71-82`.

Supersedes ADR-0015 D2 (nesting as a labelled section, and the reserved opt-in marker). Closes ADR-0026 D3 (selection-aware prefill deferred). Executes the transport ADR-0041 P2 re-annotated. Builds on ADR-0018 amendment A2/A4 (the prefill marker), ADR-0019 and ADR-0022 D5 (the selection envelope), ADR-0040 S2 (the selectability guarantee) and its submenu re-annotation, and ADR-0026 amendment 2 (reconciliation, deliberately left gating unconditionally).

## Amended by ADR-0145 (2026-10-19)

The `selectedQuery()` twin ships beside `selectedKeys()` as `Table::selectedQuery(Request)`: `Table::export()` and a playground controller were the second consumer the standing rule waited for.
