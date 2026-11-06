# ADR-0001: Repository topology and local linking

Status: accepted

Date: 2026-07-13

## Context

Oriel is a server driven UI framework for Laravel. PHP schema builders in core serialize a JSON component tree that travels over Inertia v3 and is rendered by a frontend package. The protocol is framework neutral, so multiple renderers can exist for different frontend stacks. We need to decide how the code is split across repositories and how the pieces are wired together during local development.

## Decision

### Multi-repo topology

- `orielphp/oriel` is the core Composer package. It owns the wire protocol and contains the PHP schema builders.
- `orielphp/vue3` is the first renderer, an npm package that renders the component tree with Vue 3.
- A local playground app (a Laravel application with the official Vue starter kit) consumes both packages to exercise the full pipeline. It is not part of the published surface.

Future renderers for other frontends (React, Svelte, and so on) become sibling repositories consuming the same framework neutral protocol and fixtures.

### Fixtures and ADRs live in core

Core owns the protocol, so the JSON wire protocol fixtures (see `fixtures/README.md`) and these architecture decision records live in the core repository. Renderer repositories consume the fixtures via the `ORIEL_FIXTURES_DIR` environment variable, defaulting to `../oriel/fixtures` relative to the renderer repository root.

### Local development linking

- Core is linked into the playground with a Composer path repository using symlinks, so PHP changes are visible immediately.
- The renderer is linked with the npm `file:` protocol, which symlinks the package into `node_modules`.
- The playground consumes the renderer's built `dist` output, produced by `vite build --watch`, rather than raw `src`. This keeps local development publish faithful: what the playground imports is exactly what a published tarball would contain, so packaging mistakes (missing files, wrong exports, broken types) surface during development instead of at release time.

### npm scope

The renderer publishes as `@orielphp/vue3`. This record first named `@oriel` with `@orielphp` as the fallback if the `oriel` npm organization could not be claimed; it cannot (an npm user of that name holds it), and the maintainer elected the fallback on 2026-11-06.

## Consequences

- Protocol changes are made once in core and validated everywhere through the shared fixtures.
- Each renderer evolves and releases independently, but must keep its fixture tests green against core.
- Local setup requires the sibling checkout layout (`oriel`, `oriel-vue3`, playground side by side) or an explicit `ORIEL_FIXTURES_DIR` override.
- Consuming built `dist` output means a watcher must run during development, in exchange for catching packaging problems early.
