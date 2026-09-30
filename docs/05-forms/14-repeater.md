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

Four consequences follow, and none of them is a surprise once the rule above is clear:

- **A row added after the failed submit carries no errors.** It was never sent, so nothing in the response can be about it.
- **Deleting the row that failed surfaces its message on the field instead**, naming the position that row was submitted at and quoting what it said, for example "Row 2 was removed after it failed validation. The line_items.1.description field is required." Every message the deleted row carried is listed, not just the first. The alternative is a form that failed and shows nothing, which is what Filament does here. The row's errors are also **dropped from the error bag** as it goes, and the message you see is the one the field captured on the way out. That matters beyond the message itself: a key belonging to a row nobody can see would otherwise keep marking whatever else reads the bag, such as the wizard step or the tab the repeater sits in, pointing a reader at a region with nothing in it to fix.
- **A failure that belongs to the repeater itself does not restyle its rows.** An array-level rule (`max:6`), or the removed-row notice above, reddens the repeater's own label and message and leaves every row painted exactly as it was. Only a row that actually failed renders as invalid.
- **Deleting a row that did not fail says nothing at all.** The field speaks only for messages that can no longer be drawn on any row, so removing a clean row while other rows are still erroring leaves those rows carrying their own messages and the field silent.
- **Submitting again re-reads everything against the new order**, because the identities are recorded fresh on each request that can return errors, including a wizard step's check.

Editing a field clears the message that field is carrying, which is the same rule every field in Oriel follows (see [When an error clears](07-validation.md#when-an-error-clears)). Editing anything in the repeater also clears the removed-row block, since there is no row left to aim an edit at.

One ordering detail, in case you are reading a 422 body directly: Laravel groups errors by RULE, not by row. Every `description` failure appears before any `unit` failure, whichever rows they came from. This is why the removed-row message is looked up by key rather than taken from the top of the list.

## What can go in a row

Any field, with one exception.

A `FileUpload` works, including on an edit form: the row's field resolves the record's stored path into a retained token under its own name, so a file already attached to row 2 renders its filename with no extra request. A `Select` with `optionsUrl()` works, because the options route belongs to the field rather than to a position. Layout components work, so a row can be a `Grid` of two columns.

**A compound field works too, and one whose value is an OBJECT has a known defect.** A `TagsInput`, whose value is a list, works inside a row and is demoed inside a Builder block. A `KeyValue`, whose value is a map, is correct in the protocol and in the renderer (its pairs belong to the row's own key, so they submit at `steps.0.notes.colour` and its rules read `steps.*.notes` and `steps.*.notes.*`), but **a row whose map is still empty currently submits the empty string rather than an empty object**, so a `['array']` rule on it rejects a blank row. A top-level `KeyValue` is unaffected. This is filed with its measurements in ADR-0063; until it is fixed, either give the field a `default()` or write the rule to accept the empty case.

Filament nests a `KeyValue` in a repeater nowhere in its own tests or documentation, so this behaviour is Oriel's contract rather than a mirror of one, defect included.

**A Repeater cannot contain another Repeater** in this version, and asking for one fails immediately rather than rendering something subtly wrong. The error routing above generalises to two levels in principle (`line_items.0.parts.2.sku` is just a longer path), but a reorder inside a reorder is unverified, and shipping a guess there would mean the routing is trustworthy at one depth and unknown at another.

## Inside a modal or a relation manager

A repeater is legal in an action's inline schema and in a relation manager's create and edit forms, which are the same thing here since a relation manager's forms open in modals. Rows grow, reorder, submit and route their errors exactly as they do on a page, and a failed submit keeps the modal open with each message on its own row.

One behaviour is specific to a **prefilled** modal (`Action::prefill()`). The prefill fetch returns the record's values, not a schema, so the modal's rows were expanded with no record behind them and the field adopts the prefilled array on the way in. The values are the record's; the row headings fall back to positions, because no closure ever saw those rows. Give such a repeater `defaultItems(0)` unless you want a blank row to appear above the record's own.

## Inside a wizard step

A step containing a repeater must tell the server which rules to check, and the parent name alone is not enough. Send the field's name for the array rules, plus each row rule pattern:

```
line_items, line_items.*.description, line_items.*.unit
```

Those strings are exactly the field names the template carries, so there is nothing to construct. The reason the parent name alone fails is that Laravel expands a `*` in your pattern to one path segment: `line_items.*` matches a two-segment rule key, and every row rule has three. A step that sends only `line_items.*` validates none of the rows and reports that the step passed.

An erroring row still reveals the step it is in, including a row the reader added, because a step notices any failure keyed under the field. A step's own check reports its failures onto the rows they came from, the same way the final submit does.

## The controls

```php
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Repeater::make('steps')
    ->schema([TextInput::make('label')])
    ->itemLabel(fn (array $state): ?string => ($state['label'] ?? '') ?: null)
    ->addActionLabel('Add step')
    ->defaultItems(2)
    ->minItems(1)
    ->maxItems(6)
    ->collapsible()
    ->collapsed()
    ->cloneable()
```

### Adding, removing and reordering

A repeater can be reordered by default, as Filament's can: each row has a drag handle, and the handle takes the arrow keys, so reordering never needs a mouse. Focus stays on the handle of the row that moved, so a second arrow press continues the move. The other controls are on by default too, and each flag turns one off:

```php
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Repeater::make('members')
    ->schema([TextInput::make('name')])
    ->addable(false)
    ->deletable(false)
    ->reorderable(false)
```

- `addable(false)` removes every control that adds a row. That includes the duplicate button: a duplicate is an added row, so `cloneable()` beside a plain `addable(false)` is refused, where Filament keeps it.
- `deletable(false)` removes the remove button from every row.
- `reorderable(false)` removes the drag handle.
- `reorderableWithButtons()` adds a move up and a move down button to each row, beside the handle. The first row's up button and the last row's down button are disabled, and focus follows the row you moved; when a move takes a row to the end of the list, focus passes to the button that still works.
- `reorderableWithDragAndDrop(false)` removes the handle and keeps the buttons. The handle is the other keyboard path, so turning it off without `reorderableWithButtons()` would leave no way to reorder at all, and that is refused.

```php
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Repeater::make('members')
    ->schema([TextInput::make('name')])
    ->reorderableWithButtons()
    ->reorderableWithDragAndDrop(false)
```

Every flag takes a closure, and that is where the refusals stop: a plain `addable(false)` beside `addActionLabel()` names two things that can never both be true, but `addable(fn () => $user->can('add'))` is a permission check, so for a reader it returns false for, the add button is simply not drawn. The same rule holds for every combination this page says is refused: literal values that contradict each other throw while you build the page, and a closure is followed. On a disabled field no row can be added, duplicated, removed or moved, the reorder controls included.

On a relationship-backed repeater these flags also hold at the server; see [what the flags enforce](#what-the-flags-enforce). Elsewhere they are controls: the FormRequest is the authority on what a submitted list may contain, and `minItems()` and `maxItems()` are the flags it can enforce.

Filament's `inset()` is not offered. In v5.9.0 it is deprecated and does nothing.

### Where the add button sits

`addActionAlignment()` moves it: `start` (the default), `center`, or `end`. It takes the `Alignment` enum or the bare string, and `left` and `right` are accepted as aliases of `start` and `end`.

```php
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Enums\Alignment;

Repeater::make('steps')->schema([TextInput::make('label')])->addActionAlignment(Alignment::End)
```

Filament accepts its whole seven-case alignment vocabulary here. `justify` and `between` are refused, because they distribute several items along an axis and there is one button: the setter would be accepted and do nothing.

### A row heading that wraps

Headings truncate to one line by default, which is Filament's behaviour and was already Oriel's. `truncateItemLabel(false)` lets a long heading wrap instead:

```php
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Repeater::make('steps')->schema([TextInput::make('label')])->truncateItemLabel(false)
```

### Rows with no header at all

`itemHeaders(false)` removes the header row from every item. **Everything the header carried goes with it**: the heading, the reorder controls, the collapse toggle, the clone button, and the remove button. Filament does the same and relocates nothing, so this is a port rather than a divergence.

What is different here is that Oriel **refuses** the combination Filament merely permits. Turning the header off beside `reorderable()`, `reorderableWithButtons()`, `collapsible()` or `cloneable()` throws at build time, because those controls are drawn in the header and nowhere else, so Filament leaves them existing in state and unreachable on screen:

```php
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

// Throws: the drag handle would have nowhere to be drawn.
Repeater::make('steps')->schema([TextInput::make('label')])->itemHeaders(false)->reorderable()
```

The default reorder and the remove button go quietly, as they do in Filament, because asking for no header is asking for neither. Say `deletable(false)` as well if you want the list's length fixed on purpose rather than by accident; the coherent use is a **fixed-length** list, where there is nothing to add and nothing to remove anyway:

```php
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Repeater::make('references')
    ->itemHeaders(false)
    ->minItems(2)
    ->maxItems(2)
    ->defaultItems(2)
    ->schema([TextInput::make('name'), TextInput::make('email')])
```

A header-less row is otherwise unchanged: its fields render, edit, submit, and receive their own errors exactly as before.

### Row headings

`itemLabel()` gives each row a heading. It takes a plain string, or a closure receiving `$state` (that row's own values) and `$index` (its zero-based position, or `null` for the template, which occupies no position). Returning `null` is allowed and means "no heading of my own".

**Where a heading comes from depends on what you passed.** A plain string is the same for every row, so the browser can put it on a row the reader adds with no round trip. A closure is resolved **on the server, once per row, against the state the server knew**, which has three consequences worth stating plainly rather than discovering:

- It does not follow what the reader types. Filament updates the heading live when the fields it reads are marked `live()`; Oriel makes no per keystroke round trip, so a closure heading is a snapshot of the request that drew it.
- A row the reader adds has no server resolution, so it takes the template's, which was evaluated against an empty row.
- Inside a **prefilled modal** a closure cannot resolve at all. A prefill carries the record's values, not a schema, so the modal's rows were expanded server side with no record behind them.

**Whenever no heading resolves, the row is headed by its position**: "Item 1", "Item 2", translated through `forms.repeater_item_position`. That is a deliberate departure from Filament, which guards the heading and draws nothing, leaving several rows that look identical and no way to refer to one of them. It is why the closure above returns `null` for a blank row rather than a constant: a constant would head every row on a create form with the same words.

If you want a positional heading explicitly rather than as a fallback, ask for one: `->itemLabel(fn (?int $index): string => 'Step '.($index + 1))`.

`defaultItems()` is how many blank rows an **unfilled** field starts with, defaulting to 1. It is a default, so it does not apply once there is state to show: a record whose collection is empty renders an empty field and the reader adds the first row. A create form, which has no record, gets its blank rows. Filament behaves the same way, for the same reason.

`collapsible()` adds a per-row toggle; a collapsed row keeps its fields in the page, so its values still submit and an error inside it is still found. `collapsed()` starts every row collapsed and implies `collapsible()`, since a row nobody can open is an inert control.

`live()` on a field inside a row validates the array's rules rather than that one row's, which is the same contract every compound field follows: a Precognition check is scoped to the key it asks about, so asking about one row's field would leave the array rules unrun.

## Adding actions to each row

`extraItemActions()` draws your own actions in every row, in the row's header beside the collapse, duplicate and remove controls. You declare each action once; the field draws it in every row, and a row the reader adds gets it too.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Repeater::make('members')
    ->schema([
        TextInput::make('email')->label('Email address')->email()->required(),
    ])
    ->extraItemActions([
        Action::make('Send invite')
            ->action(route('members.invite')),
    ])
```

A click posts the whole list and the position of the row it was clicked in to the action's own route, without leaving the page, then applies the JSON the route answers. Your controller names the field the way the page builds it and reads the row through `MountedItem`, which refuses a list of more rows than the field's `maxItems()`, as the ordinary submit does:

```php
use Oriel\Oriel\Actions\MountedItem;
use Oriel\Oriel\Notifications\Notification;

$item = MountedItem::fromRequest($request, MembersPage::members());

$member = $item->getItemState();

return response()->json([
    'oriel' => ['notifications' => [Notification::make()->title('Invite sent')->body($member['email'])->success()->toArray()]],
]);
```

`getItemState()` is v5's: the row alone, validated with the rules the field composes for it, numbers cast. A row that fails stops the action and paints its messages on that row's own fields (`members.2.email`), and no other row is judged, so a broken sibling does not stop a good row. `getRawItemState()` is the row as the reader's browser holds it, cut to the fields the schema declares and not validated, and a field the reader may not write (disabled, hidden, not dehydrated) is dropped from the validated row as it is from any save. `getIndex()` is the row's position, counted from zero in the list as the reader held it, and `getRecordKey()` is the key of the record a `relationship()` row holds, or `null` for a row not yet saved.

**Neither is trusted more than a form field.** The position and the rows are what the reader's browser sent. Check the record key as you would check a route parameter, and never treat a position as an identity: a row added in the browser has none. The action's own `arguments()` are sealed by the server like any other action's and read with `argumentsFromRequest()`.

### Changing the list

`getState()` returns every row, cut to its declared fields and keeping each record key, and `fillState()` answers the rows the list should hold. Put what it returns under `state` in the JSON, and the browser writes it over the field:

```php
use Oriel\Oriel\Actions\MountedItem;

$item = MountedItem::fromRequest($request, MembersPage::members());
$rows = $item->getState();
$moved = array_splice($rows, $item->getIndex(), 1);

return response()->json(['state' => $item->fillState([...$moved, ...$rows])]);
```

Nothing is stored by this. The rows live in the form until the reader submits it, and the submit validates them as it always does. A row that keeps its record key is a claim the save checks against the relation, and a row with none is a new row. A row that keeps its record key stays the same row wherever the answer moves it, collapsed state included, and a row with no key keeps the keyless row at its own position when it is of the same type, and is otherwise a new row. If the reader changed the list (typed, added, removed or reordered a row) while the request was on its way, the answer is not applied to it: their edit stands, and the notification still shows. `fillState()` refuses a disabled field.

`fillState()` also holds the list's `addable()` and `deletable()`. An answer with more rows than the request carried is refused under `addable(false)`, and one with fewer under `deletable(false)`, as a 422 whose message the field paints. A row's record key is its identity where it has one, counted as often as it appears, so a record dropped is a removal and a key the list did not hold is an addition even when the length is unchanged; a row without a key is counted. A row that gains or loses its key counts as a removal beside an addition. Keys compare as strings. Moving rows, editing them and swapping keyless rows for keyless rows change neither.

```php
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Repeater::make('members')->schema([TextInput::make('email')])->addable(false)->deletable(false)
```

Read this for what it is. The list the check compares against is the one the request carried, so it holds your handler to what it was handed; it is not a check on what a reader posts, and the flags on a plain list stay controls at the save, where they only hide buttons. A `relationship()` repeater is different: its save refuses a new row under `addable(false)` and a dropped record under `deletable(false)`, whatever the answer said. The check also does not cover `maxItems()` or `minItems()` (the submit's rules do), `cloneable(false)` or `reorderable(false)`, and a handler that returns its own JSON without `fillState()` is not checked at all. Post it with `Accept: application/json`, as the renderer does, or Laravel answers the refusal with a redirect.

The row is validated in a form that holds only this field, so a rule or a closure that reads another field of the form sees nothing there. Keep a cross field check in the FormRequest, where the submit runs it. A click also retires the errors this field already carried, since an answer's messages are read against the order the list held when the click left.

### What an item action cannot be

An item action posts from the row to its handler, so it needs `action()`. It cannot carry `url()` (it would leave the form), `savesForm()`, a modal with a form of its own (it would sit outside the form its handler writes back to), `keyBindings()` (every row would bind the one shared key, as a table's row actions would), or a `visible()` that reads `$record` (a row has none). A confirmation with `requiresConfirmation()` is fine and asks before the post. Each is refused when the field is built, and `itemHeaders(false)` beside item actions is refused too, since the header is where they are drawn. Filament also hands the action `$arguments['item']` and lets `visible()` read it; Oriel has no identity for a row to hand it, so the handler reads the position from the request instead.

In `simple()` mode the actions sit in the row beside the duplicate and remove controls, and in `table()` mode in the actions cell. A disabled field draws them disabled.

## One field, a flat list: simple()

`simple()` repeats **one field** and stores a **flat list of values** rather than a list of keyed rows. It replaces `schema()`: pass the field in, and calling both throws, in either order.

```php
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Repeater::make('attendee_emails')
    ->label('Attendee emails')
    ->simple(TextInput::make('email')->label('Attendee email'))
    ->maxItems(5)
```

The submitted body is `attendee_emails: ["ada@example.com", "grace@example.com"]`, so the FormRequest's rules address the values themselves:

```php
$rules = [
    'attendee_emails' => ['array', 'max:5'],
    'attendee_emails.*' => ['required', 'email'],
];
```

That wildcard is also the wire: each expanded field is named by the row's own bare path (`attendee_emails.0`), and the template's is `attendee_emails.*` — the node name, the rule key you write, and the Precognition pattern a wizard step sends are one string, the same doctrine every repeater name follows. A validation error comes back keyed `attendee_emails.1` and lands on the row that occupied index 1 when the request left, wherever it has moved since.

The field's own label is required and renders **visually hidden**: it is each row's accessible name. Filament hides the label too, but drops the accessible name with it. There is no item header in simple mode (no heading, no collapse), so `collapsible()`, `collapsed()`, `itemLabel()`, `itemHeaders(false)` and `truncateItemLabel(false)` are all refused at build time, where Filament accepts each and silently renders nothing. `reorderable()`, `reorderableWithButtons()`, `cloneable()` and the add and delete flags stay available: their controls sit inline beside each value.

A blank row takes the field's **own** default (or its type's empty value). Filament is inconsistent here — its Add button applies the inner field's default while its `defaultItems()` seeds `null` over it — and Oriel resolves both the same way, which is recorded as a divergence.

The field can be a multi-value one: `simple(TagsInput::make('tags')->label('Tags'))` stores a list of lists. Filament accepts the same shape without documenting it; its docs and tests use scalar fields only.

## Rows under headings: table()

`table()` renders the rows as a real table, one column per schema field. It is **presentation only**: the stored value, the rules, and the error keys are exactly what the stacked rendering produces, and the submitted body does not move by one byte.

```php
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Repeater\TableColumn;

Repeater::make('budget_lines')
    ->label('Budget lines')
    ->schema([
        TextInput::make('item')->label('Item')->required(),
        TextInput::make('amount')->label('Amount'),
    ])
    ->table([
        TableColumn::make('Item'),
        TableColumn::make('Amount')->alignment('end')->width('8rem'),
    ])
```

Columns pair with the schema **by position**, and the counts must match: Filament silently discards every schema field past the last column — a trailing `Hidden` vanishes from the DOM entirely, losing the value it exists to carry — where Oriel throws naming both counts. A `Hidden` field occupies no column here and is always emitted.

A column takes `alignment()` (applied to the heading **and** its cells, where Filament styles the heading only), a verbatim CSS `width()`, `wrapHeader()` for a heading that may wrap, and `hiddenHeaderLabel()` to hide the heading text visually while it keeps naming the column. There is no `markAsRequired()`: the heading's asterisk derives from the paired field's own `required()`, so the two can never disagree — Filament ships them as separate flags an author must keep aligned by hand.

Each cell's field renders with its label visually hidden and keeps it as the control's accessible name. Filament suppresses nothing — a cell shows the column heading **and** the field's label — and its documented `hiddenLabel()` workaround erases the mobile view's only visible labels, because Filament reshapes the table into stacked cards below its `xl` breakpoint. Oriel keeps the table at every viewport and lets a squeezed one scroll **inside its own box**, never the page.

Table mode draws no item header, so the same levers simple mode refuses are refused here too, and `simple()` and `table()` refuse each other — Filament accepts the pair and renders the table over `simple()`'s reshaped state. The reorder controls sit in the leading cell, on by default; clone and remove sit in the trailing one, and that column goes when no row has either; the add button stays below the table. A field hidden per row by a condition keeps its column heading and empties exactly its own cell.

## Rows that are database records: relationship()

By default a repeater's value is one column: you store the whole ordered array and read it back. `relationship()` changes what a row IS. Each row becomes a row of a `hasMany` (or `hasOne`) relation, so adding a row creates a record, editing one updates that record in place, and removing one deletes it.

```php
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Repeater::make('tasks')
    ->schema([TextInput::make('title')->required()])
    ->relationship('tasks')
    ->orderColumn('position')
```

Then hand it the existing children, wherever you build the page:

```php
protected function content(): array
{
    $project = Project::where('name', 'Renderer audit')->firstOrFail();

    return [
        Repeater::make('tasks')
            ->schema([TextInput::make('title')->required()])
            ->relationship('tasks')
            ->orderColumn('position')
            ->fillFromRelationship($project->tasks()->orderBy('position')->get()),
    ];
}
```

`fillFromRelationship()` is the read half, and the order is yours to choose. The field takes the relation exactly as you hand it over rather than sorting behind your back, so if the order matters, order the query.

### The controller does the write

Oriel never submits anything on your behalf, so persistence stays where all persistence lives in Oriel: in your own controller. The field gives you two calls, and they are deliberately two rather than one, so nothing is written until you have decided the claims are legitimate.

```php
public function store(UpdateProjectTasksRequest $request): RedirectResponse
{
    $project = /* the parent you are editing */;

    $repeater = Repeater::make('tasks')
        ->schema([TextInput::make('title')->required()])
        ->relationship('tasks')
        ->orderColumn('position');

    $rows = $repeater->validateRelationship($request, $project);

    $repeater->saveRelationship($project, $rows);

    return back();
}
```

`validateRelationship()` reads the submitted rows and checks every record key against the relation's own scoped query. If any row claims a record the relation does not hold, it throws a `ValidationException` and **nothing is written** — not the offending row, not the legitimate ones beside it. `saveRelationship()` then reconciles: update the rows that claim a record, create the rows that claim none, delete the records nothing claimed.

Declare the same `relationship()` and `orderColumn()` in the controller that you declared on the page. The boundary reads them off the field, so a controller that built a different repeater would be validating against a different relation than the reader was editing.

### The one rule your FormRequest must add

Each submitted row carries its record key under a reserved name, `Repeater::RECORD_KEY`. Give it a rule, or `validated()` will strip it:

```php
public function rules(): array
{
    return [
        'tasks' => ['present', 'array'],
        'tasks.*.'.Repeater::RECORD_KEY => ['nullable', 'integer'],
        'tasks.*.title' => ['required', 'string', 'max:120'],
    ];
}
```

It is `nullable` because a row you just added has no key yet, and that absence is exactly how the field knows to create rather than update. Without this rule every existing record would look like a new one, and every save would duplicate the lot.

### Rows nothing claims are deleted

This is what a relationship repeater means, and it is worth being deliberate about: if a record exists in the relation and no submitted row claims it, `saveRelationship()` deletes it. Deletion goes through the relation and through the model, one at a time, so model events fire and a soft-deleting model soft-deletes.

The practical consequence is that a submit which omits the array empties the relation. Mark the field `present` in your rules, as above, so a missing key is a validation failure rather than a silent clearing.

Records are never deleted and recreated. A row that claims a record is updated in place, so its primary key, its timestamps, its soft-delete state and every foreign key pointing at it all survive a save that changed nothing.

### Ordering

`orderColumn()` names the column each row's position is written to. Oriel permutes the values the rows already hold rather than renumbering them: three rows holding 10, 20 and 30 still hold 10, 20 and 30 after a drag, in their new order, and a newly added row takes a value above every row that had one. A set nobody reordered writes nothing at all.

That matters when something else writes the same column. A table's own drag reorder ([record reordering](../10-tables/10-record-reordering.md)) uses the same permutation, so a repeater and a table can order the same rows without one flattening what the other arranged.

A relationship-backed repeater reorders only when it has an `orderColumn()`, as in Filament. Without one the reorder is off by default, and asking for it with `reorderable()` or `reorderableWithButtons()` is refused at construction, because a drag whose result nothing persists is a control that lies.

### What the flags enforce

Here the flags hold at the server as well as on screen. Under `addable(false)`, `validateRelationship()` refuses a submitted row with no record key, because saving it would create a record; under `deletable(false)`, it refuses a submission that leaves out a record the relation holds, because saving it would delete one. Either way the whole submission is refused before anything is written, as a claim on another parent's record is. Filament's save creates and deletes whatever the submitted state says, whatever the flags are. A reorder and an edit of every row still pass.

`saveRelationship()` holds the flags too: under `deletable(false)` it keeps a record created after the request was validated, and under `addable(false)` it refuses any row it cannot match to a record it holds, so a record deleted since validation is not quietly recreated. A flag closure receives the parent record as `$record` and the page's operation as `$operation`, as it did when the page was drawn; one that reads form state through `$get` cannot be evaluated at the boundary, which has no reactive form, and says so.

Two more things the boundary does whether or not the flags are set. A record key must match a member's key exactly: `+5` or `05` for record 5 is refused rather than read as 5, because the save matches keys exactly and would otherwise delete record 5 and create a new one. And each row it returns carries only the fields the item schema declares, plus the key, so a submitted row cannot write a column the form does not draw. A field kept out of the save on this operation is left out too: `disabled()`, `dehydrated(false)` or `hidden()` written as a literal, or as `disabledOn()`, `hiddenOn()` or `visibleOn()`, which the boundary decides from the operation, and every field under a hidden container. So are the related record's own key and the relation's foreign key, even when the schema declares a field by that name. A field hidden by any other closure is kept, because the boundary has no row to evaluate it against; the FormRequest is where a per-row rule belongs. The operation is a create while the parent is being created, including after the app has saved it and before it saves the rows.

### What is refused

`simple()` cannot be combined with `relationship()`. A simple row is a bare value with no room to carry a record key, so there would be nothing to match a row to a record. `table()` is fine — it is presentation only.

The relation must be a `hasMany` or `hasOne`. A `belongsToMany` is refused: Filament accepts one and then deletes the related **model** rather than detaching the pivot row, which takes a record shared with other parents down with it.

## Builder

A Builder is a repeater whose rows are heterogeneous, chosen from a set of block types. It shipped with the shared item machinery (ADR-0043 B1) and has [its own page](15-builder.md).

## Where this differs from Filament

Filament keys each row by a UUID and threads that UUID through every field's state path, so an error comes back keyed by the UUID and surviving a reorder is free. It can do that because Livewire keeps the row identities on the server between requests. Oriel's submit is the only request there is, so the identity lives in the browser and the position mapping is what crosses the wire. The value you store is the same either way, a plain ordered list, because Filament discards its UUID keys when it saves too.

One Filament behaviour is deliberately not reproduced: an error inside a collapsed row there is invisible, because the field has no awareness of errors at all. A second is reproduced narrowly rather than wholesale. A delete that asks for confirmation in Filament clears the whole form's error bag; Oriel clears exactly the deleted row's keys and leaves every other row's message where it was, which is the same instinct (a dead row should not keep failing anything) without discarding failures the reader has not addressed.

Design rationale: [ADR-0043 Repeater](../adr/0043-repeater.md), [ADR-0119 Item actions](../adr/0119-repeater-and-builder-item-actions.md).
