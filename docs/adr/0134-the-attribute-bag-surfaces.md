# ADR-0134: The attribute bag on its remaining surfaces

Status: accepted

Date: 2026-10-03

## Terms used in this record

- **The bag**: ADR-0085's author-supplied attribute bag. RAW by decision: names and values reach the DOM as the author wrote them, the author's key wins over the component's own, and `class` concatenates.
- **A setter**: one `extra*Attributes()` method on Filament v5. v5.9.0 (222ece3) has exactly eighteen.
- **A landing point**: the one element a setter's bag is bound to in Oriel's renderer. A setter can have several landing points, and several setters can share one component.
- **A slot**: the name a bag is kept under on a builder (`header`, `cell`, `input` and so on), so one component can own several bags that never merge.
- **An identity attribute**: an attribute the renderer's own code reads to find or classify an element (`data-oriel-col-key`, `data-slot` on the record anchor). The bag is bound ahead of these, so the author cannot rename a column to the reorder code by accident.
- **The control**: the element a field or an editable cell draws for the reader to act on, as opposed to the frame around it. What it is differs per adapter.
- **A mutant**: a deliberate one line breakage of committed code, made to prove a test can go red. A **survivor** is a mutant no test caught.

## Context

ADR-0085 built the bag on six landing points and filed the rest, and ADR-0131 added a sixth, a column group's heading cell. The brief called this "6 of 18 settable surfaces" and asked for the other twelve to be derived from v5, inventoried with the element each lands on, sized, and built in the order the inventory gives.

The brief and the records disagreed in these places:

1. **The 6 and the 18 count different things.** Eighteen is v5's count of setters. Six is Oriel's count of landing points, and two of those six were half a setter (the base `extraAttributes()` built on an action only, and `extraHeaderAttributes()` built on a group only). Measured at the clone, four setters were whole, two were partial, seven were unbuilt and five were refused, so twelve remaining is arithmetically right and mixes the two units. ADR-0085's "five, five and eight" double counted the base setter, which is both shipped and filed. The inventory below uses setters.
2. **The records called `extraDropdownAttributes()` the dropdown's panel.** In v5 it is the root `div.fi-dropdown` that wraps the trigger and the panel (`ActionGroup.php:533`), a different element, and the one the verdict turns on.
3. **The security audit's heading still said five landing points and the map and the extra attributes page said six.** Those are corrected here, with the landing points listed one by one.

## The inventory

Read at the v5.9.0 clone, one subagent over every `function extra*Attributes` and the Blade or inline view each one's bag lands in. The base setter is consumed in 84 source files at 5.9.0 (75 at 5.8.2).

| # | v5 setter | Lands on in v5 | Outcome here |
| --- | --- | --- | --- |
| 1 | `extraAttributes` | each component's own markup, per component | built on `Action` (ADR-0085) and on `ActionGroup` (D3); the remainder is carried, L |
| 2 | `extraAlpineAttributes` | an Alpine `x-data` element | refused, no Alpine |
| 3 | `extraInputAttributes` | the control, per component | built on 13 field types and 3 editable columns (D6) |
| 4 | `extraFieldWrapperAttributes` | the field wrapper | built (ADR-0085) |
| 5 | `extraEntryWrapperAttributes` | the entry wrapper | built (ADR-0085) |
| 6 | `extraCellAttributes` | the body `<td>` | built, static (D1) |
| 7 | `extraHeaderAttributes` | the leaf `<th>`, the group `<th>`, the summary header | built on the leaf and the group (ADR-0131, D1); the summary header has no per-column element here |
| 8 | `extraRecordLinkAttributes` | the record anchor | built, static (D5) |
| 9 | `extraModalWindowAttributes` | the modal card | built (ADR-0085) |
| 10 | `extraModalOverlayAttributes` | the backdrop | built (ADR-0085) |
| 11 | `extraDropdownAttributes` | the dropdown's root wrapper | refused (D4) |
| 12 | `ImageColumn::extraImgAttributes` | each `<img>` | built (D2) |
| 13 | `ImageEntry::extraImgAttributes` | each `<img>` | built (D2) |
| 14 | `DateTimePicker::extraTriggerAttributes` | the calendar button | built on the date and the date and time pickers (D6) |
| 15 | `extraSidebarAttributes` | the panel sidebar | refused, no panel |
| 16 | `extraTopbarAttributes` | the panel topbar | refused, no panel |
| 17 | `Js::extraAttributes` | a registered script tag | refused, no asset registry |
| 18 | `MentionProvider::extraAttributes` | a rich editor mention | refused, no mentions |

Twelve setters are built, six are refused, and none is unaccounted for. The partial setters are the base `extraAttributes()` and the two per-record arms named under Filed.

No new reserved name was needed. Every prop reuses the `extra<Slot>Attributes` pattern as an ordinary node prop (a plain object, so an empty bag is never `[]`), the reserved-name guard passes, and the protocol schema is unchanged. Nine fixtures were added, each generated from the builder's actual output and checked by the parity test and the schema validation.

## Decisions

**D1. A column's heading and body cells, in one slice.** `Column` takes the bag machinery and two setters, `extraHeaderAttributes()` and `extraCellAttributes()`, and serializes each as a plain prop on the column. The heading bag lands on the leaf `<th>`, bound ahead of `data-oriel-col`, `data-oriel-col-key` and `data-oriel-reorderable`, which the reorder code reads. The cell bag lands on every body `<td>` of the column, bound ahead of `data-oriel-editable-cell`, which the row click reads to leave a control alone. A table of layout columns draws no heading row and no table cell, so a column in one refuses either bag at construction, beside the guards `toggleable()` and `fixed()` already have. Two things differ from v5 and are recorded: the closures resolve once when the table serializes, where v5 evaluates a cell bag per record, so a closure that asks for `$record` is refused with a message that says so; and v5's third landing, the summary row's header cell, has no per-column element here, because the summary row draws one row heading and not a cell per column.

**D2. The image bag, one setter for a column and an entry.** `extraImgAttributes()` sits on the shared image trait, so a column and an entry cannot drift, and lands on each `<img>` of a single image and of every image in a stack, and on neither the stack nor its overflow count. The bag is bound after the renderer's own `src`, `alt`, `class` and `style`, so the author's key wins, which includes an `alt` the author blanks, an accessibility cost the page states.

**D3. An action group's own bag, on its two triggers.** `ActionGroup::extraAttributes()` lands on the button a root group opens its menu from (both variants, the labelled and the icon) and on the submenu trigger of a nested group. A group that `dropdown(false)` flattens draws no trigger and refuses the bag, the way a modal bag on a modal-less action is refused.

**D4. `extraDropdownAttributes()` is refused, on absent substrate.** v5's landing is the root `div.fi-dropdown`, a Blade built wrapper around the trigger and the panel. The dropdown's root here is reka's `DropdownMenu`, renderless by design, so Oriel does not own an element at that seam, and drawing one would change the button group's layout. The two real elements are the trigger, which D3 covers, and the portalled panel, which is not v5's element and so would be a substitution and not a port. The negative was run with a positive control: the group has `extraAttributes()` and has no `extraDropdownAttributes()`.

**D5. The record link bag, table level and static.** `Table::extraRecordLinkAttributes()` lands on the anchor Oriel draws on the first eligible text cell of each row, in a headed table and in a layout list alike. It travels on the table and reaches the anchor through an injection key the table provides, because the three places a table draws a cell would otherwise each pass the same prop down. It is bound ahead of the anchor's `data-slot`, which the row click reads. Two things differ from v5: the closure resolves once and cannot read a record, where v5 evaluates it per row, and the anchor is one cell where v5 anchors the whole record content, a difference ADR-0084 already recorded. The per-record arm would need a seventh reserved row key beside `_url`, which is why it is carried and not built. What RAW means on this element is worth saying plainly: an `href` in the bag reaches the anchor, but the in-app click navigates by the row's own url, so the author's `href` is what a new tab, a copied link or a middle click sees. The bag is not refused on a table with no record url. The first version refused it, and the playground suite found the defect that the core suite could not: a resource's table is built before its list page supplies the default record url, so the guard fired on a standalone `ProjectResource::table()` and failed four playground tests. A table with no record url draws no anchor and the bag reaches nothing there, a silence the page now states beside `modalClickThrough()`.

**D6. The control bag and the calendar trigger bag.** `extraInputAttributes()` is a concern the field types v5 gives it use, and `Field` serializes the slot for any that carry one. It is on the text input, the textarea, the checkbox, the colour picker, the three native pickers, the radio, the checkbox list, toggle buttons, the select, the tags input and the file upload, and on the text input, checkbox and select columns, whose cell serializes the same slot. v5's `Toggle`, `Slider`, `Hidden` and the toggle column have no input bag, and a test pins their absence so a later change widens nothing silently. What the control is differs by adapter and each choice is recorded: an `<input>` or a `<textarea>` for the text family, the native pickers and the file and tag inputs; reka's `<button role="checkbox">` or `<button role="radio">` for a checkbox and a radio option; one `<input>` per option for toggle buttons, as v5 does; the one bag on every option for the three option fields. The select is the divergence worth naming: v5 binds its native `<select>`, which Oriel never draws, so the bag lands on the element that carries the label, the listbox trigger or the search input when the select is searchable, and on the three presentations of the editable select cell (trigger, native, searchable). A picker that draws a calendar button or separate unit fields has no single input, so the bag is refused there with a message that names `extraTriggerAttributes()`. That setter is its own concern on the date and the date and time pickers, landing on the calendar button, refused on a native picker; a time picker has no calendar and no setter.

The editable cell binds the bag ahead of its `data-slot` and `data-oriel-pending`, which the browser suite and the commit code read, and after its accessible name, so the author's `aria-label` wins. The field adapters bind it after the control's own attributes, so the author's `id`, `aria-describedby`, `name`, `type` and `disabled` win. That is the cost of RAW and the extra attributes page states it, with the consequence for each: the id that ties the label to the control can be severed, the one bag repeats an `id` across the options of a group, and a control the server disabled can be drawn enabled by a bag that says so, though the write route still refuses the change.

**D7. Per surface, what RAW means, and the security audit's landing points grow by each one.** The bag is a wire to DOM attribute channel on every surface below, and the audit lists them: the leaf heading, the body cell, the image, the group trigger, the submenu trigger, the calendar button, the record anchor, and the control of each adapter above. On every one an `on*` attribute executes, a `style` applies, and an `href`, `srcdoc`, `formaction` or `form` is written as given. Elements that carry a native meaning add to that: on a button a `type` or a `formaction` can turn a click into a submit of the enclosing form, on the anchor an `href` or a `ping` reaches the browser's navigation, on the image a `src` or an `onerror` is the classic vector, and on a control a `form`, `name`, `type` or `value` re-associates or forges the field. All of it is author trusted by decision. The one pattern that turns it into a reader controlled channel is a computed key, and the record reading refusal is the guard against the nearest way to get a record into a bag.

## Adversarial review

One fresh Opus agent was told to break the bag on every surface by running probes, and to break the CSRF path after the upgrade. It made 114 tool calls and found twelve actionable issues and a long list that held.

Fixed, red first where a test could be written:

1. **A name that cannot be an attribute crashed the render.** A key with whitespace, a quote, `>`, `/` or `=` made `setAttribute` throw at mount and the whole table failed. The shape guard, which already refused a list where a map was meant, now refuses these names.
2. **Vue reads some keys as props, not attributes.** `ref` replaced the action group's own template ref (so focus return after a dialog broke), and `innerHTML`, `textContent`, `className` and `modelValue` replaced children, replaced the whole class list and overrode `v-model`. These are not attributes in any reading, so the guard refuses them with `key`, `ref_for`, `ref_key`, `outerHTML`, `onVnode*` and `__proto__`. This narrows ADR-0085's "no filter" only to names no HTML attribute can be, and the security audit says so. ADR-0085 now carries that narrowing as its own amendment.
3. **A bag `type` won on a button.** A date trigger and an action group trigger set `type="button"` ahead of the bag, so `type: "submit"` made a click submit the enclosing form. The renderer now binds `type` after the bag.
4. **A bag `disabled: false` lifted an editable cell's in-flight lock**, which allowed a double commit. The control's `disabled` is now bound after the bag on the four controls that carry it.
5. **The record reading refusal skipped the image bag.** It now covers it, for a column and an entry, including a typed model parameter with a default.
6. **The security audit and the extra attributes page overstated what was safe.** "Values are safe" held only under a literal `data-` or `aria-` key, since a computed value under `href`, `src`, `srcdoc`, `formaction`, `style` or an `on*` key is the same XSS. Both documents are corrected and the audit's landing points are listed.
7. **The audit still said six landing points.** Fixed with the row and the paragraph around it.

Recorded and not fixed: keys that sever accessibility in ways axe cannot see (`aria-describedby: ""`, `type: "hidden"`, a false `aria-sort` or `scope`, a blanked `alt` beside a literal `src`, one shared `aria-label` across the cells of a column); reka's own internals winning over a bag on a checkbox and a select trigger; and the record anchor's `href` followed as written in new tab mode, where a `javascript:` value runs on click. Each is the author's own value under the author's own key, and the page names them.

Held, with the probe: camelCase `on*` strings and `onVnodeMounted` are inert; `key`, `is`, `outerHTML` and `__proto__` gave no new capability; markup cannot be injected through an attribute name; every identity attribute the renderer reads kept its value on every surface; a server disabled field and a disabled editable column stay refused on write; no framework path puts a reader's value into a bag key; bags are omitted when empty and nest inside one prop, so they cannot collide with the reserved names or the declared prop filter; and every setter has an adapter that declares and binds it.

Filed from the review: `Components\Stack::make([...])` silently drops its children, because `Component::make()` takes no parameters and the namesake `Columns\Layout\Stack::make(array)` does take them, so a wrong import fails without a word (S); Inertia's client attaches the XSRF header to any url, including another origin, so an author who points `updateStateUsing()`, `uploadUrl()` or an options url off the page's origin sends the token there too (S: strip it for cross origin urls in the non-visit seam, or document that these urls must be same origin); and a closure that takes a union type gets past the record reading refusal, with no data leaking because no record is in scope (XS).

## Verification

Per slice: the core test written red against a missing setter and green after, the renderer test and the fixture's rendering assertion, and a browser measurement on the playground that asserts the element the bag reached, its sibling's absence, and axe in both modes. Mutants were run by the session against committed work, each with the diff stat quoted on both sides: removing the emission, swapping the slot, removing each guard, removing each renderer binding one site at a time, and moving a binding ahead of the attribute the author must beat or behind the identity attribute the renderer must keep. There were 69 in all, by slice 7, 6, 6, 7, 7, 14, 6, 7 and 9, and every one failed at least one test, so there were no survivors. The served proof ran for the cell and the image bags: the renderer's `dist` and the playground's built chunk carried the literal, the literal left both builds with the binding removed and the browser test went red, and both came back with the restore.

## Filed

- The base `extraAttributes()` on every component except an action and an action group, L, sliced by element family: the entries' content roots (S to M), the layout containers (M), the field control roots (M to L, sharing every adapter with D6), the table family (M).
- `extraInputAttributes()` on the rich editor, S to M: v5 binds the editor's container, and the elements here are a contenteditable surface and a toolbar, so the choice needs its own measurement.
- The per-record arm of the cell, input and record link bags, M. The cell and input arms can ride the cell's value decoration, which adds no reserved name. The record link arm needs a seventh row key beside `_url`, an additive protocol change.
- A guard test that every field adapter that receives `extraInputAttributes` binds it, so a new adapter cannot drop a bag silently. Today the node renderer drops an undeclared prop, and the tests pin the adapters one by one.

## Consequences

Twelve of v5's eighteen setters are built and six are refused, so the row stays `partial` on the base setter's remainder and the rich editor and per-record arms, all named and sized above. (Corrected 2026-12-21: eleven of them are whole, and the amendment below records which remainders were built.) The security audit lists each new landing point, the extra attributes page names what each setter reaches and what it refuses, and the gap map's cell is rewritten whole.

## Amended by ADR-0145 (2026-10-19)

The record anchor's `href` recorded at :88 as the author's own value is now refused: an `href` key in `extraRecordLinkAttributes()` throws, and the address is `recordUrl()`.

## Amendment (2026-12-21): the count corrected, and three arms built

**The "twelve built" count was one too high.** The inventory above counts the base `extraAttributes()` among the twelve built setters, and the same table says it is built on an action and an action group only. Eleven setters were whole and the twelfth was partial, so the honest count is eleven whole, one partial (the base setter), six refused, and none unaccounted for. The base setter's remainder is still the largest filed item.

**A bag Oriel accepted and dropped.** `BulkAction` extends `Action`, so it accepted `extraAttributes()` and serialized it, and `OrielBulkAction.vue` neither declared nor bound it. The renderer test was written red, and the bag is now bound last on both buttons, the plain one and the confirming one's trigger. The menu form of a bulk action already drew it. No other class that inherits the bag through `Component` has a public setter and a drawing site that drops it: the three declaring classes (`Action`, `ActionGroup`, `Table`) are all drawn, and Oriel has no `BulkActionGroup` class, so there is no second class to check.

**The rich editor's input bag.** `RichEditor` uses the same concern as the other thirteen field types, so it takes the same belt. v5 binds the bag on the editor's main container, which holds the editing surface, and not on the editable text. The renderer's counterpart is the div Tiptap mounts into. Vue owns that div, so the bag needs no `editorProps` and a changed bag updates without rebuilding the editor. The scout's first design put it on the contenteditable through `editorProps.attributes`, which would have been a different element from v5's and would have needed an explicit class merge.

**The per-record arm of the cell, input and image bags.** A closure that asks for `$record` or `$state` now resolves once per row and rides that row's cell value, as `tooltip` and `url` already do, so no reserved name was added. A slot with such a closure carries no bag on the column definition, and every layer of the slot, static ones included, folds per row in declaration order. A slot with no such closure is unchanged, so a table that never asks pays nothing. The renderer reads the cell's own bag and falls back to the column's. The same belt runs on every row's result. The heading bag stays one cell for every row and still refuses a record closure. The record link arm stays filed: it needs a seventh reserved row key.

## Amendment (2026-12-21, second): the base setter on the seven entries

`Entry::extraAttributes()` is built on all seven entry types. v5 binds the entry's bag on the element that holds its content (the `fi-in-*` element), inside the wrapper and apart from `extraEntryWrapperAttributes()`, so one landing point per type was not the model and Oriel followed v5 per type. Six leaf entries share `OrielEntryFrame`, whose value element is that content element, so one bind serves them. `OrielRepeatableEntry` draws no frame and binds the bag on the container it draws: the table presentation, the items list, or the placeholder shown for an empty collection. The bag rides the node as an `extraAttributes` prop, sent only when the author set one, so an entry without it costs nothing on the wire. The belt, the raw rule and the per-slot merge are the existing ones, under the new `root` slot of `CanReceiveExtraAttributes`, which the layout containers and primes will use. The renderer's tests assert the count of entry types so an eighth entry without the bag fails.

## Amendment (2026-12-21, third): the base setter on the layout containers

`extraAttributes()` is built on Section, Grid, Flex and its Actions subclass, Fieldset, Tabs, Tab, Wizard, Step, Callout, EmptyState, FusedGroup and the Infolist root, thirteen builders sharing the `CanReceiveExtraAttributes` concern. Each lands on the element the container draws as its own: the card of a section and an empty state, the alert of a callout, the grid and flex rows (a sticky flex binds its inner row, not the sentinel), the fieldset, the tabs and wizard roots, and the group element of a fused group, which is where v5 binds it. v5 binds a tab's bag on both its trigger and its panel, so Oriel does too, and a wizard step's on its panel. An `EmptyState` differs in construction only: v5 wraps its section in an outer element and binds there, and Oriel draws one card, so the card carries it. v5's `Group` has no counterpart in Oriel, which has no transparent group container. A deferred grid or flex row draws its placeholder in place of its own element until its content arrives, so the bag reaches it then. A deferred section, fieldset, tab or step keeps its own element and carries the bag at once. No vendored file was edited: the card, alert, fieldset and tab parts all pass attributes through to their root.

## Amendment (2026-12-21, fourth): the base setter on the form root and the primitives

`extraAttributes()` is built on `Form`, `Text` (and its badge form), `Icon`, `Image`, `UnorderedList` and `Stat`, all through `CanReceiveExtraAttributes`, so the concern now has nineteen users and a test that fails when one is uncovered. Each lands where v5 binds it: the form element, the text span or the badge, the icon's svg, the image's img (not the row that holds it), the list, and the stat tile, whose v5 root is the tile and in Oriel is its card. A tooltip branch binds the same element, the trigger for text and the svg or img inside it for an icon and an image. The form's bag is bound ahead of `id`, which the submit buttons of a modal name, so a bag that names an id cannot detach them. A wizard step's panel likewise keeps its own `id`, which its button's `aria-controls` names, and an earlier amendment's panel bind was reordered. v5 lifts an `aria-label` off the icon's svg into a text alternative because the svg is baked `aria-hidden`; Oriel's icon names itself through `role="img"` when it has a label, so a bag `aria-label` is read as that label and the svg is no longer hidden.

## Amendment (2026-12-21, fifth): the base setter on columns and layout columns

`extraAttributes()` is built on the base `Column`, so all nine column builders have it, and on the table layout `Component`, so Stack, Split, Grid and Panel have it. v5 binds a column's bag on the div that holds the column's content, inside the cell and apart from the cell bag. Oriel draws a column's content as a fragment (a text body, an svg, a swatch, an img, a control), so no element of its own corresponds. The bag therefore lands on a div Oriel draws only while a bag is set, inside any row or cell link as v5's content element is. A column without a bag draws exactly what it did, and the wire carries the key only when set. A closure that asks for the record or the state resolves once per row and rides that row's cell value, the same arm as the cell, input and image bags, because v5 evaluates the column bag per row. A layout column's bag lands on its container element, ahead of the container's `id` and identity attribute so a bag cannot detach the collapse control from its region, and a closure there that asks for a record is refused, since a container is one element for every row. The extra div is the one construction difference from v5, and it is a block element inside a cell where v5's is whatever `fi-ta-*` class it carries, so a bag that sets `display` or `style` behaves as it would on any div.

## Amendment (2026-12-21, sixth): the base setter on summarizers

The expectation that a summarizer has no element of its own in Oriel was wrong, and the read of the summary row settled it. The row draws a cell per summarized column, and inside it one div per summarizer holding its label and value, which is the element v5 binds a summarizer's bag on. `extraAttributes()` is built on `Summarizer`, so the four built-ins and a custom summarizer have it. The bag rides that summarizer's entry as `extraAttributes`, and an entry that carries one stops being the bare string the server sends for a single unlabelled summarizer, so a table that sets none sends exactly what it did. The renderer binds it on the entry div in the column's cell, in the heading cell a first column's summary shares, and in a row header, and a group summary row draws the same entries. The bag resolves once for the table, so a closure that asks for a record is refused, as for the table's own bags.

## Amendment (2026-12-21, seventh): the base setter on every form field

`extraAttributes()` is built on `Field`, so every field type has it through `CanReceiveExtraAttributes`, and on `MorphToSelect`, which is a fieldset and takes the bag on its `<fieldset>` as the other fieldsets do. The maintainer decided that the bag lands on v5's element for each field type, not on one wrapper, so the survey came first. v5 draws a field in PHP (`toEmbeddedHtml()`), so the element was read from the v5.9.0 field sources, and Context7 documents only the wrapper and input setters. The bag rides the node as an `extraAttributes` prop, sent only when the author set one, behind the shared belt, so a field without it costs nothing on the wire. A closure resolves through the same evaluation bag as the other field closures, so it may ask for `$get`, `$state`, `$record` and `$operation`, inside a repeater item and again on each reactive pass.

| Field | v5 element | Oriel element | Difference |
| --- | --- | --- | --- |
| TextInput, ColorPicker, DatePicker, DateTimePicker, TimePicker, TagsInput | the input wrapper (`fi-input-wrp`) | the box that holds the affixes and the control | none, when the field has no affixes Oriel draws the box only while a bag is set |
| Select (Country is a configured Select) | the input wrapper | the same box around the trigger or the combobox | none |
| ModalTableSelect | a group around the badges and the trigger | the same box around the table trigger | the group is Oriel's box |
| Textarea | a wrapper div around the textarea | a box drawn only while a bag is set | none |
| Checkbox | the checkbox input, merged with the input bag | the checkbox button, merged with the input bag | the input bag wins a clash, as in v5 |
| Toggle | the toggle button | the switch button | none, v5 has no input bag here either |
| Radio | the `radiogroup` container | the radio group root | none |
| CheckboxList | the options grid inside the outer group | the one `role="group"` grid | v5's outer group and its options grid are one element in Oriel |
| ToggleButtons | the `group` or `radiogroup` container | the same container | none |
| FileUpload | the outer `role="group"` | the file panel | none |
| Hidden | the hidden input | the hidden input | no frame, so no wrapper bag |
| KeyValue | the input wrapper | the `role="group"` that holds the rows | Oriel draws the group where v5 draws the wrapper |
| MarkdownEditor, RichEditor | the input wrapper | the field's editor container (toolbar and surface) | the rich editor's input bag stays on the editing surface inside it |
| Slider | the `role="group"` | the slider's group | none |
| Repeater, Builder | the outer `role="group"` | a box around the items and the add control, drawn only while a bag is set | the frame's own element carries the wrapper bag, so a box keeps the two apart |
| MorphToSelect | no consumer in v5 | the `<fieldset>` | the nearest element that wraps the same content |
| Currency | none, Oriel only | a box around the input | follows TextInput |
| Phone | none, Oriel only | the group of the country select and the number input | follows TextInput |
| RuleBuilder | none, Oriel only | its `role="group"` | follows the input bag it already binds there, so base and input share it |

The three bags land on three elements wherever v5 keeps them apart: the frame takes the wrapper bag, the base bag takes the element above, and the input bag takes the control, with the two cases above where v5 merges the base and input bags on one element. A renderer test mounts all twenty-four adapters with the three bags set and asserts the elements differ. The bag is bound ahead of the adapter's own attributes, so the adapter's `class`, `style` and handlers merge with it and its own `data-slot`, `id`, `name`, `dir`, role and ARIA win. Where the landing element is a vendored component (checkbox, switch, radio group) the bag first loses those keys in `baseThenInput()`, because a vendored root's own attributes sit below any fall through, and no vendored file was edited. A custom field a developer registers (`CustomField`) now has the setter, and its component receives the bag as an `extraAttributes` prop to bind where it likes. A repeater item's `Block` in a builder is not a field and has its own bag, which this amendment does not touch.

## Amendment (2026-12-21, eighth): the record link bag resolves per record

`extraRecordLinkAttributes()` kept one bag for the table and refused a closure that asked for the record, where v5 evaluates it for each record. A closure that reads the record now resolves per row, for a row that draws an anchor, and rides that row under the new reserved row key `_linkAttributes`. The table's own prop is then not sent, and every layer of the bag, literal or closure, resolves per row so declaration order folds as before. A bag no closure reads stays table level and costs the rows nothing. The per row result runs the belt and refuses an `href` as before. The key joins the reserved names a column cannot take, the wire protocol list and its count. No committed fixture changed, since no fixture sets a record link bag.

## Amendment (2026-12-22): rows 15 and 16 are built on `NavigationGroup`

The two setters were refused for "no panel", but v5 defines them on `NavigationGroup`, not on the panel, and a group is a builder Oriel has (ADR-0181). `NavigationGroup::extraSidebarAttributes()` now binds on the group's element in the sidebar and `extraTopbarAttributes()` on its menu in the top navigation, each with `merge`, raw as the other bags are. The shape guard is shared with the component bags (`Schema\Support\AttributeNames`). Parity row 319 reads `settled`: fourteen of the eighteen setters are built and four stay refused on absent substrate.
