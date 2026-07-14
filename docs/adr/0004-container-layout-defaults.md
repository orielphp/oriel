# ADR-0004: Container layout defaults

Status: accepted

Date: 2026-07-14

## Context

The renderer's text node is a `<span>`, chosen deliberately so a badge label (a child text node) stays inline with the badge. That inline nature is correct for leaves, but it made a container defect visible: a card's children region placed no stacking layout on its slot, so multiple inline siblings (two text nodes and a badge) flowed onto a single line and concatenated visually. The question this record answers is where the responsibility for vertical stacking belongs, and what the default is.

## Decision

Content and layout container regions stack their children vertically by default. A container lays its children out as a flex column with a default gap; each child gets its own row. Horizontal composition is not a property of individual children, it is opt in through explicit layout containers (a Split, Grid, Group, or Row vocabulary), which are deferred (see below).

Concretely, in the Vue renderer today:

- The card children region is a flex column with `gap-4`. The class is applied by the `OrielCard` adapter through the vendored `CardContent`'s public `class` prop (its `cn()` merge), so no vendored file is edited. The region also carries `data-oriel-region="content"`, mirroring the existing `data-oriel-region="header"` hook.
- The stack container is already a flex column; its gap stays an explicit wire prop (`stack.gap`), distinct from a container's default gap.
- The card header region grid stacks its children by construction, so it needs no change.

The default gap is `gap-4` (1rem). It matches the gap the vendored card already uses between its own regions (header and content), so the region's internal rhythm and the card's outer rhythm agree. Filament's larger schema gap (`gap-6`) reads loose for compact content lines and is not adopted as the content default.

## Alternatives considered

- A per item inline or block modifier on each child. Rejected: it pushes layout responsibility down into leaves, so every text node would need to know the layout intent of the container holding it. Stacking is a container concern; the container is the single place that should express it.
- Making the text node block level (a `<p>` or `<div>`). Rejected: it would blockify badge labels, which must stay inline, and the text node is deliberately used in both inline (badge label) and block (card body line) contexts. Flex column containers already blockify their flex item children, which achieves the stacking without changing the leaf.

## Consequences

- Adapters own layout defaults; leaves stay context free and render the same regardless of where they sit.
- A container's default gap is a separate concept from the wire `stack.gap` prop. Container defaults are a renderer styling decision; `stack.gap` is author supplied data.
- Flex items do not stretch on the cross axis when their own size is fixed. The badge sets `w-fit`, so it sits on its own row at its natural width rather than stretching full width; containers holding only auto width children would stretch them, which is correct for text.
- The `data-oriel-region="content"` hook gives tests and future styling a stable selector alongside the header hook.

## Amendment

Date: 2026-07-14

The `data-oriel-region="header"` and `data-oriel-region="content"` attributes described in the Decision and Consequences above have been removed from the `OrielCard` adapter. Both attributes sat on the same DOM elements as the vendored components' own `data-slot` values (`card-header` and `card-content`), so they duplicated a hook the renderer already exposed. Tests and future styling now select those elements through the upstream `data-slot` attributes instead, which keeps the adapter free of a parallel, Oriel specific selector vocabulary that restated what shadcn-vue already provides.

The layout decision itself stands unchanged. The card content region is still a flex column with `gap-4`, applied through `CardContent`'s public `class` prop, and vertical stacking remains a container concern owned by adapters. Only the two region marker attributes are gone; the styling and the reasoning behind it are untouched.

A dev mode node annotation (some way to trace a rendered element back to its wire node during development) was the other motivation ever floated for these attributes. That is parked as a future devtools question rather than a production DOM attribute, so no replacement hook is introduced here.

## Deferred to later records

- Horizontal layout vocabulary: explicit containers (Split, Grid, Group, Row) that arrange children along the main axis, with their own alignment and justification props and responsive behavior. This is where opt in horizontal composition lands, and it will need to define how a container's default gap interacts with author supplied spacing.
