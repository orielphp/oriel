# Hidden

A hidden field carries a value through a form with no rendered control at all: no input, no label, nothing on screen. Its value still rides form state, dehydrates on submit, and validates through your `FormRequest` exactly like any other field's, which makes it the right choice for a value the user should not see or edit, such as a parent record id or a signed token.

```php
use Oriel\Oriel\Schema\Components\Fields\Hidden;

Hidden::make('token')
```

The first argument to `make()` is the field `name`. It is the single key that ties the value in form state, the rule key in your `FormRequest`, and the Inertia error bag entry together, so it should match the attribute you validate against.

<!-- oriel:parity nodes/hidden.json -->
```php
use Oriel\Oriel\Schema\Components\Fields\Hidden;

Hidden::make('token')
    ->default('csrf-abc123')
```

## The one tuner it has

`default()` is the whole of `Hidden`'s own surface, and it is the point of the field: carrying a value the reader never sees is the job, so a `Hidden` that could not be given one would have no use. `Form::fill()` seeds it from a record exactly as it seeds any other field.

Everything that would need a rendered control to mean anything is absent. There is no `placeholder()`, and `label()` and `helperText()` are REFUSED with an exception rather than accepted and ignored. Filament v5 lets you call both and then never draws them; a setter whose only effect is nothing is an inert control, so Oriel declines it at construction and tells you why.

## Label and helper text are refused, not silently ignored

Filament's own `Hidden` still lets you call `label()`, `helperText()`, and `hint()` on it, and simply never draws any of them. Oriel refuses instead: calling `label()` or `helperText()` on a `Hidden` throws an `InvalidArgumentException` at construction time, naming the field as the reason. A setter whose only effect is nothing is exactly the kind of inert control this project omits rather than mirrors. If a value needs a label or guidance text, it needs a visible field instead.

## What still works

`Hidden` still inherits the shared field props that mean something on a control-less field: `disabled()` stops it from contributing a value, and `required()`, `live()`, `visible()`/`hidden()`, and `disabledOn()`/`visibleOn()`/`hiddenOn()` all behave exactly as they do on any other field.

```php
use Oriel\Oriel\Schema\Components\Fields\Hidden;

Hidden::make('token')
    ->disabled()
```

Design rationale: ADR-0049 (leaf-field ride-along) and [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md).

Related pages: [Forms getting started](../forms/overview.mdx), [Validation](../forms/validation.mdx).
