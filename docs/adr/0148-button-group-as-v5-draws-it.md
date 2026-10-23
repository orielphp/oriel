# ADR-0148: buttonGroup() as Filament v5 draws it

Status: accepted (2026-10-23). Maintainer election Q7 (a), BREAKING. `ActionGroup::buttonGroup()` stops joining a dropdown trigger to its neighbour and draws the group's actions inline as one segmented run of buttons, which is what v5's method does. The joined trigger is deleted, not renamed.

## Terms used in this record

- **The run**: the row of buttons a button group draws, one bordered box whose inner edges are shared.
- **The joined trigger**: what `buttonGroup()` did before this record: the group's own dropdown trigger with `-ms-px rounded-s-none`, meant to read as one control with whatever sat before it.
- **The flattened path**: a nested group with `dropdown(false)`, drawn as a divided block inside its parent menu (ADR-0050).

## Context: the parity error

Oriel's `buttonGroup()` emitted `buttonGroup: true` on an ordinary dropdown group, and the renderer (`OrielActionGroup.vue`, the `buttonGroupClass` computed) stripped the trigger's start rounding and margin so it would join the control before it. v5 has no such behaviour. The SITE-PLAN review had already measured that the joined trigger did not visibly join anything: the trigger is a borderless ghost button and the table header row keeps its `gap-2`, so `actions/groups/button-group.png` showed two separate controls.

v5.9.0, verified at source on 2026-10-23 (`~/Code/home-one/vendor/filament`):

- `actions/src/ActionGroup.php:187` `buttonGroup()` sets `triggerView(static::BUTTON_GROUP_VIEW)`; `:74` names that view `filament::components.button.group`; `:197` `isButtonGroup()` compares the trigger view to it.
- `actions/src/ActionGroup.php:243-244` `getActions()` gives every child the BUTTON view when the group is a button group (`$action::BUTTON_VIEW` for an Action, `defaultTriggerView($action::BUTTON_VIEW)` for a nested ActionGroup), where a dropdown gives them the GROUPED view.
- `actions/src/ActionGroup.php:468-481` `toEmbeddedHtml()` returns `<div class="fi-btn-group">` holding each visible action's own `toHtml()`, before and instead of any dropdown. There is no trigger, no menu, and the group's label and trigger chrome are not read.
- `support/resources/views/components/button/group.blade.php:1-3` is the same `<div class="fi-btn-group">` around a slot.
- `support/resources/css/components/button.css:161-196`, the geometry: the group is `grid grid-flow-col rounded-lg shadow-sm ring-1 ring-gray-950/10 dark:ring-white/20`; each child `.fi-btn` is `flex-1 rounded-none`, the first `rounded-s-lg`, the last `rounded-e-lg`; every child but the first draws a `-1px 0 0 0` gray shadow on its start edge (white/20 in dark); every child but the last carries `me-px`; non outlined children drop their own shadow and uncoloured ones their ring (`:191-193`, `ring-0`). Each child keeps its own label and icon, and a coloured child its color; a gray child is white, because the button has no color classes for gray (`support/src/Colors/ColorManager.php:128-130`, `ButtonComponent` implements `HasDefaultGrayColor`) and an uncoloured, non outlined button is `bg-white` (`button.css:61-62`), so v5's gray button group is white segments inside one ring.
- `actions/docs/03-grouping-actions.md:63-85` documents it as "Instead of a dropdown, an action group can render itself as a group of buttons", with gray icon only actions as its example.

## Decision

### The rebuild

`buttonGroup()` keeps its name, signature (`bool|Closure $condition = true`) and wire flag, and changes meaning. A root group with it serializes as `{"type":"action-group","props":{"label"?,"buttonGroup":true},"children":[...]}`. The renderer draws it with a new internal component, `actions/OrielActionButtonGroup.vue`, which `OrielActionGroup` renders in place of its dropdown when the flag is set. Every child renders through the registry exactly as it would anywhere else, so an action is its own `OrielAction` button and a nested group is its own `OrielActionGroup` menu trigger inside the run, which is v5's `getActions()` reading. The group's key bindings are not registered by the group (its children are buttons and bind their own), so a binding cannot fire twice.

The run is the shadcn-vue `button-group` primitive, CLI vendored under `src/components/ui/button-group` (rule 2): it supplies the flex row, `role` and `data-slot`, and the focus lift. Its horizontal variant is not used: it rounds and trims on physical sides (`rounded-l-none`, `rounded-r-none`, `rounded-r-lg!`), which in a right to left page rounds the inner corners and squares the outer ones, so the adapter passes a null orientation (cva then applies no variant) and draws v5's logical sides itself: `rounded-s-none` on every child but the first, `rounded-e-none` on every child but the last, `border-s-0` on the inner ones. Oriel adds v5's ring (`rounded-lg shadow-xs ring-1 ring-border`), v5's divider on the start edge (`[&>*:not(:first-child)]:shadow-[-1px_0_0_0_var(--border)]`, flipped by `rtl:` to `1px`, as v5's `rtl:shadow-[1px_0_0_0_...]` at `button.css:176`), and makes the children's own borders transparent (`*:border-transparent!`) so an outlined child does not draw a second edge inside the ring. v5's `me-px` is not reproduced: the vendored button clips its fill to the padding box, so the divider lands on the previous button's transparent border column and needs no gap.

Reuse of the flattened path: its renderer path does not fit (a flattened group draws menu items inside a parent menu, and a button group draws buttons in the page), so the shared part is the server's refusal logic. `resolveProps()` now names one subject for both shapes, a flattened group or a button group, and every trigger and menu refusal is phrased once for both. The flattened messages are byte for byte what they were.

### What reaches nothing is refused

A button group has no trigger and no menu, so these throw at serialization, as they do on a flattened group: `icon()`, `iconPosition()`, `iconButton()`, `size()` and `tooltip()` ("A button group draws its actions inline and has no trigger, so its icon(), iconPosition(), iconButton(), size() and tooltip() would reach nothing. Drop buttonGroup(), or drop them.", which says the meaning changed to an author who used the old method), `extraAttributes()`, and the dropdown geometry (`dropdownPlacement()`, `dropdownAutoPlacement()`, `dropdownWidth()`, `dropdownMaxHeight()`, `dropdownOffset()`). The localized `openMenu` chrome is no longer emitted on a button group, since no trigger reads it. Three shapes are refused for the run itself: `buttonGroup()` on a nested group, a `dropdown(false)` group inside a button group (there is no menu to flatten into), and a bulk action inside one (a group carrying a bulk action draws as the selection's bulk menu). A labelled nested group inside a button group is allowed and keeps all of its own trigger chrome and geometry.

### Accessibility pattern

The run is a WAI-ARIA toolbar (`role="toolbar"`, the vendored `role="group"` replaced by a fallthrough attribute, so no vendored edit) with a roving tabindex: one tab stop, Left and Right move between the buttons and wrap, Home and End jump to the ends, a disabled button is skipped, and the arrows follow the reading direction in a right to left page. The toolbar pattern is the APG pattern that defines arrow key movement among a set of buttons; a plain `group` has no keyboard model, so arrow keys there would be undiscoverable, and leaving every button tabbable would make a row of segments cost one Tab each. reka's own `Toolbar` was not used because its items must wrap each control as-child, and `OrielAction` renders with `inheritAttrs: false`, so the roving attributes would never reach the button.

The toolbar's accessible name is the group's `label()`. v5 ignores the label on a button group; here it names the run, a divergence under "parity is the floor". With no label the toolbar is left unnamed: ARIA 1.2 does not require a name on `toolbar`, every button is still named by its own label, and a generic fallback such as "Actions" would be announced on entry without telling two groups apart. The docs ask for a label when a page shows more than one group.

### The joined trigger's fate

Deleted. v5 has no method for it, so a renamed method would be Oriel only, and it never painted what it claimed (SITE-PLAN measured it). The one consumer was the playground's UserResource header (`Workspace` beside `Invite member`), plus the docs page's own example. The header keeps `Workspace` as a dropdown and drops `buttonGroup()`: its two items are links to unrelated destinations (an export and the billing page), not a row of peer commands, and it is the dropdown geometry demo the `placement` shot and `OrielActionGroupAnchorTest` read. The real button group demo lives on the docs gallery page (`Post actions`: Edit, Duplicate, Archive, gray, after v5's own docs example), which the `actions/groups/button-group` shot now photographs. The authoring intent of the old method, a menu sitting flush beside a button, is now expressed the v5 way, as a labelled nested group inside a button group.

### The wire change

Derived from the server's output, dumped before and after: the flag key is unchanged, and the only difference on a button group is that `translations.openMenu` is no longer emitted. The trigger chrome and geometry keys cannot appear beside the flag any more, because they throw. Fixtures: `nodes/action-chrome.json` drops `"buttonGroup": true` (that fixture now pins the dropdown chrome alone, and its builder drops the call), and `nodes/action-button-group.json` is new, built by `buttonGroupActionGroup()` in `tests/BuilderParityTest.php`: a labelled group of two actions and a labelled nested group. The protocol schema is unchanged (it does not enumerate props).

## Consequences

- Tests: `tests/ActionButtonGroupTest.php` (core: serialization, the refusals, and a positive control for the nested trigger), `tests/action-button-group.test.ts` and a fixture case in `tests/fixture-rendering.test.ts` (renderer: markup, role, labels, tab stop and keys), and `tests/Browser/OrielButtonGroupTest.php` (playground: the run's painted geometry in both modes, keyboard movement by `document.activeElement`, the accessible names, and axe in both modes).
- The vendored `button-group` was written by `shadcn-vue@latest add button-group`, which at this date emits `import { cn } from 'cn'` (an unresolved alias), adds an npm package named `cn`, prepends a Google Fonts import to `styles/tokens.css` and offers to overwrite the vendored separator. The side effects were reverted and the one import was pointed at `@/lib/utils`; the rest is the CLI's output. A re-vendor must repeat that correction.
- A button group in a table row's action cell draws its children with the row's own classes: `OrielTableRowActions` passes a per child class function (`itemClass`) through `OrielActionGroup`, so each child takes exactly the class a lone row action of the same kind would (compact `h-7`, a ghost when uncoloured, its surface when coloured, a nested group the row's group trigger class). Covered by a vitest; there is no browser test of a button group in a row.
- Divergence, gray children: `color('gray')` keeps Oriel's global mapping to the filled secondary variant, so Oriel's gray button group is gray filled segments inside the ring where v5's is white segments (the citations above). The global gray mapping is not changed for one surface.

## Migration

- `ActionGroup::make([...])->buttonGroup()` with only actions: nothing to do; it now draws inline buttons instead of a menu. If a menu was wanted, drop `buttonGroup()`.
- With `icon()`, `iconPosition()`, `iconButton()`, `size()`, `tooltip()`, `extraAttributes()` or any dropdown geometry: those now throw. Drop them, or drop `buttonGroup()` to keep a menu.
- Used to join a menu to the button before it (the old behaviour): put the button and the group in one button group, the group labelled and nested, `ActionGroup::make([Action::make('Invite'), ActionGroup::make([...])->label('More')])->buttonGroup()`, or leave them as two controls.
- A renderer that read `buttonGroup` as a styling hint on the trigger must now draw the children inline.
