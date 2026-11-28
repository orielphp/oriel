# ADR-0166: Action lifecycle hooks

Date: 2026-11-28
Status: accepted and built (2026-11-28). The maintainer sent the refused action lifecycle hooks back with "Re-examine each one"; this record is the re-examination and the build. It reverses the `rejected` rows of `docs/filament-parity.md` (Action lifecycle hooks, the mountUsing row's "six lifecycle closures are refused" and the constraint ledger row) and amends ADR-0072 D3, which placed the refusal's recipe.

## The ground that refused it

The parity rows said: "the handler is the action, so before and after are earlier and later lines in one stateless endpoint, and there is no shared component lifecycle for a second party to tap. A `halt()` veto maps to an early return or an abort in the application's controller." The ground holds only where the application writes the handler.

## Tested against v5 and against what Oriel has gained

v5 (5.9.0): `packages/actions/src/Concerns/HasLifecycleHooks.php` declares the six setters and their `call*()` twins; `Concerns/InteractsWithActions.php:333-356` runs `callBeforeFormValidated()`, the schema's `getState()` (validation), `callAfterFormValidated()`, `callBefore()`, `call()`, `callAfter()`, the success notification and redirect, inside `beginDatabaseTransaction()`; `:370-381` catches `Halt` and `Cancel` (`packages/support/src/Exceptions/`), committing unless the exception asked to roll back; a Halt returns with the action still mounted (modal open), a Cancel unmounts it. `:191-202` runs the fill pair around the mount's fill. `Action::halt()` and `cancel()` (`Action.php:691-699`) throw them with `$shouldRollBackDatabaseTransaction`.

What Oriel gained since the refusal: Oriel now runs actions itself. A resource's delete, restore and force delete routes (ADR-0029, ADR-0080, ADR-0163), a relation manager's store, update, destroy, restore, force delete and bulk routes (ADR-0037, ADR-0147) and a closure writing form state (ADR-0159) are core's handlers, not the application's. There the author has no earlier or later line to write: the ground fails. Core also already finds the drawn action behind a write route (`Table::refusesRowWrite()`, ADR-0162), which is the seam the hooks need.

**Verdict: the ground does not hold where Oriel runs the action. Built there.** Where the application's route is the action, the ground still holds and nothing is added: Oriel has no pipeline around that route to run hooks in.

## Decision

- `HasLifecycleHooks` on `Action` (`Schema/Concerns`), with v5's six setters, their `call*()` methods and `halt()` and `cancel()`, throwing `Oriel\Oriel\Support\Exceptions\Halt` and `Cancel` with v5's `rollBackDatabaseTransaction()`.
- `Oriel\Oriel\Actions\ActionLifecycle::run()` runs v5's order in one transaction: `beforeFormValidated`, the FormRequest, `afterFormValidated`, `before`, the write, `after`; a Halt or Cancel commits what ran unless it asked to roll back and the handler skips its success notification and redirect (it answers `back()`); any other throwable rolls back.
- The handler finds the action whose hooks to run with `Table::drawnActionFor()`: the row action drawn visible and enabled for the record, a record page's header action, or a header or toolbar action, sending to that route with that method. Authorization (the policy, the parent boundary and the drawn row gate) runs before it, so a refused reader runs no hook.
- Wired into the resource's `destroy`, `restore` and `forceDestroy` and the manager's `store`, `update`, `destroy`, `restore`, `forceDelete`, `bulkDestroy`, `bulkRestore` and `bulkForceDelete`. The edit preset's fill pair runs around the manager's prefill read. A closure writing form state runs `before` and `after` around it, and a halt or cancel there stops the rest with the writes made so far kept.
- Hooks are injected with `$action`, `$data` (validated), `$record` and `$records` (bulk).
- A halt is told to the client: it flashes `oriel::halted`, shared as `oriel.halted` on the next response, and the renderer's form keeps its modal open, unreset, without reporting success. A cancel answers like a success without a notification, so the modal closes. No fixture or protocol schema member: the shared bag is not part of the wire tree.

## Divergences

- A confirmation without a form closes when the reader confirms, before the request (ADR-0018), so a halt there cannot keep it open; the notification shows and nothing was written.
- A halt or cancel in a fill hook answers the prefill read 409, which the modal draws as its fetch failure, where v5 does not open the modal.
- v5's `ActionCalling` and `ActionCalled` events are not dispatched.
- The resource create and edit pages are page forms, not actions; v5's page hooks (`beforeCreate()`, `afterSave()` and the rest) are not part of this record.

## Tests

Core `tests/ActionLifecycleHooksTest.php` (11): v5's order on the create preset with the validated data, only `beforeFormValidated` on a failed validation, a halt in `before()` with a danger notification sent first (nothing written, the notification flashed, `oriel::halted` set), a cancel (nothing written, no success notification, no halt flag), a halt in `after()` keeping the write and `halt(true)` rolling it back, the shared `oriel.halted` after a halt and absent after a save, a refusing policy answering 403 with no hook run, the delete presets with `$record` on a manager and on the resource, the bulk preset with `$records`, the fill pair and its 409, and a state writing closure. Renderer `tests/form.test.ts` "keeps the modal open, unreset and unreported, when the response follows a halt" was red before the change. The browser proof is owed to the playground: a halted manager edit keeps its modal open with the typed value.

## Amendment (2026-11-28): the link presets

The verifier found the manager's attach, detach, bulk detach, associate, dissociate and bulk dissociate routes, also core's handlers, outside the lifecycle, so hooks set on those presets never ran. They now run through `ActionLifecycle::run()` as the others do: attach and associate validate inside it (`beforeFormValidated`, the `recordId` rule and the attach FormRequest, `afterFormValidated`), detach and dissociate inject the `$record`, the bulk pair the `$records`. Tests: core `tests/ActionLifecycleHooksTest.php`, two cases red before the change.
