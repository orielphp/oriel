# Morph-to select

A pair of selectors for a polymorphic relation: one for the KIND of record, one for the record itself. Choosing a kind re-scopes the second list.

```php
use App\Models\Team;
use App\Models\User;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect\Type;

MorphToSelect::make('assignable')
    ->label('Assigned to')
    ->types([
        Type::make(User::class)
            ->label('Person')
            ->options(User::pluck('name', 'id')->all()),
        Type::make(Team::class)
            ->label('Team')
            ->options(Team::pluck('name', 'id')->all()),
    ])
```

The argument to `make()` is the name of the `morphTo` relation, not a field name. The field writes two columns rather than one, and it derives both from that name.

## It needs a reactive form

The second selector's options are computed from the first selector's value, on the server, on every change. That is the ordinary reactive round trip, so this field only means anything inside a reactive form. A form inside an Oriel `Page` is reactive already; a form assembled by hand calls `Form::reactive($url)`. Serializing a morph-to select outside one throws and says so.

Nothing client-side knows the two selectors are related. There is no dependency to declare and none to keep in sync.

## The two columns

`morphTo('assignable')` stores `assignable_type` and `assignable_id`, which is Eloquent's own default naming, and those are the two names this field writes. Your `FormRequest` validates them as two ordinary keys.

```php
$request->validate([
    'assignable_type' => ['nullable', Rule::in([User::class, Team::class])],
    'assignable_id' => ['nullable', 'integer', 'required_with:assignable_type'],
]);
```

The `in` rule is worth writing by hand. The picker offers a fixed set of classes and nothing else may be stored, which is the same protection the option whitelist gives any other choice field; a morph type is a class name rather than an option value, so the rule is yours to write.

If your relation renamed its columns, name them:

```php
use App\Models\User;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect\Type;

MorphToSelect::make('owner')
    ->columnNames('owner_kind', 'owner_ref')
    ->types([
        Type::make(User::class)->alias('user')->label('Person')->options([1 => 'Ada']),
    ])
```

## What a type is

A `Type` names a model, a word for the selector, and that model's records.

The value stored in the `_type` column is the model's morph alias, which is its class name unless your application registered a morph map. If it did, the alias comes from the map with nothing said twice. Name one explicitly with `alias()` where you want to pin it:

```php
use App\Models\User;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect\Type;

Type::make(User::class)->alias('user')->label('Person')->options([1 => 'Ada'])
```

Two types that would store the same alias are refused at construction, because the stored column could not tell them apart afterwards.

## The record selector before a kind is chosen

It is drawn, empty, and disabled.

Filament hides it instead, and then has to mark it as dehydrated-when-hidden so the column still reaches the server. Oriel has no such pairing: a hidden field leaves the schema entirely, and a field that is not in the schema is not in the submitted body. On an edit screen that would let a reader clear the kind and have the old record id survive in the database. A disabled control posts its key and says plainly that it is waiting for the selector above it.

## Drawing the kind as a row of buttons

With a short list of kinds, a segmented control reads better than a dropdown:

```php
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect\Type;

MorphToSelect::make('assignable')
    ->label('Assigned to')
    ->typeSelectToggleButtons()
    ->types([
        Type::make(User::class)->alias('user')->label('Person')->options([1 => 'Ada Lovelace']),
        Type::make(Team::class)->alias('team')->label('Team')->options([1 => 'Platform']),
    ])
```

Only the KIND half changes. The record selector below it stays a select, because the records behind a kind are unbounded where the kinds themselves are a short list you wrote. `searchable()` still reaches the record selector and is not forwarded to the buttons, which have nothing to search.

## What is not here

The records are embedded on the wire, so there is no search endpoint behind the second selector and no request is made to fill it. Use it where each type has a readable number of records. Async options for the record selector are not built.

`preload()`, `native()`, `allowHtml()` and Filament's separate searching message are absent. The first would throw from inside a guard about relationships, which this field does not use; the second is derived on the client here rather than set by a flag; the third is the standing refusal on author markup; and the fourth has no Oriel equivalent.


Design rationale: [ADR-0092 The polymorphic picker](../adr/0092-the-polymorphic-picker.md), [ADR-0048 Field conditionality and reactive state](../adr/0048-field-conditionality-and-reactive-state.md), and [ADR-0031 Select breadth](../adr/0031-select-breadth.md).

Related pages: [Select](04-select.md), [Reactivity](16-reactivity.md), [Validation](07-validation.md).
