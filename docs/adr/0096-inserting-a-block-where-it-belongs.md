# ADR-0096: Inserting a block where it belongs

Date: 2026-09-23
Status: accepted

Gap position 7's tail, second member. `Builder::addBetweenAction()`, at the S the position-7 re-derivation carried, taken out of the descope ladder's order for a reason D0 states. Filament v5 at **v5.8.4 (`168ecae`)**, the same fresh clone ADR-0095 re-confirmed.

## D0. Why this member and not the one above it on the ladder

The session brief's descope ladder runs from the tail: per-group summaries first, then this, then the indicator family. Taking this one out of that order is a deviation and is recorded as one.

The ground is that it is the only member left in the position-7 tail that **adds no wire surface beyond one boolean and one string**, and no new server machinery at all. Per-group summaries need a grouped aggregate query and a new nested descriptor field; the indicator family needs a server-authored indicator array replacing a chip derivation that is entirely client-side today. Both are S-M and both would have landed as a half-verified member rather than a whole one. This is the member that could reach the same bar as ADR-0095's: a fixture, a served browser proof, axe in both modes, and its own docs.

## D1. The primitive was already here, which is what the S rested on

`duplicateItem()` splices into BOTH `items` and `rows` at `position + 1`. `addItem()` instantiates an item from a template and appends. The member is the pair of them: `addItemAt(position, template, row?)` is `addItem`'s body over `duplicateItem`'s splice, and it is the whole of the new collection logic.

One thing it does that neither parent does: **a position outside the list is a no-op rather than an append.** A caller that has lost track of where it is inserting has a bug, and putting the block somewhere else silently is how that bug reaches a reader instead of a test.

## D2. One picker per GAP, and nothing after the last block

v5 renders its between-action per item, including after the last one, beside a bottom add control. Oriel draws it only in the gaps, so three blocks give two triggers.

The reason is not economy. The slot after the last block IS the field's own add control, which is a foot tall and carries a word; drawing a second affordance for the identical position is two ways to do one thing, and the reader has to work out whether they differ. They do not.

**It stays visible while the block above it is collapsed**, unlike that block's own body. Where a block goes is a decision about the list rather than about that block's contents, and a reader who has collapsed everything to see the shape of the list is exactly the reader who wants to insert into it.

## D3. Two divergences from v5, one narrowing and one widening

**Opt-in, where v5 draws it whenever the builder is addable** (`Builder.php:299`, `visible(fn (Builder $c) => $c->isAddable())`). One trigger per gap is a row of affordances a two-block list does not need, and the flag is positive-only so a builder that never asks for it stays byte identical.

**Every trigger names the block it sits under**, where v5 names all of them with one shared translation key and leaves DOM order to disambiguate. This is the accessibility half of parity-is-the-floor: several controls sharing an accessible name is a list a screen reader cannot navigate, and the position is already this field's own vocabulary, used by the reorder, collapse, clone and remove controls one row above. The chrome key rides the affordance, so a builder without it carries no word for it.

## D4. Two sizing clauses were wrong, in opposite directions

**The naming burden was lower than the record implied.** ADR-0094 priced this partly on "a second set of triggers between items with distinct accessible names". Measured, v5 sets no precedent to match there at all, so matching v5 would have been cheaper than what shipped and going past it was a choice rather than an obligation.

**The picker was not "a reusable markup block".** It was inline in `OrielBuilder.vue` and coupled to the field-level `addBlock()` and `atMax`, so using it twice meant extracting it. It is now `components/builder/OrielBuilderPicker.vue`, internal, unregistered and unexported (ADR-0016), and the extraction is justified by its logic moving with it: the per-entry cap, the width, the grid, the menu label and the icon all belong to the menu. What it deliberately does not own is where a chosen block lands, which is what lets one menu append for one caller and splice for another.

**And the extraction had a cost nobody had priced, which is the finding worth keeping.** Passing the entry list as a PROP forces `blockTypes` to evaluate on every builder render, where the inline `v-for` had read it only when the menu opened. `blockTypes` resolved each icon eagerly, so an unregistered icon began warning in development on a surface nobody had opened — two fixture-rendering tests caught it, asserting no console warnings. The list now carries the icon NAME and the picker resolves it where it paints, which restores the laziness the inline version had by accident.

## D5. Verification

Rule 6 does not bind: this is a form field, its writes go through the ordinary form submit, and no non-visit request is involved. Stated rather than skipped.

Rule 3 does: the browser layer asserts the insert POSITION rather than the block count, because a splice that appended would give the same count and that is exactly the bug this member can have. The payload is asserted too (rule 9), since the inserted block must carry its own data at its own index rather than the one it displaced. The open between-picker is its own axe target in both modes.

**And rule 3(b) earned itself, on a build where every automated assertion was green.** The first version rendered the trigger as the last thing INSIDE the block above it, because the `<li>` that carries a block IS the bordered card. One per gap: correct. Named for its position: correct. Inserting where it should: correct. Axe: clean. And it read as "add something to THIS block" rather than "insert a block here", which is a different control from the one that shipped. Nothing in the suite could see it, because presence, count, name and payload are all identical either way.

The fix positions the trigger over the card's own bottom edge, offset by its half-height plus half the list's `gap-3` so its centre lands in the gap rather than on either card. **The defect then became rule 3(c)'s**, since this is now a painted position rather than a presence, so the browser layer asserts the geometry: the trigger's vertical centre below the first card's bottom and above the second card's top, its horizontal centre on the list's own centre, and the gap it lives in as a number so a later change to the list's spacing surfaces here rather than as a silent overlap.

The unit layer pins the same position assertion, the one-per-gap geometry with a positive control on the flag, the distinct accessible names as a set rather than a count, and the cap making both the between triggers and the bottom control inert together.

## Consequences

- A builder gains one optional affordance and no new concept: it is the same menu, in more places.
- The picker is now one component, so a change to the menu reaches both callers by construction.
- `addItemAt()` sits beside `addItem()` and `duplicateItem()` on the shared collection, so a Repeater could take the same affordance later without new machinery. It deliberately does not have one: a repeater has one item type and no picker, so there is nothing to choose.

## Rejected

- **Drawing a trigger after the last block**, per D2.
- **Matching v5's single shared label**, per D3.
- **A Repeater equivalent**, per the consequences: without a type to choose, an insert-here control would be a second add button in a different place.

## Amendment 2026-09-27 (ADR-0111)

The picker is the menu this record describes only while it is unsearchable. Under `searchable()` it is a popover holding reka's listbox filter and a labelled listbox, because a menu may own only menu items and the search box inside the menu failed axe at critical (`aria-required-children`) on every open picker. The between-block pickers are the same component, so they search too.
