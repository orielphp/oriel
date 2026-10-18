# Theming

Oriel's rendered components are styled with shadcn's semantic tokens, such as `bg-card` and `text-foreground`. The renderer ships the class names, and your app supplies the token values, so an Oriel page inherits your app's look without any theming work from you. This page covers the one import that wires it up, the colors Oriel adds, and how to override them.

## The single import

A shadcn styled app opts in with one line of CSS, added after Tailwind.

```css
@import 'tailwindcss';

@import '@oriel/vue3/oriel.css';
```

That import is the whole contract. It carries four things your app would otherwise wire by hand: the scan path so Tailwind sees the renderer's class names, the state variants the rendered components depend on, the extended color palette described below, and the toaster's own stylesheet. It assumes your app already defines the shadcn base tokens such as `--primary` and `--background`, along with its own dark mode.

## The color palette

Oriel shares one color vocabulary across every component that takes a color, namely [Badge](schemas/text-heading-badge.mdx), [Action](actions/overview.mdx), and [Text](schemas/text-heading-badge.mdx). There are six names:

- `primary`, `gray`, and `danger` map to tokens your shadcn app already defines.
- `success`, `warning`, and `info` are added by Oriel, since shadcn has no equivalents.

The three added colors ship with default values for both light and dark mode, each chosen to meet the WCAG AA contrast ratio for normal text. They are defined as fallbacks, so any value your app defines for them wins.

## Overriding a color

To change one of the added colors, define its token in your app's stylesheet. Because Oriel ships its values in a cascade layer, your unlayered definition takes precedence without any `!important`.

```css
:root {
    --success: oklch(0.52 0.14 150);
    --success-foreground: oklch(0.985 0 0);
}

.dark {
    --success: oklch(0.72 0.15 152);
    --success-foreground: oklch(0.25 0.06 150);
}
```

## Tuning the danger contrast

The `danger` color maps to shadcn's `--destructive` token, which your app owns rather than Oriel. The renderer treats destructive as a soft text color rather than a filled red, and shadcn's stock red only just clears the contrast ratio for normal text. If you render destructive text or use `danger` heavily, tune `--destructive` per mode to a value with comfortable contrast.

```css
:root {
    --destructive: oklch(0.50 0.22 27);
}

.dark {
    --destructive: oklch(0.70 0.18 25);
}
```

Oriel deliberately ships no fallback for `--destructive`, because overriding a base token your app owns would fight your app's own theme.

## Handling an unknown color

The color name travels to the browser as you write it, with no validation on the PHP side. If you pass a name the renderer does not know, it falls back to the default color and logs a warning in development, rather than fail. This keeps a typo from breaking a page, but it means a misspelled color simply renders as the default.

## Theming an app without shadcn tokens

If your app has no shadcn base of its own, import the fuller stylesheet instead. It brings the complete token set, both the base surfaces and Oriel's additions, so the components have everything they need to render.

```css
@import '@oriel/vue3/tokens.css';
```

This entry is wired but not yet validated against a real non shadcn app, so treat it as a starting point rather than a settled contract.

Design rationale: [ADR-0010 Theming and tokens](adr/0010-theming.md) and [ADR-0003 Component sourcing and styling](adr/0003-component-sourcing-and-styling.md).

Related pages: [Installation](introduction/getting-started.mdx), [Badge](schemas/text-heading-badge.mdx), [Text](schemas/text-heading-badge.mdx), [Actions](actions/overview.mdx).
