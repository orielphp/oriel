# Rendering schemas

Oriel sends a page's user interface from your server to the browser as data. You build a tree of components in PHP, wrap it in an envelope, and pass it to an Inertia page, where a single renderer turns it into live Vue components. This page follows that path end to end.

## Building an envelope

Compose your components and wrap the root in an `Envelope`. The envelope is the payload the browser receives. The `key()` calls give the two text nodes a stable identity, which the renderer uses when it updates a list.

<!-- oriel:parity pages/basic-page.json -->
```php
use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Envelope;

$envelope = Envelope::make(
    Stack::make()
        ->gap(6)
        ->schema([
            Section::make('Oriel link check')
                ->schema([
                    Text::make('Core (oriel/oriel): dev-main')->key('core-version'),
                    Text::make('Renderer (@oriel/vue3): 0.0.0')->key('renderer-version'),
                    Badge::make('Rendered by @oriel/vue3'),
                ]),
        ]),
);
```

## Passing it to Inertia

Return the envelope as a prop from your controller, like any other Inertia page prop.

```php
use Inertia\Inertia;
use Inertia\Response;

public function __invoke(): Response
{
    $envelope = Envelope::make(/* ... */);

    return Inertia::render('OrielCheck', [
        'envelope' => $envelope,
    ]);
}
```

This hand wiring stays fully supported, and it is exactly what a [Page](15-pages.md) automates: a page owns the envelope, the Inertia render, and the client wiring, so a screen becomes a class that returns its content.

## Rendering it in Vue

On the page, accept the `envelope` prop and hand it to `OrielRenderer`. That is the whole client side: the renderer walks the tree and renders each node.

```vue
<script setup lang="ts">
import type { OrielEnvelope } from '@oriel/vue3';
import { OrielRenderer } from '@oriel/vue3';

defineProps<{
    envelope: OrielEnvelope;
}>();
</script>

<template>
    <OrielRenderer :envelope="envelope" />
</template>
```

### One Oriel app per page

Mount one Oriel app per page. Vue generates component ids per app instance, so two Oriel apps on the same page mint the same ids, and a label then points at whichever field rendered first. A page that needs two independent Oriel surfaces composes them into one app instead (a Grid, a Section, or two regions), which is what every page in the playground does.

This is a deliberate scope decision rather than a gap. The alternative was an Oriel wide id minter plus a required id prefix on every host app, and it was refused because the vendored reka components generate their own ids the same way, so a fix confined to Oriel's own components would look complete while the vendored ids kept colliding.

## What the wire looks like

The envelope is a small JSON document. It has exactly two keys: `protocol`, the integer protocol version, and `schema`, the root node of the tree. This is the envelope the example above produces:

```json
{
    "protocol": 1,
    "schema": {
        "type": "stack",
        "props": { "gap": 6 },
        "children": [
            {
                "type": "section",
                "props": { "heading": "Oriel link check" },
                "children": [
                    { "type": "text", "key": "core-version", "props": { "content": "Core (oriel/oriel): dev-main" } },
                    { "type": "text", "key": "renderer-version", "props": { "content": "Renderer (@oriel/vue3): 0.0.0" } },
                    {
                        "type": "badge",
                        "children": [
                            { "type": "text", "props": { "content": "Rendered by @oriel/vue3" } }
                        ]
                    }
                ]
            }
        ]
    }
}
```

## How a node is shaped

Every node has a `type`, a kebab-case string such as `stack` or `text-input` that names the component. A node may also carry four optional keys:

- `props` holds the component's data, such as a heading's `content`.
- `children` holds the node's default content, an array of child nodes.
- `slots` holds named regions, a map from a region name such as `header` to an array of nodes, for components with more than one content region. Default content always travels in `children`.
- `key` gives the renderer a stable identity for a node in a list, so it can update rather than rebuild it.

The wire is written in canonical form, which omits anything empty or default. You will not see an empty `props`, an empty `children`, or a prop left at its default value, which is why the badge above has no `props`.

## How a type resolves to a component

The renderer keeps a registry that maps each `type` string to a Vue component. Lookup is an exact match on the full string, with no fallback or fuzzy matching. The core types resolve to the built in components out of the box.

When the renderer meets a type it does not know, it does not guess. In development it renders a visible placeholder so you notice, and in production it logs and renders nothing in that spot, rather than render part of a tree it does not understand. To teach the renderer a new type, register your own component, which is covered in [Extending Oriel](09-extending.md).

Design rationale: [ADR-0002 Wire protocol](adr/0002-wire-protocol-v1.md).

Related pages: [Pages](15-pages.md), [Installation](introduction/getting-started.mdx), [Components](04-components/01-stack.md), [Extending Oriel](09-extending.md).
