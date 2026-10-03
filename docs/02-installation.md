# Installation

Oriel comes in two packages: `oriel/oriel`, the PHP builders you compose schemas with, and `@oriel/vue3`, the Vue renderer that draws them. You install one in your Laravel app and one in its frontend, add a single line of CSS, and mount the toaster once.

## Requirements

Oriel targets a current Laravel and Inertia stack. Before you start, make sure your app has:

- PHP 8.5 or newer.
- Laravel 12 or 13 with Inertia version 3 and the Vue 3 adapter.
- Vue 3.5 or newer.
- Tailwind CSS version 4, with the shadcn token set defined by your app. If your app does not use shadcn tokens, read [Theming](08-theming.md) for the alternative stylesheet.

If your record keys can exceed 2^53, turn on Inertia's `preserve_big_integers` option (`config/inertia.php`, off by default). With it off, the browser rounds every integer above 2^53, so a key that large reaches the page as a neighbouring number and is sent back as another record's key. With it on, Inertia revives each such integer as a `BigInt`, and the renderer keeps it whole: it draws, compares and sends it back with every digit. Turn the option on only together with a renderer that supports it, as the [wire protocol changelog](26-the-wire-protocol.md#changelog) explains. A key that is never numeric, such as a UUID or ULID, needs neither.

## Installing the packages

Both packages are pre 1.0 and are not yet published to Packagist or npm, so you install them from a local checkout of each repository. See [Introduction](01-introduction.md) for what pre 1.0 means for stability.

Point Composer at your core checkout with a path repository, then require it.

```json
{
    "repositories": [
        { "type": "path", "url": "../oriel", "options": { "symlink": true } }
    ]
}
```

```bash
composer require oriel/oriel:@dev
```

Point npm at your renderer checkout with a `file:` dependency, then install.

```json
{
    "dependencies": {
        "@oriel/vue3": "file:../oriel-vue3"
    }
}
```

```bash
npm install
```

The renderer ships as built output, so consuming it from a local checkout means building that checkout first (`npm run build` in `oriel-vue3`, or `npm run dev` to rebuild on change).

## Adding the styles

The renderer's entire theming contract is one line of CSS. Add it to your app's main stylesheet, after you import Tailwind.

```css
@import 'tailwindcss';

@import '@oriel/vue3/oriel.css';
```

That single import registers everything the rendered components need: the scan path for their class names, the state variants they rely on, and the extended color palette. It expects your app to define the shadcn base tokens. [Theming](08-theming.md) covers what it adds and how to override it.

## Mounting the toaster

Server notifications appear through a toaster you mount once, high in a layout that persists across navigations, so it is always present to receive them. Pass your app's resolved appearance as the `theme` so toasts match light or dark mode.

```vue
<script setup lang="ts">
import { OrielToaster } from '@oriel/vue3';
import { useAppearance } from '@/composables/useAppearance';

const { resolvedAppearance } = useAppearance();
</script>

<template>
    <slot />

    <OrielToaster :theme="resolvedAppearance" />
</template>
```

The `useAppearance` composable above is the Laravel starter kit's own helper for the app's light or dark preference, not part of Oriel. Any equivalent works, since the toaster only needs you to pass `"light"`, `"dark"`, or `"system"` as the `theme`.

If your app does not raise notifications yet, you can add the toaster later. Everything else renders without it.

## Rendering your first schema

You are ready to render. Build an envelope in a controller, pass it to an Inertia page, and hand it to the renderer. [Rendering schemas](03-rendering-schemas.md) walks through that path in full.

Design rationale: [ADR-0001 Repository topology](adr/0001-repository-topology-and-local-linking.md) and [ADR-0010 Theming and tokens](adr/0010-theming.md).

Related pages: [Introduction](01-introduction.md), [Rendering schemas](03-rendering-schemas.md), [Theming](08-theming.md).
