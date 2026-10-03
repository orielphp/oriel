# ADR-0085: The author attribute bag

Date: 2026-09-19
Status: accepted

Position 5 of the 1.0 gap sequence, first half. ADR-0083 D1 decided that Oriel's `extraAttributes()` passthrough would be **RAW**; this record builds it. The build's own sizing question fired its falsifier, so what ships is a named slice of a larger row rather than the row, and the split is the first thing below.

## THE M-TO-L FALSIFIER FIRED, AND THE OBSERVATION THAT FIRED IT WAS CHEAP

The filing sized this M. Its named falsifier was the landing-point count: if the number of distinct DOM elements a bag has to reach blows M, split and report rather than grow silently.

**ADR-0083 measured "eighteen setters across roughly fourteen distinct DOM landing points." The eighteen is exact and the fourteen counts setter FAMILIES rather than elements.** Measured at v5.8.2 (`7f52d19e35`, fresh clone), the base `HasExtraAttributes` trait's bag is consumed — `getExtraAttributes()` or `getExtraAttributeBag()` — in **75 distinct source files** across `packages/*/src`, excluding the trait itself and the `Testing/TestsColumns.php` helper. It is never folded in one shared place: every component spreads its own bag in its own render body (`Toggle.php:61`, `Section.php:297`, `Hidden.php:27`, `Textarea.php:81`, `Icon.php:85`, `Wizard/Step.php:182`, `Repeater.php:1567`/`:1783`/`:1923`, `Tabs.php` at five sites, `Schema.php:204`/`:265`, and so on).

That count transfers to Oriel almost one for one, because Oriel's renderer makes a bag a per-adapter opt-in by construction. `OrielNodeRenderer.ts:132-137` drops every wire prop the resolved component does not DECLARE, and twenty of the registered adapters additionally set `inheritAttrs: false` with a source comment saying undeclared wire props must never leak onto the DOM. So there is no protocol one-liner available: each element that accepts a bag needs a declared prop and a `v-bind`, and there are roughly fifty registered types.

**Taken whole the row is L. It splits, and this record ships five landing points of eighteen setters.**

## D1 — the surface set

**Five setters ship. Five are refused on a substrate that does not exist in Oriel. Eight are filed.**

The slice was chosen on two criteria, stated so the next slice can argue with them: **a landing point that CLOSES a standing `partial` row**, and **a landing point that is one element covering many node types**. Nothing was chosen for being easy.

### What ships

| Setter | Element | Rows it reaches |
| --- | --- | --- |
| `Action::extraAttributes()` | the trigger | closes `Action trigger chrome` |
| `extraModalWindowAttributes()` | the modal card | closes `Modal chrome tail` with its sibling |
| `extraModalOverlayAttributes()` | the backdrop | — |
| `Field::extraFieldWrapperAttributes()` | the field wrapper, **16 field types through one element** | — |
| `Entry::extraEntryWrapperAttributes()` | the entry wrapper, **7 entry types through one element** | — |

The two wrappers are where the leverage is, and it is a property of Oriel's own shape rather than of v5's. v5 has no shared field wrapper: `extraFieldWrapperAttributes()` is consumed per component like everything else. Oriel draws every field's label, hint, helper text and error through one `fields/OrielFieldFrame.vue` (ADR-0081) and every entry's through one `entries/OrielEntryFrame.vue`, so two bindings reach twenty-three node types. That is the single cheapest capability-per-element trade on the whole row, and it is why the wrappers ship ahead of the base bag that v5 documents first.

### What is refused, and the grounds are structural rather than doctrinal

Five setters attach to something Oriel does not have. Each negative was run with a positive control in the same scope, because a grep that finds nothing proves nothing.

| Setter | The thing it attaches to | Measurement |
| --- | --- | --- |
| `extraAlpineAttributes()` | Alpine.js directives | Zero Alpine substrate across `oriel/src` and `oriel-vue3/src`: the only three hits for `alpinejs`/`x-data`/`x-mousetrap` are prose comments about what v5 does, against a control of 99 files referencing `reka-ui`. This is the JS-expression row's standing refusal reached from another side. |
| `extraSidebarAttributes()` | a Panel's sidebar | Zero. ADR-0052 established that Oriel's registry is a manifest and not a Panel; there is no sidebar to attribute. Control: `class Section` resolves in the same scope. |
| `extraTopbarAttributes()` | a Panel's topbar | Zero, same ground, same control. |
| `Js::extraAttributes()` | a registered `<script>` tag | Zero asset registry in `oriel/src` against a control of three `ServiceProvider` files. Oriel ships a `dist` bundle the consumer imports; it never writes a script tag. |
| `MentionProvider::extraAttributes()` | a rich-editor mention | Zero. `mentions()` is already listed as unported on `src/Schema/Components/Fields/RichEditor.php:64`; the only other two hits for the word are ordinary English. Control: six files reference `tiptap`. |

These are refusals in the strict sense this project uses: not "declined", but "the thing it modifies does not exist, so there is nothing to port."

### What is filed, named

Eight setters are ordinary unbuilt work with a shape already measured, and naming them is what keeps this a split rather than a silent narrowing.

- **The base `extraAttributes()` everywhere except an Action** — schema components, columns, summarizers, the table, layout columns. 74 of v5's 75 consumption sites. This is the L that the falsifier found, and it is the one member that should be sliced again rather than taken whole.
- **`extraInputAttributes()`** — the control inside a field rather than its wrapper. Sixteen different pieces of markup with no shared element, which is exactly the asymmetry that made the wrapper cheap.
- **`extraCellAttributes()`** and a column's own **`extraHeaderAttributes()`** — a table's `<td>` and leaf `<th>`. Both ride the column descriptor rather than a node, so they are a different mechanism from everything shipped here. (The column GROUP's `extraHeaderAttributes()` is built and is the sixth surface; see the amendment at the end.)
- **`extraRecordLinkAttributes()`** — the row anchor. Worth carrying beside ADR-0084's finding that this anchor is already the fragile one.
- **`ActionGroup::extraDropdownAttributes()`** — the dropdown panel.
- **`ImageColumn::extraImgAttributes()`** and **`ImageEntry::extraImgAttributes()`** — one capability, two setters, two `<img>` elements.
- **`DateTimePicker::extraTriggerAttributes()`** — the calendar trigger button.

## D2 — the merge semantics are v5's, and the guard is a shape guard

`extraAttributes(array | Closure $attributes, bool $merge = false)` on every surface, matching v5's signature (`support/src/Concerns/HasExtraAttributes.php:19`). A second call without `merge` REPLACES; with `merge: true` it appends a layer whose keys win over the layers beneath. A Closure resolves once at serialization through the same `evaluate()` every other prop uses (ADR-0017 D2), so a bag is record-aware wherever the component's other props are.

Bags are kept per SLOT rather than per component, and that is forced rather than tidy: a modal has a window and an overlay, and one component owning two elements must own two bags that never merge.

**Two build-time refusals ship with it, and neither is a filter on what an author may write.**

An attribute name that is not a non-empty string is refused. `extraAttributes(['data-flag'])` is a list where a map was meant, so its key is the integer `0`, and nothing downstream can turn that into an attribute. The message names the fix. **This is a shape guard and explicitly not a belt**: it refuses a key that cannot be an attribute name, never a key that is dangerous. A dangerous name is the channel working as elected, and `tests/ExtraAttributesTest.php` asserts that an `onclick` and a `style` survive verbatim precisely so that a future belt would have to break a test on its way in.

A modal bag on an action that opens no modal is refused, joining the ADR-0040 capability guard that already refuses `slideOver()` and `modalClickThrough()` on the same ground: the attributes would reach nothing, and this project refuses inert controls. The check asks whether a slot was DECLARED rather than whether it RESOLVED non-empty, so `extraModalWindowAttributes(fn () => [])` on a modal-less action is still refused.

## D2b — the collision rule, and v5 has no single rule to be faithful to

One rule for all six landing points: **the author's key wins, and `class` concatenates.**

**Faithfulness does not decide this, and the measurement is worth carrying because it is a correction to what ADR-0083 assumed.** That record noted "class/style concatenate with component classes appended after", which is true, and implied a single precedence, which is not. v5's direction depends on which side each component builds its bag from, because Laravel's `ComponentAttributeBag::merge($defaults)` always lets the EXISTING bag win. `Toggle.php:55-63` starts from the framework's own array and merges the extras in as defaults, so **the framework wins** there. `Textarea.php:87` starts from `getExtraInputAttributeBag()` and merges the framework's `id`, `disabled`, `maxlength` in, so **the author wins** there. Two sites, two answers, in one release.

**So Oriel picks one, and picks this one because it is the only one reachable everywhere.** Measured on `fields/OrielFieldFrame.vue`: that wrapper is shadcn's `<Field>` COMPONENT rather than a plain element, and Vue gives a parent-supplied attribute precedence over that component's own internal `role` and `data-slot` whatever the template order is. A probe mounting the frame with a bag carrying `role`, `data-slot` and `data-invalid` renders `role="AUTHOR-ROLE" data-slot="AUTHOR-SLOT"` with the frame's `data-invalid="true"` surviving, which is the whole finding in one line: template order decides among the frame's OWN bindings and cannot reach the wrapped component's internals. "The component wins" was therefore available only by stripping `role` and `data-slot` out of the bag — a filter on attribute NAMES, which is the one thing the RAW verdict forbids.

`entries/OrielEntryFrame.vue` could have had the other rule for free, its wrapper being a plain `<dl>`, and takes this one anyway so that six landing points answer alike. An author who learns the rule on a field and finds it reversed on an entry has been told something false.

**The cost is recorded rather than hidden.** An author's bag can replace a `role` or a `data-slot`, and the axe gate is the only thing that would notice the first — and it would not, because a replaced `role` is still a valid `role`, which is the MISSING-relationship blindness ADR-0081 measured. `docs/22-extra-attributes.md` says so in the section an author reads before using the channel, and the security audit's sink row carries it as part of the same trust statement.

## D2c — the session's one vendored edit, listed and justified

`extraModalOverlayAttributes()` could not be built without one, and the reasoning is recorded here because it is a precedent rather than a detail.

**The obstacle, measured.** Oriel's modal mounts shadcn's `DialogContent` or `SheetContent` wrapper, and each of those renders its backdrop with no props at all — `<DialogOverlay />` at `ui/dialog/DialogContent.vue:35` and `<SheetOverlay />` at `ui/sheet/SheetContent.vue:42`. Both wrappers set `inheritAttrs: false` and spread `{ ...$attrs, ...forwarded }` onto the content element only, so nothing outside those two files can reach the overlay by any route. Neither file carried an Oriel edit before today; the one vendored file that did is `ui/calendar/Calendar.vue`, which carries two from the ADR-0027 date amendment.

**Why it is unavoidable in the rule's own terms.** `CLAUDE.md` 12 says a vendored component is "never hand reimplemented as a lookalike", and then that "any unavoidable vendored edit must be comment-marked, listed, and justified". The only alternative route to the overlay was to stop using the wrapper and assemble reka's `DialogPortal`/`DialogOverlay`/`DialogContent` in Oriel's own adapter, re-declaring the wrapper's own classes and close button — which is the lookalike the first half of that same rule forbids outright. The two clauses point at each other, and the edit is what is left.

**What it is.** Two files, and in each a prop plus a spread: `overlayAttributes?: Record<string, unknown>` added to the prop type, added to the `reactiveOmit(...)` list so it never reaches reka's `DialogContent`, and `v-bind="overlayAttributes"` on the overlay element. Both sites carry an `oriel edit (ADR-0085)` comment naming this record and the reason. Nothing else in either file moves, and the prop is optional, so a wrapper mounted without one renders byte-identically to before.

**The cost carried forward**: a `shadcn-vue` re-vendor of `dialog` or `sheet` will drop these two edits silently, exactly as it would drop the calendar's two. That is the standing cost of the mechanism rather than a new one, and this record is the list a re-vendor should be read against.

## D3 — the trust boundary, and what the security audit now carries

This is Oriel's **first wire-to-DOM-attribute channel**, and it inverts the property ADR-0077's elected component hatch rests on. That was stated as the cost when the verdict was taken, and building it makes the statement live.

`docs/security-audit.md` gains the fifth outbound-sink row the filing owed, and it went in **before** any of this code did. Three things in it are worth repeating here because they are the decision rather than the documentation.

**The belt column reads "none, by decision", and the word is not "none yet".** A belt in the sense the other four rows use it is impossible here: escaping touches an attribute's VALUE, and the sink is its NAME. ADR-0083 proved this by execution against Laravel 13.19.0 rather than by reading.

**The inversion is live on six elements and on no others.** Every other adapter still drops an undeclared wire key, and twenty carry `inheritAttrs: false` besides. That narrowness is a property of this build, so the surface set is pinned by a test — `ORIEL_EXTRA_ATTRIBUTE_SURFACES` in `tests/ExtraAttributesTest.php`, which scans `src/` for any public `extra*Attributes` method and asserts the set equals the pin. A sixth surface added without an entry turns it red. The guard was falsified before it was trusted: a probe setter added to `Section.php` turned it red, and removing the probe turned it green again.

**ADR-0077's component hatch keeps its trust story, and the reason is worth one sentence because it reads like a contradiction.** That record's probe 5 proved *an undeclared `onclick` prop is dropped before reaching the DOM*, and the hatch rests on it. The property is about UNDECLARED props, and it is intact: an application-registered component that does not declare a bag still drops every key, exactly as before. What the five shipped surfaces do is DECLARE one, which is an opt-in a component author makes for themselves — the same shape as an application component that declares its own `onclick` prop and spreads it, which was always possible and always the author's choice.

**The one author pattern that turns this trusted channel into a reader-controlled one is named rather than guarded.** A bag whose VALUES come from state is ordinary. A bag whose KEYS do is an XSS the framework cannot see, cannot escape and will not refuse, because a filter able to tell `onerror` from a legitimate unknown name would have to be an allow-list — the bounded design D1 rejected by name. That sentence is in the audit and in `docs/22-extra-attributes.md`, which is the remediation shape finding M1 already took: a trust statement in the authoring documentation rather than a guard in the package.

## Rows

- **Action trigger chrome** — `partial` to **`settled`**. `extraAttributes()` was its last unbuilt member; `rateLimit()`/`rateLimitedNotification()` were refused by ADR-0082 on app-owned throttling, so every member is now built or refused on a stated ground.
- **Modal chrome tail** — `partial` to **`settled`**. Its residue was exactly the two attribute bags once ADR-0083 shipped `modalClickThrough()` and corrected its false blocking claim.
- **`extraAttributes()` passthrough** — `missing` to **`partial`**, on five of eighteen setters, with the split above as its residue.

## AMENDMENT (2026-09-19, position 5b): the vendored-edit policy and its guard

D2 above recorded a cost and left it as prose: a `shadcn-vue` re-vendor drops an Oriel edit silently, "and this record is the list a re-vendor should be read against". A list nobody runs is not a list. This amendment makes the policy explicit and puts a guard behind it, which is the XS record the container-chrome position opened on before touching any component.

**The permitted grounds are two rather than one.** A vendored edit is allowed to forward an attribute channel the wrapper renders unreachable (a prop plus a `v-bind`, which is what D2 built), or to repair an accessibility defect the vendored source ships. The second ground is stated because it is what the tree already contains and the policy has to be true of the code it governs: `ui/calendar/Calendar.vue` carries two edits that add `aria-label` to the caption selects, which shadcn-vue ships nameless, and they exist because Oriel's own axe gate fails on them. Writing a one-ground policy would have made the oldest edit in the tree a violation on the day the policy shipped. Nothing else is permitted; a vendored file is not a place to change behaviour, styling or markup.

**Every edit carries a marker and is registered in one place.** The marker is an `oriel edit (ADR-NNNN)` comment at the edit site naming the record that took it. The registry is `oriel-vue3/tests/vendored-edits.test.ts`, and it is deliberately the guard as well as the list, so the two cannot drift: a registry stored beside its checker is a second source of truth waiting to rot, and this project has filed that pattern before.

**The guard checks three things, and the second is the one that earns its place.** It asserts each registered marker is present in its file. It asserts the thing the edit actually DOES is still there, because a comment can outlive a working edit: the `v-bind="overlayAttributes"` spread for the two channel edits, the two `aria-label` attributes for the calendar. And it asserts that the set of files under `ui/**` containing the marker equals the registry, so an edit nobody listed fails as loudly as one that vanished.

**It was falsified before it was trusted, in three mutations staged one at a time.** Dropping `v-bind="overlayAttributes"` from `DialogContent.vue` while LEAVING its comment intact turned only the proof assertion red — the marker assertion stayed green, which is the exact blind spot a marker-only guard would have had. Removing both marker comments from `Calendar.vue`, the shape an actual re-vendor takes, turned the marker assertion and the set assertion red together. Adding an unregistered `oriel edit` comment to `ui/badge/Badge.vue` turned only the set assertion red. Each mutation was reverted and the suite returned to green.

**What this does not do.** It cannot make a re-vendor safe, only loud. Re-running `npx shadcn-vue@latest add dialog` still overwrites the file; the difference is that the suite now goes red in the same commit rather than a channel going quiet until someone notices an author's attributes stopped arriving.

## AMENDMENT (2026-10-03): the column group's heading bag is the sixth surface

This record shipped five landing points and filed the table's header bag with the cell bag. A later record built the header bag on a column group's heading cell, a `<th scope="colgroup">`, as a RAW bag under this record's rule: the author's key wins and `class` concatenates. The surface set pinned in `tests/ExtraAttributesTest.php` and the security audit's outbound sink row both name six, and the extra attributes guide says six. Three passages above still read five and were corrected in place: the filed list now separates the group's header bag (built) from a column's own header bag (still filed), the live-surface count says six, and the one-rule sentences say six. The history lines that say this record shipped five are left as written, because five is what it shipped.

## AMENDMENT (2026-10-03): the count was setters against landing points, and the rest of the surfaces are built

This record's "ships five, refuses five, files eight" mixed two units. Eighteen is v5's count of setters, and five, six and the rest were Oriel's count of landing points, two of them half a setter, so the base `extraAttributes()` was counted twice, once shipped on an action and once filed. Measured at v5.9.0, the base setter is consumed in 84 source files, not 75. `extraDropdownAttributes()` was also mislabelled as the dropdown's panel: it is the root wrapper around the trigger and the panel, and it is now refused on absent substrate, since the dropdown's root here draws no element. The surfaces this record filed are built, or carried with a size, in [ADR-0134](0134-the-attribute-bag-surfaces.md), which holds the inventory, the per surface meaning of RAW, and the twelve built setters. This record's rule, the collision rule and the trust boundary stand unchanged.

## AMENDMENT (2026-10-03): the "no filter" rule is narrowed to names no attribute can be

The amendment above says this record's rule stands unchanged. That is true of the rule's spirit (RAW, the author's key wins, `class` concatenates) and not of its letter. ADR-0134 review finding 2 found that Vue reads some keys as props and not as attributes: `ref` replaced the action group's template ref, and `innerHTML`, `textContent`, `className` and `modelValue` replaced children, the whole class list and `v-model`. The guard therefore refuses `key`, `ref_for`, `ref_key`, `outerHTML`, `onVnode*` and `__proto__`. "No filter" now means no filter on any name an HTML attribute can be. The security audit says the same.
