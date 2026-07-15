# Extending Oriel

Oriel resolves each node's `type` through a registry that maps a type string to a Vue component. By adding your own entries, you teach the renderer new component types and new form fields without changing the framework. This page shows both, along with the wire rules your additions must follow and the TypeScript types you build against.

## Namespacing your types

Core types are plain kebab-case, such as `text-input`. To keep your own types from ever colliding with a future core type, give them a vendor namespace: a prefix, a colon, and a name, such as `acme:stat-card`. The colon is reserved for exactly this, and core types never use it.

## Registering a custom component

Seed a registry with your component alongside the core ones, then pass it to the renderer. `createDefaultRegistry()` returns a registry that already knows the core types; the map you pass adds yours on top.

```ts
import { createDefaultRegistry } from '@oriel/vue3';
import StatCard from './StatCard.vue';

const registry = createDefaultRegistry({
    'acme:stat-card': StatCard,
});
```

```vue
<OrielRenderer :envelope="envelope" :registry="registry" />
```

Your component receives a node's props as component props. Declare the props you expect, and the renderer passes through only those, dropping anything else on the node.

```vue
<script setup lang="ts">
defineProps<{
    label?: string;
    value?: string;
}>();
</script>

<template>
    <div class="rounded-lg border p-4">
        <p class="text-sm text-muted-foreground">{{ label }}</p>
        <p class="text-2xl font-bold">{{ value }}</p>
    </div>
</template>
```

A node of `{ "type": "acme:stat-card", "props": { "label": "Revenue", "value": "$1,240" } }` now renders your component. Lookup is an exact match on the full type string, so `acme:stat-card` and `stat-card` are different keys. Registering an existing key, such as `card`, replaces the core component with yours.

If your component needs a node's children or slots as raw nodes rather than rendered content, set the static flag `orielReceivesNode` on it, and the renderer passes the whole node as a `node` prop instead of filtering props.

## Registering a custom field

A form field is a component that reads and writes one value in the enclosing form. The `useOrielField()` composable gives you that binding without touching Inertia or the form internals: pass a getter for the field `name` and a fallback value, and it returns a writable `model`, the current `error`, a `validate()` trigger, and a `bound` flag. Bind your control to `model` and call `validate()` on blur.

```vue
<script setup lang="ts">
import { useOrielField } from '@oriel/vue3';

const props = defineProps<{
    name?: string;
    label?: string;
    default?: string;
}>();

const { model, error, validate } = useOrielField<string>(() => props.name, props.default ?? '');
</script>

<template>
    <label>{{ label }}</label>
    <input v-model="model" @blur="validate" />
    <p v-if="error">{{ error }}</p>
</template>
```

`useOrielField()` returns four things: `model`, a writable ref you bind with `v-model`; `error`, the current validation message or `undefined`; `validate()`, which triggers live validation for the field; and `bound`, `true` when the field sits inside a form and `false` when it renders on its own. When there is no enclosing form, `model` falls back to the value you pass, so the field still works standalone. The `name` is a getter so the binding follows a wire node whose name changes. Register the field type the same way as any component, and make sure its wire node carries a `name` prop so it can bind.

### Reaching for the form context directly

`useOrielField()` is built on a small context the form provides through the `orielFormKey` injection key. If you need finer control than the composable offers, inject that context yourself. This is the low-level escape hatch; reach for it only when `useOrielField()` does not fit, since it puts the read, write, error, and validation wiring back in your hands.

```vue
<script setup lang="ts">
import { computed, inject } from 'vue';
import { orielFormKey, type OrielFormContext } from '@oriel/vue3';

const props = defineProps<{
    name?: string;
    label?: string;
    default?: string;
}>();

const form = inject<OrielFormContext>(orielFormKey);

const model = computed<string>({
    get: () => (form && props.name ? (form.value(props.name) as string) : props.default ?? ''),
    set: (value) => form && props.name && form.setValue(props.name, value),
});

const error = computed(() => (form && props.name ? form.errorFor(props.name) : undefined));

function validate(): void {
    if (form && props.name) {
        form.validate(props.name);
    }
}
</script>

<template>
    <label>{{ label }}</label>
    <input v-model="model" @blur="validate" />
    <p v-if="error">{{ error }}</p>
</template>
```

The context gives you four methods: `value(name)` and `setValue(name, value)` to read and write the value, `errorFor(name)` to read the current error, and `validate(name)` to trigger live validation.

One limit is worth knowing in this release. The form seeds its initial values by walking its subtree and reading a default for each known field type. A brand new field type is not in that set, so it binds and validates correctly but contributes no initial value of its own until the form learns about it, which is a change inside the renderer package rather than something a host can add today. If your field needs an initial value now, set it through the form's own state after mount.

## Wire rules your additions must follow

Whatever you add travels on the same wire as the core components, so it follows the same rules. A node has a `type` and may carry `props`, `children`, `slots`, and `key`. Types are kebab-case, namespaced with a colon for your own. The renderer ignores props and node keys it does not recognize, so adding a prop is always backward compatible. [Rendering schemas](03-rendering-schemas.md) covers the node shape, and [ADR-0002](adr/0002-wire-protocol-v1.md) is the full protocol.

## Using the TypeScript types

The renderer exports the types you build against:

- `OrielEnvelope` and `OrielNode` describe the wire payload and a single node.
- `OrielRegistry` is the registry interface, with `createRegistry()` and `createDefaultRegistry()` to construct one.
- `useOrielField()` binds a custom field to its form, and `OrielField` is the shape it returns.
- `OrielFormContext` is the form context contract, and `orielFormKey` is the injection key to read it directly.
- `SUPPORTED_PROTOCOL` is the protocol version this renderer speaks.

Design rationale: [ADR-0002 Wire protocol](adr/0002-wire-protocol-v1.md) and [ADR-0003 Component sourcing and styling](adr/0003-component-sourcing-and-styling.md).

Related pages: [Rendering schemas](03-rendering-schemas.md), [Forms getting started](05-forms/01-getting-started.md).
