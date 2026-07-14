# ADR-0006: Choice fields v1

Status: accepted

Date: 2026-07-14

## Context

ADR-0005 shipped the v1 forms vocabulary and deferred a list of further field types, naming "select, radio group, file upload, date and time, a distinct number field, switch or toggle, field groups, and repeaters." This record picks up the two choice oriented entries from that list, a select and a toggle, and defines their wire shape and builder surface. It stays inside the ADR-0002 node shape and adds no new node level keys, so it is additive within protocol version 1 with no schema bump. This was verified against `protocol/oriel-protocol.schema.json` rather than assumed: `type` is a kebab case pattern with no enumeration, and `props` is an open object, so `select` and `toggle` and their props validate as ordinary core types.

A note on numbering. ADR-0002 originally penciled ADR-0006 in for action effects and ADR-0007 for TypeScript generation. ADR-0005 already superseded that stale map and left the two numbers unclaimed. This record claims ADR-0006 for choice fields, and its sibling ADR-0007 claims notifications; action effects and TypeScript generation, along with table payloads, renumber to later records (0008 and beyond). The forward map lives in `docs/adr/README.md`, which is the single current place for planned numbering.

The reference renderer is Vue 3 on Inertia v3 with CLI vendored shadcn-vue components (ADR-0003). The select maps to shadcn-vue's `select` (a Reka UI listbox), and the toggle maps to shadcn-vue's `switch`. Both are named at the wire level by intent, not by that renderer's mechanism, so a future React or Svelte renderer consumes the same fixtures.

## Decision

### Select node

A select is a node of type `select`:

```json
{
    "type": "select",
    "props": {
        "name": "topic",
        "label": "Topic",
        "placeholder": "Choose a topic",
        "options": [
            { "value": "sales", "label": "Sales" },
            { "value": "support", "label": "Support" }
        ]
    }
}
```

The PHP builder follows Filament naming, `Select`, mirroring `Select::make('name')`.

It carries the shared field props from ADR-0005 with the same meanings: `name` (required, the state path), `label`, `helperText`, `disabled`, `required` (a display indicator only, an asterisk, not a validation rule), and `live`. It adds two select specific props, `options` and `placeholder`, and reuses `default` for the initial selection.

### Options encoding

`options` is an ordered array of objects, each with a `value` and a `label`. `value` is a string or a number and is the value that rides in the form state and the FormRequest; `label` is the human readable string shown in the control. Order is significant and is preserved end to end (fixture parity treats array order as meaningful).

This was chosen over a plain object map of value to label. A map is terser, but it reopens the exact failure the slot name work already ran into: PHP coerces integer like string keys to integers, so a value of `"1"` silently becomes `1`, and JSON object key order is not guaranteed, so option order would be at the mercy of the encoder. An ordered array of explicit value and label objects keeps the value type intact and the order deterministic, at the cost of a few more characters on the wire.

`options` is the defining prop of a select and is always present; there is no empty options case in canonical form (a select with nothing to choose from is not a meaningful node).

### Selected value and placeholder

The initial selection reuses the existing `default` prop rather than introducing a new `value` prop. `default` already means "the field's initial value" for every other field (a string for text input and textarea, a boolean for checkbox), and reusing it keeps one initial state vocabulary across the whole form. For a select, `default` is a string or a number that must match one of the options' `value`s. It is omitted from the wire when it is unset, and an omitted `default` means no initial selection.

`placeholder` is the text shown when there is no selection. It follows the same rule as the text field placeholder: it is omitted when unset. When `default` is absent (no selection) the placeholder is what the control shows; when `default` is present the control opens on that option and the placeholder is never seen.

`live` works the same as on any other field, but the trigger differs by control. A text field validates on blur; a select has no text blur, so a live select validates on selection change. This is a renderer concern and does not change the wire: the flag is still the single boolean `live` from ADR-0005, and the renderer picks the natural trigger for each control type.

### Toggle node

A toggle is a node of type `toggle`. It is a boolean field, wire identical to a checkbox: it carries the shared field props and a boolean `default` that is omitted when false (an off toggle is the natural initial state, so false carries no prop). The PHP builder is `Toggle`, following Filament, which ships `Toggle` and `Checkbox` as distinct builders.

A toggle and a checkbox hold the same data, a boolean, and differ only in the rendered control and the affordance it implies: a toggle is a switch, read as an immediate on or off setting, while a checkbox reads as agreeing to something within a form. Keeping them as separate types lets an author pick the affordance without the renderer guessing, and it costs nothing on the wire because the shape is shared. The toggle renderer (a vendored shadcn-vue `switch` behind an `OrielToggle` adapter) follows in a later slice; this record ratifies the type and the builder so the protocol is defined before the pixels.

### Builder surface

```php
Select::make('topic')
    ->label('Topic')
    ->placeholder('Choose a topic')
    ->options(['sales' => 'Sales', 'support' => 'Support'])
    ->default('sales')
    ->required();

Toggle::make('subscribe')->label('Keep me posted')->default();
```

`Select::options()` accepts two shapes and normalizes both to the ordered value and label array:

- A Filament style associative array of value to label, `['sales' => 'Sales']`, which is the common case and matches Filament's `options()`. A list of scalars, `['Sales', 'Support']`, is the same thing in PHP (keys 0 and 1 become the values), consistent with Filament.
- An explicit list of arrays, `[['value' => 1, 'label' => 'One']]`, for when a value must be a specific number, or a string that the associative form would coerce.

The two are told apart by their elements: a list whose every element is an array carrying `value` and `label` keys is treated as explicit pairs; anything else is treated as an associative value to label map. This keeps the ergonomic Filament shorthand for the common case and an escape hatch for exact value typing, without an ambiguous overload.

### Canonical form

Choice fields follow the ADR-0002 and ADR-0005 minimisation rules. `name` is always present, and `options` is always present on a select. `label`, `helperText`, `placeholder`, and `default` are omitted when unset; `required`, `disabled`, and `live` are omitted when false; a toggle's boolean `default` is omitted when false. The PHP builder and every renderer share these documented defaults, so an omitted prop means the same thing on both sides of the wire and fixtures stay minimal.

### Protocol compatibility

No protocol schema change is required, and this was verified against `protocol/oriel-protocol.schema.json`. The `type` names `select` and `toggle` match the kebab case pattern, and the `options` array, `placeholder`, and `default` props validate against the open `props` object. Adding these types and props is additive under ADR-0002 within protocol version 1: older renderers ignore unknown props and render the unknown type fallback for a `select` or `toggle` they do not know, rather than failing the whole tree.

## Alternatives considered

- A plain object map of value to label for `options`. Rejected: numeric like string keys coerce to integers and JSON object key order is not guaranteed, which loses value typing and option order. Recorded in the options encoding decision.
- A new `value` prop for the initial selection instead of reusing `default`. Rejected: it would introduce a second initial state vocabulary alongside every other field's `default`, and the renderer and form state collection would have to special case it, for no wire benefit.
- Accepting only the Filament associative array in `options()`. Rejected for v1: PHP key coercion makes a string value like `"1"` or an explicit numeric value impossible to express, and value typing is a stated v1 goal. The explicit list of pairs is the escape hatch.
- Accepting only the explicit list of pairs in `options()`. Rejected: it drops the ergonomic associative shorthand that matches Filament for the common string case.
- Deferring the toggle to a later record and shipping only the select here. Rejected: the toggle is protocol trivial (a boolean field wire identical to the checkbox), it appears alongside select in ADR-0005's deferred list, and defining the type now lets the builder and fixtures land together even though its renderer follows later.

## Consequences

- The playground contact form gains a `select`, which exercises the new type end to end through the fixtures, the PHP builder parity tests, and the renderer.
- `options` order and value types are load bearing. A builder must emit options in the authored order with each value's type preserved, and the parity tests assert on that order.
- The renderer's form state collection learns the `select` type (seeding `default` or an empty selection) and the `toggle` type (seeding a boolean), so a select's value is tracked, submitted, and reset like any other field.
- A live select validates on selection change rather than on blur, a per control renderer choice under the same wire `live` flag.
- The toggle type and builder exist before the toggle renderer. Until the `OrielToggle` adapter lands, a renderer that predates it shows the ADR-0002 unknown type fallback for a `toggle`.

## Deferred to later records

- Multiple selection, searchable and native selects, and option groups (optgroup style grouping), each an additive prop or shape on the select.
- Relationship and dynamically loaded options (options resolved from a server query rather than declared inline).
- A radio group as an alternative single choice control sharing the options vocabulary.
- The remaining ADR-0005 field types (file upload, date and time, a distinct number field, field groups, and repeaters).
- Table payloads, action effects, and TypeScript generation, which ADR-0002 had mapped to earlier numbers and which now follow this record and ADR-0007.
