# Repeater

A field holding an ordered list of rows, where each row is a little schema of its own.

```php
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Repeater::make('line_items')
    ->label('Line items')
    ->schema([
        TextInput::make('description'),
        Select::make('unit')->options(['hour' => 'Hour', 'day' => 'Day']),
    ])
```

The value is a plain array of rows: `[['description' => '...', 'unit' => 'hour'], ...]`. That is what your handler stores and what your rules validate.

## The item model

Two things travel on the wire, and knowing which is which explains everything else about this field.

**The items you already have are resolved by the server**, exactly like every other field on the page. A row's fields are ordinary field nodes, named for the row's position: `line_items.0.description`, `line_items.1.description`. So closures run, defaults resolve, `fill()` works, and a Select with async options behaves the same inside a row as outside one. Nothing about a row is special.

**One blank row travels as a template.** The reader can add a row without asking the server, so the page needs a description of a row that does not exist yet. The template's fields are named with Laravel's wildcard, `line_items.*.description`, and the browser makes a real row by substituting the position. That one string is also the rule key you write and the pattern a wizard step sends, which is why it is spelled that way rather than as some placeholder of ours.

You never write the template. It is what `schema()` already described.

## Validation

Write ordinary wildcard rules. The array's own rules go on the field's name; each row's rules go under the wildcard:

```php
public function rules(): array
{
    return [
        'line_items' => ['required', 'array', 'min:1', 'max:20'],
        'line_items.*.description' => ['required', 'string', 'max:255'],
        'line_items.*.unit' => ['required', 'in:hour,day'],
    ];
}
```

`minItems()` and `maxItems()` on the builder are the browser-side affordance: they hide the add control and disable removal at the boundary. They are not the enforcement. Your `FormRequest` is, as everywhere else in Oriel.

## What happens when you reorder after a failed submit

This is the part worth reading, because it is the one place a repeater could quietly lie to a reader and does not.

Laravel reports a row failure under the position it was **submitted** at: `line_items.2.description`. If the reader then drags that row to the top, position 2 now holds something else. A naive field would leave the message sitting on whichever row happens to be third.

Oriel keeps a private identity for each row and records which position each one occupied at the moment the form was submitted. So a message belongs to its row, not to a position, and it travels with that row when the reader reorders, duplicates, or deletes something above it. Reorder after a failed submit and you can watch each message move with its own row.

Three consequences follow, and none of them is a surprise once the rule above is clear:

- **A row added after the failed submit carries no errors.** It was never sent, so nothing in the response can be about it.
- **Deleting the row that failed surfaces its message on the field instead**, saying that the row it belonged to has been removed. The alternative is a form that failed and shows nothing, which is what Filament does here.
- **Submitting again re-reads everything against the new order**, because the identities are recorded fresh on each submit.

One ordering detail, in case you are reading a 422 body directly: Laravel groups errors by RULE, not by row. Every `description` failure appears before any `unit` failure, whichever rows they came from.

## What can go in a row

Any field, with one exception.

A `FileUpload` works, including on an edit form: the row's field resolves the record's stored path into a retained token under its own name, so a file already attached to row 2 renders its filename with no extra request. A `Select` with `optionsUrl()` works, because the options route belongs to the field rather than to a position. Layout components work, so a row can be a `Grid` of two columns.

**A Repeater cannot contain another Repeater** in this version, and asking for one fails immediately rather than rendering something subtly wrong. The error routing above generalises to two levels in principle (`line_items.0.parts.2.sku` is just a longer path), but a reorder inside a reorder is unverified, and shipping a guess there would mean the routing is trustworthy at one depth and unknown at another.

## Inside a wizard step

A step containing a repeater must tell the server which rules to check, and the parent name alone is not enough. Send the field's name for the array rules, plus each row rule pattern:

```
line_items, line_items.*.description, line_items.*.unit
```

Those strings are exactly the field names the template carries, so there is nothing to construct. The reason the parent name alone fails is that Laravel expands a `*` in your pattern to one path segment: `line_items.*` matches a two-segment rule key, and every row rule has three. A step that sends only `line_items.*` validates none of the rows and reports that the step passed.

An erroring row still reveals the step it is in, including a row the reader added, because a step notices any failure keyed under the field.

## The controls

```php
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Repeater::make('steps')
    ->schema([TextInput::make('label')])
    ->itemLabel(fn (array $state): string => $state['label'] ?? 'New step')
    ->addActionLabel('Add step')
    ->defaultItems(2)
    ->minItems(1)
    ->maxItems(6)
    ->reorderable()
    ->collapsible()
    ->collapsed()
    ->cloneable()
```

`itemLabel()` receives that row's own state and is resolved on the server, once per row.

`defaultItems()` is how many blank rows an **unfilled** field starts with, defaulting to 1. It is a default, so it does not apply once there is state to show: a record whose collection is empty renders an empty field and the reader adds the first row. A create form, which has no record, gets its blank rows. Filament behaves the same way, for the same reason.

`reorderable()` adds a drag handle and an arrow-key path on that handle, so reordering never needs a mouse. `collapsible()` adds a per-row toggle; a collapsed row keeps its fields in the page, so its values still submit and an error inside it is still found. `collapsed()` starts every row collapsed and implies `collapsible()`, since a row nobody can open is an inert control.

`live()` on a field inside a row validates the array's rules rather than that one row's, which is the same contract every compound field follows: a Precognition check is scoped to the key it asks about, so asking about one row's field would leave the array rules unrun.

## Builder

Not shipped. A Builder is a repeater whose rows are heterogeneous, chosen from a set of block types, and its design is recorded in [ADR-0043](../adr/0043-repeater.md) rather than guessed at here.

## Where this differs from Filament

Filament keys each row by a UUID and threads that UUID through every field's state path, so an error comes back keyed by the UUID and surviving a reorder is free. It can do that because Livewire keeps the row identities on the server between requests. Oriel's submit is the only request there is, so the identity lives in the browser and the position mapping is what crosses the wire. The value you store is the same either way, a plain ordered list, because Filament discards its UUID keys when it saves too.

Two Filament behaviours are deliberately not reproduced. A delete that asks for confirmation there clears the whole form's errors, not just the deleted row's. And an error inside a collapsed row there is invisible, because the field has no awareness of errors at all.

Design rationale: [ADR-0043 Repeater](../adr/0043-repeater.md).
