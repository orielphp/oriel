# Wire protocol fixtures

This directory holds the JSON wire protocol fixtures for Oriel. They are the single source of truth for the component tree format, shared by every renderer. The normative definition of the format is `protocol/oriel-protocol.schema.json` (JSON Schema draft 2020-12); see ADR-0002 for the protocol itself.

## Layout

- `nodes/*.json` are single nodes, validated against the schema's node definition (`#/$defs/node`).
- `pages/*.json` are full envelopes (`protocol` plus `schema`), validated against the schema root.

## Convention

Core's Pest tests validate every fixture against the protocol schema (`tests/ProtocolFixturesTest.php`), and the builder tests assert that the PHP schema builders serialize to these fixtures. Renderer repositories (oriel-vue3 today, possibly React or Svelte later) run their own tests against the same files, so a change to the protocol breaks loudly on both sides of the wire.

Parity means structural equality of the parsed JSON, not byte equality, since PHP and JavaScript encoders format differently. Fixtures are stored canonically: PHP `json_encode` with `JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE` and a trailing newline. Canonical form omits empty containers (`props`, `children`, `slots`), which the schema enforces.

Renderer test suites locate this directory via the `ORIEL_FIXTURES_DIR` environment variable, defaulting to `../oriel/fixtures` relative to the renderer repository root.
