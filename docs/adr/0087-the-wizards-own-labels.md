# ADR-0087: The wizard's own labels, and the precedence v5 cannot settle

Date: 2026-09-19
Status: accepted

The Wizard label setters ADR-0083 D2 filed at S, built. The filing recorded two open questions and this record answers both, at source, before any code. One answer holds. The other one's premise fails, and what replaced it is why this record exists.

## What shipped

`Wizard::submitLabel()` and `Wizard::cancelLabel()`. The first shadows whatever the enclosure would have said. The second ships with a control, because Oriel had neither the word nor the button.

## D1. Precedence: the wizard's word wins, and v5 cannot be the reason

**The recommendation was right and its stated ground was not.** The brief asked to confirm the precedence "against v5's own last-step button". Measured at v5.8.2 (`7f52d19`, fresh clone), there is no such button to confirm anything against.

v5's `Wizard::$submitAction` is `null` (`schemas/src/Components/Wizard.php:41`), `getSubmitAction()` returns it unchanged (`:276-279`), and the footer renders `<?= e($this->getSubmitAction()) ?>` (`:540`). **A bare `Wizard::make()` in v5 draws no last-step button at all.** Exactly two sites in the whole framework fill the slot, and neither is a form:

- `panels/src/Resources/Pages/Concerns/HasWizard.php:30-31`, from the resource page's `getCancelFormAction()` / `getSubmitFormAction()`.
- `actions/src/Concerns/HasSchema.php:65-66`, from the modal's `getModalCancelAction()` / `getModalSubmitAction()`.

So v5's wizard never inherits a word it could shadow. The enclosing context injects the entire control, and there is no both-are-set case anywhere in v5 for a precedence to be read off. **A session that had answered this question from v5's behaviour would have been inventing it.**

**What v5 does say, and it points the same way.** In the modal path, `modifyWizardUsing` runs AFTER `submitAction()` has been injected (`HasSchema.php:71-75`), so an author's wizard-level change overrides the control the context supplied. Wizard-level last is v5's own ordering. That corroborates the direction without settling the mechanism, and it is recorded here as corroboration rather than as the ground.

**The ground is Oriel's own shape.** `Form::submitLabel()` and `modalSubmitActionLabel()` both already reach a wizard's last-step button today, through one provide (`OrielForm.vue:959-961`) and one draw (`OrielWizard.vue:344`). They name a control the enclosure would otherwise have drawn for itself; `Wizard::submitLabel()` names the control the wizard draws. A form hosting a wizard has exactly one of those buttons, so the narrower scope owns it.

**The fallback, not a replacement.** `props.submitLabel ?? host?.submitLabel.value`. A wizard that sets nothing keeps drawing the enclosure's word exactly as before, which is what makes this additive.

## D2. cancelLabel: the control shipped with the word, because no control existed

The rule the brief set was that no control ships for a word alone. Measured, v5's wizard renders no cancel of its own either: `$cancelAction` is `null` (`Wizard.php:35`) and the footer echoes it under `x-show="isFirstStep()"` (`:523-526`). Its two fillers are the same two sites as the submit.

**Oriel's side had a trap in it, and the obvious reading is the wrong one.** `modalCancelActionLabel()` (`src/Schema/Concerns/CanOpenModal.php:84-87`) looks like the seam and is not. It reaches `OrielConfirmDialog` alone (`OrielAction.vue:183` → `OrielConfirmDialog.vue:48`), which is the confirm path and never hosts a wizard. A form modal (the one context a wizard lives in) draws an icon-only dismiss in its corner (`OrielModal.vue:469`) and no worded cancel anywhere.

So scoping the setter "to modal context" would have scoped it to nothing. A setter with nothing to label is the inert control `Wizard::resolveFooterAction()` already refuses by name a few lines below it. The control ships with the word: a first-step dismiss in the wizard's own footer, in modal context, which is v5's placement.

**It is OPT IN, and that is a divergence stated rather than hidden.** v5's modal wizard always carries a cancel, because that context always fills the slot. Making Oriel's always-on changes every modal wizard already shipped, which is wider than the label setters this rode in as. **FILED**, with the measurement, for an election that wants it.

Outside a modal the word draws nothing. A page form's way out is the page the author routed away to, not a button a wizard can invent. Inventing a `Form`-level cancel to give a label a home was refused in the brief before this started.

## D3. The half that was asserted-about and never asserted

ADR-0083:55 said the submit "is the enclosing Form's submit label, or the modal's", and `Wizard.php` said it in a docblock. **Only the Form half had a test** (`tests/wizard.test.ts`, "draws the form's submit on the last step and nowhere else"). The modal half, the one that makes a `Wizard::submitLabel()` a THIRD spelling rather than a second, was claimed in two records and pinned in none.

It is pinned now, and it was verified before anything rested on it. Mutating `OrielWizard.vue:344` turns it red on its own assertion (`'MUTANT-LABEL'` vs `'Finish setup'`), so it is not passing because a sibling throws first.

## D4. The verdict this record reverses, and why the reversal did not happen

The measurements above make a coherent case for refusing both setters: the word already reaches the button by two spellings, and `src/Schema/Components/Wizard.php:194-197@461fd2d4a1` said so in the very class the change edits, a sentence ADR-0083 did not have in view because it cited the renderer's comment instead.

**Put to the maintainer with that case stated, and the election was to ship.** The ground is the one that decided the Slider at ADR-0085: the 1.0 bar is feature completeness against v5 rather than a defensible subset. A v5 author can configure a wizard's own submit; an Oriel author could only configure the thing around it. The docblock that said otherwise is rewritten rather than left to rot, which is the failure mode this project has now recorded six times.

## What it cost, stated

A third spelling of one button. The renderer decides which wins, and both words stay on the wire so the contest is observable (`tests/WizardTest.php`, "keeps the enclosing form's own submit label beside the wizard's").

## Verification

- Wire: `fixtures/nodes/wizard-labels.json`, a fixture ADDITION carrying both words beside the modal's own, with its parity builder. No fixture was modified.
- Precedence, served: the demo's modal says "Save the setup" and its wizard says "Create the team". Built both sides and read the served page: last step reads **Create the team**; with the fallback order flipped at `OrielWizard.vue:225` and both sides rebuilt, **Save the setup**; reverted and rebuilt, **Create the team**.
- The cancel, clicked live: dismisses the modal, leaves the reader on `/oriel-wizard`, posts nothing, raises no console error.
- Axe: both modes, on both steps of the new modal, which is the only surface that paints the cancel.

## Amended by ADR-0146 (2026-10-20)

The line that a form modal draws no worded cancel (line 33) no longer holds. The review's D14 draws v5's worded Cancel last in the footer of every form modal, with `modalCancelActionLabel()` renaming it and `modalCancelAction(false)` removing it. D2's wizard opt in is unchanged: a modal around a wizard draws no modal Cancel and keeps its own first step cancel.
