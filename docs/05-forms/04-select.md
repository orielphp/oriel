# Select

The select field presents a fixed list of options and binds the chosen value into form state. Options keep their order and their value types all the way to the browser, so what you author is what the user picks and what your server receives.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('topic')
    ->label('Topic')
    ->options([
        'sales' => 'Sales',
        'support' => 'Support',
        'feedback' => 'Feedback',
    ])
```

The first argument to `make()` is the field `name`. It is the single key that ties the value in form state, the rule key in your `FormRequest`, and the Inertia error bag entry together, so it should match the attribute you validate against.

## Defining the options

Pass an associative array of value to label to `options()`. The array key is the value stored in form state and sent to the server, and the array value is the label shown to the user. Option order is significant and is preserved exactly as you write it.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('country')
    ->options([
        'us' => 'United States',
        'gb' => 'United Kingdom',
        'de' => 'Germany',
    ])
```

## Using each option as its own value

When the value and the label are the same, pass a plain list of strings to `options()`. Each entry becomes both the value stored in form state and the label shown to the user, so `->options(['Small', 'Medium', 'Large'])` stores `Small`, `Medium`, or `Large`. This is the shortest way to define options whose value needs no separate spelling.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('size')
    ->options(['Small', 'Medium', 'Large'])
```

## Preserving value types with explicit pairs

An associative array key is always a string, and PHP coerces integer like keys in ways that are easy to get wrong. When a value must keep an exact numeric or string type, pass an explicit list of value and label pairs instead. Each pair is used as written.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('priority')
    ->options([
        ['value' => 1, 'label' => 'Low'],
        ['value' => 2, 'label' => 'Medium'],
        ['value' => 3, 'label' => 'High'],
    ])
```

Here the values reach the server as the integers `1`, `2`, and `3`.

## Deferring the options with a closure

Pass a closure to `options()` instead of a plain array when the options are not known until the field actually serializes, such as a list read from configuration. It runs once, on the server, and its return value normalizes exactly as a plain array would.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('topic')
    ->label('Topic')
    ->options(fn () => config('support.topics'))
```

See [Closures](../13-closures.md) for how a closure resolves and which other props accept one.

## Setting a label

By default the field shows no label. Set one with `label()`.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('topic')
    ->label('What can we help with?')
    ->options(['sales' => 'Sales', 'support' => 'Support'])
```

## Adding placeholder text

`placeholder()` sets the prompt shown while nothing is selected. It disappears once the user chooses a value.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('topic')
    ->placeholder('What is this about?')
    ->options(['sales' => 'Sales', 'support' => 'Support'])
```

## Adding helper text

`helperText()` renders a short line of guidance beneath the field.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('topic')
    ->helperText('Pick the closest match.')
    ->options(['sales' => 'Sales', 'support' => 'Support'])
```

## Setting an initial selection

`default()` selects one option before the user interacts with the field. The value must match one of the option values.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('country')
    ->options(['us' => 'United States', 'gb' => 'United Kingdom'])
    ->default('gb')
```

When you omit `default()`, the field starts with no selection and the placeholder shows.

## Marking the field as required

`required()` renders an asterisk next to the label to signal that a choice is expected.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('topic')
    ->options(['sales' => 'Sales', 'support' => 'Support'])
    ->required()
```

This is a visual indicator only. The rule that actually rejects an empty submission lives in your `FormRequest`. See [Validation](../forms/validation.mdx).

## Validating as the user chooses

`live()` validates the field the moment the user picks a value, rather than waiting for submission. Live validation runs through Laravel Precognition, so the route that receives the form needs the `HandlePrecognitiveRequests` middleware. See [Validation](../forms/validation.mdx).

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('topic')
    ->options(['sales' => 'Sales', 'support' => 'Support'])
    ->required()
    ->live(onBlur: true)
```

## Disabling the field

`disabled()` prevents interaction and stops the field from contributing a value.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('topic')
    ->options(['sales' => 'Sales', 'support' => 'Support'])
    ->disabled()
```

## Selecting multiple values

`multiple()` switches the field to array state: the value in form state, the FormRequest, and the wire is a list of option values. The control becomes a combobox with one removable chip per selected value, a filter input, and a suggestion list; Backspace on an empty input removes the last chip, the arrow keys move through the list, and Enter commits the highlighted option. A multiple select is searchable by construction, matching Filament.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('roles')
    ->label('Roles')
    ->options(['admin' => 'Admin', 'editor' => 'Editor', 'viewer' => 'Viewer'])
    ->multiple()
    ->default(['editor'])
```

A list `default()` requires `multiple()`, and a multiple select rejects a scalar default, both checked loudly at serialization. Validate the array shape in your `FormRequest` (`roles` as `array`, `roles.*` with an `in:` rule).

## Making a single select searchable

`searchable()` swaps the plain listbox for a combobox with a filter input. Static options filter client-side as the user types, with no server traffic.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('country')
    ->options(['us' => 'United States', 'gb' => 'United Kingdom', 'de' => 'Germany'])
    ->searchable()
```

## Loading options from the server

When the option set is too large to serialize, give the field an endpoint with `optionsUrl()`. The renderer issues a read-only GET to that URL with a `search` query parameter once the user has typed at least one character, debounced (1000ms by default, `searchDebounce()` to change). Only text typed into the open list is searched: the label a selected value shows in the input never is. The response is the same pairs encoding the `options` prop uses: a JSON array of `{value, label}` objects. While the input is empty, any static `options()` show instead, so a popular subset can be browsable with zero fetches and the endpoint only serves typed searches.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('stack')
    ->label('Stack')
    ->options(['laravel' => 'Laravel', 'vue' => 'Vue'])
    ->multiple()
    ->optionsUrl('/stack-options')
    ->searchDebounce(300)
```

The endpoint is an ordinary route your application owns and authorizes:

```php
Route::get('stack-options', function (Request $request) {
    $search = (string) $request->query('search', '');

    return response()->json(
        Technology::query()
            ->where('name', 'like', "%{$search}%")
            ->limit(50)
            ->get()
            ->map(fn (Technology $tech) => ['value' => $tech->id, 'label' => $tech->name])
            ->values(),
    );
});
```

This is the project's contained async surface: the fetch is read-only and returns option pairs, nothing more, and every mutation remains an ordinary form submit. **An async select never creates trust.** The options an endpoint offers are presentation; what the server accepts is decided by your `FormRequest` — pair an async select with an `exists:` or `in:` rule, exactly as you would validate any other input. A malformed endpoint response never breaks the form: invalid entries are dropped (with a dev-build warning) and the valid remainder renders.

### When the options fetch fails

The endpoint can fail, and the list stays usable either way: the remote results clear, the static `options()` come back when the query does, and the combobox is never left stuck on a spinner. Two failures also raise a [notification](../07-notifications.md), because they are things the reader can act on and would otherwise be indistinguishable from "no matches":

- **An expired session** (401 or 419) means the request never reached your application, so the reader is told to reload.
- **Being throttled** (429) means your application refused it for now, so the reader is told to wait. This is the one non-visit request Oriel makes that fires per keystroke, so it is the one a rate limiter realistically catches: on a 429 the field stops asking until the `Retry-After` your response carries has elapsed, rather than hammering a window that is already shut. Nothing retries on a timer; the next attempt is the reader's next keystroke after the wait.
- A server error and a dead network clear the list quietly, since the empty list already says all there is to say.

Rate limiting this endpoint is your decision, since it is your route, and it is a reasonable one to limit. What is guaranteed is what the field does when your limiter says no. The same contract covers the [modal prefill fetch](../14-modals-and-effects.md) and the [inline cell edit](../10-tables/02-columns.md).

## Searching with a closure on a resource

On a [Resource](../16-resources.md) form or a resource table's action schema, `getSearchResultsUsing()` gives you the Filament-shaped closure surface without writing a route. The resource registers one read-only options route (`GET {prefix}/options/{field}`), which reconstructs your schema per request, finds the field, and runs the closure with the typed `search` term. The field's `optionsUrl` is filled in automatically at serialization. `fn (string $search, ?Model $record)` sees the record the page it serves would show it: an edit page's real record, a create page's `null`, or a table row action's own record once its modal has resolved one (see [`$record` in a schema closure](../13-closures.md)). A forged or foreign record key 404s the route exactly as opening the record would.

The options route answers only for a select the page would draw. A select, or any layout component above it at any depth, that is hidden or disabled answers 404, so a field you hide from a reader never serves its option labels: `visible(false)`, `hidden()`, `hiddenOn()`, `visibleOn()` and `disabled()` count, and so does a closure that reads no form state (`hidden(fn (): bool => ! auth()->user()->isAdmin())`). A condition that reads form state through `$get` is the reader's own interface logic, since the reader controls that state, so the route does not consult it and a dependent select still searches. A condition that mixes `$get` with an authorization check is therefore not a gate here: keep the authorization in its own condition, for example `visible(fn (Get $get): bool => $get('type') === 'admin')` beside `hidden(fn (): bool => ! auth()->user()->isAdmin())`. A create page's search runs under the create operation, so `visibleOn('create')` selects answer there.

```php
public static function form(Form $form): Form
{
    return $form->schema([
        Select::make('mentor_id')
            ->label('Mentor')
            ->getSearchResultsUsing(fn (string $search): array => User::query()
                ->where('name', 'like', "%{$search}%")
                ->limit(50)
                ->pluck('name', 'id')
                ->all()),
    ]);
}
```

Outside a resource there is no route to serve the closure, so serialization fails loudly and points you at `optionsUrl()`.

## Options from an Eloquent relationship

`relationship(name, titleAttribute)` resolves the options from a relation on the schema's model: the related `titleAttribute` plucked keyed by the related record's key, capped at `optionsLimit()` (50 by default). An optional third closure customizes the query. The name defaults to the field's own, and the title attribute may be left out when `getOptionLabelFromRecordUsing()` labels each record. The resolution needs to know which model the relation lives on: a Resource supplies its own model automatically (both on page forms and inside table action schemas), and a standalone form declares it with `model()` after the schema is complete.

The field also fills from the relation and saves back to it, as described under [Saving through the relationship](#saving-through-the-relationship), and every value it is sent is checked against the same query.

```php
public static function form(Form $form): Form
{
    return $form->schema([
        Select::make('owner_id')
            ->label('Owner')
            ->relationship('owner', 'name')
            ->searchable()
            ->optionsLimit(5),
    ]);
}
```

With `searchable()` on a resource, the relationship select also gets the async path for free: the resource options route serves a `titleAttribute` search with your `modifyQueryUsing` applied. On a standalone form:

```php
use App\Models\Project;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Form;

$form = Form::make('/projects')->schema([
    Select::make('owner_id')->relationship('owner', 'name'),
]);

$form->model(Project::class);
```

### Saving through the relationship

A select named for a BelongsTo's foreign key (`owner_id` with `relationship('owner', 'name')`) rides the record's attributes, as any field does. Every other relationship select is filled from its relation when the form is filled, and written through it after the record is saved:

- A `multiple()` select over a BelongsToMany (or a MorphToMany) is synced. The records the value dropped are detached and the records it added are attached, and `pivotData()` is written on every row the sync keeps or adds.
- A `multiple()` select over a HasMany (or a MorphMany) re-parents the children: every child the query can see is released, then the chosen ones are claimed.
- A single select over a HasOne or a MorphOne claims one child the same way, a BelongsTo named for its relation is associated, and a single select over a BelongsToMany is synced to the one record it holds.
- A HasManyThrough, a HasOneThrough or a BelongsToThrough is filled and never written, as in Filament.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('tags')
    ->label('Tags')
    ->multiple()
    ->relationship(titleAttribute: 'name')
    ->pivotData(['source' => 'form'])
```

The query bounds every write, not only the options. It is the relation's own query without the parent's constraint, so a `where()` the relation method declares narrows the candidates as it narrows what is filled, and `modifyQueryUsing` is applied to it as one group, so an `orWhere` or a raw `OR` inside the closure cannot widen the relation's constraints. A record the query leaves out is never detached, released, attached or claimed, and a trashed related record is outside it, so it stays attached. A BelongsToMany constrained on its pivot by equality, as `wherePivot('role', 'admin')` or `withPivotValue()` constrain it, writes that value onto every row the sync adds, so the next fill sees the row; any other pivot constraint is refused when the field saves, since no row could be written to satisfy it. A closure that reads a disabled field through `$get` reads the record's value on an edit, as the reader saw it. A resource page saves the relationship for you. An application page calls `$form->withoutRelationships($validated)` for the record's own attributes and `$form->saveRelationships($record, $validated)` once the record is saved, and fills the form with `$form->fillRelationships($record)`.

Only a select the form offers writes. One that is hidden, disabled or `dehydrated(false)` keeps what the record has, and a disabled one keeps it even when it calls `dehydrated()`, since Filament saves a disabled field's relationship only under `saveRelationshipsWhenDisabled()`. A select that saves through its relation is refused inside a relationship container, which writes the related record's attributes and nothing else, and relationship selects are not supported inside repeater items or builder blocks, whose rows carry no model to resolve against.

### Every value is checked against the query

Every relationship select derives one rule: each submitted key must be one its query returns, `modifyQueryUsing` included. A forged key, or one the query excludes, fails as an invalid selection. Your request's own rules still win per key through `ownRules()`. Before this rule a relationship select derived no membership check at all, so a request that composed its rules and posted a value outside the relationship's query now gets a validation error.

### Leaving the record out of its own options

`ignoreRecord: true` leaves the form's own record out of the options, the search and the accepted values, for a relation to the record's own model, such as a parent:

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('parent_id')
    ->label('Parent')
    ->relationship('parent', 'title', ignoreRecord: true)
```

### Labelling the options from the record

`getOptionLabelFromRecordUsing()` receives each related record and returns its label, for the options, the search results and the current values alike. Without a title attribute there is no column to search, so a searchable select names its columns with `searchable([...])`:

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('author_id')
    ->relationship('author')
    ->getOptionLabelFromRecordUsing(fn ($record): string => "{$record->first_name} {$record->last_name}")
    ->searchable(['first_name', 'last_name'])
```

### Preloading, and when the options are fetched instead

A relationship select has two modes, and which one you get depends on `searchable()`.

A select that is not searchable renders its whole list, so its options always ride the page. A **searchable** one does not: its options are fetched from the endpoint as you type, and the list starts empty. `preload()` opts back into shipping them with the page.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

// Lazy: no options on the page, one request when the list is first opened.
Select::make('owner_id')
    ->relationship('owner', 'name')
    ->searchable();

// Eager: the options ride the page, so opening the list costs nothing.
Select::make('reviewer_id')
    ->relationship('reviewer', 'name')
    ->searchable()
    ->preload();
```

**This changed in ADR-0061, and it changes what your existing selects do.** Before, every relationship select preloaded, whether or not it was searchable. Now a searchable one does not unless you say so, which is Filament's own default. If you were relying on the old behaviour, add `->preload()`.

In the lazy mode the endpoint is asked once, when the list is first opened, and not again when it is reopened; clearing the search box brings that first page back without another request. A select whose current value is not in the fetched list still shows its label, because that pair is resolved separately (see below).

Two shapes are refused rather than quietly doing nothing. `preload()` without `relationship()` has nothing to preload, since declared options already ride the page. `preload(false)` without `searchable()` has no lazy mode to ask for, since the whole list renders anyway. A searchable relationship select that cannot reach an endpoint (no `optionsUrl()`, not on a resource) is refused too, rather than rendering an empty dropdown with no way to fill it.

### Searching more than one column

By default the server-side search looks at the one column `relationship()` names, the `titleAttribute`. Pass an array to `searchable()` to search several, and a record matches when any one of them does.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('owner_id')
    ->relationship('owner', 'name')
    ->searchable(['name', 'email']);
```

The columns are SQL and nothing else. They shape the query the options endpoint runs, they never reach the browser, and they are unrelated to what a label shows: the select above still displays names, and a reader who types part of an email finds the person anyway.

A column may be a dot path, resolved the same way a table column's search target is. A leading segment naming a relation on the related model searches through it, and one naming a JSON-cast attribute reads inside the JSON:

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('team_id')
    ->relationship('team', 'name')
    // The team's own name, its region's name, and a key inside its JSON metadata.
    ->searchable(['name', 'region.name', 'meta.tag']);
```

This is wider than Filament, which treats a dot as SQL table qualification on this field and joins nothing for it, so `region.name` there compiles to SQL no database can run. A dot path whose leading segment is neither a relation nor a JSON-cast attribute is refused with a message naming both, rather than compiled into something that fails at the driver.

Three shapes are refused. `searchable([])` declares a search with nothing to search, which Filament accepts and then silently matches every record. Columns without `relationship()` have no query to run against, since declared options filter in the browser on their labels and an `optionsUrl()` you supplied is your own route. And columns beside `getSearchResultsUsing()` would never run, because that closure owns the whole search.

A search term is escaped before it reaches `LIKE`, so a reader searching for `%` or `_` matches records containing those characters rather than every record. The comparison declares its own escape character, which is what makes that true on every supported database rather than only on the ones that assume one. See [Searching for a percent sign](../10-tables/03-searching-and-filtering.md#searching-for-a-percent-sign).

## The edit value always renders its label

A prefilled select renders its current value's label with zero fetches, even when that value is missing from the serialized options — an `optionsLimit()`-truncated relationship preload, or an async select whose options only arrive on search. The missing pair rides a dedicated `selectedOptions` wire prop, resolved at serialization: a relationship select resolves it with one targeted query, and an async select uses `getOptionLabelUsing()` (or `getOptionLabelsUsing()` under `multiple()`), the Filament names:

```php
public static function form(Form $form): Form
{
    return $form->schema([
        Select::make('mentor_id')
            ->optionsUrl('/mentor-options')
            ->getOptionLabelUsing(fn (int $value): ?string => User::find($value)?->name),
    ]);
}
```

With neither surface available the prop is omitted and the renderer falls back to showing the raw value.

## Customizing the combobox messages

The search prompt, loading, no-results, and no-options copy are localized chrome, emitted only when a combobox mode renders. Override any of them with the Filament-named setters:

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('owner')
    ->options(['1' => 'Ada'])
    ->searchable()
    ->searchPrompt('Type a name')
    ->loadingMessage('Finding people…')
    ->noSearchResultsMessage('Nobody matches')
    ->noOptionsMessage('Nobody yet')
```

## Creating a new option without leaving the form

When the option a reader needs does not exist yet, `createOptionForm()` puts a small form behind a button beside the field. Submitting it creates the record, and the new option arrives selected, with its label already rendered.

The form is authored with the ordinary field builders, and `createOptionUrl()` names the route it submits to.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Select::make('team_id')
    ->label('Team')
    ->relationship('team', 'name')
    ->createOptionForm([
        TextInput::make('name')->label('Team name')->required(),
    ])
    ->createOptionUrl(route('teams.store', absolute: false))
    ->createOptionModalHeading('New team');
```

The route is an ordinary app route. It validates, creates, flashes the created pair, and redirects back. `CreatedOption::make()` takes the value the select will hold and the label it will show, and it finds the right select on its own.

```php
use App\Http\Requests\CreateTeamRequest;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Results\CreatedOption;

class TeamController
{
    public function store(CreateTeamRequest $request): RedirectResponse
    {
        $team = Team::create($request->validated());

        CreatedOption::make($team->getKey(), $team->name)->send();

        return back();
    }
}
```

```php
use Illuminate\Foundation\Http\FormRequest;

class CreateTeamRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:60', 'unique:teams,name'],
        ];
    }
}
```

Register it like any other route:

```php
use App\Http\Controllers\TeamController;
use Illuminate\Support\Facades\Route;

Route::post('teams', [TeamController::class, 'store'])->name('teams.store');
```

That is the whole contract. A few things follow from it that are worth knowing.

The create form behaves like every other form in a modal: an invalid submit redirects back with its errors and the modal stays open showing them, and a valid one closes only that modal. If the field was inside a modal already, the modal it was in stays open, with anything the reader had typed still there.

The created option is selected as though the reader had picked it, so a `live()` field re-validates and a previous error on the field clears. Under `multiple()` the new option is added to the selection rather than replacing it.

`CreatedOption::make()` reads a correlation token that the select sends with the create request. If the request has no token, it throws, because a created option that no select is waiting for would vanish silently. So give the create-option flow its own route rather than sharing one with a plain page form, or branch on the token when you must share.

The token is a user-interface routing identifier and it authorizes nothing. It exists to decide which open select consumes a flashed value, it is minted by the browser, and the server checks only its shape. Do not treat its presence as permission to create the record: the authorization boundary for that is your own controller and its `FormRequest`, exactly as it would be for any other write. A forged token can only ever route the reader their own session's flash back to their own page.

The heading is the only modal chrome you can set, matching Filament, which reaches the submit label and the width through a closure Oriel does not have an equivalent for.

## Editing the option that is selected

`editOptionForm()` puts a second button beside the field, for renaming or correcting the option the reader has already chosen. It appears only while something is selected, because there is nothing to edit otherwise, and it is a single-select surface: declaring it beside `multiple()` is refused, which is Filament's capability too (its edit action does not render for a multiple select at all).

`editOptionUrl()` names the route, and it carries `{key}` where the selected value goes. One url, two verbs: the modal GETs it when it opens to fill the form, and submits to it to apply the change.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Select::make('team_id')
    ->label('Team')
    ->relationship('team', 'name')
    ->editOptionForm([
        TextInput::make('name')->label('Team name')->required(),
    ])
    ->editOptionUrl('/teams/{key}')
    ->editOptionModalHeading('Rename team');
```

The GET returns the values the form opens with, keyed by field name, exactly as any other modal prefill does. The POST applies the change and flashes the new pair with `UpdatedOption::make()`.

```php
use App\Http\Requests\CreateTeamRequest;
use App\Models\Team;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Results\UpdatedOption;

class TeamController
{
    public function edit(Team $team): JsonResponse
    {
        return response()->json(['name' => $team->name]);
    }

    public function update(CreateTeamRequest $request, Team $team): RedirectResponse
    {
        $team->update($request->validated());

        UpdatedOption::make($team->getKey(), $team->name)->send();

        return back();
    }
}
```

Register both verbs on the one url:

```php
use App\Http\Controllers\TeamController;
use Illuminate\Support\Facades\Route;

Route::get('teams/{team}', [TeamController::class, 'edit'])->name('teams.edit');
Route::post('teams/{team}', [TeamController::class, 'update'])->name('teams.update');
```

`UpdatedOption` differs from `CreatedOption` in one way, and it is the way that matters: it REPLACES the label of the option whose value it names, and leaves the selection alone. So the reader keeps the team they had chosen and it simply reads correctly afterwards. The value you pass identifies which option was edited; if a route changes the key, it has described a different record, which is a create rather than an edit.

Everything else is the create flow's contract unchanged. An invalid submit keeps the modal open with its errors, a valid one closes exactly that modal, the token is refused if the request carries none, and the modal's heading is the only chrome you set: the submit word is `Save`, which is Filament's default on this modal.

`manageOptionForm()` sets both schemas at once when the two forms are the same, which is what Filament's own method does. The two urls stay separate, because a create posts to a collection and an edit addresses one record.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Select::make('team_id')
    ->relationship('team', 'name')
    ->manageOptionForm([
        TextInput::make('name')->label('Team name')->required(),
    ])
    ->createOptionUrl(route('teams.store', absolute: false))
    ->editOptionUrl('/teams/{key}');
```

### Tuning the option modal

Two setters change how either option modal looks, and each applies to both of them:

```php
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Enums\Width;

Select::make('owner_id')
    ->relationship('owner', 'name')
    ->createOptionForm([TextInput::make('name')->required()])
    ->createOptionUrl(route('people.store', absolute: false))
    ->optionModalSubmitActionLabel('Add person')
    ->optionModalWidth(Width::TwoExtraLarge);
```

`optionModalSubmitActionLabel()` replaces the submit button's default, which is "Create" on the create modal and "Save" on the edit one. `optionModalWidth()` takes the same `Width` enum an action's `modalWidth()` takes, so one vocabulary describes every modal.

One setter serves both modals on purpose. They render through one path, so tuning one and not its twin would leave a form looking deliberately different from the form beside it, and a select that declares only one of the two forms would still have to name which. Filament has neither setter, on either modal: both are generic action chrome there, reachable only through a closure that mutates a live action, so these carry Oriel's own names rather than borrowed ones.

## Picking the record from a table in a modal

`ModalTableSelect` opens a table in a slide-over and writes the record the reader picks into the field. Reach for it where a relationship has more records than a dropdown can usefully list, and finding the right one takes a search, a filter or a sort.

The table is declared once, in a class with a static `configure()` method, often the class a resource's own list already uses:

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

class CategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('slug'),
            ])
            ->filters([
                SelectFilter::make('status')->options(['active' => 'Active', 'retired' => 'Retired']),
            ]);
    }
}
```

The field names that class and the relationship:

```php
use App\Tables\CategoriesTable;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;

ModalTableSelect::make('category_id')
    ->label('Category')
    ->relationship('category', 'name')
    ->tableConfiguration(CategoriesTable::class)
```

Collapsed, the field shows the record's label (or its placeholder) and a "Select" link, which becomes a pencil button once a record is chosen. The slide-over opens with the current record ticked, and ticking another replaces it, since the field holds one record. "Select" writes the pick into the field and "Cancel" leaves it as it was. Nothing is saved until the form is.

### What the table offers, and what the field accepts

The table's query is the relationship's: every record of the related model, narrowed by the third argument to `relationship()`. The same query validates the submitted key, so a forged key, or one the query excludes, fails validation as an invalid selection, and the table never offers a record the form would then refuse.

```php
use App\Tables\CategoriesTable;
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;

ModalTableSelect::make('category_id')
    ->relationship('category', 'name', fn (Builder $query): Builder => $query->where('active', true))
    ->tableConfiguration(CategoriesTable::class)
```

The configuration's own query is replaced by the relationship's, as in Filament. Its record, header, toolbar and empty state actions, its record URL and its saved views are dropped as well, because a row in a picker is picked rather than opened or acted on, and the table is capped at one selection, or at `maxItems()` under `multiple()`.

Without `relationship()`, the configured table's own query is what the field offers and validates against, so the configuration must feed it with `query()`, and `getOptionLabelFromRecordUsing()` labels the record.

### Picking several records

`multiple()` makes the value a list. The slide-over opens with every current record ticked, a tick adds a record rather than replacing one, and "Select" writes the whole ticked set into the field. The collapsed field draws each record as a badge, as in Filament, and `badge(false)` lists the labels as text instead. The trigger stays a "Select" link while the field holds records.

```php
use App\Tables\UsersTable;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;

ModalTableSelect::make('collaborators')
    ->label('Collaborators')
    ->multiple()
    ->minItems(1)
    ->maxItems(6)
    ->relationship(titleAttribute: 'name')
    ->pivotData(['role' => 'viewer'])
    ->tableConfiguration(UsersTable::class)
```

`maxItems()` caps the table's selection as well as the value, and `minItems()` sets the fewest the value may hold. The table offers its select-page checkbox and its selection count, but not its "Select all" offer for every matching record: that selects a query rather than a list of records, and a field holds a list. `ignoreRelatedRecords()` leaves the records the form's record already holds out of the table, over a BelongsToMany only, so it offers what to add while what is held stays picked. Without `relationship()`, `getOptionLabelsUsing()` receives the values and returns a map of labels. `minItems()`, `maxItems()` and `getOptionLabelsUsing()` are refused on a picker that holds one record.

### Labels and badges

`getOptionLabelFromRecordUsing()` labels the chosen record and every row the table offers, so a pick reads correctly the moment it is made. `getOptionLabelUsing()` receives the value instead, and `badge()` draws the label in a badge, coloured by `badgeColor()`:

```php
use App\Tables\CategoriesTable;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;

ModalTableSelect::make('category_id')
    ->relationship('category', 'name')
    ->tableConfiguration(CategoriesTable::class)
    ->getOptionLabelFromRecordUsing(fn ($record): string => "{$record->name} ({$record->slug})")
    ->badge()
    ->badgeColor('success')
```

### The action and its slide-over

`selectAction()` hands you the action that opens the slide-over, as Filament's does. Its label, heading, description, submit and cancel labels, width, dismissal settings and sticky header and footer are all honoured, and `slideOver(false)` opens a centred modal instead. A setting the slide-over has nothing to draw with, such as a form, a confirmation or a URL, is refused rather than ignored.

```php
use App\Tables\CategoriesTable;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;

ModalTableSelect::make('category_id')
    ->relationship('category', 'name')
    ->tableConfiguration(CategoriesTable::class)
    ->selectAction(fn (Action $action): Action => $action
        ->label('Choose a category')
        ->modalHeading('Find a category')
        ->modalSubmitActionLabel('Use this category'))
```

### Passing arguments to the table

`tableArguments()` hands values to the configuration, which reads them through `$table->getArguments()` while it runs. A closure may read the form's record. It cannot read the other fields, because the table's own requests carry no form state.

### What the field saves

- A BelongsTo named for its foreign key (`category_id`) rides the record's attributes and is saved with it.
- A BelongsTo named otherwise is associated after the record is saved. A new record whose key something else already set keeps it, as in Filament.
- A HasOne or a MorphOne is re-parented after the record is saved: its current child is released and the picked record claimed, and a MorphOne's type is written with its key.
- A HasOneThrough or a BelongsToThrough is shown and filled but never written, as in Filament.
- Under `multiple()`, a BelongsToMany is synced with its `pivotData()`, a HasMany or a MorphMany is re-parented, and a HasManyThrough is filled and never written, the same lifecycle the [relationship select](#saving-through-the-relationship) saves through.

Only a picker the form offers is written: one that is hidden, disabled or `dehydrated(false)` keeps what the record has. A resource page does this for you. An application page calls `$form->withoutRelationships($validated)` for the record's own attributes and `$form->saveRelationships($record, $validated)` once the record is saved, the same two calls a relationship container needs.

### Where the field can go, and what is not built

The field works on a page form, inside layout containers and inside relationship containers. It is refused in an action's modal, in a repeater item, in a builder block and in an option form, because its table loads on the page's own requests and those redraw neither a modal nor a row. It is refused inside a deferred container or region too, since its table would wait for that follow-up before its own. A relationship picker's name has no dots: it is the relation's foreign key, or any other name when the value is written through the relation. `tableSelect()` is refused, since Oriel has no TableSelect component and its settings, `ignoreRelatedRecords()` among them, are this field's own.

The table's records load when its slide-over first opens, through the page's deferred loading. Its searches, filters, sorts and pages travel with its own parameters and change neither the address bar nor the browser history, as in Filament.

## Deferred capabilities

`createOptionForm()` on a table's `SelectFilter` is deferred, as is `editOptionForm()` and the rest of Filament's `manageOption*` family. Filament's `native()` flag has no equivalent here: Oriel's select has always been a JS listbox (the wire names intent, not mechanism), and in Filament itself `searchable()` or `multiple()` force the JS select regardless of the flag. Option groups and `disableOptionWhen()` are deferred.

### Create, and create another

A `multiple()` select's create modal draws a second submit beside the first. It saves what you typed, keeps the modal open, clears the boxes, and waits for the next one.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Select::make('label_ids')
    ->label('Labels')
    ->options([1 => 'Urgent', 2 => 'Blocked'])
    ->multiple()
    ->createOptionForm([
        TextInput::make('name')->label('Label name')->required(),
    ])
    ->createOptionUrl('/labels')
```

There is no setter for it, in Oriel or in Filament. It appears on any `multiple()` select that has a create form, and on no single-value one. That gate is Filament's and it is not arbitrary: a multi-select APPENDS a created option to what is already chosen, while a single one replaces, so a second create on a single select would silently discard the first.

Your create route is unchanged. Each press is the same POST to the same `createOptionUrl()` with the same body, and the handler cannot tell which button was pressed. What differs is only what the client does with the pair that comes back.

Design rationale: [ADR-0006 Choice fields](../adr/0006-choice-fields.md), [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md), [ADR-0031 Select breadth](../adr/0031-select-breadth.md), [ADR-0046 The created-option channel](../adr/0046-created-option-channel.md), [ADR-0108 The modal table select](../adr/0108-the-modal-table-select.md), and [ADR-0109 The relationship sync](../adr/0109-the-relationship-sync.md).

Related pages: [Forms getting started](../forms/overview.mdx), [Validation](../forms/validation.mdx), [Checkbox](../forms/checkbox.mdx), [Toggle](../forms/toggle.mdx), [Resources](../16-resources.md), [Searching and filtering](../10-tables/03-searching-and-filtering.md).
