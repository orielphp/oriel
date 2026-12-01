# ADR-0008: Actions v1

Status: accepted

Date: 2026-07-14

## Context

ADR-0007 defined the notification side channel and stated that "the future actions and effects vocabulary is expected to reuse the same channel shape for the effects it raises." This record picks up the actions half of the planned "actions and effects" entry in `docs/adr/README.md`. It defines an action: a button, authored into the component tree, that raises an effect when the user activates it.

An action differs from a notification in where it lives. A notification is not a node; it is raised as a side effect of handling a request and rides a side channel. An action is authored into the page, so it is a node the renderer dispatches on `type`, like every other component. What an action produces (its effect) is not a new channel; it is the notification flash and the redirect that ADR-0007 and ADR-0005 already established. So this record adds a node and a builder, and reuses the existing effect channel rather than inventing a second one.

This stays inside the ADR-0002 node shape and adds no node level keys, so it is additive within protocol version 1 with no schema bump. This was verified against `protocol/oriel-protocol.schema.json` rather than assumed: `type` is validated by a kebab case pattern with no enumeration, and `props` is an open object, so `action` and its props validate as an ordinary core type with no change to the schema file.

The reference renderer is Vue 3 on Inertia v3 with CLI vendored shadcn-vue components (ADR-0003). An action renders as the vendored `button`, and a confirming action uses the vendored `alert-dialog`. The builder follows Filament naming, and the color vocabulary is Filament's, mapped by the renderer onto the vendored button variants.

## Decision

### The action node

The type is `action`. It renders a button and may appear anywhere in the tree. In v1 it is a leaf: it carries no children and no slots.

The builder is `Action::make(?string $label = null)`. The argument is the visible label, following `Heading` and `Badge`, where the make argument is display content rather than a separate identifier. `->label(string)` overrides it. There is no auto humanised identifier and no forced `key`; an action that sits in a list can still take a `key` through the base builder, but v1 does not require one. The label is always emitted.

```json
{
    "type": "action",
    "props": {
        "label": "Send test notification",
        "action": "/oriel-actions/notify"
    }
}
```

### What the button does: a url or an action

An action declares one of two mutually exclusive behaviours, mirroring Filament's split between navigating and operating.

`->url(string $url)` is navigation. It renders a button that navigates (a GET) to the url. `->openUrlInNewTab()` opens it in a new tab. The wire carries `url`, and `urlInNewTab` when the new tab was requested.

`->action(string $url)` is an effectful operation. The client posts to the url, and the server route does the work. `->method(string)` sets the verb and defaults to `post`. The name `action` mirrors `Form::action()` and Filament's mental model of the action's operation. The wire carries `action`, and `method` when it is not the default.

```json
{
    "type": "action",
    "props": {
        "label": "View the docs",
        "url": "/docs",
        "urlInNewTab": true
    }
}
```

The two are alternatives. An action sets `url` or `action`, not both. If both are set the renderer prefers `action` and ignores `url`, and this is treated as author misuse rather than a supported combination.

### Execution model and effects

Version 1 is Inertia native, exactly like forms. The effectful path posts to `props.action` with `props.method`, and the server route performs the work and raises its effects through the channels that already exist: a flashed notification on the ADR-0007 channel (`oriel.notifications`, shown by the host mounted `OrielToaster`) and an Inertia redirect, back to the current page or to a chosen destination. The action's fire from the client is `router[method](url, {}, { preserveScroll })`; it sends no payload of its own in v1.

Effects are those two channels. There is no dedicated effects payload in v1: no component or partial refresh directive, no modal chaining, no client side effect language. ADR-0007 reserved its channel shape for this reuse, and this record takes it up. A dedicated effects payload is deferred.

Because the action posts to an ordinary application owned route, authorization and validation live in the application, exactly as they do for a form. Oriel adds no server side action abstraction in v1.

### Confirmation

Confirmation is opt in through `->requiresConfirmation()`. The modal is customised with Filament named setters: `->modalHeading()`, `->modalDescription()`, `->modalSubmitActionLabel()`, and `->modalCancelActionLabel()`.

On the wire, confirmation is a nested `confirm` object. Its presence is the signal that confirmation is required; there is no separate boolean. It carries only the author's overrides, under the short keys `heading`, `description`, `submitLabel`, and `cancelLabel`, each omitted when unset. When `requiresConfirmation()` is set with no overrides, `confirm` is an empty object, and its presence still carries the requirement. The object is always serialised as a JSON object, never as an array, so the empty case is `{}`.

```json
{
    "type": "action",
    "props": {
        "label": "Reset demo data",
        "action": "/oriel-actions/reset",
        "color": "danger",
        "confirm": {
            "heading": "Reset demo data?",
            "description": "This permanently clears the demo records and cannot be undone.",
            "submitLabel": "Reset"
        }
    }
}
```

The renderer fills the absent fields with defaults: heading "Are you sure?", no description, submit label "Confirm", and cancel label "Cancel". Activating a confirming action opens the vendored `alert-dialog` rather than firing. Cancel or Escape closes the dialog and fires nothing, sending no request. Confirm fires the action. The gate wraps the fire itself, so it applies whether the action navigates or posts.

### Color

`->color(string)` carries a Filament color name on the wire, so the wire stays renderer agnostic (named by intent, following ADR-0006) rather than shipping a button variant name. The default action color is `primary`, so `color` is omitted when it is `primary`, the same canonical rule that omits `method` when it is `post`.

The reference renderer maps the Filament color onto the vendored button `cva` variants. The v1 supported subset is `primary` to the `default` variant, `danger` to `destructive`, and `gray` to `secondary`. An unset color, which is the `primary` default, renders the `default` variant.

An unsupported value, meaning Filament's `success`, `warning`, or `info`, or any unknown string, renders the `default` variant and emits a development mode console warning, consistent with the tolerant runtime of ADR-0002. The full Filament palette, with distinct success, warning, and info surfaces, is deferred to the theming ADR, which owns the token layer those surfaces need.

The color vocabulary is shared across components rather than specific to actions. `Badge` adopts the same vocabulary through `Badge::color()`, mapped onto the badge variants, as a following slice, at which point the badge migrates from its ad hoc `tone` prop to the shared `color` names.

### Disabled and pending

`->disabled()` sets `disabled` to `true`, omitted when false, and renders a disabled button.

Pending is client state, not a wire prop. While an effectful request is in flight the adapter disables the button and shows a processing indication, tracking a local flag through the Inertia router callbacks. Nothing about the pending state appears on the wire.

### Canonical form

The label is always present. Exactly one of `url` or `action` carries the behaviour. Everything else is omitted when it carries no information: `method` when `post`, `urlInNewTab` when false, `color` when `primary`, `disabled` when false, and `confirm` when confirmation is not required. Inside `confirm`, each field is omitted when the author did not set it, so a bare confirmation is `{}`.

### Fixtures

Four fixtures are added, all additive with no schema change. `nodes/action.json` is a plain effectful action. `nodes/action-confirm.json` is an effectful action with a full confirmation and a `danger` color. `nodes/action-link.json` is a url navigation action that opens in a new tab. `pages/actions.json` is an envelope that exercises the plain and the confirming action together, matching the playground demo.

## Alternatives considered

Flat confirmation props instead of a nested object. A `requiresConfirmation` boolean beside flat `modalHeading`, `modalDescription`, and label props is more consistent with how fields flatten their props, but it spreads one concept across several props and needs the boolean to carry the case where no text is overridden. The nested object lets the modal fields cohere and lets presence carry the requirement, which is why it was chosen.

Collapsing url and action into one posted url. A single effectful endpoint is simpler, but it erases Filament's distinction between navigating and operating and would force plain navigations through a POST. Honouring the split keeps the model faithful and lets a navigation stay a GET that can open in a new tab.

Package registered action endpoints discovered by PHP attributes, in the style of a single Oriel dispatch endpoint that resolves an action by identifier. This is deferred. It needs a server side action registry, an identity and authorization model, and a serialisation of action arguments, none of which v1 requires. An action posting to an ordinary application route needs none of that.

Shipping the button variant name on the wire instead of the Filament color name. Carrying the variant would bind the protocol to the reference renderer's component library. Carrying the color name keeps the wire agnostic and leaves the mapping to each renderer.

## Consequences

Actions are the first effectful node, so a page can now raise work and feedback without a form.

The effect channel from ADR-0007 gains a second producer, which validates its reuse design: an action's effects are the same flashed notifications and redirect a form already produces.

The renderer vendors the shadcn-vue `alert-dialog` for the confirmation modal. Its registry dependency on `button` is already satisfied, since `button` is vendored.

Unknown colors degrade to the default variant with a warning rather than failing, so authors are not blocked by the deferred palette.

Because v1 posts to ordinary application routes, authorization and validation stay in the application, exactly as with forms, and Oriel introduces no server side action abstraction yet.

## Deferred to later records

A dedicated effects payload, covering component or partial refresh directives, modal chaining, and client side effects beyond flash and redirect.

Package registered action endpoints with attribute discovery, and the identity, authorization, and argument serialisation they would need.

The full color palette, with distinct success, warning, and info surfaces, deferred to the theming ADR.

Action groups, dropdown menus of actions, icons, and button sizes.

Confirmation richer than a single modal, such as typed confirmation or an acknowledgement checkbox.

**Amendment (2026-11-27, ADR-0163).** A confirmation now defaults to v5's chrome, sent by the server: heading the action's label, description "Are you sure you would like to do this?", submit Confirm, icon `triangle-alert`. The renderer's own heading fallback is kept for a tree that sends none.

**Amendment (2026-11-30, a same tab url answered by no Inertia page is requested twice, recorded).** Renderer f58a7f6 visits a same origin url action with Inertia and, when the answer is not an Inertia page (a download, a plain route), follows the url as an href, so such a url is requested twice: once by the visit and once by the browser. Asked whether it can be requested once, the answer is no on the client, for three reasons read in `@inertiajs/core` 3.11.0 (`dist/index.js`). First, whether an answer is an Inertia page is decided only after it arrived: `isInertiaResponse()` is `hasHeader("x-inertia")` on the response (`:2979-2981`), checked in the response handler before anything else (`:2896-2898`); the request carries nothing that could predict it. Second, the answer cannot be shown in its place: the request reads the body as text (`responseType: "text"`, `:4327`), so a binary download arrives corrupted, and `handleNonInertiaResponse()` (`:2954-2977`) offers only the `onHttpException` hook and the error dialog for it. Third, the one protocol answer that turns a visit into a single browser navigation without a second fetch is the server's `409` with `X-Inertia-Location` (`isLocationVisit()`, `:2963-2966`, `Inertia::location()`), and the browser then requests the url anyway, so the target route still runs twice. v5 has no such cost because its url action is a plain href. The two ways to request once are the server's: the application answers its non Inertia routes to an Inertia request with `Inertia::location()` itself (the route then runs twice instead), or the server marks each same origin url it can resolve to an Oriel Page as one to visit and everything else is followed as an href, which turns a controller rendering an Inertia page by hand into a full page load. The second changes the wire and how every url action navigates, so it is a decision for the maintainer, not taken here.

**Amendment (2026-12-01, the double request kept).** The maintainer decided on 2026-12-01 that a same tab url action answered by no Inertia page keeps its double request ("Keep it"): the second option of the 2026-11-30 amendment, a server mark on each url it can resolve to an Oriel Page, is not built.

**Amendment (2026-12-01, script urls refused, a recorded difference).** The maintainer decided on 2026-12-01 ("Refuse javascript: urls") that Oriel does not follow or draw a url whose scheme is `javascript:`, `data:` or `vbscript:`. The case it guards is an application passing a url a reader typed, such as `->url($record->website)`, where a stored `javascript:` value would otherwise run in the next reader's session. Filament draws whatever url it is given, so this is a small recorded difference; no real link is lost. The check is the renderer's (renderer 0cf59ca, `src/lib/navigableUrl.ts`): it judges the scheme the browser would resolve, `new URL(value, document.baseURI).protocol`, so leading spaces and controls, tabs and newlines inside the scheme and mixed case are read as the browser reads them, and a value the parser rejects (which cannot be followed) is refused only when its spelling names one of the three schemes. Relative urls, `http:`, `https:`, `mailto:`, `tel:`, `sms:`, fragments and custom application schemes pass. A refused url draws its control as it would with no url, and in development a console warning names the member. It applies wherever a url from the wire becomes a navigation or an href: url actions in the same tab and a new tab and an action's own `action('/url')`, toast and stored notification buttons, column, cell and entry urls, `recordUrl()` row links, stat urls, the form's cancel url, navigation items, the brand link, breadcrumbs, the user menu, sub navigation and global search results with their actions. Image and media sources are not part of it, so a `data:image` avatar stays legal. The server is unchanged.
