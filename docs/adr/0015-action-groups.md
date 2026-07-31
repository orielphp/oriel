# ADR-0015: Action groups

Status: accepted

Date: 2026-07-16

## Context

ADR-0008 closed with a deferred line: "Action groups, dropdown menus of actions, icons, and button sizes." ADR-0012 added row actions as a flat array on the table and reserved the toolbar's trailing group as the home for the controls it deferred. This record picks up the first half of that deferred line. It defines an action group: a node that collects several actions behind one trigger and reveals them in a dropdown menu, usable both as a row action and anywhere else an action can appear.

The forcing problem is crowding. A table row or a page accrues more actions than read well inline, and ADR-0012 row actions render every action as a visible button in the row's action cell. A group lets an author collect the secondary actions behind a single kebab trigger while keeping the primary one or two inline, which is the shape every admin table converges on.

This stays inside the ADR-0002 node shape and adds no node level keys, so it is additive within protocol version 1 with no schema bump. This was verified against `protocol/oriel-protocol.schema.json` rather than assumed: `type` is validated by a kebab case pattern with no enumeration, `props` is an open object, and `children` is a homogeneous node array, so `action-group` and its children validate as an ordinary core type with no change to the schema file.

The PHP builder follows Filament naming, verified live against the Filament 4.x source rather than from memory. Filament exposes `ActionGroup::make([...])` taking an array of actions, renders the trigger by default as an icon button carrying a vertical ellipsis, and treats a nested group as a submenu unless the inner group is flattened with `->dropdown(false)`, in which case it becomes a labelled section with a divider. Oriel v1 adopts the array factory and the label vocabulary, keeps the vertical ellipsis default, and takes the section reading of nesting while deferring submenus, as recorded below.

The reference renderer is Vue 3 on Inertia v3 with CLI vendored shadcn-vue components (ADR-0003). The group vendors the shadcn-vue `dropdown-menu`, which is built on the reka-ui `DropdownMenu` primitive and was verified live: its `DropdownMenuItem` carries a built in `variant` prop with a `destructive` value, `DropdownMenuLabel` and `DropdownMenuSeparator` are the idiomatic way to render a labelled section inside one menu, and the menu content portals to the document body by default, the same portal target the vendored `alert-dialog` already uses.

## Decision

### The action group node

The type is `action-group`. It renders a trigger that opens a dropdown menu of actions, and it may appear anywhere in the tree, including inside a table's `recordActions`. Unlike an action, a group is not a leaf: it carries its actions in `children`, the ADR-0002 default slot, as a homogeneous array of `action` nodes and nested `action-group` nodes.

The builder is `ActionGroup::make(array $actions)`, mirroring Filament's array factory. Each array entry is an ordinary ADR-0008 `Action` or a nested `ActionGroup`, so a group reuses the entire action vocabulary unchanged rather than introducing a parallel one. `->label(?string)` sets the trigger text, described under the trigger below.

```json
{
    "type": "action-group",
    "props": {
        "translations": { "openMenu": "Open menu" }
    },
    "children": [
        { "type": "action", "props": { "label": "Send reminder", "action": "/oriel-users/{key}/remind" } },
        { "type": "action", "props": { "label": "Deactivate", "action": "/oriel-users/{key}/deactivate", "color": "danger" } }
    ]
}
```

### Explicit grouping only

Grouping is explicit. An author collects actions into a group by constructing `ActionGroup::make([...])`; nothing collapses actions into a group automatically. There is no auto overflow that moves the trailing actions of a crowded row into a kebab after some count, and no author facing threshold that would do so.

Automatic overflow is deferred rather than rejected. It was weighed and set aside for two reasons. First, wire predictability: an automatic collapse would make the serialized `recordActions` shape depend on a count or a measured width, so the same author code could emit a flat array on one screen and a grouped one on another, which the fixture based parity model cannot pin. Second, Filament parity: Filament grouping is explicit and opt in, with no documented auto collapse after N, so an automatic behaviour would diverge from the framework this package mirrors. When overflow lands it will be a deliberate, separately recorded feature with its own wire shape, not an implicit side effect of grouping.

### Nesting is a labelled section, and submenus are deferred

A group's children may include another `action-group`. In v1 a nested group is always a labelled section inside the same menu, never a submenu. It renders as a `DropdownMenuLabel` carrying the nested group's `label`, its items, and a `DropdownMenuSeparator` fencing the section off from its siblings. This is the reading Filament produces for a nested group flattened with `->dropdown(false)`.

Nesting is implicit: an author writes a nested `ActionGroup::make([...])->label('Danger zone')` and it is a section, with no separate flattening call. Oriel does not expose Filament's `->dropdown(false)`, because a section is the only meaning nesting can carry in v1. The tradeoff was chosen deliberately. It reads cleaner in author code, at the cost of diverging from Filament, where a bare nested group is a submenu. To keep that divergence from becoming a breaking change later, submenus, when they land, will be an explicit opt in through a dedicated marker rather than the default reading of a bare nested group, so today's implicit section stays a section and no existing group silently changes shape.

Depth is capped at a top level group plus one section level. A section may contain actions only, not a further nested group, and a group deeper than one section level is rejected at construction with an `InvalidArgumentException`. Emptiness is rejected at construction as well: a group with no children, a section with no children, and a group whose only children are empty sections all throw, because an empty trigger or an empty section header is author misuse with no useful rendering.

```json
{
    "type": "action-group",
    "props": {
        "label": "More actions",
        "translations": { "openMenu": "Open menu" }
    },
    "children": [
        { "type": "action", "props": { "label": "Duplicate", "action": "/things/{key}/duplicate" } },
        {
            "type": "action-group",
            "props": { "label": "Danger zone" },
            "children": [
                { "type": "action", "props": { "label": "Delete", "action": "/things/{key}", "method": "delete", "color": "danger", "confirm": {} } }
            ]
        }
    ]
}
```

### The trigger

By default the trigger is a ghost icon button carrying the lucide vertical ellipsis. The vertical glyph follows Filament's `ActionGroup` default (`heroicon-m-ellipsis-vertical`), keeping parity with the framework the PHP API mirrors; the reference renderer imports `EllipsisVertical` from the vendored icon package. The trigger is unlabelled visually, so it carries an accessible name from the localized `openMenu` string described under localization below.

`->label(string)` renders a visible ghost text trigger instead of the icon, and its text becomes the accessible name. The same `->label()` setter names a section header when the group is nested, since a section has no trigger of its own; position, not a second method, decides which role the label plays.

The trigger carries no other author controls in v1. There is no `->icon()`, no `->color()`, and no dropdown placement or width API. These are deferred; the default vertical ellipsis and the renderer's placement are the whole surface. A group's trigger is always the quiet ghost affordance the amended ADR-0012 chose for row actions, so a kebab reads as secondary next to an inline primary action.

### Behaviour extraction and the shared action composable

An action's behaviour has to work in two presentations now: the standalone button ADR-0008 defined, and a menu item inside a group. Rather than duplicate the fire, confirmation, and pending logic, the reference renderer extracts it into a `useOrielAction(props)` composable that owns firing the action through the Inertia router, exposing the confirmation descriptor, and tracking the in flight pending flag. The standalone `OrielAction` becomes a button presentation over that composable, and a group's menu items are a second presentation over the same composable. This is a renderer internal refactor with no wire effect; the action node shape from ADR-0008 is unchanged, and the standalone action's observable behaviour, its existing test suite, stays green without amendment, which is the contract the refactor is held to.

Confirmation needs special handling inside a menu. A confirming standalone action wraps its button in the vendored `alert-dialog`, but a dropdown menu closes when an item is selected, and both the menu and the dialog portal to the body, so a dialog opened from inside an open menu is the classic nested overlay trap. The group therefore hoists confirmation dialogs out of the menu content. Selecting a confirming item closes the menu and then opens its dialog, rendered as a sibling of the menu rather than a descendant of it. Cancel or Escape fires nothing; confirm fires the action. A non confirming item fires on selection.

Pending is client state, as in ADR-0008, and never reaches the wire. While a fired item's request is in flight the group's trigger reflects the pending state, going busy and disabled, so the group communicates the same processing feedback a standalone action's button does.

### Table integration

`Table::recordActions([...])` accepts a mix of `Action` and `ActionGroup` entries. This broadens the element vocabulary ADR-0012 D5 described, where `recordActions` was an array of action nodes, to an array of action and action group nodes. The broadening is additive on the wire, since both are ordinary core node types under the open `props` and open `type` schema, but it is a real change to the item type of that array, stated here so the shift is explicit rather than implied.

The `{key}` placeholder rules carry into groups unchanged. A grouped row action still uses `{key}` in its `url` or `action`, and the renderer substitutes each row's key, URL encoded, per ADR-0012 D4. Substitution recurses through a group's children, so an action nested inside a group, or inside a section inside a group, has its placeholder substituted exactly as a flat one does.

The construction time guards recurse too. The both `url` and `action` rejection from ADR-0008 already fires on each `Action` as it is built. The row action placeholder guard, which rejects any token other than `{key}`, previously inspected each `Action`'s serialized `url` and `action`; it now recurses into a group's children so a grouped action with an illegal placeholder is rejected at `recordActions()` construction identically to a flat one.

### Item mapping

Each `Action` in a group maps to a `DropdownMenuItem`. A `color('danger')` action maps to the item's built in `variant="destructive"`, which the vendored component supports directly, so danger items get the destructive treatment without a hand rolled class. A `disabled()` action maps to a disabled item. A `url()` item navigates when selected, and an `action()` item fires when selected, both through the shared composable described above.

The menu item surface is narrower than the button surface by the vendored component's design. The vendored `DropdownMenuItem` exposes only `default` and `destructive`, so colours other than `danger`, the `success`, `warning`, `info`, and `gray` names an action button understands, render as a plain default item with no coloured surface. Coloured menu items beyond destructive are deferred to a later record, when the item surface grows a variant vocabulary; there is no dev warning for them, since a plain item is a defined v1 rendering rather than an error. An unknown child node type inside a group follows the ADR-0002 tolerance: the renderer skips it with a development fallback rather than failing the menu.

### Canonical form

A group always carries its `children`, since an empty group is rejected. A top level group always carries its `translations` bag, described next. `label` is omitted when the author set no trigger or section text. A nested section carries no `translations` bag, since it has no trigger of its own. Every action inside a group keeps the ADR-0008 canonical rules unchanged.

### Localization

The trigger's accessible name is owned chrome, so it follows ADR-0014. One new English default is added, `oriel::actions.open_menu`, "Open menu", in `resources/lang/en/actions.php`. It is resolved through `trans()` at serialization and travels in a `translations` bag on the group node under the key `openMenu`, the same setterless chrome bag pattern ADR-0014 D3 established for the table, and it is always present on a triggered group even when it equals the English default, the recorded minimisation exception. The renderer consumes it as the icon trigger's accessible name and, per ADR-0014, keeps an English literal only as a tolerance fallback when the prop is absent.

The bag rides the feature that needs it. Only a group with a trigger carries `openMenu`, so a top level group has the bag and a nested section, which renders as an inline label with no trigger, does not. A visible text trigger set through `->label()` needs no `openMenu`, since its visible text is its accessible name, but the bag is still emitted so the icon and text cases share one serialization path and the always present rule holds; the renderer simply prefers the visible label when one is present. No section fallback string is added, because an unlabelled section renders as a bare separator with no header text to localize.

### Fixtures

Two node fixtures anchor the shape, both additive with no schema change. `nodes/action-group.json` is a top level group carrying a plain action and a labelled section that holds a danger action with a confirmation, exercising the trigger bag, a section header and separator, and the destructive item together. `nodes/table-grouped-actions.json` is an interactive table whose `recordActions` mixes an inline action with a group, proving the broadened array element type and the `{key}` placeholder inside a group.

The frozen fixtures stay byte identical, following the strategy ADR-0012 D5 chose. `nodes/table-interactive.json`, the flat row actions proof, is unchanged, so its untouched bytes remain the evidence that grouping is additive rather than a rewrite of the row actions shape. Each new fixture trips the builder parity guard until its builder exists, the intended fail then pass signal, and the parity builders are extended to cover them.

## Alternatives considered

A submenu reading of nesting, matching Filament's default. Filament renders a bare nested group as a submenu and reserves the section reading for `->dropdown(false)`. Mirroring that would keep closer parity, but a submenu is a second portalled overlay opened from inside the first, with its own keyboard and focus model, and the row action use it serves is a short list of secondary operations that a labelled section presents more directly. The section reading was chosen for v1, with submenus deferred behind an explicit future marker so the choice does not become a breaking change.

An explicit flattening call, exposing Filament's `->dropdown(false)` so a section is opt in. Carrying the Filament method would preserve the exact authoring gesture and leave room for a future submenu default. It was set aside because a section is the only nesting meaning in v1, so the call would be pure ceremony on every section with no alternative to select, and the forward compatibility it buys is instead secured by making the future submenu the opt in rather than the section.

A separate group builder that wraps actions rather than reusing the action array. A dedicated `ActionGroup` with its own item type, distinct from `Action`, would let the group evolve its item surface independently. It was rejected because it would fork the action vocabulary, so `color`, `confirm`, `disabled`, `url`, and `action` would each need a grouped twin. Reusing `Action` as the group's child keeps one vocabulary and lets the same action sit inline or in a menu unchanged.

A parallel action group renderer that reimplements fire and confirmation for menu items. Duplicating the behaviour would avoid touching the standalone action, but it would leave two copies of the Inertia fire, the confirmation gate, and the pending tracking to drift apart. Extracting `useOrielAction` and holding the standalone action's existing suite as the contract keeps one behaviour with two presentations.

## Consequences

Row actions and page actions gain a dropdown affordance, so a crowded row can keep one primary action inline and collect the rest behind a kebab, the shape ADR-0012 gestured at without providing.

The renderer vendors the shadcn-vue `dropdown-menu`. Its runtime dependencies, the reka-ui primitive and the icon package, are already externalized by the library build, so no new external is introduced, and its class literals join the content scan the theming ADR established.

The action's behaviour is now a shared composable rather than logic embedded in one component. The standalone action is a thinner presentation over it, and its behaviour is unchanged, held to its existing tests.

`recordActions` now carries two node types rather than one. Renderers that predate this record and consume `recordActions` see an unknown `action-group` type and apply the ADR-0002 tolerance, showing a development fallback rather than crashing, which is the forward compatibility that tolerance exists to provide.

A group introduces a nested overlay, a menu that can open a confirmation dialog. Hoisting the dialog out of the menu content keeps the two overlays from fighting over focus and portal order, and it is the pattern a later submenu feature will have to respect as well.

## Deferred to later records

Submenus, a nested group that opens its own flyout rather than flattening into a section, behind an explicit opt in marker so the current implicit section stays stable.

Automatic overflow, collapsing the trailing actions of a crowded row into a group by count or measured width, with a wire shape that survives the fixture parity model.

Trigger customization beyond the label: an author facing icon, colour, size, and dropdown placement and width, and the vertical against horizontal ellipsis choice as an option rather than a fixed default.

Coloured menu items beyond destructive, once the vendored item surface grows a variant vocabulary for the full `success`, `warning`, and `info` palette.

Keyboard selection inside the portalled menu as an automated browser assertion, which the current Pest browser plugin cannot route through a portalled reka-ui overlay, covered instead by the agent-browser manual pass per the ADR-0009 verification layers.

## Amendment 2026-07-17: Empty groups omit themselves

ADR-0017 gave every component `visible()` and `hidden()`, and a parent omits an invisible child before it serializes. A group was left out of that reckoning: its own node emitted whether or not any child survived the filter, so a group whose actions were all hidden rendered an empty trigger, and a section whose actions were all hidden left an orphan heading and divider behind. A group now reports itself invisible once every child is hidden, so the parent omits it exactly as it omits any other invisible child, and the same rule collapses an emptied section while its visible siblings remain. The `recordActions` path, which serializes each entry directly rather than through the parent visibility filter, gained the same filter so a grouped row action behaves identically there. The change is behaviour only: `isVisible()` widened from private to protected on the base component so `ActionGroup` can override it, no wire shape or fixture changed, and the construction time guards that reject an empty group or section as you build it are untouched. Pest, PHPStan level 9, and Pint stay green.

## Amendment (2026-07-27, ADR-0040): what v5 actually does with a nested group

The D2 record of Filament's behaviour has decayed, and the ADR-0040 audit corrected it against v5.6.7 rather than inheriting it. Two claims move.

The first was right and is now sourced. A bare nested `ActionGroup` in v5 IS a submenu: `ActionGroup::toEmbeddedHtml()` keeps it as a single entry and renders it through its own `toHtml()`, which emits a complete nested `filamentDropdown` trigger with its own `x-float` panel (`actions/src/ActionGroup.php:454-551`). Oriel's implicit section reading still diverges from that deliberately, and submenus remain deferred behind the explicit marker this record reserved.

The second was wrong. D2 records `->dropdown(false)` as producing "a labelled section with a divider". It does not. Flattening splices the nested group's actions straight into the parent's `$actionLists`, each list rendering as its own `<div class="fi-dropdown-list">` block, and the separation between sibling blocks is a CSS `divide-y` border with no heading at all (`support/resources/css/components/dropdown/index.css:8-10`). The nested group's `label` is dropped on that path.

So Oriel's labelled section, a `DropdownMenuLabel` carrying the nested group's label followed by its items and a `DropdownMenuSeparator`, is not a mirror of v5's flattened form. It is an EXTENSION past it: v5 offers an unlabelled divider or a flyout, and Oriel offers a labelled section instead of either. That is a deliberate divergence under the "parity is the floor" doctrine line, and it is recorded here rather than left reading as parity.

Nothing about the shipped behaviour changes. The depth cap, the implicit section reading, the empty-group guards, and the reserved explicit marker for future submenus are all unchanged; only the record of what v5 does is corrected.

## Amendment (2026-07-31, ADR-0050): D2 is superseded, and the reserved marker was never used

D2 no longer describes shipped behaviour. ADR-0050 D3 flipped the nesting default to v5's, on the maintainer's election of the labelled BREAKING option over the additive recommendation, so a bare nested `ActionGroup` is now a SUBMENU. Depth is unbounded (ADR-0050 D3a, matching v5's own recursion), and `dropdown(false)` flattens a nested group into its parent menu as an unlabelled divided block (ADR-0050 D3b), which is v5-literal and therefore DELETES the labelled section the amendment above had just finished recording as an extension past v5. A labelled block inside a menu is no longer expressible.

The forward-compatibility device this record designed was not used. D2 reserved "an explicit opt in marker" so that submenus, when they landed, would be the opt-in and today's implicit sections would stay sections. That promise is deliberately broken rather than honoured: the marker exists, and it is v5's own `dropdown()`, but it selects the FLAT reading rather than the submenu one, so the default moved under every group already written. The trade was named in the checkpoint option before it was elected.

What makes that safe to have executed is that the migration is loud in both directions. A nested group keeping its `label()` becomes a submenu with no code change. A nested group with no `label()` now throws, because a submenu's entry is drawn from its label and nothing else. And a group wanting the old flat shape drops its label and calls `dropdown(false)`, which throws if the label stays. No group silently renders as something its author did not ask for.

The depth cap guard this record introduced is deleted rather than retargeted. The empty-group guard is untouched and still fires at any depth.

Both fixtures this record's shape produced stayed byte-identical across the reshape, which was not predicted. A submenu takes its accessible name from its own mandatory label, so it carries no `translations.openMenu` bag, exactly as the section carried none; the same bytes now mean "submenu". Only the flattened reading needed a new key.

The ADR-0015 D4 dialog hoisting survives unchanged and now covers one more case: a confirming action inside a SUBMENU still closes the menu before its dialog opens, because the dialog lives on the group rather than in the menu content. That was the pattern D4 predicted "a later submenu feature will have to respect as well", and it needed no change to respect it.
