# Record reordering

A reader can put a table's rows in the order they want, and Oriel persists that order to a column on your model. Reordering is a mode: the reader switches it on, moves rows, and switches it off again.

## Declaring it

Two calls, and they say different things.

<!-- oriel:parity nodes/table-reorder.json -->
```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('chapters')
    ->reorderable('position')
    ->reorderUsing('/chapters/reorder', 'patch')
    ->columns([
        TextColumn::make('title')->label('Title'),
        TextColumn::make('words')->label('Words'),
    ])
    ->records([
        ['_key' => '1', 'title' => 'The wire', 'words' => '1,204'],
        ['_key' => '2', 'title' => 'The renderer', 'words' => '980'],
        ['_key' => '3', 'title' => 'The boundary', 'words' => '1,517'],
    ]);
```

`reorderable()` names the column that holds the sequence, and optionally the direction it runs (`'asc'` by default, `'desc'` if the largest value should sort first). `reorderUsing()` names the route your application owns and the verb to call it with.

Both are required. A table that declares one without the other fails at construction, because half a declaration is either a handle that can never save anything or an endpoint with nowhere to write.

**Declaring a table reorderable is not a grant of write access.** Oriel registers no routes and performs no authorization. Your route is the gate, and it is the only gate. If a reader must not reorder these records, do not register the route for them, or refuse inside it.

## The route

The handler has two jobs: validate the claim, then apply it. Oriel supplies both halves.

```php
public function __invoke(Request $request, Project $project): JsonResponse
{
    $table = TasksTable::for($project);

    $keys = $table->validateReorder($request);

    $table->applyReorder($keys);

    return response()->json([]);
}
```

`validateReorder()` throws a `ValidationException` on any refusal, so an unhandled one becomes Laravel's ordinary 422 with its usual error bag. Catch it if you want to add a notification of your own.

Three things are refused, and each refuses the **whole** claim rather than writing part of it:

| Refusal | Why |
| --- | --- |
| An empty list, or a value that is not a string or number | There is nothing to order |
| The same key twice | The claim does not describe an order |
| A key outside the table's currently scoped query | The reader is claiming to have moved a row this view never showed them |

That last one is the important one, and it is why the request matters as much as the body. The client posts to your URL **carrying the table's own query string**, so `validateReorder()` resolves the same filtered, searched set that rendered the page. Build the table from the same declaration that rendered it, exactly as you do for inline cell edits, and the whitelist is literally the view the reader was looking at.

`applyReorder()` must be called with the keys `validateReorder()` returned. Handing it anything else writes an unvalidated claim, which is the one thing the pair exists to prevent.

## What the write actually does

The rows are reordered by **permuting the sequence values those rows already hold**, not by numbering them 1, 2, 3.

Suppose a hundred records hold positions 10, 20, 30 and so on. A reader filters down to three of them, holding 40, 90 and 210, and drags the last one to the top. Afterwards those three rows hold 40, 90 and 210 in their new arrangement, and the ninety-seven records the reader never saw are untouched.

This is what makes reordering safe under a filter, under a search, and on page two. Numbering the visible rows 1, 2, 3 would put them on top of positions that other records already occupy, and the resulting order would be wrong in a way that is invisible until somebody clears the filter.

Two consequences worth knowing.

**A column nobody has populated still works.** If every row holds `null`, the first reorder fills the claimed rows from the table's current maximum, in the order the reader dropped them.

**Staleness is last write wins.** The transaction re-reads the current values, so the reader gets the order they asked for regardless of what moved underneath them since the page rendered. If two people reorder the same rows at once, the second one wins.

## The column

Any integer column works, and it should be nullable so a table can be made reorderable without a backfill.

```php
Schema::table('chapters', function (Blueprint $table): void {
    $table->integer('position')->nullable();
});
```

Give the values room. Seeding 10, 20, 30 rather than 1, 2, 3 costs nothing and leaves the spacing intact through any number of reorders.

## How a reader uses it

**With a pointer.** Drag the grip at the start of a row, or use the up and down buttons beside it. The buttons are not decoration: dragging is not available to everyone who uses a mouse or a touchscreen, so the same move is always one click away.

**With a keyboard.** Focus a row's grip and:

| Key | What it does |
| --- | --- |
| Space or Enter | Lifts the row |
| Arrow Up, Arrow Down | Moves the lifted row up or down |
| Space or Enter again | Drops it, saving the new order |
| Escape | Cancels, putting the row back where it was lifted from |

Each step is announced to a screen reader: which row was lifted, what row it moved to, and how many rows there are. Focus follows the row as it moves, so a reader is never left holding a control that has travelled somewhere else on the page.

Nothing is saved until a row is dropped, so a reader can walk a row across ten positions and it costs one request. Cancelling saves nothing at all.

## Renaming the toggle

The mode toggle reads Reorder rows and swaps to Done reordering. `reorderRecordsTriggerAction()` replaces the label, the icon, or both, and the closure runs once per state so the two answers are written where they can be read together.

```php
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Configurations\ReorderTrigger;

Table::make('tasks')
    ->reorderRecordsTriggerAction(
        fn (ReorderTrigger $trigger, bool $isReordering): ReorderTrigger => $isReordering
            ? $trigger->label('Save this order')->icon('circle-check')
            : $trigger->label('Rearrange tasks')->icon('chevrons-up-down'),
    )
```

Return the trigger you were given, modified. A trigger carries a label and an icon and nothing else, so there is nothing else to set; returning anything but the trigger is refused with a message saying so, and returning `null` means no customisation.

The icon is a name from the [icon registry](../08-theming.md), and the defaults are `arrow-up-down` while the mode is off and `check` while it is on.

Filament passes an `Action` to its equivalent closure, and Oriel deliberately does not. Its toggle is a real toggle button carrying `aria-pressed`, which Filament's icon button has nowhere in its rendering chain, so turning it into an action would lose the state announcement; and Oriel's `Action` has no icon surface, so half of what this method sets could not travel on one anyway.

## What happens to the rest of the table

| While reordering | Behaviour |
| --- | --- |
| Sorting | The table is ordered by the sequence column, and the header's sort controls are hidden. Leaving the mode gives the reader their sort back |
| Filters and search | Stay active. The reader reorders what they are looking at |
| Pagination | Stays on. A reorder inside one page is correct, and rows on other pages keep their positions |
| Selection | Preserved. The drag handle takes the checkbox's place while the mode is on, and bulk actions are hidden, because a reorder is not an operation on the selection |
| Row links | Suspended, so nudging a row does not navigate away from the table being sorted |

The mode itself lives in the URL, so it survives the back button and can be shared.

## Reordering a pivot

On a relation manager over a `belongsToMany`, the sequence column usually belongs to the PIVOT rather than to the related model. Declare it with `withPivot()` and name it as you would any other:

```php
use Oriel\Oriel\Schema\Components\Table;

Table::make('collaborators')
    ->reorderable('position')
    ->reorderUsing('/projects/1/collaborators/reorder', 'patch')
```

A relation manager wires the pivot facts for you, so nothing else changes: the same two calls, the same boundary, the same handler. The write lands on the pivot row rather than on the related record, and rows belonging to another parent are never touched, because the scope query IS the relation.

The column has to be in `withPivot()`. Without it the sequence is not selected, not hydrated onto the pivot, and not a pivot column as far as the table is concerned, so the write would address the related model's table instead.

## Differences from Filament v5

Oriel diverges in five places, each deliberate.

- **The write permutes rather than renumbering.** v5 assigns 1 to N across the keys the client sent, scoped only by the base query while filters stay active, so a filtered reorder silently corrupts the positions of records the reader never saw.
- **Pagination stays on.** v5 switches it off the moment a reader enters the mode, which loads every matching row without anyone asking for it.
- **A tie is stable.** The primary-key tiebreaker still applies behind the sequence column, so rows sharing a position keep a fixed order. v5 drops the tiebreaker in this mode.
- **Keys are bound, never interpolated into SQL.**
- **There is a keyboard path, and a non-drag pointer path.** v5 has neither: its visible reorder handle is a button wired to nothing, and the only working gesture is a drag on the row itself.

`reorderable(condition:)` and `authorizeReorder()` are not reproduced. v5 re-checks them when it performs its own write; Oriel does not own the write, so the same calls here could only hide the interface while your route stayed open. Declaring the endpoint is the condition, and your route is the gate.
