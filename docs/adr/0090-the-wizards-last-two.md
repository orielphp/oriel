# ADR-0090: The wizard's last two members, and a divergence that was never one

Date: 2026-09-22
Status: accepted

The two closers the Wizard row was `partial` on. `hiddenHeader()`, filed at ADR-0083 D2 and re-sized there; and the cancel default, filed at ADR-0087 D2 as a stated divergence with its measurement. Both ship. The row reaches `settled`.

Two of this project's own records were wrong on the way through, and one of them had reached an author-facing page.

## Part 0 — the ground moved, and it is the first time in four elections

Filament's current stable is **v5.8.4** (`168ecae`, released 2026-09-20, `prerelease=false` from the releases API), not the v5.8.2 (`7f52d19`) that every record since the fifth election cites. v5.8.3 and v5.8.4 both landed on 2026-09-20.

389 files changed between the two tags. **None of them is a file this session's four members rest on** (`packages/forms/src/Components/{MorphToSelect,ToggleButtons,Select}.php`, `packages/schemas/src/Components/Wizard.php`, `packages/schemas/src/Components/Wizard/Step.php`), verified by a per-path `git diff --stat` with the whole-tree diff as the positive control that the comparison runs at all. So the grounds are unmoved, and they are now grounded on a tag that exists.

## D1. `hiddenHeader()`: ship it at XS, and ADR-0083's re-size is withdrawn

**The trap ADR-0083 D2 named is real.** Every panel is named by its own step button (`OrielWizard.vue`, `aria-labelledby="buttonId(step.id)"`), and that button lives inside the `<ol>` strip. A bare `v-if` on the strip leaves the idref pointing at nothing on every panel, which is the `aria-valid-attr-value`/`noId` class the ADR-0009 axe-incomplete gate was instrumented to catch. Verified by reading the whole component: there is exactly one `<button>` in it, and `aria-labelledby` is the only reference pointing INTO the strip from outside.

**The remedy it prescribed is wrong, in both directions.** ADR-0083 D2 says the correct shape "keeps the buttons and hides them visually", and prices the member XS-S for it.

- **v5 does not take that shape.** `Wizard.php:418` removes the header outright. Its companion half, which no Oriel record names, is in `Wizard/Step.php`: `:166` computes `$hasHeaderReference = filled($id) && ! $wizard->isHeaderHidden()`, and `:177-178` swap the panel's name source, `'aria-labelledby' => $hasHeaderReference ? "{$id}-tab" : null` beside `'aria-label' => (! $hasHeaderReference && filled($labelText)) ? e($labelText) : null`. The source comment at `:163-165` states the exact defect ADR-0083 predicted. v5 solves it with a fallback name, not with a concealed strip.
- **It is worse on its own terms.** `sr-only` is this renderer's only visually-hidden idiom (69 occurrences in `src/`; `visually-hidden`, `visuallyHidden` and a `clip-path: inset(50%)` all return nothing, which is the positive control that the search reaches the idiom at all). It does not take an element out of the tab order. A wizard whose author asked for no header would make a keyboard reader tab through one invisible button per step before reaching the first field. v5 reserves its own `fi-sr-only` for a NON-interactive element in the same file (the step label span at `Wizard.php:483-484`, under `Step::hiddenLabel()`), which is where that idiom is correct.

**So the re-size is withdrawn and the member is XS again.** One PHP setter cloned from `skippable()`, one prop, one `v-if`, and one pair of ternaries on attributes that already sit on the element being edited. No CSS, because Oriel's root is `flex flex-col gap-6` and the gap leaves with the `<ol>`, where v5 needs `fi-sc-wizard-header-hidden` to undo an `mt-6` (`schemas/resources/css/components/wizard.css:134-140`, its only rule). No chrome key, no protocol bump, no fixture modification.

**One branch fewer than upstream**, and it is worth stating because it is Oriel's own invariant paying off: v5 guards the fallback with `filled($labelText)`, while `Step::make()` already refuses a null or empty label (`src/Schema/Components/Wizard/Step.php`), so `step.label` is always a word.

**What goes with the strip, stated rather than discovered later.** The per-step error marker, its accessible text, and the "Step 2 of 3" announcement all live on the step button. Nothing dangles: `aria-controls` and `aria-describedby` both sit ON the button and leave with it. The reveal contract is unharmed, because a concealed erroring step is revealed by NAVIGATING to it rather than by pointing at a marker.

## D2. The cancel default: FLIPPED, and the election went against the recommendation

ADR-0087 D2 shipped `cancelLabel()` with its control and made the control OPT IN, filing the divergence: v5's modal wizard always carries a cancel, because that context always fills the slot.

**Put to the maintainer with both costs measured, and the election was to flip.** The recommendation was that opt-in hold. It was overridden, on the ground that has now decided four members in a row: the 1.0 bar is feature completeness against Filament v5 rather than a defensible subset, and "the author must name the word to get a control v5 gives free" is a subset.

**What it costs, priced before the vote rather than discovered after it.**

- **Exactly ONE visible change across all three repositories.** The "Start the setup" modal on the actions page gains a first-step Cancel. Every other modal wizard already carried one; every non-modal wizard draws nothing either way.
- **FOUR frozen fixtures moved**, and this is the real price. The default word must be on the wire under ADR-0014, and `modal.cancelLabel` is sparse, so the only honest home is the always-emitted `translations` block on the wizard node. `translations` is present on all four wizard fixtures, **including the two that are not modals and now carry a word they can never paint**. That is a deliberate cost, not an oversight: a wizard cannot know at serialization whether its enclosure will draw a cancel, because the enclosure decides that on the client.
- **ONE test moved**, `tests/WizardTest.php`'s `toBe()` on that array.
- **Nothing pinned the old default in either direction.** Across 23 renderer cases there was no assertion that a modal wizard without `cancelLabel` draws no cancel. The flip ships with the assertion the opt-in never had.

**`cancelLabel()` survives as a shadow.** It no longer summons the button; it renames it. That is the same shape `submitLabel()` already has, which is what makes the pair readable.

## D3. The divergence that was never one, found by following a citation

The Wizard parity row and **the shipped author-facing guide** (`docs/04-components/10-wizard.md`) both asserted a deliberate divergence from v5 on step-panel ARIA: that v5 puts `role="tabpanel"` on each step's panel while nothing carries `role="tab"` and no tab list exists.

**False, and not because Filament moved.** At v5.8.4 the panel is `'role' => 'group'` named by `aria-labelledby` (`Wizard/Step.php:177,180`), with a source comment making Oriel's own argument: *"`role="tabpanel"` (which implies an owning tab) is incoherent"*. Checked out at v5.8.2 as well, the version every prior record cites, the lines are byte-identical. The positive control is that `role => 'tabpanel'` DOES exist in v5, at `Tabs/Tab.php:165`, where there is a real tab list to own it, so the search reaches the string.

The claim dates from ADR-0041 and was never re-derived. It is the eighth rotted claim this inventory has produced, and the first to reach a page an author reads. Both are corrected; the wizard guide now says the two frameworks agree.

**A second, smaller rot with it.** ADR-0083, ADR-0087 and the gap map all cite `OrielWizard.vue:308` for the `aria-labelledby` and `:343-345`/`:337-341` for the submit fallback. Every one of those line numbers is wrong today — ADR-0087's own build moved them — so a reader following the citation lands on unrelated code. Citations in this record name the member rather than the line wherever the line is likely to move.

## Also found, not acted on

v5 lets an author hide an individual step's label in the progress strip while keeping it available to assistive technology (`Wizard.php:483-484`, `Step::hiddenLabel()` with `fi-sr-only`). Oriel refuses `Step::hiddenLabel()` outright today, with a thrown message naming no renderer support. v5's implementation shows the ground is avoidable. **Filed**, not built: it is a different member from either of this record's two, and taking it here would have been the scope creep this project's own rules refuse.

## Verification

- Wire: `fixtures/nodes/wizard-hidden-header.json`, a fixture ADDITION with its parity builder. Four fixture MODIFICATIONS, all the same one-line `cancel` addition to the always-emitted translations block, shown in the session report.
- Renderer: the suppression assertion ships with its positive control per the standing doctrine — a wizard that does not ask keeps its strip, a wizard that asks loses it AND gains `aria-label` on every panel while losing `aria-labelledby`. The trio is what a presence check would miss.
- The cancel's new default is pinned by an assertion that did not exist under the opt-in.
- Axe: both modes, on the new no-strip surface.
