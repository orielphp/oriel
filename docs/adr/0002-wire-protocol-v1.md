# ADR-0002: Wire protocol v1

Status: accepted

Date: 2026-07-13

## Context

ADR-0001 established the topology: core owns the wire protocol, renderer repositories consume it, and shared JSON fixtures enforce parity across languages. This record defines version 1 of the protocol itself: the envelope, the node shape, naming, composition, and the rules that let the format evolve without breaking renderers. It deliberately excludes higher level vocabularies (forms, tables, actions, reactivity), which are deferred to later records.

## Decision

### Envelope

A page payload is an object with exactly two required keys: `protocol`, an integer protocol version, and `schema`, the root node of the component tree.

```json
{
    "protocol": 1,
    "schema": { "type": "stack", "children": [] }
}
```

The version is a plain integer. It bumps only on breaking changes. Additive changes (new optional keys, new node types, new props) are allowed within a version. The envelope itself may gain optional keys additively within a version. The tree field is named `schema` because in product vocabulary the server driven UI definition is the schema; the JSON Schema document that validates it is always qualified as the protocol schema.

### Node shape

A node is an object with one required key, `type`, and four optional keys: `props`, `children`, `slots`, and `key`. These five are the only reserved keys in v1.

```json
{
    "type": "badge",
    "props": { "tone": "info" },
    "children": [ { "type": "text", "props": { "content": "Hello" } } ],
    "key": "greeting"
}
```

- `type` is a string identifying the component (see naming below).
- `props` holds all component specific data. There are no bare strings in `children`; text is a node (`text` with a `content` prop) or a prop. This keeps `children` a homogeneous `Node[]`, keeps the JSON Schema to a single node definition, and keeps renderer dispatch a single switch on `type`.
- `children` is the default slot, an array of nodes.
- `slots` holds named regions (see below).
- `key` is an optional reconciliation hint for list rendering. It lives outside `props` because it is infrastructure for the renderer, not data for the component.

Canonical form omits empty containers: a node never serializes `"props": {}`, `"children": []`, or `"slots": {}`. The protocol schema enforces canonical form (empty containers are invalid), so fixtures and builder output stay in one shape.

### Type naming and namespacing

Core types are kebab case: `heading`, `text-input`. The colon is reserved as the namespace delimiter for third party component packages (`vendor:thing`), with at most one colon and each side matching the same kebab case shape. Core types are never namespaced. Registry lookup is an exact match on the full type string; there is no fallback or fuzzy resolution. The protocol schema enforces the pattern.

### Named regions

The default slot is `children`. Multi region components (a card with header and footer) use a reserved `slots` key mapping slot names to node arrays:

```json
{
    "type": "card",
    "slots": { "header": [ { "type": "heading", "props": { "level": 2, "content": "Title" } } ] },
    "children": [ { "type": "text", "props": { "content": "Body" } } ]
}
```

`default` is a forbidden slot name: default content is always expressed via `children`, so every tree has exactly one canonical serialization. Slot names follow the same kebab case pattern as unnamespaced type names.

This maps one to one onto Vue named slots and onto a plain map lookup for a future React renderer, and it is structurally validatable now: `slots` is a map of `string` to `Node[]`, and later per type schemas can constrain the allowed names.

### Forward compatibility

- Renderers MUST ignore unknown props, and unknown node level keys generally. Strictness lives in validation (CI against the protocol schema), tolerance lives in shipped renderer code.
- Unknown types render a visible fallback in development and log in production. The fallback does not render the node's children: without knowing the type's semantics, children may be slot fragments that are meaningless out of context.
- Each renderer declares the protocol version it supports. If an envelope declares a higher version, the renderer fails hard in development and, in production, logs and renders nothing for that tree. Rendering a half understood tree is worse than an empty region.
- Core MUST NOT emit nodes or keys outside its declared protocol version.

### Artifacts and fixtures

`protocol/oriel-protocol.schema.json` (JSON Schema draft 2020-12) is the normative definition of the wire format. Fixtures live in core per ADR-0001:

- `fixtures/nodes/*.json` are single nodes, validated against the schema's node definition (`#/$defs/node`).
- `fixtures/pages/*.json` are full envelopes, validated against the schema root.

Fixture parity is structural equality of parsed JSON, not byte equality, since PHP and JavaScript encoders format differently. Fixtures are stored canonically: PHP `json_encode` with `JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE` and a trailing newline. A Pest test in core validates every fixture against the protocol schema, so fixtures are enforced before any builders exist.

## Alternatives considered

- Naming the envelope tree field `root` or `tree`. Rejected to keep the product vocabulary: the UI definition is the schema. The overload with the JSON Schema document is accepted and managed by always qualifying the latter as the protocol schema.
- Semantic versioning for the protocol. Rejected as noise: renderers only need a single compatibility check, and additive changes within an integer version cover the minor axis.
- Bare strings in `children` as text shorthand. Rejected: it makes `children` heterogeneous, complicates the JSON Schema and every renderer's dispatch, and saves little since text nodes are cheap to build.
- Named regions as region components in `children` (`card-header` as an ordinary child). Rejected: it is a single nesting mechanism with HTML precedent, but it forces every renderer to scan children and lift regions per component, turns misplacement into a runtime bug that JSON Schema cannot express contextually, and fills the registry with pseudo components that cannot render standalone.
- Unknown type fallback rendering children (HTML custom element style pass through). Rejected for v1 as unpredictable; revisit if real world payload mixing demands graceful degradation.
- A `fixtures/invalid/` set of payloads that must fail validation. Considered as validator insurance, not adopted for v1 scope.

## Consequences

- Renderers can be written against the protocol schema and fixtures alone, before or without the PHP builders.
- One canonical serialization per tree makes fixture diffs meaningful and builder tests exact.
- The strict schema means canonical form violations (empty containers, malformed type names, a `default` slot key) fail in CI rather than surfacing as renderer quirks.
- Reserving five node keys and the colon delimiter now costs nothing and avoids breaking changes when third party packages and richer composition arrive.
- Every renderer must implement the tolerance rules (ignore unknown props and keys, fallback for unknown types, version check) to claim protocol support.

## Deferred to later records

- ADR-0003: condition and reactivity expressions.
- ADR-0004: form state and validation payloads.
- ADR-0005: table payloads.
- ADR-0006: action effects vocabulary.
- ADR-0007: TypeScript generation from the protocol schema.

## Amendment (2026-10-01, rewritten 2026-10-03): the protocol is versioned and evolving, and the reserved names are a registry

ADR-0125 D4 found that protocol version 1 was never declared frozen, and that four breaking changes shipped inside it without a bump (ADR-0018 D8, ADR-0028 L4, ADR-0112 D1, and ADR-0030's deferred filter default) while the introduction said changes within version 1 are additive. The first version of this amendment declared version 1 frozen at the 1.0 tag, on the orchestrator's recommendation and without a maintainer yes. The maintainer vetoed it on 2026-10-03, and this amendment is rewritten on that ground.

The ground, verbatim: "I don't actually want anything to be frozen yet. If we discover better things or better way to do things, we should absolutely adapt at any stage. Anything else you have basically frozen for same reasoning, please re-evaluate them and make sure we're going with the most up-to-date and best versions." (the maintainer, 2026-10-03, binding).

The decision. The wire protocol is versioned and evolving. A breaking change is allowed at any stage, including after 1.0, on two conditions: the integer bumps, and [the wire protocol page](../advanced/wire-protocol.mdx) gains a changelog entry with a migration note that says what an older server or an older renderer must do. An additive change (a new component, a new optional prop, a new node type, a new request member, a new reserved name) does not bump the integer and still gets a changelog entry. A renderer rejects a version it does not support, so a bump stays a deliberate event, and the cost of a bump is a cost to weigh against the better way found, not a ban.

The reserved names stay listed on that page, 40 of them at this writing, as a REGISTRY of the names in use and not as a freeze. The registry exists so that an application, a renderer or a third party package can avoid a collision. `tests/ProtocolReservedNamesTest.php` reads the source for protocol constants and underscore literals and fails when one is not on the page, and fails when a listed name is no longer in the source or the schema. A rename or removal edits the registry and the changelog together. The guard cannot see a reserved name written as a bare literal with no underscore and no constant, so that shape still needs its row added by hand.

Two findings the original inventory made stand. The row keys are six, not five: `_key`, `_url`, `_selectable`, `_class`, `_hiddenActions` and `_label`. And `Page::extraProps()` refused `regions`, `actionScope` and `formScope` but not `envelope` or `title`, which the page spreads last; it now refuses all five (2026-10-02, red first, with `tests/PageTest.php` reading the page-prop rows of the registry).

What this replaces. ADR-0125 D5's 1.0 definition no longer says the protocol is frozen. It says the protocol is versioned and carries a changelog (see that record's amendment of 2026-10-03). The first changelog entry is ADR-0135's BigInt change.
