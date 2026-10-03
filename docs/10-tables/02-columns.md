# Columns

A column describes one field of a table row. Oriel ships three column types: `TextColumn`, which shows a value as text and can format and decorate it; `IconColumn`, which shows an icon per row; and `ImageColumn`, which shows an image per row. You pass columns to a table through `columns()`, and each one names the row key it reads.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('email')
```

The argument to `make()` is the key the column reads from each row, following Filament where the make argument names the column's attribute. With a query source it is the model attribute; with a records source it is the array key.

## Setting a header label

`label()` sets the text shown in the column header. When you leave it unset the label is derived from the key at serialization using the exact Filament v5 column transform, sentence case with dashes and underscores as spaces (`email_verified_at` renders "Email verified at", `createdAt` renders "Created at"), so the wire always carries a label.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('email')
    ->label('Email address')
```

## Reading a value from a path

A key may address a path rather than a flat attribute. Separate the segments with dots, and the column reads through them.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('data.title')
    ->label('Notification')
```

A path reaches two kinds of thing. The first is a JSON attribute your model casts to an array, which is what makes a table over a payload column possible at all. The second is a loaded relation, so `owner.name` shows the owner's name, provided the relation is eager loaded on the query you handed the table.

A missing path is null, not an error, exactly like any other absent value.

**Label a path column yourself.** The derived label is the path's first segment, so `data.title` headers as "Data". That is Filament's own behaviour rather than an Oriel quirk, and the fix is the same in both: call `label()`.

**Sorting and searching work only over a JSON path.** Mark a path column `sortable()` or `searchable()` and the path compiles to the arrow form your database understands, so `data.title` becomes a `data->title` comparison that SQLite and MySQL both run natively.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('data.title')
    ->label('Notification')
    ->searchable()
    ->sortable()
```

A path over a **relation** sorts and searches too, and needs no declaration to do it. Oriel asks the model whether the head names a relation, and Eloquent answers exactly, so `owner.name` becomes a correlated subquery in the `ORDER BY` and a `whereHas` in the search. Chains of any depth work: `author.company.name` walks both hops.

Two paths are refused, on the render request rather than on the first reader who clicks a header:

- Sorting through a **to-many** relation. An order needs one value per row and a relation with many rows has no answer that is not a guess, so a to-many hop is refused for sort. **Searching one is fine**, because a search asks whether any related row matches, which is exactly what the query says.
- Sorting through a polymorphic **`MorphTo`**, whose related table differs per row, so there is no single table to read.

A path over a relation can be combined with a null order or a fallback chain only through your own base query. The vocabulary in [ordering](01-getting-started.md) composes a portable `CASE` over column names, and a subquery is not a name.

A path column can never carry a [summarizer](07-summaries.md). Summaries compose SQL rather than binding it, and aggregating a JSON-extracted value answers differently on different databases.

## Making a column sortable

`sortable()` lets the reader sort by the column from its header, and it is the whitelist entry that allows that column as a URL sort. A column you do not mark sortable renders a plain header and can never be sorted, even by a hand edited URL.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('name')
    ->label('Name')
    ->sortable()
```

### Sorting or searching a JSON path

A column key may be a dot path (see below), and a path is sortable or searchable only when Oriel can compile it to SQL. That works when the path's head is an attribute the model casts as JSON, which Oriel infers from the cast: `data.title` over `protected $casts = ['data' => 'array']` compiles to `data->title` and reaches the database's own JSON extraction.

The inference cannot see a **class** cast. `AsArrayObject`, `AsCollection`, and any cast an application writes itself are stored on the model as class names, so no list of cast names will ever recognise them, even though the column really is JSON. `jsonPath()` is how you say so:

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('metadata.region')
    ->label('Region')
    ->jsonPath()
    ->sortable()
    ->searchable()
```

`jsonPath()` declares one thing, that the head is a JSON column, and it relaxes nothing else:

- A **relation** path does not need it and refuses it. `owner.name` resolves as a relation on its own, so declaring the head JSON-backed is simply wrong and fails with a message saying to drop the declaration. A relation path and a JSON path do compose, though: `author.meta.title` is one relation hop and then a JSON extraction on the authors table, and it needs `jsonPath()` only if `meta` is behind a class cast.
- **Summarizing** a path stays refused, because a JSON aggregate answers differently on each driver.
- A key with **no path at all** refuses the flag, since there would be nothing to compile.

Every driver Laravel ships supports the arrow form. Another one raises Laravel's own error about JSON operations rather than an Oriel guess made a layer above it.

## Formatting the value

Value formatting turns the raw cell value into the string the column displays. It is a single slot: `date()`, `dateTime()`, `numeric()`, and `formatStateUsing()` all write the same slot, so whichever you call last wins, matching Filament. Formatting is separate from decoration (see below): a badge, a color, or a tooltip never folds into the formatted string, it rides its own place on the wire, so the renderer can style a cell without parsing its text.

`date()` formats the value as a date using a PHP date format string, so a timestamp reads as a plain date. The formatting happens on the server as the table serializes, so the browser receives the finished string.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('published_at')
    ->label('Published')
    ->date('M j, Y')
```

`dateTime()` formats the value as a date and a time, for when the hour matters as well as the day.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('created_at')
    ->label('Registered')
    ->dateTime('M j, Y H:i')
```

`numeric()` formats the value as a number. Pass the number of decimal places you want, and optionally a locale, and the value reads with the grouping and the decimals of that locale.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('balance')
    ->label('Balance')
    ->numeric(2)
```

`formatStateUsing()` formats the value with your own closure instead of a declarative formatter, for a display no built in formatter covers. It receives the raw `state`, the row's own `record` (a model on a query source, an array on a records source), and the `column` itself, resolved once per row as the table serializes. Because `date()`, `dateTime()`, and `numeric()` are built on `formatStateUsing()`, whichever formatter you call most recently on a column wins.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('created_at')
    ->label('Registered')
    ->formatStateUsing(fn ($state) => $state->diffForHumans())
```

Because every formatter, including a closure one, runs on the server, the wire carries the finished display string and the renderer stays a plain display of text. Sorting still orders by the underlying value, since the query sorts the rows before their cells are formatted, so a date column sorts by the real timestamp rather than by the formatted text.

## Decorating a text column

Decoration is display that sits beside the value rather than transforming it. Each decoration accepts either a static value, which applies to every cell in the column, or a closure resolved per row with the same `state`, `record`, and `column` a formatter gets. A static decoration rides the column definition and the cell stays a plain string; a per record closure makes that column's cells carry the resolved decoration alongside the value.

`badge()` renders the value inside a pill, and `color()` colors it. The color names are the shared vocabulary (`primary`, `danger`, `gray`, `success`, `warning`, `info`), the same names an action uses, so a role that maps to a color reads consistently across the app.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('role')
    ->label('Role')
    ->badge()
    ->color(fn ($state) => $state === 'admin' ? 'success' : 'gray')
```

`alignment()` aligns the cell content, with `alignStart()`, `alignCenter()`, and `alignEnd()` as shorthands. Start is the default and is omitted from the wire.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('total')
    ->label('Total')
    ->numeric(2)
    ->alignEnd()
```

`alignment()` also accepts the `Alignment` enum, whose members mirror Filament (`Start`, `Left`, `Center`, `End`, `Right`, `Justify`, `Between`). A bare string and the matching enum case produce the identical wire value, so the enum is a typed convenience and a plain string still works. The renderer applies `start`, `center`, and `end` today; the other members ride the wire for a renderer that maps them. Colors stay plain strings rather than an enum, because a color vocabulary is open and renderer mapped where alignment is a small closed set.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Enums\Alignment;

TextColumn::make('total')
    ->label('Total')
    ->alignment(Alignment::End)
```

`limit()` truncates a long value to a character count with an ellipsis, and `wrap()` lets the content wrap onto more than one line. Truncation is applied in the renderer, so the full value stays on the wire for a tooltip and for honest sorting.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('email')
    ->label('Email')
    ->limit(30)
```

`tooltip()` adds a hover tooltip, shown through the native title attribute. A static string is the same for every row; a closure resolves the tooltip per row, which pairs well with `limit()` to reveal the full value on hover.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('email')
    ->label('Email')
    ->limit(30)
    ->tooltip(fn ($state) => $state)
```

## Displaying rich content

`html()` renders a `TextColumn`'s value as markup instead of as escaped text, which is what a [rich editor](../05-forms/22-rich-editor.md)'s stored HTML needs in order to display as anything other than a wall of visible tags.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('body')
    ->label('Body')
    ->html()
```

The value is sanitized on the server through `Oriel\Oriel\RichContent\RichContentRenderer`, the same renderer and the same trust statement the rich editor's own [Security](../05-forms/22-rich-editor.md#security) section documents in full. The sanitized cell then travels under an `html` key instead of the ordinary `value` key, so the renderer never has to guess which one it is holding; a `TextEntry` carries the identical method for the same reason, documented in [Infolists](../17-infolists.md#displaying-rich-content).

Beside `html()`, `mergeTags()` supplies the values a rich editor's merge tags resolve to, `textColors()` the palette its colour spans resolve against, and `getFileAttachmentUrlUsing()` replaces the URL a private attachment resolves to. The two that take values take each row's record, and a map given as a closure runs only for a row whose content carries a tag; see the rich editor's [Merge tags](../05-forms/22-rich-editor.md#merge-tags) and [Text colours](../05-forms/22-rich-editor.md#text-colours) sections.

`html()` cannot be combined with `limit()`, `words()`, or `badge()`, whichever order they were declared in. Truncating markup at a character or a word count cuts a tag in half rather than shortening prose, and a badge is a scalar chip with no room for a document; both combinations are refused when the table serializes, naming the conflicting call.

## Icon columns

`IconColumn` renders an icon per row. By default it is a boolean column: a truthy value renders a check icon in the success color and a falsy value a cross icon in the danger color, matching Filament's defaults. Every icon cell also carries an accessible label the renderer exposes to a screen reader, so the state is announced rather than conveyed by the icon alone. For a boolean column that label defaults to a localized Yes or No, resolved from the `oriel::tables.boolean_true` and `boolean_false` keys at serialization, so a non-English locale announces the state in its own language.

```php
use Oriel\Oriel\Schema\Columns\IconColumn;

IconColumn::make('subscribed')
    ->label('Subscribed')
```

Override the boolean icons and colors with `trueIcon()`, `falseIcon()`, `trueColor()`, and `falseColor()`. To drive the icon and color from the row state instead of a boolean, pass a closure to `icon()` and `color()`; setting `icon()` switches the column out of boolean mode.

```php
use Oriel\Oriel\Schema\Columns\IconColumn;

IconColumn::make('status')
    ->label('Status')
    ->icon(fn ($state) => $state === 'active' ? 'circle-check' : 'circle-alert')
    ->color(fn ($state) => $state === 'active' ? 'success' : 'warning')
```

### Sizing an icon

`size()` takes one of six steps, `xs`, `sm`, `md`, `lg`, `xl` and `2xl`, as the `IconSize` enum or as its string. `md` is the default and is what an icon draws when you set nothing.

```php
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Enums\IconSize;

IconColumn::make('featured')
    ->label('Featured')
    ->boolean()
    ->size(IconSize::Large)
```

A size outside the six is refused when you set it, naming the value and the six. Filament accepts an unknown string and passes it through as a raw CSS size; Oriel cannot, because the renderer compiles sizes to class literals at authoring time, so accepting one would draw the default and tell you nothing. `IconEntry` takes the same vocabulary.

## Image columns

`ImageColumn` renders an image per row from a source the column reads (a URL or a data URI). `circular()` renders it in a circle and `size()` sets its width and height together, as a CSS length: an integer for pixels (`size(24)`) or a string with a unit (`size('2.5rem')`). An image nobody sizes draws at `2.5rem`, or `2rem` when stacked. A value that is not a length is refused when you set it. **Changed 2026-09-16**: `size()` used to take the tokens `sm`, `md` and `lg`, and drew medium for anything else without saying so, so `size('xs')` and `size('2xl')` both silently drew the same box. The tokens are refused by name now rather than remapped; their exact replacements are `size(24)`, `size(36)` and `size(48)`. `ImageEntry` changed with it. Alternative text is required by design, a deliberate divergence from Filament, which never emits it: the alt defaults to the column label so it is never empty, and `alt()` overrides it with a static string or a per record closure for meaningful text.

```php
use Oriel\Oriel\Schema\Columns\ImageColumn;

ImageColumn::make('avatar')
    ->label('Avatar')
    ->circular()
    ->alt(fn ($record) => $record->name)
```

## Colour columns

`ColorColumn` renders a colour value as a swatch. It is the one column whose whole content is non textual, which makes its accessible name load bearing rather than decorative.

```php
use Oriel\Oriel\Schema\Columns\ColorColumn;

ColorColumn::make('colour')
    ->label('Colour')
    ->alt(fn ($state) => 'Brand colour, '.$state)
    ->copyable()
    ->copyMessage('Copied the colour')
```

Two things here differ from Filament on purpose, and both are corrections rather than additions.

The swatch always has an accessible name. Filament's colour swatch is a bare coloured element with no `aria-label`, no `title`, and no visually hidden text, so assistive technology has nothing to announce. Oriel's cell always carries a name: the colour value by default, or whatever `alt()` resolves, as a static string or a per record closure. `alt()` is the same method name `ImageColumn` uses, because it is the same idea.

The swatch always has a ring. Filament draws none, which means a white swatch is invisible on a light table and a near black one is invisible in dark. The renderer outlines every swatch with the border token so it reads in both modes.

`copyable()` makes the swatch a button that copies the colour value, with `copyMessage()` setting the confirmation. Two consequences worth knowing. The clipboard needs a secure context, so over plain `http` the copy cannot succeed; the renderer reports that rather than doing nothing, because a click that silently fails is worse than one that says why. And a copyable swatch is interactive, so it stops being eligible to carry the table's `recordUrl()` row link, exactly as a column with its own `url()` does; declaring both `copyable()` and `url()` on one column is refused at construction.

## Editable columns

Four column types let a reader change a value without leaving the table: `ToggleColumn`, `CheckboxColumn`, `SelectColumn`, and `TextInputColumn`. All four follow Filament's names. A `TextInputColumn` input is at least 12rem wide, Filament's own floor, so a value is never clipped to the width of its header.

A column of an editable type is **read-only until you give it an endpoint**. `updateStateUsing()` is the only way to make one writable, and a column without it renders an inert control rather than a live one. This is deliberate: the type alone is never a grant of write access.

```php
use Oriel\Oriel\Schema\Columns\CheckboxColumn;
use Oriel\Oriel\Schema\Columns\SelectColumn;
use Oriel\Oriel\Schema\Columns\TextInputColumn;
use Oriel\Oriel\Schema\Columns\ToggleColumn;

ToggleColumn::make('is_featured')
    ->label('Featured')
    ->updateStateUsing('/projects/{key}/cell', 'patch');

CheckboxColumn::make('done')
    ->label('Done')
    ->updateStateUsing('/tasks/{key}/cell', 'patch');

SelectColumn::make('status')
    ->options(['planned' => 'Planned', 'active' => 'Active', 'done' => 'Done'])
    ->selectablePlaceholder(false)
    ->updateStateUsing('/projects/{key}/cell', 'patch')
    ->rules(['required']);

TextInputColumn::make('code')
    ->placeholder('AB-123')
    ->type('number')
    ->updateStateUsing('/projects/{key}/cell', 'patch')
    ->rules(['nullable', 'string', 'max:8']);
```

### Choosing between a toggle and a checkbox

`ToggleColumn` and `CheckboxColumn` are the same capability: the same endpoint, the same instant commit, the same validation, the same disabled state. What differs is what the control announces, and that is the whole reason to choose.

A toggle is a **setting**: a screen reader hears `switch`, and Enter flips it. A checkbox is a **selection**: a screen reader hears `checkbox`, and Enter does nothing, which is what a keyboard user expects there. Pick the one that matches the question the column asks. "Featured" is a setting; "Done" is a selection.

Neither control is a native `<input>` — both are ARIA-emulating buttons — so neither takes part in an enclosing form submission until you name it:

```php
use Oriel\Oriel\Schema\Columns\CheckboxColumn;

CheckboxColumn::make('done')
    ->label('Done')
    ->name('done')
    ->updateStateUsing('/tasks/{key}/cell', 'patch');
```

`name()` renders a hidden native input beside the control, but **only when the cell actually sits inside a `<form>`**, which is the underlying primitive's own rule: a control with nowhere to post has nothing to contribute. It changes nothing about how an edit commits; the commit is still the POST below.

`updateStateUsing()` carries Filament's method name with a different meaning. Filament passes it a closure that runs against a live Livewire component; Oriel has no such component, so the equivalent of "how this state gets updated" is an addressable endpoint. It is the same transform `Action::action()` already makes, one level down. The url may carry `{key}`, substituted per row, though the record key travels in the request body regardless.

### The dispatch contract

A committed edit is the one mutation in Oriel that does **not** navigate. It posts `{key, column, value}` on its own, and the response carries just the one re-serialized cell:

```
200  { "cell": <the column's serialized cell>, "oriel": { "notifications": [...] } }
422  { "message": "...", "errors": { "code": ["..."] }, "oriel": { ... } }
```

Returning the cell rather than a bare acknowledgement is what keeps a decorated column correct. A per-record `tooltip()`, `color()`, or `formatStateUsing()` is produced by a closure that runs on the server, so the client cannot recompute it after an edit; the response carries the recomputed decoration with the new value.

The `oriel` key carries notifications and effects **inline**. A notification normally rides Laravel's session flash and reaches the client on the next Inertia response, but an inline edit produces no such response, so a flashed notification would surface much later on an unrelated page. Returning it inline puts it through the same toaster and the same one-shot dedupe as any other notification.

**What this costs.** Nothing else on the page refreshes. A column derived from the edited value, or an `updated_at`, stays as it was until the next real navigation. That is the trade for not re-running the table's query on every keystroke-sized change; when you need the whole row to move, use a row action, which is an ordinary visit.

### The endpoint is an ordinary web route

Not navigating is not the same as not being Inertia. The edit route is a plain route in your `web` group, and the renderer sends it exactly what an Inertia visit sends: session cookies, `X-Requested-With`, and the CSRF credential (Inertia's HTTP client reads the `XSRF-TOKEN` cookie, URL-decodes it, and sends it as `X-XSRF-TOKEN`). Because the request goes through `http.getClient()`, a host that reconfigures the client, whether with different XSRF names or a custom adapter, reconfigures the cell edit with it.

Two things follow from that, both worth knowing before you debug a 419.

The renderer sends the token regardless of whether the host needs it. Laravel's forgery middleware can satisfy itself from the request's origin instead of the token (a same-origin `Sec-Fetch-Site` short-circuits the check on hosts where that applies), which means an edit can succeed on one deployment through the origin check and fail on another through a missing token, with nothing in the application differing between them. Oriel does not rely on the origin check ever being there, and neither should you: the token is what makes the request valid.

And `http.getClient()` governs more than this one endpoint. ALL THREE of Oriel's non-visit calls ride it: the modal prefill GET, the async select options GET, and this cell edit PATCH. A host that reconfigures Inertia's HTTP client, its XSRF cookie and header names, its adapter, its base URL, its interceptors, reconfigures all three at once. If one of them breaks in a way that smells like transport rather than logic, check the other two before suspecting the feature.

So the endpoint needs nothing special from you. It does **not** need a `csrf-token` meta tag in your layout, and it does not need any renderer-specific host setup.

> **Do not add the route to CSRF's `$except` (or `validateCsrfTokens(except: ...)`).** If an edit ever answers 419, the token is missing or stale; exempting the route makes the symptom disappear by removing the protection, and this is the wrong route to remove it from. It mutates a record from an authenticated session, which is precisely the shape CSRF exists to protect: any page on the internet could then flip your users' switches for them. Fix the credential instead. Check that the session cookie is reaching the request (same origin, not a blocked third-party context) and that the `XSRF-TOKEN` cookie exists on the response that rendered the page.

An expired session (a 419 from the CSRF middleware, or a 401 from an auth middleware) is treated as its own outcome, distinct from a rejected value: the cell rolls back and the reader is told the session expired and to reload, rather than being shown a validation message for a value that was never examined. The string is the `tables.edit_expired` translation.

A 429 is its own outcome too. Your application refused to look at the edit yet, so the cell rolls back and the reader is told to wait rather than told the value was wrong, and nothing retries on its own. Rate limiting the cell route is your decision, since it is your route; what is guaranteed is what the cell does when your limiter says no. This is the same contract the [modal prefill fetch](../14-modals-and-effects.md) and the [async options fetch](../05-forms/04-select.md) follow, described once in [Notifications](../07-notifications.md).

### Commit and revert

A toggle and a select commit the moment they change. A text input commits **on blur and on Enter**, with no debounce, which is exactly what Filament does (its input is bound with Alpine's `x-model.lazy`, so its state only moves on the native change event). Pressing **Escape** abandons an uncommitted edit and restores the previous value.

The update is optimistic: the cell shows the new value immediately. If the server rejects it, the cell returns to its previous value and a toast explains why. Two quick edits to the same cell settle on the second, whichever response arrives first.

Filament surfaces a failed edit differently: it shows no toast, hangs the message off a tooltip beside the field, and leaves the rejected value in place. Oriel cannot show the message beside the field yet, because per-cell error routing is not built; and having chosen not to, leaving a rejected value in the cell as though it had been accepted would read as success. So the cell reverts and the toast speaks.

### The security doctrine

**The wire is never the authority on what may be written.** A client sends a column name and a value; the server decides whether either is acceptable, reading its own declarations rather than the request.

`Table::validateEdit()` does that work, and your handler calls it before writing anything:

```php
$table = ProjectResource::getTable();

try {
    $value = $table->validateEdit($column, $request->input('value'), $project);
} catch (ValidationException $exception) {
    return response()->json(['errors' => $exception->errors()], 422);
}

$project->forceFill([$column => $value])->save();

$table->completeEdit($column, $value, $project);
```

`completeEdit()` is the other half of the pair, and the section on [running code around the write](#running-code-around-the-write) below is what it is for. Call it once the save has happened and before you build the response, with the same column name and record you validated and the value validation returned. It is safe to call on a table whose columns declare no hooks, and calling it unconditionally is the point: whether a column has one is the table's business, not the handler's, so adding one later should not also mean remembering to edit this controller.

The **record is required**, and it is the record you are about to write to. A `SelectColumn` may declare its options per row (below), and the whitelist is then that declaration re-run against this record, so a value another row was offered is refused here. Passing an explicit `null` is allowed for a table whose editable columns all declare table-wide options; a per-row column reached with `null` raises, because quietly falling back to a wider whitelist is the failure this signature exists to prevent.

It refuses, in order:

1. a column name the table never declared;
2. a declared column the author never made editable (both refusals look identical to a caller, because both mean "you may not write this");
3. for a `SelectColumn`, a value outside the options declared **for that row**, checked before any rule runs so a forged value cannot pass through a permissive rule set;
4. anything the column's own rules reject.

The record's existence and **who may write at all** stay yours. The package routes nothing and authorizes nothing; authorization is not a framework decision.

### Validation rules

`rules()`, `validationMessages()`, and `validationAttribute()` work as they do in Filament. They **never reach the wire**: they are resolved and enforced server side, and a failure comes back through the standard Laravel error bag keyed by the column name.

This is a deliberate exception to the rule that [validation](../05-forms/07-validation.md) lives in the application's FormRequest. That rule was written for forms, where a field has no endpoint of its own to enforce anything against; an editable column does. Note the asymmetry it creates: a table column may declare its rules, a form field may not. What has **not** changed is that the client is never the authority — only where a table's rules may be *declared* moved, not where they are *enforced*.

### Running code around the write

`beforeStateUpdated()` and `afterStateUpdated()` run your own code either side of the write, and they follow Filament's names and Filament's authoring surface. Each takes one closure, receiving `$state` (the value being written), `$record` (the row) and `$column` (the builder). A second call replaces the first rather than adding to it, and passing `null` clears the hook.

```php
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Schema\Columns\SelectColumn;

SelectColumn::make('status')
    ->options(['active' => 'Active', 'done' => 'Done'])
    ->updateStateUsing('/projects/{key}/cell', 'patch')
    ->beforeStateUpdated(function ($state, $record) {
        if ($state === 'done' && $record->tasks()->where('done', false)->exists()) {
            throw ValidationException::withMessages(['status' => ['Finish the remaining tasks first.']]);
        }
    })
    ->afterStateUpdated(function ($state, $record) {
        if ($state === 'done') {
            $record->forceFill(['archived_at' => now()])->save();
        }
    });
```

These live on the column rather than in your handler for the same reason `rules()` does. One handler serves every editable column on a table, so per-column logic written there becomes a `match ($column)` that restates a declaration the builder already holds. (That is what makes these different from Filament's action lifecycle hooks, which Oriel does not offer at all. See [running code before and after the operation](../06-actions.md), where the handler *is* that one action, so its before and after really are just earlier and later lines in a route you already write.)

Neither hook reaches the wire. They are server-side declarations, so a client can neither see one nor cause one to be skipped.

#### Refusing a write from the before-hook

The before-hook runs at the tail of `validateEdit()`, after every refusal that method already makes, so it can trust what it is handed: the column is declared and editable, and a select value is one this row was offered. Throwing a `ValidationException` from it refuses the whole write, and because it leaves through the same place a failed rule does, the `catch` your handler already has turns it into the same 422 the cell already renders. The reader gets a toast and the cell reverts, with nothing extra to wire up.

Use it for a rule the column's own `rules()` cannot express, which in practice means anything depending on more than the submitted value. The example above is the shape: whether a project may be marked done depends on its tasks, so neither a per-row option list nor a validation rule can decide it.

This is one of two places Oriel goes past Filament here. Filament's before-hook cannot refuse anything, because it calls the hook as a bare statement and discards whatever comes back, and an exception thrown there escapes its own error handling rather than reaching the reader as a message.

> **The record still holds the previous value inside the before-hook**, which is where you read it if you need it. Neither hook is handed an old value, matching Filament, and the before-hook does not need one because it runs before you write.

#### What the after-hook guarantees, and what it does not

`completeEdit()` calls the after-hook, so it runs at the moment your handler says the save has happened. `$record` reaches it as written, so the previous value is gone by then. Capture it in the before-hook if you need it on both sides.

Oriel catches nothing around it. If your hook throws, the exception reaches your handler with the write already committed, because there is no transaction to undo and Oriel will not wrap a write it did not perform. Filament behaves the same way, for the same reason.

> **Know the cost before you put something fragile in an after-hook.** The cell rolls back optimistically on any response that is not a success, so a hook that throws leaves the reader looking at the old value while the row holds the new one. If the work can fail, and that failure should not read as a rejected edit, catch it yourself or queue it rather than letting it decide the response.

The example shows the more ordinary caveat too. The response carries only the edited cell, so a hook that writes a **different** column changes something the reader sees on the next render rather than immediately. That is the staleness described under [the dispatch contract](#the-dispatch-contract), not a separate rule.

A hook on a column with no `updateStateUsing()` endpoint is **refused** when the table serializes, in either chaining order. Nothing but the edit path ever calls one, and only an endpoint opens that path, so such a hook could never fire, and Oriel says so rather than accepting it silently.

### Options that belong to one row

A `SelectColumn`'s options can be **table-wide** or **per row**, and the shape of what you pass decides which:

```php
use Oriel\Oriel\Schema\Columns\SelectColumn;

// Table-wide: one list, serialized once, every row offers it.
SelectColumn::make('status')
    ->options(['planned' => 'Planned', 'active' => 'Active', 'done' => 'Done'])
    ->updateStateUsing('/projects/{key}/cell', 'patch');

// Per row: resolved once per cell, with that row's record.
SelectColumn::make('status')
    ->options(fn ($record) => match ($record->status) {
        'planned' => ['planned' => 'Planned', 'active' => 'Active'],
        'active' => ['active' => 'Active', 'done' => 'Done'],
        default => ['done' => 'Done'],
    })
    ->updateStateUsing('/projects/{key}/cell', 'patch');
```

A closure is per row. That is Filament's rule too, and it is the same split `url()` already makes on any column: a static string is column-wide, a closure is per record.

The closure receives the **record**, and deliberately not the submitted value. A closure that keyed its options off the value being written could approve whatever it was given, which would make the check below decorative; read what you need off the record instead.

**Why this matters beyond presentation.** `validateEdit()` re-runs the same closure against the record being written to, so the options a row offers are exactly the options it accepts. A value that is a perfectly real option of the column, but belongs to a different row, is refused. Nothing the client saw is consulted.

A per-row list may be **empty** for a row that has nothing to offer; the cell says so. A table-wide list may not, because a column with no options at all is a column that cannot be edited, and that is refused at serialization.

### Fetching a row's options instead of embedding them

Embedding a per-row list costs payload for every row. `optionsUrl()` moves it to a request the cell makes when it is first opened:

```php
use Oriel\Oriel\Schema\Columns\SelectColumn;

SelectColumn::make('reviewer_id')
    ->label('Reviewer')
    ->options(fn ($record) => User::query()
        ->whereKeyNot($record->owner_id)
        ->pluck('name', 'id')
        ->all())
    ->optionsUrl('/projects/{key}/reviewer-options')
    ->getOptionLabelUsing(fn ($record) => $record->reviewer?->name)
    ->placeholder('Unassigned')
    ->updateStateUsing('/projects/{key}/cell', 'patch');
```

The route is yours, and it is one line, because the column's own declaration is what answers it:

```php
Route::get('projects/{project}/reviewer-options', function (Request $request, Project $project) {
    return ProjectResource::getTable()->editOptions('reviewer_id', $project, (string) $request->query('search', ''));
});
```

That is the whole point of the arrangement: the list a reader is offered and the list the server will accept come out of one closure, so they cannot drift apart. `editOptions()` filters on the label, case-insensitively, when a search term is given.

The cell fetches `GET {url}?search=` once per open, and re-opening does not ask again. Nothing is fetched on mount: `getOptionLabelUsing()` supplies the label for the value the row already holds, so a table of these renders with no requests at all. Without it the label falls back to resolving the row's whole list, which is what the fetch was avoiding.

Three shapes are refused rather than shipped broken, each naming its fix:

- `optionsUrl()` with no `options()` behind it. The server would have nothing to re-derive the accepted set from, and the answer to a url the server cannot re-resolve is to refuse the url, not to drop the check.
- `optionsUrl()` over a table-wide array. That list already ships once for the whole table, so fetching it per row costs a request and saves nothing.
- `optionsUrl()` without `{key}`. Every row would ask for the same options.

### Letting a reader search a cell's options

A list long enough to scroll is a list worth typing into. `searchableOptions()` swaps the cell's listbox for a combobox with a filter input, under Filament v5's own name:

```php
use Oriel\Oriel\Schema\Columns\SelectColumn;

SelectColumn::make('reviewer_id')
    ->label('Reviewer')
    ->options(fn ($record) => User::query()
        ->whereKeyNot($record->owner_id)
        ->pluck('name', 'id')
        ->all())
    ->optionsUrl('/projects/{key}/reviewer-options')
    ->getOptionLabelUsing(fn ($record) => $record->reviewer?->name)
    ->searchableOptions()
    ->updateStateUsing('/projects/{key}/cell', 'patch');
```

The name carries the `Options` suffix because a column already has `searchable()`, which puts the column into the table's own search. The two are independent, and a column may declare both.

**Where the search runs is decided by the option source, not by a second setter.** A column with `optionsUrl()` sends the term to that route, which answers it through `editOptions()` exactly as it answers an unsearched open, so the list a reader is offered is still the list the server will accept. A column whose options are already in the client (a table-wide array, or a per-row list riding the cell) is filtered in the client, with no request at all.

The debounce is v5's own 1000ms and `optionsSearchDebounce()` changes it:

```php
use Oriel\Oriel\Schema\Columns\SelectColumn;

SelectColumn::make('reviewer_id')
    ->options(['1' => 'Ada Lovelace'])
    ->searchableOptions()
    ->optionsSearchDebounce(250)
    ->updateStateUsing('/projects/{key}/cell', 'patch');
```

Declaring a debounce without `searchableOptions()` is refused, because there is no term to debounce.

**What a searchable cell shows when its list is empty** is two different sentences, because they are two different facts. A row that offers nothing says so; a term that matched nothing says that instead. Either way the cell still offers to clear the value, when `selectablePlaceholder()` allows it, since emptying a value is not a search result.

A searchable cell names the value it holds while nobody is typing in it, so a table of them reads the same as a table of plain ones. Opening it clears the text and browses everything the row offers; closing it puts the value back.

### Creating an option from a cell

A cell can also add to its own list, using the same names the [form select](../05-forms/04-select.md) uses:

```php
use Oriel\Oriel\Schema\Columns\SelectColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

SelectColumn::make('reviewer_id')
    ->options(fn ($record) => User::query()->whereKeyNot($record->owner_id)->pluck('name', 'id')->all())
    ->createOptionForm([
        TextInput::make('name')->label('Name')->required(),
        TextInput::make('email')->label('Email')->required(),
    ])
    ->createOptionUrl('/projects/{key}/reviewers')
    ->createOptionModalHeading('New reviewer')
    ->updateStateUsing('/projects/{key}/cell', 'patch');
```

Filament has no equivalent here: its `SelectColumn` cannot create. The route is the ordinary [create-option route](../05-forms/04-select.md) unchanged, validating, creating, flashing `CreatedOption::make($value, $label)` and redirecting back; the url may carry `{key}`, so a create can be scoped to the row it happened in.

The created option joins the cell's list and is then **committed through the cell's own edit endpoint**, which means the per-row whitelist still governs it. If your route creates something the column would not have offered that row, the commit is refused and the cell rolls back, rather than showing a value that was never saved.

### Disabling options

`disableOptionWhen()` greys an option out, under Filament's name and with its `$value` and `$label`, plus the row's `$record`:

```php
use Oriel\Oriel\Schema\Columns\SelectColumn;

SelectColumn::make('status')
    ->options(['planned' => 'Planned', 'active' => 'Active', 'done' => 'Done'])
    ->disableOptionWhen(fn (string $value, $record) => $value === 'done' && $record->tasks()->where('done', false)->exists())
    ->updateStateUsing('/projects/{key}/cell', 'patch');
```

A disabled option is still listed, so a row that already holds it still names it, but it cannot be picked, and **`validateEdit()` refuses writing it**, exactly as it refuses a value the column never offered. A second call replaces the condition; pass `merge: true` to add to it. A closure condition can read the row, so it makes the list per row, as a closure `options()` source does.

### Remembering a per-row list

`rememberOptions()` resolves the option source once and reuses it for every row and for the whitelist, which is Filament's cache on the column instance. Use it for a closure that builds a lookup per request without reading the record:

```php
use Oriel\Oriel\Schema\Columns\SelectColumn;

SelectColumn::make('reviewer_id')
    ->options(fn () => User::query()->orderBy('name')->pluck('name', 'id')->all())
    ->rememberOptions()
    ->updateStateUsing('/projects/{key}/cell', 'patch');
```

> **The cost is staleness, and it is Filament's.** A remembered closure that does read the record shows every row the first record's list. `validateEdit()` does not inherit that: it resolves a closure for the row being written, so one row can never write another's options. Disable conditions are still evaluated for each row.

### The control and its dropdown

Four presentation setters follow Filament's names:

```php
use Oriel\Oriel\Schema\Columns\SelectColumn;

SelectColumn::make('priority')
    ->options(['low' => 'Low', 'high' => 'High'])
    ->native()
    ->updateStateUsing('/projects/{key}/cell', 'patch');

SelectColumn::make('reviewer_id')
    ->options(fn ($record) => User::query()->whereKeyNot($record->owner_id)->pluck('name', 'id')->all())
    ->position('top')
    ->wrapOptionLabels(false)
    ->optionsLimit(20)
    ->updateStateUsing('/projects/{key}/cell', 'patch');
```

- `native()` draws the browser's own `<select>`. Filament defaults it on; Oriel keeps its listbox as the default, so you opt in. `searchableOptions()` wins over it, as in Filament, since a native select has no filter input. A native select is refused beside `optionsUrl()` (it has no open to fetch on), `position()` or `wrapOptionLabels(false)` (the browser draws and places its own list).
- `position()` opens the dropdown on the `top` or the `bottom`, and stops it flipping to wherever there is room. Anything else is refused.
- `wrapOptionLabels(false)` keeps a long label on one line, truncated. Wrapping is the default.
- `optionsLimit()` caps how many options the cell draws at once, and what the options route answers. It never caps what a write may choose.

### Messages

The words a cell's list shows in its own states default to the table's translations. Four of Filament's strings override them for one column:

```php
use Oriel\Oriel\Schema\Columns\SelectColumn;

SelectColumn::make('reviewer_id')
    ->options(fn ($record) => User::query()->whereKeyNot($record->owner_id)->pluck('name', 'id')->all())
    ->optionsUrl('/projects/{key}/reviewer-options')
    ->searchableOptions()
    ->optionsLoadingMessage('Fetching people…')
    ->noOptionsMessage('Nobody to pick')
    ->noOptionsSearchResultsMessage('Nobody matches')
    ->optionsSearchingMessage('Looking…')
    ->updateStateUsing('/projects/{key}/cell', 'patch');
```

Each is refused on a column whose cell never reaches its state: loading and searching need `optionsUrl()`, searching and no results need `searchableOptions()`, and no options needs a list that can be empty. They take plain strings; Filament also takes `Htmlable`, which would put unsanitized markup on the wire. Filament's fifth, `optionsSearchPrompt()`, is not offered, because opening a cell fetches its first page rather than waiting for a term, so there is no prompt to show. Without `optionsSearchingMessage()` a search in flight shows the loading word.

### Options from a relationship

`optionsRelationship()` takes the options from a `BelongsTo` on the table's model, keyed by the related record's key, so the value a cell writes is the row's own foreign key:

```php
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Schema\Columns\SelectColumn;

SelectColumn::make('owner_id')
    ->optionsRelationship('owner', 'name', fn (Builder $query) => $query->where('active', true))
    ->updateStateUsing('/projects/{key}/cell', 'patch');
```

The third argument scopes the related query, and that one query decides everything: what is listed, what a search matches, the label a held value shows, and **what a write may choose**. `validateEdit()` looks the submitted key up in the scoped query, so a real record outside the scope is refused like a forged one, and it returns that record's own key, so your rules, hooks and write see the stored type rather than the string the client posted. The scope is grouped, and so is the relation's own definition, so an `orWhere` in either cannot widen the set. It receives `$query` and `$search`, never the row, because the related set is table-wide.

`getOptionLabelFromRecordUsing()` labels each related record where a title attribute cannot; its `$record` is the related record. The relation must be a `BelongsTo` whose foreign key is the column, and the table must be fed by `query()`.

A searchable relationship column is served by the options route unless it preloads, as in Filament:

```php
use Oriel\Oriel\Schema\Columns\SelectColumn;

SelectColumn::make('owner_id')
    ->optionsRelationship('owner', 'name')
    ->searchableOptions()
    ->optionsUrl('/projects/owner-options')
    ->updateStateUsing('/projects/{key}/cell', 'patch');
```

The route is the same one line, and its url needs no `{key}`, because the related set does not depend on the row:

```php
Route::get('projects/owner-options', function (Request $request) {
    return ProjectResource::getTable()->editOptions('owner_id', null, (string) $request->query('search', ''));
});
```

`editOptions()` searches the title attribute in SQL (or the columns `searchableOptions(['name', 'email'])` names, where a dot traverses a relation), the term escaped so a `%` matches itself, and caps the answer at `optionsLimit()`, Filament's 50 when undeclared. `preloadOptions()` embeds the list instead, capped the same way. A relationship column that is not searchable embeds its whole list, uncapped, because nothing else could reach the rest. `forceOptionsSearchCaseInsensitive()` compares lowered text in that search, and left unset follows Filament: forced on PostgreSQL, off elsewhere. The held value's label comes from the row's loaded relation when it is eager loaded, otherwise from one scoped query per row, so eager load the relation through the table's query for a long page.

Refused rather than shipped broken: `options()` beside `optionsRelationship()`, a searchable relationship column with neither `optionsUrl()` nor `preloadOptions()`, `preloadOptions()` beside `optionsUrl()`, and `preloadOptions()` or `forceOptionsSearchCaseInsensitive()` on a column with no relationship search to affect.

Not offered, each for a reason: `getOptionsSearchResultsUsing()` (your options route already returns whatever it likes), `searchOptionLabels()` and `searchOptionValues()` (controls with nothing to switch), `allowOptionsHtml()` (unsanitized markup in a label), and `transformOptionsForJsUsing()` (it shapes Filament's own client payload, which Oriel does not have).

## Counting and aggregating a relationship

A column can show a number derived from a related table: how many rows there are, whether any exist, or the average, largest, smallest or total of one of their fields. Declare it on the column and the table folds it into its own query.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('missions_count')
    ->label('Missions')
    ->counts('missions')
```

**The column's key must be the name the database writes the answer to**, because that is where the value arrives. Laravel derives it from the relationship and the aggregate: `missions` counted is `missions_count`, checked for existence is `missions_exists`, and averaged over `hours` is `missions_avg_hours`. The same pattern gives `_max_`, `_min_` and `_sum_`. Name the column anything else and Oriel refuses at build time and tells you the key to use, rather than rendering an empty cell forever.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('missions_exists')->exists('missions');
TextColumn::make('missions_avg_hours')->avg('missions', 'hours');
TextColumn::make('missions_max_hours')->max('missions', 'hours');
TextColumn::make('missions_min_hours')->min('missions', 'hours');
TextColumn::make('missions_sum_hours')->sum('missions', 'hours');
```

Narrow the related rows before aggregating by passing an array whose key is the relationship and whose value scopes the query.

```php
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('missions_count')
    ->label('Flown')
    ->counts([
        'missions' => fn (Builder $query): Builder => $query->where('flown', true),
    ])
```

An aggregate column is an ordinary column once the query has run, so it sorts and summarizes like any other:

```php
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('missions_count')
    ->counts('missions')
    ->sortable()
    ->summarize(Sum::make())
```

Two limits are worth knowing. `searchable()` over an aggregate column does not work, because the database cannot match against a column it is still computing. And a column your own `hidden()` condition took away this request costs nothing, since the aggregate is never added to the query; a column the reader put away in their [column manager](06-column-manager.md) is still computed, because that choice lives in their browser and the server never sees it.

## Hiding a column yourself

`hidden()` takes a column out of the table for this request, and `visible()` is its inverse. Pass a closure to decide per request, from whatever the request can tell you.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('cost')
    ->label('Cost')
    ->visible(fn (): bool => request()->user()?->isAdmin() ?? false)
```

This is a different question from `toggleable()`, which is the reader's own column manager. A toggleable column is on the page with a switch the reader can flip back; a hidden one is not there at all. It is not on the wire, it has no header, it cannot be searched or sorted or summarized, and nothing the reader sends can bring it back. Use `hidden()` when the column is not theirs to see, and `toggleable()` when it is theirs to put away.

Both conditions resolve once per request, with no record in hand, because a column is declared once for the whole table. A condition that varies by row is a different thing and belongs on the value rather than on the column.

## Grouping columns under a heading

`ColumnGroup` puts one heading over several columns, in a header row of its own above theirs. Hand it to `columns()` beside ordinary columns, in the place the group should sit.

```php
use Oriel\Oriel\Schema\Columns\ColumnGroup;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('orders')
    ->columns([
        TextColumn::make('customer')->label('Customer'),
        ColumnGroup::make('Amounts', [
            TextColumn::make('net')->label('Net')->sortable(),
            TextColumn::make('tax')->label('Tax'),
        ]),
        ColumnGroup::make('Delivery', [
            TextColumn::make('city')->label('City'),
            TextColumn::make('country')->label('Country'),
        ]),
    ])
    ->records([
        ['_key' => '1', 'customer' => 'Ada Lovelace', 'net' => 120, 'tax' => 24, 'city' => 'London', 'country' => 'UK'],
    ])
```

The members are ordinary columns in every other respect. They sort, search, summarize, toggle and export exactly as they would outside a group, and the heading above them is drawn from whichever of them are on the screen: a member the reader toggles off in the [column manager](06-column-manager.md), or one the screen takes off with `hiddenFrom()` or `visibleFrom()` ([responsive tables](15-responsive-tables.md)), narrows the heading by one column, and a group with no member left on the screen draws no heading at all. A member your own `hidden()` condition took away leaves the group the same way.

The heading takes its own presentation. `alignment()` (with `alignStart()`, `alignCenter()` and `alignEnd()`) places the label over its columns, `wrapHeader()` lets a long label wrap, `hiddenFrom()` and `visibleFrom()` take the whole group off a screen size together, and `extraHeaderAttributes()` puts attributes on the heading cell verbatim, under the same rules as every other [attribute bag](../22-extra-attributes.md). The label can be a closure, and `translateLabel()` passes it through Laravel's translator.

```php
use Oriel\Oriel\Schema\Columns\ColumnGroup;
use Oriel\Oriel\Schema\Columns\TextColumn;

ColumnGroup::make('Delivery address', [
    TextColumn::make('city')->label('City'),
    TextColumn::make('country')->label('Country'),
])
    ->alignCenter()
    ->wrapHeader()
    ->visibleFrom('md')
    ->extraHeaderAttributes(['data-group' => 'delivery'])
```

With `reorderableColumns()` on, a reader can reorder the members of a group among themselves, can move an ungrouped column past a whole group, and can move a whole group as one block with the grip on its heading, but cannot carry a member out of its group or move a column into one, since the heading spans one unbroken run. A column that is hidden at the moment, by the reader or by the screen, never blocks a move: a hidden member travels with its group, and a hidden column beside a group stays outside it. A press the run refuses leaves the column where it was and announces that position again. Because the heading spans one run, a reorderable table also refuses a group whose members are partly `fixed()`, counting only the members your own `hidden()` condition leaves on the table; on a table that does not reorder, `fixed()` does nothing and is not checked.

A group heads columns in a header row, so it cannot sit beside [layout columns](08-layout-columns.md), which draw no header row, and a table refuses the combination. A stacked table below the small breakpoint draws no header rows at all, the group row included. On the wire the leaf `columns` list is unchanged, and the groups travel beside it in a `columnGroups` prop that names each group's members by key.

## Sizing a column and its header

`width()` sets the column's width. The value is passed through verbatim as a CSS length on the header cell, so any unit works, and the rest of the table's columns share what is left.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('reference')
    ->label('Reference')
    ->width('12rem')
```

`wrapHeader()` lets a long header label wrap onto more than one line. Headers stay on one line by default, and this is the opt out. It is separate from `wrap()`, which is the same opt out for the cell values below, so a column can wrap its header without wrapping its data or the other way round.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('verified_at')
    ->label('Email address verified at')
    ->wrapHeader()
```

`headerTooltip()` explains the column itself on hover, where `tooltip()` explains the value in a cell. Use it where a short header needs a longer definition behind it.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('mrr')
    ->label('MRR')
    ->headerTooltip('Monthly recurring revenue, net of discounts')
```

## Aligning a cell on the vertical axis

`verticalAlignment()` decides where a cell's content sits when the row is taller than the content, with `verticallyAlignStart()`, `verticallyAlignCenter()`, and `verticallyAlignEnd()` as shorthands. Center is the default and is omitted from the wire. It is worth setting on a table whose rows vary in height, where a short value floating in the middle of a tall row reads as belonging to neither neighbour.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('created_at')
    ->label('Created')
    ->verticallyAlignStart()
```

## Making a cell unclickable

`disabledClick()` takes the click away from a column's cells. It removes both the column's own `url()` or `action()` and the table's `recordUrl()` row link, so the cell renders as plain content while every other column in the row keeps its link. Use it on a column whose content should be read rather than followed, such as a status or a computed total.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('balance')
    ->label('Balance')
    ->disabledClick()
```

Because a table's row link lands on the first column that is safe to wrap in a link, disabling the click on that column moves the link to the next one rather than leaving the row unlinkable.

## Per-cell links and actions

Any column's cell can be a link or a trigger. A column may have one or the other, never both; setting both raises at construction rather than silently dropping one.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;

TextColumn::make('owner_id')
    ->formatStateUsing(fn ($state, $record) => $record->owner?->name ?? '—')
    ->url(fn ($record) => $record->owner ? "/users/{$record->owner->id}" : null);

TextColumn::make('archived_at')
    ->label('Archive')
    ->formatStateUsing(fn ($state) => $state === null ? 'Archive' : 'Archived')
    ->action(
        Action::make('Archive this project')
            ->action('/projects/{key}/archive')
            ->color('danger')
            ->requiresConfirmation(),
    );
```

`url()` takes a string or a per-record closure, plus an optional second argument to open in a new tab. A closure that resolves to `null` for a row leaves that one cell unlinked.

`action()` takes a whole [Action](../06-actions.md), so a cell action gets confirmation dialogs and modal forms for free. The cell shows its own value, not the action's label; the label becomes the button's accessible name, since a date or a count is rarely a usable name for a control. The cell renders a real `<button>`, so keyboard activation and the announced role come from the browser. A cell action is an ordinary visit, unlike an inline edit.

### Anchor precedence

When the table also has a [`recordUrl()`](04-row-actions.md), two links want the same cell. The rule:

**An explicit cell `url()` wins for its column, and the row link moves to the next eligible column.** A column is eligible when nothing about it is interactive: not editable, no `url()` of its own, no `action()`. If no eligible column remains, the table renders no row anchor at all, and clicking elsewhere in the row still navigates.

A non-text display column is still eligible. An image inside a link is valid and useful; only interactive content nests illegally.

This differs from Filament, which renders both anchors and produces nested `<a>` elements that HTML forbids. Oriel makes that combination impossible to express rather than working around it afterwards.

## Icon names and the Heroicon divergence

An icon, whether a boolean default or an `icon()` result, travels on the wire as a lucide icon name, for example `circle-check` or `circle-x`. The renderer resolves the name through a curated registry of lucide components and renders nothing (with a development warning) for a name it does not know, so an unknown icon degrades rather than breaks. A host renderer registers its own names to extend the set.

This is a deliberate divergence from Filament, whose first party icon set is Heroicons, resolved through its own icon registry. Heroicons ships an outline and a solid variant of each icon; lucide ships a single stroke style, so the nearest lucide name is used (`circle-check` and `circle-x` for the boolean defaults) and the outline and solid distinction does not carry across. Any icon name you pass is a lucide name, not a Heroicon one.

## Notes

Design rationale: [ADR-0011 Tables](../adr/0011-tables.md), [ADR-0017 Serialization-time closures](../adr/0017-serialization-time-closures.md), [ADR-0024 Column display breadth](../adr/0024-column-display-breadth.md), and [ADR-0033 Editable columns and cell links](../adr/0033-editable-columns-and-cell-links.md).

A reader can be given control over which columns show and in what order through the [column manager](06-column-manager.md), which layers the table's `reorderableColumns()` and the per column `toggleable()`, `toggledHiddenByDefault()`, and `fixed()` on top of the definitions here.

Related pages: [Tables getting started](01-getting-started.md), [Column manager](06-column-manager.md), [Rendering schemas](../03-rendering-schemas.md), [Closures](../13-closures.md).
