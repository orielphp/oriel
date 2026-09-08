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

A field type can also declare how the form seeds its initial value. Register it as an object rather than a bare component and give it a `fieldDefault`, and the form consults yours exactly as it consults a core field's:

```ts
const registry = createDefaultRegistry({
    'acme:rating': { component: Rating, fieldDefault: () => 0 },
});
```

The resolver receives the wire node and the active registry, so a compound field can resolve its own children's empty values by type. A field that owns every value in its own subtree, the way a repeater does, adds `ownsSubtreeState: true` beside it. (Until 2026-09-07 this section said a brand-new field type contributes no initial value "until the form learns about it, which is a change inside the renderer package rather than something a host can add today". That was stale: the form resolves the default through the active registry, so a host-registered resolver has been consulted for some time.)

## Declaring the node type in PHP

The two sections above register something to render a node. This one writes the node. A component is a `final` class extending Oriel's `Component`, and the only member it must supply is the wire type:

```php
use Oriel\Oriel\Schema\Component;

final class StatCard extends Component
{
    protected function type(): string
    {
        return 'acme:stat-card';
    }

    public function label(string $label): static
    {
        return $this->prop('label', $label);
    }

    public function value(string $value): static
    {
        return $this->prop('value', $value);
    }
}
```

`StatCard::make()->label('Revenue')->value('$1,240')` now serialises as `{"type": "acme:stat-card", "props": {"label": "Revenue", "value": "$1,240"}}`, and the component you registered under that key renders it. `make()` is inherited, `prop()` is the shared setter every core component uses, and `type()` is checked against no whitelist, so the string you return is the string on the wire. Put it in a schema anywhere a core component goes.

Two things follow from the wire carrying data rather than markup, and both are worth relying on deliberately.

A prop is a value, not markup. The renderer hands it to your component as a prop and Vue interpolates it as text, so a string containing `<img src=x onerror=...>` renders as those characters. If you want markup on a page, generate it server-side through a component that already sanitises, such as `TextEntry::html()`; there is no node that passes author markup through unchanged, by design.

A prop your component does not declare is dropped. The renderer filters wire props against the component's own `defineProps` before mounting it, so a prop you send and never declare never reaches the DOM as an attribute. That means adding a prop server-side is always safe, and it also means a typo in a prop name fails silently rather than loudly. If your component needs the raw node instead of filtered props, set the static flag `orielReceivesNode` on it.

One failure mode to know. If a node's type has no registered component, the renderer warns on the console in both modes and draws something in both modes, but not the same thing. In development it draws a placeholder naming the type, which is what you want while you are wiring one up. In a production build it draws a short notice saying that part of the page could not be displayed, and names nothing: a wire type is your identifier, not your reader's, and the console still carries it for whoever is looking at the incident.

Until this existed a production build rendered nothing at all, so a misspelled type made a node quietly disappear. That is no longer silent, but it is still a misspelling, so keep the type string in one place and reference it from both halves.

The notice is not translatable, and the reason is worth stating because it is the one place the extension seam cannot follow the usual pattern. Chrome strings normally ride the node that owns them. This notice fires precisely when a node's type is unknown, so there is no component to have carried a translated string. If your application needs its own wording, register a component for the type, which is the fix anyway.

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
