# ADR-0160: The actions bundle

Date: 2026-11-26
Status: accepted and built (2026-11-26). Framework lane of the showcase rebuild (maintainer decision of 2026-11-26: feature parity with the Filament demo). One section per member, in the order built; choices nothing settled were defaulted to v5's shape and are listed under Defaulted.

## Context

The Filament demo's Shop pages use a set of small action capabilities Oriel lacked: a row action whose label, tooltip or disabled state follows its record, a row click that opens a row action's modal, a modal icon, import and export in a page header, a read only view modal, options routes for selects in header action modals, the create page's "Create & create another", and two leftovers of ADR-0159. Each is a member below.

## Member 1: per-row action chrome

**Where v5 does the work (re-read 2026-11-26 at `5.x`).** `label(string|Htmlable|Closure|null)` (`actions/src/Concerns/HasLabel.php`), `icon()` (`support/src/Concerns/HasIcon.php`), `tooltip()` (`actions/src/Concerns/HasTooltip.php`), `color()` (`support/src/Concerns/HasColor.php`) and `disabled(bool|Closure)` (`actions/src/Concerns/CanBeDisabled.php`) evaluate with the action's record injected. The table clones each record action per row (`$reduceVisibleRecordActions($record)` in `tables/resources/views/index.blade.php`), so every closure is asked against the row's record as the row draws. `mountAction()` refuses a disabled action, so a disabled row's modal never opens.

**Decision.** A row action's `label()`, `icon()`, `tooltip()`, `color()` or `disabled()` closure that asks for `$record` (by name or a model type) is left off the action's node and resolved for each row onto the row's reserved `_actionProps`, a map from the action's key to the resolved props, merged over the node's props by the renderer. Only what leaves its default travels: `color` not when `primary`, `disabled` only as `true`, an empty icon or tooltip never, and a row that resolves nothing carries no key. An action the row hides is left out, as for `_actionUrls`. Such an action needs a key (`key()` or a literal label), refused at registration like per-row visibility. A closure that does not read the record resolves once on the node, as before; an action holding a record (a record page header) resolves it against that record. `Action::isDisabledForRecord($record)` asks a per-row `disabled()` of a record, and `isDisabled()` counts it as enabled while no record is held. A per-row `disabled()` makes a row modal name its row, and the page refuses to open the modal of any action disabled for the record it was lent (v5's `mountAction()` refusal, now asked of every action the page answers); a row's options search refuses it too.

**Divergences.** None in behaviour. The wire sends a per-row map instead of v5's per-row clone.

**Tests.** Red first: `tests/TableRowActionRecordChromeTest.php` (5 of 6 failed before the change: a `TypeError` from the record closure, and no refusal of an unkeyed per-row label; the mount refusal test failed until the page asked `isDisabled()`). Two earlier tests that pinned the old refusal (`ApiReviewActionsTest`, `ApiReviewRoundThreeActionTriggerTest`, "keeps refusing a chrome closure that asks a row action for its record") now assert the per-row answer. Renderer: `tests/table-action-props.test.ts` (both failed before the change).
