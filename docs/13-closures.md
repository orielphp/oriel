# Closures

A curated set of props across the schema builders accept a `Closure` in place of a plain value. Oriel resolves it once, on the server, while the tree serializes, so the wire never carries a closure and never carries anything but the plain value it resolved to. Use a closure when the value cannot be known until the request is actually being served, such as a value read from configuration, or a value that depends on the record a table row represents.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('topic')
    ->label('Topic')
    ->options(fn () => config('support.topics'))
```

## How a closure resolves

A closure's parameters are filled in Filament's order: first by an exact match on the parameter's name against the values available at that call site (a table row's `formatStateUsing()` closure, for example, makes `state`, `record`, and `column` available by name); then, for a parameter with a class type hint, by one of those values whose own class it names, or the record, a query or a collection by its base type (this is what lets `fn (User $user) => ...` or `fn (Model $row) => ...` receive the row's record under another name); then by the component evaluating the closure, for a type it satisfies (`fn (Field $field)` on a text input); then by asking the application container for a class hinted parameter it can resolve, which never builds a fresh model it has no binding for; then by the parameter's own declared default value; and finally by `null` if the parameter accepts it. A parameter that cannot be resolved any of these ways throws an exception naming it, at the moment the tree serializes, where Filament passes `null` to an untyped one.

An interface or a parent class the record also satisfies is the container's to answer, not the record's, so `fn (Authenticatable $user)` is the signed-in user even on a row whose model is a user. Name the parameter `$record` to get the row whatever its type.

## What a closure receives

| Prop | Class(es) | Available by name |
| --- | --- | --- |
| every closure a field takes, `label()`, `placeholder()`, `helperText()`, `prefix()`, `suffix()`, `disabled()`, `default()`, `visible()`, `hidden()`, `required()` and `rules()` among them | every field in a form | `get`, `set`, `operation`, `context`, `record`, `model`, `state`, `rawState`, `component`, `parentRepeaterItemIndex` |
| `options()` | `Select` | the same as every field |
| `submitLabel()` | `Form` | none |
| `label()`, `url()`, `action()`, and every other closure an action takes | `Action` | `record`, `arguments` |
| `label()` | `ActionGroup` | none |
| `emptyStateHeading()`, `emptyStateDescription()` | `Table` | none |
| `content()` | `Heading`, `Text` | none |
| `heading()`, `description()`, `collapsible()`, `collapsed()` | `Section` | none |
| `columnSpan()` | every schema component | none |
| `visible()`, `hidden()` | every schema component outside a form | none, except once with no `record` inside `recordActions()` (see below) |
| `formatStateUsing()` | every column (`TextColumn`) | `state`, `record`, `column` |
| `recordUrl()` | `Table` | `record` |
| `openRecordUrlInNewTab()` | `Table` | none, evaluated once for the whole table |
| `stackedOnMobile()`, `contentGrid()` | `Table` | none, evaluated once for the whole table |
| `hiddenFrom()`, `visibleFrom()` | every column and layout container | none, evaluated once for the whole table |

A closure with no available named values still runs, and still resolves through the container for a class hinted parameter, such as `fn (Request $request) => ...`. It simply has nothing to match by name, since none of those props vary per record.

## The record

`$record` is the model a closure belongs to, as in Filament. A form's is the one `Form::record()` sets, which a resource's edit page sets to the record it edits and its create page leaves empty. A field inside a container bound with `relationship()` gets the related record instead, and the container's own condition gets the parent. An action's is the one `Action::record()` sets: a resource's view and edit pages hand their header actions the page's record, and a modal's fields get their action's record, or else the record of the form the action sits in.

```php
use Illuminate\Validation\Rule;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('email')
    ->rules(fn (?User $record): array => [Rule::unique('users', 'email')->ignore($record)])
```

With no record, `$record` is `null`, never an empty model the container made, so type it nullable where a form serves both create and edit. A typed parameter under another name works too, as `fn (User $user)` does for a table row. Each item of a repeater bound with `relationship()` gets its own related record. The options route that answers a searchable select's search rebuilds the form against the page's own record, an edit page's real one or a create page's `null`, so a search closure's `$record` sees exactly what the page it serves would show it.

A table row's action is serialized once for the whole table, so its modal has no record while the page renders. When anything in the modal reads `$record`, its fields, its content, its footer actions or a searchable select's search, the modal is sent empty, and opening it asks the page for all of it, drawn against that row's record, which is found through the table's own query with the reader's search and filters. A row the action is hidden on is not answered, as Filament refuses to open it, and the same row and hidden checks guard the select's own search once it starts typing. The request travels with the modal's form, so the action needs a `schema()` and a `key()`, the table needs a `query()` (a `records()` table has no way to find a row by key), and the table must be served by a Page; each missing piece is refused when the table serializes.

Every action the row's modal draws, in its footer or its content, inside a layout or a group, takes the same row, as Filament hands a nested action its parent's record. Its own `record()` wins; otherwise it draws against the record the row's modal lends it, and one with a form, or whose `mountUsing()` reads `$record`, names the row on its own round trips, so its closures there see that row too. A nested action with no form and no `mountUsing()` has no round trip of its own, so only what the row's modal lends it can reach its content; one that mounts names the row on its mount pass, and its content is drawn against that row.

An opener inside the row's modal that holds its own `record()` lends that record, not the row, to everything its modal draws, as Filament's `prepareModalAction()` does, so nothing under it fetches the row and a `records()` table does not refuse it. A component whose `visible()` or `hidden()` reads the record it is lent, an opener, a layout or the action itself, is asked again against that same record on every round trip under it, so what it holds names the row on those round trips even when it reads nothing from the row itself. A row's record visibility (`hiddenForRecord()`, `visibleForRecord()`) is asked of the table's own row actions, where the table draws it, and not of what their modals draw. A table drawn inside a row's modal names that outer row too: its row actions that name their own row send the outer row beside it, and the page asks the outer row action's record visibility of it before it answers, so an outer row action hidden for a row stops everything under it. One outer row is named, the nearest table's; a round trip further down that would need a row beyond it, because a row action there asks its record visibility, is answered with nothing. One shape is not served yet: a row action of a table inside a row's modal that names no row of its own, under a layout or opener whose visibility reads the outer row, fails its round trip. Give that action something reading `$record`, so it names its row and the outer one with it, or move the reading out of the layout.

## The other utilities

Every schema component's closures get the rest of Filament's set too. `$context` is `$operation` under Filament's other name. `$model` is the record's class, or the form's model class when it has no record, and `null` with neither. `$component` is the component itself, and a parameter typed with its class receives it under any name. `$parentRepeaterItemIndex` is the position of the repeater row the component sits in, and `0` outside a repeater.

`$state` is a field's value and `$rawState` the value as the form holds it: on a re-evaluation the posted value, with a numeric field's `$state` cast to the number validation casts it to, and otherwise the value the field renders with, its fill or its default. A layout component gets the state of the container it sits in, an entry its own value. A closure asking for `$state` outside a form that knows its state, such as a text in a plain page, is refused by name.

## Hiding a component conditionally

Every schema component accepts `visible()` and `hidden()`. A component whose `visible()` closure resolves false, or whose `hidden()` closure resolves true, is left out of the tree entirely, along with everything nested inside it, the same as if you had never added it to a `schema()` call.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Reset demo data')
    ->action('/actions/reset')
    ->visible(fn () => config('features.allow_demo_reset'))
```

`visible()` and `hidden()` are independent: a component needs `visible()` to resolve true and `hidden()` to resolve false to appear, so calling both is redundant rather than contradictory, and either one alone is enough for the common case. Inside `recordActions()`, both are allowed but evaluate once for the whole table rather than once per row, since making them record aware would mean the wire carrying, for every row, which of the table's once declared actions apply to it. A group whose members all resolve invisible still renders its trigger; the group itself does not disappear.

## Build time versus record aware

Most closures in the table above receive nothing by name: a form field's `label()`, a page level action's `url()`, a table's `emptyStateHeading()`. These exist to defer *when* a value is read, typically past a moment when the value is not yet known, such as inside a service provider boot, rather than to vary the value by anything happening at render. `Table::recordUrl()` and `TextColumn::formatStateUsing()` are the two record aware exceptions: they run once per row, with that row's own record available, because a row's link and a row's formatted cell are the two things that genuinely differ from one row to the next.

## What stays out of closures

A closure here never crosses into the browser and never runs more than once, at serialization. Oriel commits to no caching in this model: if you were to construct a tree and serialize it twice in one request, a closure would run twice. This is deliberately narrower than reactivity: a closure driven filter query that re-runs without a full page load, a condition that flips without a server round trip, or a component that updates itself without navigating are all out of scope here. Oriel's builders stayed closure free from the wire protocol's first record specifically to leave room for that kind of genuine, wire side reactivity later, and this record does not spend it: it only lets a plain value be computed later than construction, on the way to a tree that is, once serialized, identical to one built entirely by hand.

Design rationale: [ADR-0017 Serialization-time closures](adr/0017-serialization-time-closures.md).

Related pages: [Columns](tables/columns/overview.mdx), [Row actions](tables/actions/row.mdx), [Actions](actions/overview.mdx), [Select](05-forms/04-select.md).
