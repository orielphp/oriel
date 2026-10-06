# ADR-0143: The container disabled cascade

Status: accepted. A container's `disabled()` now disables every field it holds, at any depth, on the wire and at the save boundary, as v5 does. This closes the last open member of the FusedGroup row (ADR-0141) and the filed note that a disabled field's posted value could still reach `validated()` through a container.

## Terms used in this record

- **A container**: any component that holds other components through `schema()` or a named slot, here Section, Grid, Fieldset, Flex, Stack, Tabs' Tab, Wizard's Step, Builder's Block, FusedGroup and Form.
- **A save walker**: any code path that accepts a value a reader posted and writes it, validates it for writing, or hands it to a handler. Every one asks a field whether it may be written.
- **Failing open**: a walker that writes a value it should have refused. A walker nobody listed fails open silently, which is why the walkers were inventoried by grep and each got its own test.
- **Red first**: the test was written and run failing before the code that makes it pass.

## Context

v5 puts `disabled()` on the base component (`CanBeDisabled`). Its `isDisabled()` reads `own || container->isDisabled()`, so a field's own `disabled(false)` never lifts a disabled ancestor. Its `disabled()` also marks the component not saved, and `HasState` skips the whole child schema of a component that is not dehydrated, so nothing under a disabled container is written. Both were quoted at a fresh v5.9.0 clone (`222ece3`) and checked at the file. Before this record only Field had `disabled()`, and FusedGroup threw when asked for it.

## Decision

**D1. One rule, on the component base.** A component remembers the container whose `schema()` or slot first held it. `isDisabledByContainer()` walks that chain and reads each ancestor's declared condition, a literal or a closure evaluated through the ancestor's own bag. The first container to hold a component stays its container, so a form built around an existing field for one request (an item action's, a modal's) cannot cut it off from a disabled ancestor; a clone rebinds its own copies. An action stops the walk, since an action's modal form is judged by the action and never by the section the action sits in, as in v5.

**D2. The wire is a plain prop.** A field under a disabled container carries `disabled: true`, the prop it already had. The container sends nothing. No reserved name, no protocol change, no fixture change: the fixtures were byte-checked and are untouched, because no fixture holds a disabled container.

**D3. The save boundary rides the field's own predicates.** `isDisabled()`, `isDehydrated()` and `isUnsavedAt()` all read the chain, so the walkers that already asked a field alone cascade without a second code path. A field that calls `dehydrated()` under a disabled container is still skipped, as v5 skips the whole child schema. A repeater's rows are judged by the repeater's own dehydration, as they hang from a wrapper the chain does not cross, which matches v5 for a disabled repeater that opts back in.

**D4. Fail closed.** A container closure that cannot be evaluated where the operation is unknown (a closure asking for `$operation` in a modal) reads as disabled, as a field's own does. A closure that needs form state reads as enabled where no state exists, as a field's own does, which only decides whether an options route answers.

**D5. Two walkers failed open and were fixed.** A repeater's relationship rows never asked whether the repeater was dehydrated, and a singular relationship container filtered its fields on visibility alone. Both now ask `isDehydrated()`. This also stops an own-disabled repeater from saving through its relationship, which the earlier code did.

**D6. FusedGroup and Builder's Block gain `disabled()`.** FusedGroup's refusal is removed, its members inherit the cascade, and ADR-0141's row 17 closes. Block extends v5's schemas Component there and so has the method; here it was an undefined call.

## The walkers

Inventoried by grep, not from memory, and each covered by a test with a positive control beside it (`tests/DisabledCascadeWalkersTest.php`, a dataset of locked and open containers): validation rules and the derived exclude, the trust replacement of a posted value, the non-navigating save, relationship Select and CheckboxList sync, repeater relationship rows, singular relationship containers, a mounted action's validated data (both for a field in a disabled section inside the modal and for an action sitting in one), item actions, a relation manager's store and update, a nested resource's store and update, a wizard step on a Precognition request, and the options route. The relation manager attach route builds no Form here; it validates the author's own request, which reads the cascade when it composes a Form. The cell edit has no form ancestors. The reactive endpoint writes nothing.

## Review

An adversarial slice probed every path above and found three holes, all fixed: a container closure that could not be evaluated read as enabled at save (D4), an item action re-adopted the page's repeater into a fresh Form and lost the disabled ancestor (D1's first-container rule), and one instance reused in two forms silently took the last container (now the first stays; reuse across forms is single-use by design and a disabled first container stays disabled). It filed one inert gap: containers that hold no fields (Callout, EmptyState, Region, Infolist) have no `disabled()`, and a field in a Callout slot still sees a disabled Section above it.

## Mutants

Each run by the session against committed work, the diff stat taken before and after and the file restored from a backup under a finally block: dehydration ignoring the container, the operation read ignoring it, the wire prop dropped, the field's own `isDisabled()` ignoring it, the without-state read ignoring it, an action not cutting the walk, the repeater validate guard removed, the repeater save guard removed, the singular container filter removed, a closure read as a literal, a clone leaving its children bound to the old parent, an unevaluable closure read as enabled, and the first-container rule replaced by last wins. All were killed. Five survived on the first run and became tests: the dehydrated override, the operation read for rows, the without-state read, the action cut, and the clone rebinding; one of those survivors exposed a real bug (a select under a container whose closure needs state threw on the options route instead of answering), fixed in the same record.

## Consequences

- The FusedGroup row is `settled`: actions as fused members and the per member `showAllValidationMessages()` are refused with a ground and reopen on a consumer ask. The second is a Field setting that does not exist here, so a member shows the group's first message walk.
- Core tests, by junit per class against the session start commit: `DisabledContainerCascadeTest` 0 to 26, `DisabledCascadeWalkersTest` 0 to 23, `FusedGroupTest` 21 to 21 (the refusal test became a cascade test), `DocsSnippetsTest` 668 to 669 (the Section snippet).
- Docs: the Section page, the validation page and the FusedGroup page state the rule.
