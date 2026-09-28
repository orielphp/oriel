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

1. **By the node's content** (oriel-vue3 `b44838b`): "a withheld form has no content of its own". A withheld form withholds its slots with its fields, but a formless content modal can also arrive with none, when everything it draws is hidden for its row. It then read as a withheld form and opened with a submit (the review's F2).
2. **By the answer's fields** (oriel-vue3 `b7598a4`): "a withheld modal is a form only while its fields are on their way; an answer with none is content". A withheld form whose fields are all hidden for its row answers with none, so it read as content and opened with no submit (the review's R2-1).

Before the answer both shapes are a record and no fields, and the content slot can be empty for either. After the answer both can be a record and zero fields. Every observable the client holds coincides on some row, because the thing that differs is a declaration, whether the action has a `schema()`, and only the server holds it. So the server must say it.

## Decision

A formless content modal naming its row carries `formless: true` beside `record: '{key}'`. The renderer reads a modal as a withheld form only when it names a row and does not say it is formless: it waits for fields and draws a form with a submit for a withheld form, and opens content for a formless one, whatever its answer draws. A confirmation naming its row carries no bit, since `confirm` already says what it is and never reaches the modal host. The bit rides only where `record` does, so every other node is unchanged, and the withheld form's own shape (`nodes/action-modal-record.json`) is untouched.

The bit is additive both ways. An older renderer reading a new server sees the shape it could not tell apart before, and a newer renderer reading an older server never meets it, because that server refused it.

**Trust.** The bit changes what the client draws, not what it may send. The mount pass was already the CSRF-bearing re-evaluation POST behind ADR-0102's visibility gate, and the page resolves the action and the row from its own walk; a client that ignored or forged the bit could only draw the modal wrongly.

## What was built

**Core.** `CanReevaluateModal::prepareModalScope()` adds `formless: true` where it adds the row placeholder to a modal with no form that is not a confirmation. The refusal in `refuseRecordItCannotFetch()` ("opens a content modal with no form inside a table row's modal") is deleted with its test, replaced by pins that the shape names its row in the content and in the footer, that its mount pass is answered drawn against the row it names, and, as positive controls, that neither a withheld form nor a confirmation naming its row carries the bit. One fixture added, pre-flagged: `nodes/action-modal-content-names-row.json`, dumped from the builder's own output.

**Renderer.** `OrielModal` derives `withheldForm` from `record` and the bit, and both "awaiting the row's fields" and "has a form" read it. The pins say why each guess could never work: a formless modal naming its row opens as content with no submit whether its answer draws content or none, and a withheld form whose fields are all hidden for its row still offers its submit.

**Playground.** "Preview the reminder", beside "Schedule a reminder" in the task Edit modal's content on `/oriel-projects/{id}/edit`: a content modal whose mount reads the row's stored task, declining onto the modal's own Due date field when none is saved, and whose content draws the task. It writes nothing. The visual review found both content actions stretched over half the row each, so they take `grow(false)` and a pin measures them adjacent.

## Mutation checks

Against committed work, each restored from a file backup: the renderer ignoring the bit (two unit pins red; in the browser, with both bundles rebuilt, the preview drew a form, served literal `formless` in `dist/index.js` 0 under the mutant and 1 after the restore), core no longer emitting it (three red, the fixture among them), and core emitting it on a confirmation too (the positive control red).

## Rule 6

The mount pass is a CSRF-bearing POST, so it was clicked live on `https://oriel-playground.test/` through agent-browser. A task with no saved due date: the row fetched, then the mount pass named row 2 (`preview-reminder`, `mounting: true`), both 200, and the error painted on the Edit modal with no preview opened. A dated task: the mount pass named row 11 and the preview opened as content drawn against it, zero forms and zero submits, while the Edit modal behind kept its one form and one submit. The live task rows read the same before and after (`md5` over all 17).
