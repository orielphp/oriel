# Wire protocol fixtures

This directory holds the JSON wire protocol fixtures for Oriel. They are the single source of truth for the component tree format, shared by every renderer. The normative definition of the format is `protocol/oriel-protocol.schema.json` (JSON Schema draft 2020-12); see ADR-0002 for the protocol itself.

## Layout

- `nodes/*.json` are single nodes, validated against the schema's node definition (`#/$defs/node`).
- `pages/*.json` are full envelopes (`protocol` plus `schema`), validated against the schema root.

## Convention

Core's Pest tests validate every fixture against the protocol schema (`tests/ProtocolFixturesTest.php`), and the builder tests assert that the PHP schema builders serialize to these fixtures. Renderer repositories (oriel-vue3 today, possibly React or Svelte later) run their own tests against the same files, so a change to the protocol breaks loudly on both sides of the wire.

Parity means structural equality of the parsed JSON, not byte equality, since PHP and JavaScript encoders format differently. Fixtures are stored canonically: PHP `json_encode` with `JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE` and a trailing newline. Canonical form omits empty containers (`props`, `children`, `slots`), which the schema enforces.

Renderer test suites locate this directory via the `ORIEL_FIXTURES_DIR` environment variable, defaulting to `../oriel/fixtures` relative to the renderer repository root.

## What a fixture cannot describe

A fixture is an envelope (or one node from one), so anything that travels beside the envelope rather than inside it is out of reach. Regions (ADR-0039) are the case in point: `pages/page-with-region.json` pins the `region` placeholder node exactly as a page serializes it, but the region's own content travels in a sibling Inertia prop (`regions.<name>`), which is not part of any envelope and therefore not part of any fixture. That payload is pinned by unit tests in core and by a feature test in the playground instead. Do not invent a second artifact kind here to cover it.

A file upload (ADR-0042) adds a second case of the same class, and it is worth naming because the field itself looks like a counter-example. The NODE is entirely expressible: a `file-upload` field's value is a signed token, which is a string in `props`, so `nodes/file-upload.json` and `nodes/file-upload-multiple.json` pin it exactly like any other field. What no fixture can hold is the upload ENDPOINT's response, the `{value, name, size, mime}` descriptor the application's own route returns, because it never rides an envelope at all. It is pinned by unit tests in core, by a feature test in the playground, and by the renderer's own request assertions.

A SCOPED RESULT PROP (ADR-0046) is a fourth case, and unlike the three below it names a whole family rather than one artifact. A scoped result prop is a namespaced, one-shot payload the server flashes for exactly one consumer to read on arrival, and it is never an entry in the page-global effects list. There are three instances: the notifications and effects bag (page-scoped, ADR-0007 and ADR-0018), the reconciled selection (table-scoped, ADR-0026 D4), and the created option (field-scoped, ADR-0046). None of them is a schema node, so none of them can have a fixture: the created option's node half, `nodes/select-create-option.json`, pins the field that asks for one, while the pair that comes back is pinned by payload tests in core and by feature and browser tests in the playground, following the ADR-0035 N6 precedent. The field-scoped instance now carries TWO message types on two keys, `createdOptions` and `updatedOptions` (ADR-0053 D2), which is one channel rather than two: a created pair APPENDS to the option list and selects, an updated pair REPLACES the pair for a value already there, and the arriving key is what decides which. `nodes/select-edit-option.json` pins the field half of the edit surface, and the D2b move of both option forms into named slots is why `nodes/select-create-option.json` changed. When a future feature mints a fourth, it belongs to this family if its payload concerns ONE consumer and is consumed once; if every consumer on the page should see it, it is an effect instead.

A repeater's INSTANTIATED item (ADR-0043) is the third case, and it differs from the first two: nothing travels beside the envelope here, the artifact simply never crosses the wire in either direction. A repeater sends the items the server resolved plus one blank TEMPLATE in a named slot, whose field names carry Laravel's wildcard (`items.*.title`) in place of an index. Adding an item is the CLIENT substituting a real index into that wildcard, so the node the reader ends up looking at was assembled after the response was parsed. A fixture pins the template exactly (`nodes/repeater.json`), which is the whole of what the server promises; the substitution is pinned by the renderer's own unit tests over `withIndex()` and by the playground's browser suite. The related client-side fact, the id to index snapshot that routes a validation error back to its item, is likewise unwireable: the ids are minted in the browser and deliberately never submitted.

## One fixture depends on a library version

`nodes/code-entry.json` is the only fixture whose CONTENT is produced by a third-party library rather than by this package alone: a code entry highlights on the server (ADR-0053 D1), so the markup phiki generates is what reaches the wire and therefore what the fixture records.

This does not weaken the rule that a fixture is the spec and is never adjusted to make code pass. It adds one case to what counts as a legitimate reason to change one: a `phiki/phiki` upgrade that changes its output changes the correct bytes, so the fixture is regenerated deliberately and the upgrade is what the diff belongs to. Adjusting it for any other reason is the forbidden kind.
