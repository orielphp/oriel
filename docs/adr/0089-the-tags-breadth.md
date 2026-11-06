# ADR-0089: The tags breadth, and a warning the suite could not see

Date: 2026-09-19
Status: accepted

Position 6 of the 1.0 gap sequence, cluster F's second member. Oriel's TagsInput carried three authoring methods; v5's residue named four more and a fifth from a shared trait.

## What shipped

`splitKeys()`, `tagPrefix()`, `tagSuffix()`, `color()` and `reorderable()`. The row goes `partial` to `full`. `separator()` stays refused with its reason unchanged: it dehydrates the array into one delimited string and ADR-0005 leaves Oriel no save-time shaping step to do that in.

Re-derived at S and shipped at S. Every seam already existed: the vendored `TagsInputRoot` takes a `delimiter`, the colour vocabulary is ADR-0008's, and `useSortable` is the same drag binding the Repeater, the Builder and the KeyValue field already use.

## D1. splitKeys is ONE list doing two jobs, and only one of them is reka's

v5 uses the list twice (`forms/resources/js/components/tags-input.js:76,91-99`, v5.8.2 `7f52d19`): `['Enter', ...splitKeys].includes(event.key)` commits on keydown, and the same strings, escaped and joined into one alternation, split PASTED text.

They are not the same vocabulary. v5's entries are KEY NAMES as `event.key` reports them; reka's `delimiter` is a character or RegExp matched against input data. The two overlap only where a key name IS a character.

So the port splits along that seam. The paste half becomes a RegExp for reka's `delimiter`, built from the entries that are single characters. `'Tab'` names a key and matches no character, so including it would split pasted text on the letters of the word itself. The keydown half stays in this component's own capture handler, beside the Enter it already had, where a key name is what is being compared.

An absent `splitKeys()` leaves the delimiter as the comma the field has always had, so nothing that already shipped changes.

## D2. The colour DEFAULT diverges and the SETTER does not

v5 defaults tags to `primary` (`forms/src/Components/TagsInput.php:229`); Oriel's chips are `secondary`. Matching v5 would repaint every tags input already shipped, for a default nobody asked to change.

So the default stays and the setter is complete: `color('primary')` gets v5's look, and the rest of the shared vocabulary works too, including the three ADR-0010 extended surfaces.

**That is also why this one setter does not minimise a default away**, against the ADR-0002 canonical-form habit every sibling follows. There is no value of this prop meaning "what Oriel draws when it is absent", so omitting either name would make that name inert for an author who wrote it, which is the same inert-control failure this project has now filed under several names.

A chip is not a Badge and cannot take the vendored cva variant `surfaceColor()` returns, so the vocabulary is spelled once more as flat classes in `colorVariant.ts`, beside the existing map and for the same stated reason: the host's Tailwind scanner reads the built `dist`, and a computed class name is not there to be found.

## D3. The drag is the Repeater's binding, including the lesson it paid for

`useSortable` is bound through a GETTER that returns null when reordering is off, with `watchElement: true`, because `useSortable` otherwise only calls `tryOnMounted(start)`, which is the lifecycle that shipped broken in the Repeater (ADR-0043). Sortable moves the DOM node itself, so the node is put back before the order is applied through state, leaving Vue's keyed render the single source of truth.

The reorder resolves each chip back to its stored tag by matching prefix + tag + suffix rather than taking the chip's text. A chip's text node carries the affixes, and those are presentation that never belonged to the value.

`TagsInputRoot` renders with `as-child` so the sortable container is a plain element: reading `$el` off a component instance inside a reactive getter makes Vue warn about enumerating an instance's keys, and the DOM is identical either way because reka merges onto the child it is given.

## D4. A defect this work found and did not cause

Until 2026-11-05, `tests/tags-breadth.test.ts` deliberately did NOT install the shared console guard, and the comment saying so named why: **committing ONE tag logs about sixty identical Vue warnings**, reading "Avoid app logic that relies on enumerating keys on a component instance". **NO LONGER REPRODUCES, 2026-11-05: committing a tag logs zero Vue warnings at renderer `0f04a24` and `825b69d` (measured by the 51st audit), and with the shared console guard installed over the file at renderer `8e1c48a` its tag-commit tests pass, so the note and the skipped guard are gone. The 60 below were real on 2026-09-19; the commit that ended them was not identified.**

*History: the two paragraphs below record the defect as filed on 2026-09-19 and no longer describe the renderer.*

It is shipped behaviour rather than this change's. Measured by copying the pre-ADR-0089 file over the working one and running the same probe with the guard installed: 60 warnings before, 62 after. It has been invisible because no existing test commits a tag while the guard is watching, which is the same shape as several defects this project has recorded: a guard that exists, and a path that never reaches it.

**FILED, not fixed here.** Silencing it inside this change would have hidden it; fixing it properly is a hunt through the combobox commit path that does not belong to a breadth member.

**And one mutation check in this work was VACUOUS before it was honest.** Three PHP mutants each reported the same failure count, which is not what three different mutations do. The cause was `$this` expanding inside a double-quoted shell pattern, so the grep found no line, `sed` ran with no address, and every line of the file was replaced. The class then failed to LOAD, and all three "failures" were one load error wearing three hats. Redone with literal patterns and real line numbers, each mutant fails exactly one test.

## Verification

- Wire: `fixtures/nodes/tags-breadth.json`, an ADDITION with its parity builder and its rendering case. It was written to match what the server actually emits rather than what it was assumed to emit: the suggestion translations are absent because the field declares no suggestions.
- Served, 1 to 0 to 1: the demo's chips carry `bg-success`; with the colour binding ignored and both sides rebuilt, they do not; reverted and rebuilt, they do again.
- Live: typing into the tuned field and pressing `,` commits a third chip, which is the member a keypress is needed to see.
- Axe: both modes, on the tab that holds the chips, with a success surface being the new paint.
