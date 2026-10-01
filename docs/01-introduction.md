# Introduction

Oriel is a server driven user interface framework for Laravel. You describe a page's interface in PHP, and Oriel sends that description to the browser as data, where a Vue renderer turns it into a live interface. The layout, the fields, and the actions all live on the server, so you change what the user sees by changing your PHP, without touching the frontend.

## How it fits together

Oriel builds on Inertia. A normal Inertia page hands props to a Vue component you wrote; an Oriel page hands over a single prop, an envelope, that describes the whole interface. The flow is the same every time:

- You compose a tree of components with the PHP builders, such as a stack holding a card holding a form.
- You wrap the tree in an envelope and return it as an Inertia prop from your controller.
- On the page, one renderer receives the envelope and draws the tree as real Vue components.

Because the interface travels as plain data, the wire format is the contract between the two sides. It is described once, in the protocol, and any renderer that speaks it can draw an Oriel page. [Rendering schemas](03-rendering-schemas.md) shows the whole path with code.

## The packages

Oriel is split across three repositories:

- `oriel/oriel` is the PHP package. It owns the wire protocol and the schema builders you write against, and it is the same in every app.
- `@oriel/vue3` is the Vue 3 renderer, the first client that draws the protocol. Other renderers for other frameworks can speak the same protocol.
- The playground is a Laravel app that consumes both. It is where the framework is exercised end to end, and it is not something you install.

## Project status

Oriel is before its 1.0 release. The wire protocol is at version 1, a plain integer that appears in every envelope, and version 1 is declared frozen as of the 1.0 tag. Everything before the tag was pre-release, and a few changes in that period were breaking without the integer moving. From the tag, changes within version 1 are additive: new components, new options, and new node types can arrive without breaking an older renderer, which ignores what it does not recognize, and a change that would break that compatibility bumps the integer. [The wire protocol](26-the-wire-protocol.md) lists the names Oriel reserves. Expect the PHP API to still shift as the framework grows, and pin to a known checkout while it does.

Some capabilities are planned but not yet built, and this is the one page that mentions them. Tables, a richer set of effects beyond a flashed notification and a redirect, generated TypeScript types from the protocol, and a higher level page abstraction are all on the roadmap. Everything else in these docs describes what exists today, and if a feature is not documented in a feature page, treat it as not yet available.

## How these docs relate to the ADRs

Two bodies of writing sit side by side. The architecture decision records under [`docs/adr`](adr/README.md) capture why Oriel is built the way it is: the tradeoffs weighed, the options rejected, and the decisions locked in. These pages capture how to use what those decisions produced. When a page explains a behavior, it links the ADR that decided it, so you can always follow a how back to its why.

Related pages: [Installation](02-installation.md), [Rendering schemas](03-rendering-schemas.md), [Architecture decision records](adr/README.md).
