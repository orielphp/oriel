# ADR-0005: Forms wire protocol v1

Status: accepted

Date: 2026-07-14

## Context

Forms were deferred from the outset. ADR-0002 excluded higher level vocabularies (forms, tables, actions, reactivity) from the wire protocol and penciled a later record in for "form state and validation payloads." The number it reserved for that record (ADR-0004) was subsequently spent on container layout defaults, so the forms record lands here at ADR-0005 and this record supersedes the stale deferral map in ADR-0002. Tables, action effects, and TypeScript generation renumber to later records.

This record defines the v1 forms vocabulary: a form node, three field node types, how a submission travels, how validation errors come back, and how a field opts into live validation. It stays inside the ADR-0002 node shape (one required `type`, optional `props`, `children`, `slots`, `key`) and adds no new node level keys, so it is an additive change within protocol version 1 with no schema bump. The vocabulary is framework neutral: it names intent (a field with a state path, an action URL, a live flag), never a renderer mechanism, so a future React or Svelte renderer consumes the same fixtures.

The reference renderer is Vue 3 on Inertia v3. Two facts about that stack shape the submission and live validation decisions below, and both were verified against the current packages rather than assumed. First, Precognition is built into Inertia v3: `@inertiajs/vue3` depends on `laravel-precognition` and exposes the whole Precognition surface on its own `useForm`, so no separate precognition client package is installed and one form instance does both live per field validation and the real submit. Second, shadcn-vue ships a form library agnostic `field` primitive set whose `FieldError` takes a plain errors array, which lets error rendering read straight from Inertia's error bag without adopting a client side validation library.

## Decision

### Form node

A form is a node of type `form`:

```json
{
    "type": "form",
    "props": { "action": "/contact", "submitLabel": "Send message" },
    "children": [ ... ]
}
```

Props:

- `action` (required) is the URL the form submits to.
- `method` (optional, default `post`) is the HTTP verb (`post`, `put`, `patch`, `delete`). It is omitted from the wire when it is `post`.
- `id` (optional) is a stable identifier for the form, useful when a page carries more than one form.
- `submitLabel` (optional, default `Submit`) is the text of the submit control. It has no Filament equivalent and is an Oriel extension. The renderer generates the submit button from it; the button is never a wire child.

The form is a container in the ADR-0004 sense, so its children stack vertically by default. Fields do not have to be direct children: they may sit inside layout containers (a card, a stack) anywhere in the form subtree, and the renderer collects them by walking that subtree.

### Field nodes

Three field types ship in v1, named in kebab case per ADR-0002: `text-input`, `textarea`, `checkbox`. The PHP builders follow Filament naming (`TextInput`, `Textarea`, `Checkbox`).

Shared field props:

- `name` (required) is the state path. It is the single key that ties three things together: the key under which the value rides in the form state, the field name in the app owned FormRequest rules, and the key in Inertia's validation error bag. In v1 a name is a flat string; dotted and nested paths are deferred.
- `label` is the field's visible label.
- `placeholder` is placeholder text (not applicable to checkbox).
- `helperText` is descriptive text shown under the control (Filament naming, not `hint`).
- `default` is the field's initial value. It is a string for text input and textarea, and a boolean for checkbox.
- `disabled` marks the control disabled.
- `required` marks the field required.

`required` is a user interface indicator only in v1. It renders an asterisk or equivalent affordance; it is not the validation rule. The source of truth for validation is the app owned FormRequest on the server. Declaring rules on a field in the schema, the way Filament's `->rules()` does, needs a server side form definition and a matching endpoint that can resolve those rules; that is deferred (see below).

Type specific props:

- `textarea` adds `rows`, the visible row count.
- `checkbox` has no `placeholder`; its `default` is a boolean.

### Submission model

Submission is Inertia native. The renderer builds an Inertia `useForm` seeded with each field's name and default, and submits it to `props.action` with `props.method`. Success is an ordinary Inertia redirect back, and success feedback is a flashed message that the destination page reads and displays. There is no notification or toast system in v1; a flashed message is the whole success channel.

Validation errors come back through Inertia's error bag, keyed by field name. Because the field `name` is also the FormRequest key, an error for a field lands on that field with no mapping layer. The application owns the FormRequest and its rules; the schema does not carry them.

This was chosen over dedicated JSON endpoints (a Lattice style form API that returns JSON the client parses). Inertia native wins for v1 on three counts. Errors already arrive keyed by field, so there is no custom error transport to build. A redirect with a flashed message is the idiomatic Laravel and Inertia success path and preserves history and scroll behaviour. And the same `useForm` instance that submits also performs live per field validation, so both flows share one transport instead of standing up a parallel fetch layer with its own error and loading state.

### Live validation

A field opts into live validation with a boolean prop `live`, following Filament's `live()` naming. It is omitted from the wire when false. A live field is validated on blur, through Laravel Precognition.

On the reference stack Precognition is the Inertia v3 built in path: the renderer's `useForm` is precognition enabled, and a live field's blur triggers a debounced precognitive request that validates that one field against the same FormRequest rules and returns any error into the same error bag, so it displays in the same place as a submit time error. The debounce is a renderer concern (a sensible default in the hundreds of milliseconds). The route must carry the `HandlePrecognitiveRequests` middleware for live validation to function; that is an application concern, demonstrated in the playground, not part of the wire.

The wire flag is a plain boolean rather than a mode enum (`blur`, `change`, `live`) because v1 has exactly one live mode. A richer validate mode is a future additive prop.

### Canonical form

Fields and forms follow the ADR-0002 rule that a node never serializes an empty `props`, `children`, or `slots`, and this record extends the same minimalism to default valued props. A prop is emitted only when it carries information: `method` is omitted when it is `post`; `required`, `disabled`, and `live` are omitted when false; `label`, `placeholder`, `helperText`, `default`, `rows`, and `id` are omitted when unset. `name` is always present. The PHP builder and every renderer share these documented defaults, so an omitted prop means the same thing on both sides of the wire and fixtures stay minimal.

### Protocol compatibility

No protocol schema change is required, and this was verified against `protocol/oriel-protocol.schema.json` rather than assumed. The `type` name is constrained by a kebab case regular expression, not an enumeration, so `form`, `text-input`, `textarea`, and `checkbox` all validate as ordinary core types. The `props` object is open (any keys, only a non empty floor), so the new field props validate without a schema edit. Adding these types and props is therefore additive under ADR-0002 within protocol version 1: older renderers ignore unknown props, and there are no new node level keys.

## Alternatives considered

- Dedicated JSON submission endpoints (Lattice style). Rejected for v1: it duplicates transport, error handling, and loading state that Inertia already provides, and it forfeits the redirect and flash idiom. Recorded in the submission model decision above.
- A `validate` mode enum on the wire instead of a boolean `live`. Deferred: v1 has one live mode (blur), so a boolean is sufficient and a mode enum can be added additively later without breaking the flag.
- Adopting shadcn-vue's `form` primitive set (`FormField`, `FormMessage`) which is coupled to vee-validate and zod. Rejected: it introduces a client side validation library and schema, which contradicts the decision that the server FormRequest is the single source of truth. The form library agnostic `field` set, whose `FieldError` reads a plain errors array, fits the Inertia native error bag directly.
- Field declared validation rules in the schema, the way Filament's `->rules()` works. Deferred: honouring rules declared on a field needs a server side form definition and an endpoint that can resolve and enforce them, which is a larger surface than v1 takes on. v1 keeps validation in the app owned FormRequest.
- Treating `required` as a validation rule rather than a display indicator. Rejected for v1: validation lives on the server, so a wire `required` that pretended to validate would split the source of truth. It is a display affordance only.

## Consequences

- One `useForm` instance powers both live per field validation and the real submit, so a live field and the submit button share a single form state and error bag.
- The application owns validation. Every Oriel form needs a FormRequest whose rule keys match the field `name`s, and a route that redirects back on success; live validation additionally needs the precognition middleware on that route.
- The renderer collects form state by walking the form subtree for field name and default pairs before creating the form, because fields may be nested inside layout containers rather than being direct children of the form node.
- Because the new types are additive core types, a renderer that predates them renders the ADR-0002 unknown type fallback for a form or field it does not know, rather than failing the whole tree.
- The submit control is vendored from shadcn-vue's `button` and generated by the renderer from `submitLabel`; it is never expressed as a wire node, so authors cannot place arbitrary content in the submit position in v1.
- Success feedback is limited to a flashed message. Anything richer waits for a notification vocabulary.

## Amendment

Date: 2026-07-14

The submission model above limits v1 to an Inertia redirect with a flashed message and says nothing about the form's own field values after a successful submit. The reference renderer keeps the submitted values in place after success, which is the right default for edit style forms whose props refresh from the server after save (clearing them would discard the freshly saved state and restore the creation time defaults instead). Some forms want the opposite: a create style form that should empty itself so the next entry starts from a blank slate.

This amendment adds one opt in prop on the `form` node, `resetOnSuccess`, a boolean in the same shape as `live`. The PHP builder method is `Form::resetOnSuccess(bool $condition = true)`, following the Filament style optional condition argument; Filament has no exact equivalent, so this is an Oriel extension in the same vein as `submitLabel`. It is omitted from the wire when false per the canonical form rule, so the default of preserving values carries no prop at all. When it is present and true, the renderer resets the form to its creation time defaults inside the submit success callback, which for the Inertia `useForm` on the reference stack means calling `form.reset()` (restoring the name and default pairs the renderer seeded when it built the form) in the `onSuccess` hook. Reset therefore restores creation time defaults, not the values that were just submitted, which is exactly why it is opt in rather than the default.

The rest of ADR-0005 stands unchanged. `resetOnSuccess` is additive under ADR-0002 within protocol version 1: it introduces no new node level key, adds a single optional prop to the existing `form` node, and older renderers ignore it. Success feedback richer than a flashed message is still deferred to the notification vocabulary.

## Deferred to later records

- Additional field types: select, radio group, file upload, date and time, a distinct number field, switch or toggle, field groups, and repeaters.
- Field declared validation rules in the schema, together with the server side form definition and endpoint that would resolve them.
- Dotted and nested state paths for field `name`s.
- A live validation mode vocabulary (for example validating on change as well as on blur) as an additive prop.
- A notification or toast vocabulary for success and status feedback beyond a flashed message.
- Multi step and wizard forms.
- Table payloads, action effects, and TypeScript generation, which ADR-0002 had mapped to earlier numbers and which now follow this record.
