# ADR-0116: Telling a formless content modal from a withheld form

Status: accepted

Date: 2026-09-28

## Terms used in this record

- **A row modal**: the modal of a table row action, serialized once per table with the `{key}` placeholder where the row's key goes.
- **A withheld form**: a row modal whose form reads the row's record, so it ships with no fields and a `record` prop naming the placeholder; its first round trip names the row and is answered with the fields drawn against that record (ADR-0102, ADR-0114).
- **A formless content modal naming its row**: an action with no `schema()` and no confirmation, drawn inside a row modal, whose `mountUsing()` or content reads the row's record. It is answered alone on its mount pass, with nothing lent, so it names its row there with the same `record` prop (ADR-0114 amendment).
- **The discriminator**: the wire bit this record adds, `formless: true`.

## Context

The ADR-0114 amendment filed this shape at S. Both shapes reach the renderer as a record and no fields, and `OrielModal` read every node carrying `record` as a withheld form: it waited for fields, drew a form and offered a submit. So a formless content modal naming its row would have opened as an empty form with a submit button, and core refused the shape by name instead. The seam had eaten four patches before that refusal: two renderer guesses, their revert, and the refusal itself. The brief put it first in this session because the seam should not survive another session unretired.

## The negative spec: why no guess could work

The two reverted guesses are the specification of what the bit must settle, and they fail for one reason.

1. **By the node's content** (oriel-vue3 `4d4decb`): "a withheld form has no content of its own". A withheld form withholds its slots with its fields, but a formless content modal can also arrive with none, when everything it draws is hidden for its row. It then read as a withheld form and opened with a submit (the review's F2).
2. **By the answer's fields** (oriel-vue3 `60b163e`): "a withheld modal is a form only while its fields are on their way; an answer with none is content". A withheld form whose fields are all hidden for its row answers with none, so it read as content and opened with no submit (the review's R2-1).

Before the answer both shapes are a record and no fields, and the content slot can be empty for either. After the answer both can be a record and zero fields. Every observable the client holds coincides on some row, because the thing that differs is a declaration, whether the action has a `schema()`, and only the server holds it. So the server must say it.

## Decision

A formless content modal naming its row carries `formless: true` beside `record: '{key}'`, and is withheld whole on the page as a withheld form is: its mount pass draws its content against the row it names, so nothing in it is drawn with no record. The renderer reads a modal as a withheld form only when it names a row and does not say it is formless: it waits for fields and draws a form with a submit for a withheld form, and opens content for a formless one, whatever its answer draws. A confirmation naming its row carries no bit, since `confirm` already says what it is and never reaches the modal host. The bit rides only where `record` does, so every other node is unchanged, and the withheld form's own shape (`nodes/action-modal-record.json`) is untouched.

The bit is additive both ways. An older renderer reading a new server sees the shape it could not tell apart before, and a newer renderer reading an older server never meets it, because that server refused it.

**Trust.** The bit changes what the client draws, not what it may send. The mount pass was already the CSRF-bearing re-evaluation POST behind ADR-0102's visibility gate, and the page resolves the action and the row from its own walk; a client that ignored or forged the bit could only draw the modal wrongly.

## What was built

**Core.** `withholdsChildren()` withholds every modal that names its row, and `Action::withheldProps()` adds `formless: true` to one with no form that is not a confirmation. The refusal in `refuseRecordItCannotFetch()` ("opens a content modal with no form inside a table row's modal") is deleted with its test, replaced by pins that the shape names its row in the content and in the footer, that its mount pass is answered drawn against the row it names, and, as positive controls, that neither a withheld form nor a confirmation naming its row carries the bit. One fixture added, pre-flagged: `nodes/action-modal-content-names-row.json`, dumped from the builder's own output; it lost its content within the session, before any push, when the review's A-F1 withheld it.

**Renderer.** `OrielModal` derives `withheldForm` from `record` and the bit, and both "awaiting the row's fields" and "has a form" read it. The pins say why each guess could never work: a formless modal naming its row opens as content with no submit whether its answer draws content or none, and a withheld form whose fields are all hidden for its row still offers its submit.

**Playground.** "Preview the reminder", beside "Schedule a reminder" in the task Edit modal's content on `/oriel-projects/{id}/edit`: a content modal whose mount reads the row's stored task, declining onto the modal's own Due date field when none is saved, and whose content draws the task. It writes nothing. The visual review found both content actions stretched over half the row each, so they take `grow(false)` and a pin measures them adjacent.

## Adversarial review

The Opus reviewer probed the build by execution, told to refute it. The renderer's reading held on every shape tried: inside a section, a group, a footer, two formless levels deep, a formless modal with a `{key}` footer action, a withheld form with a mount, and `opensModal()` on a formless node with no content, and nothing else in the renderer reads `record` as having a form. Two findings on the core side, both introduced by this record's first commit and fixed red first:

- **A-F1 (medium).** The formless mounter's content was still drawn into the page payload, with no record, though the mount answer replaces it. A content closure typed with a non-nullable record took the whole page down with a `TypeError`. It is withheld whole now.
- **A-F2 (low).** A formless action drawing the lent record inside such a mounter was refused on the page, with advice that did not apply, though the mount pass served it. Withholding the mounter cleared it: the child is drawn on the mounter's own answer.

Round three, on those fixes, found them holding: nothing was drawn with a null record on the page (a footer action's `visible()` typed with a non-nullable record, two levels deep, a mounter inside a group, a mounter under a withheld form), the withheld node kept its label, colour, badge, key bindings, attributes and heading, and every mount answer drew against its row. One finding, pre-existing since the ADR-0114 amendment:

- **R3-2 (low).** A confirmation naming its row still drew its content on the page with no record, and a content closure typed with a non-nullable record took the page down, though no confirmation draws its content. Every modal naming its row is withheld now; a confirmation carries `record` and no `formless`, and `Action::withheldProps()` is the one place both are emitted.

Round four found the round-three fix holding (a withheld confirmation keeps `confirm`, its heading and labels, its key bindings, `record` and `opensAfterMount`, in a group too, and one whose mount reads nothing is not withheld), and one finding:

- **R4-1 (low, pre-existing for a withheld form, widened by withholding a formless mounter and a confirmation), filed.** A withheld modal skips `prepareModalScope()`, and with it the static refusal of a parent reader in its content, so that refusal fires on the mount pass rather than as the page loads. Moving the check before the withheld branch would be the third patch at the withholding seam this session, so by the N2 precedent it is filed rather than made.

## Mutation checks

Against committed work, each restored from a file backup: the renderer ignoring the bit (two unit pins red; in the browser, with both bundles rebuilt, the preview drew a form, served literal `formless` in `dist/index.js` 0 under the mutant and 1 after the restore), core no longer emitting it (three red, the fixture among them), and core emitting it on a confirmation too (the positive control red). After the review, withholding reverted to forms only took the page down again (four red), withholding everything but a confirmation took it down on the confirmation (three red), and a confirmation saying `formless` failed its control (two red).

## Rule 6

The mount pass is a CSRF-bearing POST, so it was clicked live on `https://oriel-playground.test/` through agent-browser. A task with no saved due date: the row fetched, then the mount pass named row 2 (`preview-reminder`, `mounting: true`), both 200, and the error painted on the Edit modal with no preview opened. A dated task: the mount pass named row 11 and the preview opened as content drawn against it, zero forms and zero submits, while the Edit modal behind kept its one form and one submit. The live task rows read the same before and after (`md5` over all 17).

## Amendment 2026-09-29: R4-1 built

The filed static refusal (R4-1) shipped with the actions residue (ADR-0118, member 7): the refusal of a parent reader in a modal's content reads closures only, so it runs before the withholding branch for every modal. The discriminator was not needed for it. A withheld confirmation now draws its content off its mount pass's answer, filled with its row's key (member 5), since v5 draws a confirmation's body; the premise of R3-2 that "a confirmation draws no content" is superseded, and withholding it whole is what makes that answer drawn against its row.
