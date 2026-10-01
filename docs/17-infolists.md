# Infolists

An infolist shows one record, read only. Where a table renders many records as rows, an infolist renders a single record as a list of labelled values.

## An entry is a column outside a table

That is the whole idea, and it is worth saying plainly because it explains almost every design decision below.

Everything a `TextColumn` does to turn a raw attribute into something a person can read (resolving a dot path, running `formatStateUsing`, applying a badge or a colour or an icon, deciding whether the value ships as a plain scalar or a structured payload) is display work. None of it has anything to do with tables. What makes a column a column is the other half: sorting, searching, toggling from the column manager, pinning, summarising, inline editing.

Oriel splits those two halves. The display half lives in shared traits under `Schema\Concerns\Display` that both a `Column` and an `Entry` use. There is exactly one implementation of each display behaviour, so a fix to how a badge serializes reaches tables and infolists together.

This is a deliberate divergence from Filament, and in Oriel's favour. Filament v5 shares only its package-agnostic traits between the two families and duplicates the rest: `HasColor`, `HasIcon`, `CanFormatState`, `HasTooltip`, `CanOpenUrl`, `HasLabel`, and `HasName` each exist twice, once under `Infolists` and once under `Tables`.

An entry inherits none of the table-only surface. There is no `sortable()`, no `searchable()`, no `toggleable()`, no `fixed()`, no summarizer, and no inline editing on an entry, because there is no table to sort and no row to edit in place.

## The record

An entry reads its value from a record, and the record arrives through an explicit container.

```php
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Entries\TextEntry;

$infolist = Infolist::make()
    ->record(['name' => 'Ada Lovelace', 'role' => 'Engineer'])
    ->schema([
        TextEntry::make('name'),
        TextEntry::make('role'),
    ]);
```

The record may be an Eloquent model or a plain array, the same two shapes a table's data sources already take.

Because the container carries the record rather than the page, an infolist works anywhere: on a resource view page, on a plain `Page`, or nested inside any layout container. Nothing about it depends on being inside a Resource.

`record()` and `schema()` may be called in either order. The container hands the record to every descendant entry, however deeply nested, so an entry inside a `Grid` inside a `Section` still resolves.

### A missing record is loud

An entry that serializes with no record in scope throws, and the message names the entry:

> The entry "name" has no record to resolve against.

This is deliberate. Resolving `null` instead would render a page of blank values, which looks like a data problem and is actually a wiring problem, and telling those two apart at a glance is expensive.

## Nothing leaks

An entry serializes a **resolved** value. The record never crosses the wire, and neither does the attribute name, because the value has already been resolved and no renderer needs it.

The consequence is a property worth stating on its own: **an infolist ships exactly what its entries display and nothing else.** An attribute that no entry names cannot appear in the envelope, no matter what is on the model. A `password_hash`, an internal flag, a soft-deleted timestamp: if no entry names it, it is not in the payload.

This is the same guarantee tables already give, reached from the other direction. A table row is a whitelist of declared column keys; an infolist is a whitelist of declared entries. It is pinned by a test rather than left to hold by accident.

## The entries

### TextEntry

The workhorse. It carries the same display surface `TextColumn` does, because it is literally the same code.

```php
use Oriel\Oriel\Schema\Entries\TextEntry;

TextEntry::make('status')->badge()->color('success');
```

`date()`, `dateTime()`, and `numeric()` are sugar over the single `formatStateUsing()` slot, and the most recently called one wins, exactly as in a table.

```php
use Oriel\Oriel\Schema\Entries\TextEntry;

TextEntry::make('published_at')->dateTime();
```

A closure receives `state`, `record`, and `entry`. The first two are named identically to a column's, which is what lets a display closure move between the two families unchanged.

```php
use Oriel\Oriel\Schema\Entries\TextEntry;

TextEntry::make('budget')->formatStateUsing(fn (mixed $state): string => '$'.$state);
```

A dot path reaches into a relation or a cast array:

```php
use Oriel\Oriel\Schema\Entries\TextEntry;

TextEntry::make('owner.name')->label('Owner');
```

### Displaying rich content

`html()` renders an entry's value as markup instead of as escaped text, which is what a [rich editor](05-forms/22-rich-editor.md)'s stored HTML needs in order to display as anything other than a wall of visible tags.

```php
use Oriel\Oriel\Schema\Entries\TextEntry;

TextEntry::make('body')
    ->label('Body')
    ->html()
```

The value is sanitized on the server through `Oriel\Oriel\RichContent\RichContentRenderer`, the same renderer and the same trust statement the rich editor's own [Security](05-forms/22-rich-editor.md#security) section documents in full. The sanitized cell then travels under an `html` key instead of the ordinary `value` key, so the renderer never has to guess which one it is holding, and a `TextColumn` carries the identical method for the same reason: see [Columns](10-tables/02-columns.md#displaying-rich-content).

Beside `html()`, `mergeTags()` supplies the values a rich editor's merge tags resolve to, `textColors()` the palette its colour spans resolve against, and `getFileAttachmentUrlUsing()` replaces the URL a private attachment resolves to; the two that take values take the record, and the rich editor's [Merge tags](05-forms/22-rich-editor.md#merge-tags), [Text colours](05-forms/22-rich-editor.md#text-colours) and [private attachments](05-forms/22-rich-editor.md#keeping-attachments-private) sections cover them. Either one without `html()` is refused, since it would do nothing.

`html()` cannot be combined with `limit()`, `words()`, or `badge()`, whichever order they were declared in. Truncating markup at a character or a word count cuts a tag in half rather than shortening prose, and a badge is a scalar chip with no room for a document; both combinations are refused when the schema serializes, naming the conflicting call.

### CodeEntry

Syntax-highlighted code. The highlighting happens on the SERVER, at the moment the schema serializes, so the browser receives markup that is already coloured and there is no highlighter in your JavaScript bundle.

```php
use Oriel\Oriel\Schema\Entries\CodeEntry;
use Phiki\Grammar\Grammar;

CodeEntry::make('snippet')->grammar(Grammar::Php);
```

`grammar()` takes a `Phiki\Grammar\Grammar` case or the string it backs, which is the same type Filament takes, over the same 228 grammars. An unrecognised grammar is refused at serialization with the name quoted, rather than throwing from inside the highlighter.

An array or a JSON column needs no ceremony: the state is encoded and the grammar defaults to JSON.

```php
use Oriel\Oriel\Schema\Entries\CodeEntry;

CodeEntry::make('payload')->jsonFlags(JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
```

Both themes ship in ONE payload. `lightTheme()` and `darkTheme()` are not alternatives: the light theme renders as inline styles, the dark theme rides beside it as custom properties, and the stylesheet swaps them. So a reader switching modes sees the right colours with no second request and no client-side theme logic.

```php
use Oriel\Oriel\Schema\Entries\CodeEntry;
use Phiki\Grammar\Grammar;
use Phiki\Theme\Theme;

CodeEntry::make('snippet')
    ->grammar(Grammar::Json)
    ->lightTheme(Theme::GithubLight)
    ->darkTheme(Theme::GithubDarkHighContrast);
```

`copyable()` puts a copy button over the block, and it copies the code rather than the markup that renders it. A blank state shows the `placeholder()`, like any other entry.

Two things this deliberately does not have. There are no line numbers: the highlighter can draw a gutter and Filament exposes no way to ask for one, so neither does this. And there is no code editor: this entry is for reading.

### Empty values

`placeholder()` sets what shows when the value is blank. When it is not set, nothing renders. That is Filament's behaviour exactly, and it leaves the choice with the author rather than imposing a dash.

```php
use Oriel\Oriel\Schema\Entries\TextEntry;

TextEntry::make('description')->placeholder('No description yet');
```

A `RepeatableEntry` has no scalar value of its own, so its blank state is a collection that expanded to nothing. Its `placeholder()` renders there, in place of the item list.

```php
use Oriel\Oriel\Schema\Entries\RepeatableEntry;
use Oriel\Oriel\Schema\Entries\TextEntry;

RepeatableEntry::make('checklist.items')
    ->placeholder('No steps yet')
    ->schema([TextEntry::make('label')]);
```

### Suppressing a label

`hiddenLabel()` hides an entry's label visually while keeping it on the wire as the accessible name, which is what Filament v5 does (its wrapper still emits the label element, marked screen-reader-only). It exists for the repeatable: a `RepeatableEntry` renders its item schema once per item, labels included, so a two-field repeatable would otherwise print both labels on every row.

```php
use Oriel\Oriel\Schema\Entries\RepeatableEntry;
use Oriel\Oriel\Schema\Entries\TextEntry;

RepeatableEntry::make('checklist.items')
    ->label('Steps')
    ->schema([
        TextEntry::make('label')->hiddenLabel(),
        TextEntry::make('state')->hiddenLabel()->badge(),
    ]);
```

The group label on the repeatable itself takes the same flag. Form fields carry the same `hiddenLabel()`, from the shared `HasLabel` concern both families sit on: see [Text input](05-forms/02-text-input.md#suppressing-a-label).

For a repeatable specifically, `table()` below is usually the better answer: it is what Filament reaches for now, and it keeps every cell labelled at a narrow width where `hiddenLabel()` would leave the rows unreadable.

`inlineLabel()` puts the label in a left column and the value beside it, on the infolist or any container inside it, with an entry's own setting winning. See [Field chrome](05-forms/27-field-chrome.md#putting-labels-beside-their-fields) for the cascade and what it composes with.

### A repeatable that reads as a table

`table()` renders the items as rows under column headings instead of as stacked label and value pairs. Pass one `TableColumn` per child entry; they pair by position, so the first entry of every item lands under the first heading.

```php
use Oriel\Oriel\Schema\Entries\RepeatableEntry;
use Oriel\Oriel\Schema\Entries\RepeatableEntry\TableColumn;
use Oriel\Oriel\Schema\Entries\TextEntry;

RepeatableEntry::make('checklist.items')
    ->label('Steps')
    ->table([
        TableColumn::make('Step'),
        TableColumn::make('Status')->width('10rem'),
    ])
    ->schema([
        TextEntry::make('label')->label('Step'),
        TextEntry::make('state')->label('Status')->badge(),
    ]);
```

A column carries a mandatory label, and optionally `width()`, `alignment()`, `wrapHeader()`, and `hiddenHeaderLabel()`. Alignment applies to the heading; to align the values, use the child entry's own `alignment()`. That split is Filament's too.

Declaring a different number of columns from child entries is an error, and it is raised when the schema serializes, naming both counts. Filament truncates instead, so a third entry added to a two-column table silently disappears from the page; refusing it is a deliberate departure.

Keep the child entries labelled. The headings do the naming once the rows are wide enough to be a table, and the per-row labels go visually hidden there, but at a narrow width the rows stack into label and value blocks and those labels are the only thing naming each value. They also stay in the DOM at every width as each cell's accessible name.

It is a presentation, not a table. There is no sorting, no searching, no selection, no pagination, and no per-row identity, because there is nothing here to sort or select: the rows are your item schema already expanded on the server, and the whole subtree is read only. Filament's own rendering is the same, a static table with no interactive behaviour attached. When you need those verbs, you need a [Table](10-tables/01-getting-started.md).

### Arrays

An array value can render as separate lines or as a bulleted list, and can be truncated with an optional expander.

```php
use Oriel\Oriel\Schema\Entries\TextEntry;

TextEntry::make('tags')->bulleted()->limitList(3)->expandableLimitedList();
```

### Links and actions

An entry may be a link, or the trigger for an action.

```php
use Oriel\Oriel\Schema\Entries\TextEntry;

TextEntry::make('homepage')->url('https://example.com', shouldOpenInNewTab: true);
```

An action reuses the ordinary Action node, so confirmation and modals come along with it and need no separate vocabulary.

Tables have a precedence rule here, where a cell link displaces the row link so that two anchors can never nest. That rule does not apply to an infolist, which has no row anchor for a link to nest inside. An entry's `url()` is simply unconditional.

## Layout

An entry is an ordinary schema component, the same base a form field extends. So it drops straight into any layout container and honours `columnSpan()` with no special handling:

```php
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Entries\TextEntry;

Infolist::make()
    ->record(['name' => 'Ada', 'bio' => 'Mathematician'])
    ->schema([
        Grid::make(2)->schema([
            TextEntry::make('name'),
            TextEntry::make('bio')->columnSpanFull(),
        ]),
    ]);
```

`visible()` and `hidden()` work as they do on every other component, so an entry can be omitted per record.

## Entries and form fields

An entry is legal inside a `Form`. A read-only value sitting beside editable ones is a normal thing to want.

The reverse is refused. A form field inside an `Infolist` throws at construction, because an infolist owns no submission: the input would render, look editable, and have nowhere to send its value. Filament permits this and ships the resulting footgun; Oriel refuses it and says which field is the problem.

## On a resource view page

See [Resources](16-resources.md) for the full picture. In short, a resource declares an infolist the same way it declares a form or a table, and the view page renders it.

The method is optional. A resource that never overrides it renders an empty container rather than failing, which is what keeps an index-only resource legal.
