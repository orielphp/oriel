# Wire protocol fixtures

This directory holds the JSON wire protocol fixtures for Oriel. They are the single source of truth for the component tree format, shared by every renderer.

## Convention

Core's Pest tests assert that the PHP schema builders serialize to exactly the JSON in these files. Renderer repositories (oriel-vue3 today, possibly React or Svelte later) run their own tests against the same files, so a change to the protocol breaks loudly on both sides of the wire.

Renderer test suites locate this directory via the `ORIEL_FIXTURES_DIR` environment variable, defaulting to `../oriel/fixtures` relative to the renderer repository root.

## Status

No fixtures exist yet. They arrive with ADR-0002 (wire protocol).
