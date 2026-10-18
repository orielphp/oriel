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

## Searching a type's records on the server

A type that names a `titleAttribute()` reads its records from its model instead of carrying them. On a `searchable()` picker its records are searched through the resource's options route as the reader types, so a type with thousands of records costs nothing on the wire. A type with `options()` keeps embedding them, and the two kinds mix freely in one picker:

```php
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect\Type;

MorphToSelect::make('assignable')
    ->label('Assigned to')
    ->searchable()
    ->types([
        Type::make(User::class)
            ->label('Person')
            ->titleAttribute('name')
            ->searchColumns(['name', 'email'])
            ->modifyOptionsQueryUsing(fn (Builder $query) => $query->whereNull('deactivated_at')),
        Type::make(Team::class)
            ->label('Team')
            ->options(Team::pluck('name', 'id')->all()),
    ])
```

The search runs where the type says and nowhere else. It matches `searchColumns()`, or the title attribute when you name none, with the term escaped so that `%` and `_` match themselves. It runs `modifyOptionsQueryUsing()` on the server, so a record your scope excludes is never offered. It returns at most `optionsLimit()` records, 50 unless you say otherwise, unless your own query sets a limit of its own. `getOptionLabelFromRecordUsing()` labels each record from the model instead of the title attribute, and `getSearchResultsUsing()` replaces the whole search with your closure, which receives the term as `$search` and owns its own limit.

### How the route knows which type to search

The record selector's options URL carries the type the reader chose as `type`, for example `/tasks/options/assignable_id?type=user`. The server rebuilds that URL whenever the type changes, through the ordinary reactive round trip, so the browser sends what the server gave it and knows nothing about types.

The server reads `type` as an alias and looks it up among the types you declared. It never treats it as a class or a table. An alias you did not declare, an empty one, a class name where your morph map stores a short alias, and the alias of a type that embeds its options all answer 404, exactly as a request for a field that does not exist does. A picker the page hides, or a kind selector it hides, answers 404 too.

A kind selector the page disables, such as `disabledOn('edit')`, cannot name a type, so the server reads the type the record stored in its type column and the request's `type` may only repeat it. A different type, an undeclared or empty one, a stored type that is empty, and a disabled kind selector with no record behind the route (a create page) all answer 404. The request never widens what the record already says. On a create page the record selector keeps its options URL, which then answers 404 for as long as the kind selector is disabled, as it does when the kind selector is hidden.

The options route exists on resources and relation managers. On a page form, give a searchable picker types with `options()`, or leave it unsearchable: a `titleAttribute()` type on a picker that is not `searchable()` carries its first `optionsLimit()` records on the wire instead.

### The stored record on an edit screen

An edit screen shows the stored record's label even when no search would have listed it. The label is resolved through the type's own query, `modifyOptionsQueryUsing()` included, so a stored key the scope now excludes shows as its raw value rather than leaking a label. `getOptionLabelUsing()` replaces that lookup with your closure, which receives the key as `$value`.

### Validation

Once a type reads its model, the record selector's value is an open set, so it validates against the chosen type rather than a fixed list: the key must be one the type's query returns, `modifyOptionsQueryUsing()` included. A type with `options()` still validates against its options, and with no type chosen only an empty key passes. Your `FormRequest` keeps its own rule for the `_type` column, as above.

## Changing the two selectors

`modifyTypeSelectUsing()` receives the kind selector, as `$select`, or as `$toggleButtons` when it is drawn as buttons, and `modifyKeySelectUsing()` receives the record selector as `$select`. Each returns the field it was given:

```php
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect\Type;
use Oriel\Oriel\Schema\Components\Fields\Select;

MorphToSelect::make('assignable')
    ->types([
        Type::make(User::class)->alias('user')->label('Person')->options([1 => 'Ada Lovelace']),
    ])
    ->modifyKeySelectUsing(fn (Select $select) => $select->placeholder('Choose a person'))
```

Both run once, when the selectors are built, before any form state exists, so a closure there cannot read `$get`. Filament runs them on every render.

A type can change the record selector for itself with its own `modifyKeySelectUsing()`. It receives the selector as `$select`, runs after the picker's own callback, and runs against the type the form currently holds, each time the selector is serialized or validated, so choosing another type swaps one type's changes for the other's. It works on a copy, so a type never sees what another type set, and it can read `$get`, `$record` and the other closure utilities. What it changes reaches the wire and the selector's validation rules, so a `required()` or `rule()` there binds that type alone. A type callback may not change visibility, the disabled state or dehydration (`hidden()`, `visible()`, `disabled()`, `dehydrated()`): the options route and the save judge the selector as declared, so a change there would show on the page and be ignored by both. It throws, naming the type. Declare those on the picker's own `modifyKeySelectUsing()`.

```php
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect\Type;
use Oriel\Oriel\Schema\Components\Fields\Select;

MorphToSelect::make('assignable')
    ->searchable()
    ->types([
        Type::make(User::class)->alias('user')->titleAttribute('name')
            ->modifyKeySelectUsing(fn (Select $select) => $select->placeholder('Choose a person')->required()),
        Type::make(Team::class)->alias('team')->titleAttribute('name')
            ->modifyKeySelectUsing(fn (Select $select) => $select->placeholder('Choose a team')),
    ])
```

### Case folding in a type's search

A type's built-in search compares with `LIKE`, whose case sensitivity belongs to the database: SQLite and a typical MySQL collation ignore case for ASCII, PostgreSQL does not. `forceSearchCaseInsensitive()` compares `lower(column)` with the lowered term. Left unset it follows Filament, forcing it on PostgreSQL and nowhere else, and `forceSearchCaseInsensitive(false)` turns it off there. SQLite's `lower()` folds ASCII letters only, so on SQLite the term is folded the same way and a non-ASCII capital (`É`) matches only itself. A `getSearchResultsUsing()` closure owns its own query and is never affected.

## What is not here

`preload()`, `native()`, `allowHtml()` and Filament's separate searching message are absent. The first is what a type without `searchable()` already does, and Oriel's select refuses it without a relationship; the second is derived on the client here rather than set by a flag; the third is the standing refusal on author markup; and the fourth has no Oriel equivalent.

`types()` takes an array and not a closure, because the declared aliases are what the options route checks a request against, and they have to be known without any form state.

Design rationale: [ADR-0092 The polymorphic picker](../adr/0092-the-polymorphic-picker.md), [ADR-0048 Field conditionality and reactive state](../adr/0048-field-conditionality-and-reactive-state.md), and [ADR-0031 Select breadth](../adr/0031-select-breadth.md), and [ADR-0121 The audit's medium findings](../adr/0121-the-audits-medium-findings.md) for the options route's visibility gate.

Related pages: [Select](04-select.md), [Reactivity](16-reactivity.md), [Validation](../forms/validation.mdx).
