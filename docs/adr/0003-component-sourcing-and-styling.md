# ADR-0003: Component sourcing and styling

Status: accepted

Date: 2026-07-14

## Context

The Vue renderer needs real UI components behind the wire protocol vocabulary. The first implementation hand-wrote small Tailwind components with a hardcoded gray palette. That approach drifts: every component reimplements conventions the shadcn ecosystem already settled (variant handling, class merging, accessibility details), the palette ignores dark mode, and nothing keeps the components aligned with the host application's design system. This record fixes how UI components enter `@orielphp/vue3` (published as `@orielphp/vue3` since 2026-11-06; written as `@oriel/vue3`, see ADR-0001:33) and what styling contract the package ships.

## Decision

### Standing sourcing rule

If the shadcn-vue registry provides a component, it MUST be vendored through the CLI (`npx shadcn-vue@latest add <name>`), never reimplemented as a hand-written lookalike. Hand-written components are allowed only where the registry has no equivalent, and they must follow shadcn conventions: `cn()` for class merging, `cva` where variants exist, and semantic token classes rather than palette literals.

### Two-layer architecture

- `src/components/ui/**` holds CLI-vendored shadcn-vue sources. They are registry faithful: no wire protocol knowledge, no Oriel imports, and edits only where unavoidable, comment marked and reported. The full registry item is vendored even when parts are currently unused, so future adapters can compose them.
- `src/components/Oriel*.{vue,ts}` are thin adapters mapping wire protocol props, children, and slots onto the vendored components. All Oriel logic lives in the adapters, and the component registry registers only the adapters.

This session's concrete instance: `OrielBadge` wraps the vendored `Badge` (default variant, label flows through the default slot), and `OrielCard` wraps `Card`/`CardHeader`/`CardContent`, mapping wire `slots.header` to `CardHeader` and `children` to `CardContent`.

### CLI configuration and dependency policy

The repo carries a `components.json` (style `reka-nova`, base color `neutral`, CSS variables on) so the CLI treats the library like any app. Runtime packages the CLI pulls in (`reka-ui`, `@vueuse/core`, `clsx`, `tailwind-merge`, `class-variance-authority`, and icon libraries when components need them) belong in `dependencies` and are externalized in the library build. Consumers receive them through their package manager instead of a bundled copy, which keeps `dist` small and lets host applications dedupe.

### Styling contract

`@orielphp/vue3`'s styling contract is the shadcn semantic token vocabulary (`bg-card`, `text-foreground`, `text-muted-foreground`, `bg-primary`, and the rest). The package ships class names only; host applications provide the token definitions. shadcn based hosts (including the playground's starter kit) already have them. The CLI generated token CSS is kept in the repo (`src/assets/tokens.css`) as a candidate future export for hosts without shadcn, but it is not wired into `dist`; shipping a fallback token layer is explicitly deferred to the theming ADR.

## Alternatives considered

- Hand-written lookalike components. Rejected: they duplicate solved problems, drift from the ecosystem as the registry evolves, accumulate accessibility gaps, and create a second styling dialect inside one package.
- A runtime dependency on a styled component kit (importing a component library as a black box package). Rejected: it surrenders source ownership, couples the renderer to the kit's release cadence and breaking changes, and contradicts the vendoring model shadcn is designed around, where the consuming repo owns and can patch every component.

## Consequences

- Vendored sources are code we own but did not write; registry updates arrive by re-running the CLI and reviewing the diff, not through `npm update`.
- The package renders correctly only inside hosts that define the shadcn tokens, until the theming ADR ships a fallback layer.
- Adapters are the single place where wire protocol tolerance meets UI, so protocol changes never touch `src/components/ui/**`.
- Component visuals follow the `reka-nova` style; changing style later means re-vendoring and reviewing every `ui` component.
