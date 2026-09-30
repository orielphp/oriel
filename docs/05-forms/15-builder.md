# Builder

A `Builder` is a field holding an ordered list of TYPED blocks, where each type is its own little schema, chosen by the reader from a picker rather than fixed in advance. That is the one thing that separates it from a [Repeater](14-repeater.md), whose rows are all the same shape: a repeater's `line_items.0.description` and `line_items.1.description` share one schema, while a builder's blocks can each be something completely different, a heading, a paragraph, a pull quote, with their own fields and their own validation.

```php
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Builder::make('content')
    ->label('Page content')
    ->blocks([
        Block::make('heading')
            ->icon('heading')
            ->columns(2)
            ->schema([
                TextInput::make('text')->label('Text'),
                Select::make('level')->options(['2' => 'H2', '3' => 'H3', '4' => 'H4']),
            ]),
        Block::make('paragraph')
            ->icon('text')
            ->schema([Textarea::make('body')->label('Body')]),
        Block::make('quote')
            ->icon('quote')
            ->maxItems(1)
            ->schema([Textarea::make('quote')->label('Quote')]),
    ])
    ->collapsible()
```

The value is a plain array of typed rows, covered in full below. That is what your handler stores and what your rules validate.

## The block model

`blocks()` takes a list of `Block` instances, each one declaring a type the field can hold. A block's NAME is the stored type discriminator: it is what the `type` key holds once a block is saved, what a validation rule matches on, and what the client resolves back to a template when the reader picks that type from the menu. Because of that, a name must be unique within one `Builder`, and two blocks sharing a name are refused at construction, naming the duplicate in the exception.

The per-block surface that ships:

- `schema()` declares the block's own fields, exactly like a repeater row's schema.
- `label()` sets what the picker and the block heading show. A block with no explicit label derives one from its name, so `Block::make('pull-quote')` titles itself "Pull Quote" with no call to `label()` at all.
- `icon()` sets the glyph beside that label in the picker. The name is resolved through the same ADR-0024 curated icon registry every icon in Oriel goes through, so a host adds names it needs with `registerIcons()` from `@oriel/vue3` (see [Notifications](../07-notifications.md#adding-an-icon) for that registration).
- `maxItems()` caps how many blocks of THAT one type the reader may add. Once the cap is reached, that type's entry in the picker greys out. It is a client affordance; your `FormRequest` is what actually enforces it, as with every other bound in Oriel.
- `columns()` lays out that block's own fields in a grid, exactly like a repeater row's `columns()`. A block with none stacks its fields in one column.

There is deliberately no `blocks` prop on the wire. A `Block` already IS the `builder-item` node the client renders (see `src/Schema/Components/Builder/Block.php`), so the picker is built from the same per-type templates the client needs anyway in order to let the reader add a block with no round trip, and nothing about a type is sent twice.

## The stored shape

A `Builder`'s value is a list of `{type, data}` rows, Filament v5's own shape for this field:

```json
[
    { "type": "heading", "data": { "text": "Welcome aboard", "level": "2" } },
    { "type": "paragraph", "data": { "body": "Everything you need is on this page." } }
]
```

Cast the column as an array on your model (`'content' => 'array'`) the same as you would for a repeater's collection.

The consequence that matters most to an author: because a block's fields sit nested under `data` beside the `type` discriminator, they live one segment deeper than a repeater's rows do. A repeater names a row's field `line_items.0.description`; a builder names a block's field `content.0.data.text`, and the wildcard template is spelled `content.*.data.text` rather than `content.*.description`. Every rule key, every Precognition pattern, and every error key you read off a response carries that extra `.data.` segment.

## The picker

The add control is a menu listing every declared block type by its label and icon, reachable by pointer and by keyboard, exactly like every other Oriel menu. A new block is appended, or inserted into a gap with [`addBetweenAction()`](#inserting-a-block-between-two-others). The empty state, before any block has been added, is a line of text rather than a placeholder row.

A builder with many block types can lay the menu's entries out in columns, and give the menu the width those columns need:

```php
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Enums\Width;

Builder::make('sections')
    ->blocks([
        Block::make('hero')->schema([TextInput::make('headline')]),
        Block::make('pull-quote')->schema([TextInput::make('quote')]),
        Block::make('gallery')->schema([TextInput::make('caption')]),
    ])
    ->blockPickerColumns(2)
    ->blockPickerWidth(Width::Large)
```

`blockPickerColumns()` speaks the same layout vocabulary as every container `columns()`: a bare integer applies from the `lg` breakpoint upward (Filament's own semantics), and a breakpoint-keyed array such as `['default' => 2, 'lg' => 3]` maps each tier explicitly. `blockPickerWidth()` takes the same bounded `Width` enum a modal's width takes. When you declare columns and no width, the width derives from the largest declared count exactly as Filament's does (2 columns imply `md`, 3 imply `2xl`, 4 imply `4xl`, 5 imply `6xl`, 6 imply `7xl`), because a multi-column menu still sized for one column clips its own entries. A single-column count, or one above six, derives nothing and keeps the menu's own default width. The picker's label always spans the menu above the entry grid, whatever the column count.

### Searching the picker

`searchable()` puts a search box above the entries, which narrows them by label as the reader types:

```php
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Builder::make('sections')
    ->blocks([
        Block::make('hero')->label('Hero banner')->schema([TextInput::make('headline')]),
        Block::make('gallery')->label('Image gallery')->schema([TextInput::make('caption')]),
    ])
    ->searchable()
    ->searchPrompt('Find a section')
    ->noSearchResultsMessage('Nothing matches that.')
    ->searchDebounce(200)
```

The match is Filament's: the label, ignoring case, anywhere in it. The box takes focus when the picker opens and every open starts unfiltered. The arrow keys move through what is left and Enter adds the highlighted block. A first Escape clears the search and the next one closes the picker. `searchPrompt()` and `noSearchResultsMessage()` replace the two localized words, "Search blocks" and "No blocks match your search.", and `searchDebounce()` waits that many milliseconds before filtering, none by default. Any of the three without `searchable()` is refused, since there is no search box for it to change. The between-block pickers search too.

A menu can hold only menu items, so a searchable picker is a popover holding the search box and a list of the block types rather than a menu. The no-results message sits in a live region, so a screen reader hears it.

## The validation pattern

This is the part of the page to read closely, and the reason the page exists. Your rules alone decide what a submitted `Builder` value has to look like, so write them once and you know exactly what a reader can get past your form.

The measured shape, straight from a real request in `tests/BuilderFieldTest.php`, is this complete `FormRequest`:

```php
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProjectContentRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'content' => ['required', 'array'],
            'content.*.type' => ['required', 'string', Rule::in(['heading', 'paragraph', 'quote'])],
            'content.*' => Rule::forEach(fn (mixed $block): array => match (is_array($block) ? ($block['type'] ?? null) : null) {
                'heading' => ['data.text' => ['required', 'string'], 'data.level' => ['required', 'integer', 'between:2,6']],
                'paragraph' => ['data.body' => ['required', 'string']],
                'quote' => ['data.quote' => ['required', 'string']],
                default => [],
            }),
        ];
    }
}
```

A few facts worth stating plainly, each one measured against a real submit rather than reasoned about:

**The rule keys the closure returns are relative to the block; the errors that come back are absolute.** `Rule::forEach` hands your closure one submitted block at a time and expects rule keys written as if that block were the whole payload, `data.text` rather than `content.1.data.text`. Laravel does the addressing for you: an invalid `paragraph` at index 1 reports exactly `content.1.data.body`, nothing more and nothing less.

**Rules never leak across types.** A `heading` missing its `text` and a `paragraph` missing its `body`, submitted in the same request, each report only their own field: the heading is never asked for `data.body` and the paragraph is never asked for `data.text`. `Rule::forEach` resolves its rule set from that block's OWN `type`, every time.

**Oriel does not inject a `content.*.type` rule for you, unlike Filament v5, which hardcodes one.** ADR-0005 makes the `FormRequest` the only place rules come from, with nothing else quietly contributing to the set, so the `Rule::in([...])` line above is yours to write. That is a deliberate divergence, and it earns its keep: a reader of your `rules()` method sees every constraint your form enforces in one place, including which types are legal, rather than half the picture in the method and the other half implied by a field you configured elsewhere.

**The trap:** reaching for `$validator->sometimes('content.*.data.text', $rules, $callback)` to condition a rule on a block's type cannot work for this shape, and it fails silently rather than with an error. `sometimes()`'s condition callback receives the payload and, for each matched key, a second argument built by stripping the LAST path segment off that key. For `content.*.data.text` that strips `.text`, leaving `content.0.data`, not `content.0`. Your `type` key sits BESIDE `data`, not inside it, so that second argument never carries a `type` at all, and a condition written as `($item['type'] ?? null) === 'heading'` never returns true, whatever the block's real type is. The rule you thought you attached simply never runs, and the form reports success having validated nothing. This is measured, not reasoned: `tests/BuilderFieldTest.php` pins the empty `$validator->errors()` this produces even against a `heading` block whose `text` is blank. Use `Rule::forEach` for a per-type rule; there is no safe way to spell this with `sometimes()`.

**The error bag comes back ordered differently from a repeater's.** `Rule::forEach` walks the submitted blocks in order and finishes one block's whole rule set before starting the next, so the bag is ITEM-major: every failure on block 0 precedes every failure on block 1. A repeater's flat wildcard rules (`line_items.*.description`) are the opposite, RULE-major: Laravel expands one rule across every row before moving to the next rule, so every `description` failure precedes any `unit` failure regardless of which row either came from. Reading a 422 body by hand, know which shape you are looking at.

## Tolerance for an unknown stored type

A stored block whose `type` your current `blocks()` no longer declares is neither dropped nor an error. It renders as a read-only placeholder naming the type it could not resolve, its `data` is kept verbatim, and it goes back out unchanged on the next submit. Development also gets a console warning, so the gap is visible while you are building rather than only in a bug report. This matters because stored content outlives schema changes: a page written last year with a `hero` block should not lose that block's copy the day you rename or remove `hero` from the schema.

This is deliberately better than Filament v5, which filters an item whose type it does not recognise out of the render entirely while still saving it back unchanged, so its reader loses the ability to see, edit, or even know that content exists, with nothing on screen suggesting a block is missing.

## What a Builder shares with a Repeater

Reordering (by pointer and by keyboard, on by default), the add, delete and reorder flags, collapsing, per-block duplication, `minItems()`/`maxItems()`, and index-stable error routing that keeps a message on its own block through a reorder or a removal all work exactly as they do on a [Repeater](14-repeater.md#the-controls), because both fields are built on the same underlying machinery and only the block typing sits on top. Read the repeater page for the full detail on any of these; it is not repeated here.

```php
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Builder::make('sections')
    ->blocks([
        Block::make('hero')->maxItems(1)->schema([TextInput::make('headline')]),
        Block::make('pull-quote')->schema([TextInput::make('quote')]),
    ])
    ->addActionLabel('Add section')
    ->minItems(1)
    ->maxItems(6)
    ->reorderableWithButtons()
    ->collapsible()
    ->collapsed()
    ->cloneable()
    ->truncateBlockLabel(false)
    ->blockNumbers(false)
    ->addActionAlignment('end')
```

`truncateBlockLabel()`, `blockHeaders()` and `addActionAlignment()` are the shared block chrome, the same three the repeater page documents under [the controls](14-repeater.md#where-the-add-button-sits), with Filament's own naming difference preserved: a Repeater says `truncateItemLabel()` and `itemHeaders()`, a Builder says `truncateBlockLabel()` and `blockHeaders()`. `blockHeaders(false)` carries the same refusal: it will not combine with `reorderable()`, `reorderableWithButtons()`, `collapsible()`, `cloneable()` or `blockIcons()`, because those are drawn in the header and nowhere else.

On a Builder, `addable(false)` removes the block picker itself: the add button, every between-block picker, and the duplicate button. The picker's own levers (`addBetweenAction()`, `searchable()`, `blockPickerColumns()`, `blockPickerWidth()`, the add label and alignment) are refused beside a plain `addable(false)`, since there is no picker for them to change; beside a closure they follow it. A header with nothing left in it, after `blockLabels(false)` with every control off, is not drawn, as in Filament.

`blockIcons()` draws each block's own `icon()` in its header, before the heading. The icon is decoration beside the words, so it is hidden from assistive technology; a builder where no block declares an icon is refused, because the flag would draw nothing. The picker shows icons whether or not this is on, as Filament's does.

```php
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Builder::make('sections')
    ->blocks([
        Block::make('hero')->icon('image')->schema([TextInput::make('headline')]),
        Block::make('pull-quote')->icon('quote')->schema([TextInput::make('quote')]),
    ])
    ->blockIcons()
```

Filament's `inset()` is not offered. In v5.9.0 it is deprecated and does nothing.

`blockLabels()` and `blockNumbers()` are the Builder's own, and they are about the WORDS rather than the row. `blockHeaders(false)` removes the header outright and takes every control in it; `blockLabels(false)` keeps the row and its controls and removes only the heading. `blockNumbers(false)` keeps the heading and drops the position from it. The two nest the way Filament nests them: the number lives inside the heading, so turning labels off takes the number with it whatever `blockNumbers()` says.

Numbering is on by default, as Filament's is. Turning it off is safe for a reader who needs to name a block, because the position is in the accessible name of every per-block control already — "Reorder block 2", "Collapse block 2", and so on.

### Inserting a block between two others

By default a block is added at the end and dragged into place. `addBetweenAction()` puts a picker in every gap, so it can land where it belongs:

```php
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Builder::make('sections')
    ->blocks([
        Block::make('hero')->schema([TextInput::make('headline')]),
        Block::make('pull-quote')->schema([TextInput::make('quote')]),
    ])
    ->addBetweenAction()
```

There is one picker per GAP, so a builder holding three blocks draws two. Nothing is drawn after the last block, because that position is the add control at the bottom of the field and offering it twice would be two ways to do the same thing.

The menu is the same menu: the same block types, the same per-type caps, the same width and column settings. Only where the chosen block lands is different.

**Two differences from Filament.** It is opt-in here where Filament draws it on every addable builder, because one trigger per gap is a row of affordances a short list does not need. And every trigger names the block it sits under ("Add a block after block 2"), where Filament gives them all one shared label and leaves their order on the page to tell them apart; several controls with the same accessible name is a list a screen reader cannot navigate.

### Adding actions to each block

`extraItemActions()` draws your own actions in every block's header, as it does on a Repeater, and the handler reads the block through `MountedItem`. A block's raw and validated state hold its `type` beside its `data`, judged by the rules of that block's own type.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Builder::make('notes')
    ->blocks([
        Block::make('note')->schema([TextInput::make('text')->required()]),
    ])
    ->extraItemActions([
        Action::make('Pin to top')
            ->action(route('notes.pin')),
    ])
```

Everything on the [Repeater page](14-repeater.md#adding-actions-to-each-row) applies: the click posts the list and the position, the answer may carry `state` to write over the field, and `blockHeaders(false)` beside item actions is refused.

## Not shipped yet

`preview()` and `blockPreviews()`, rendering a read-only preview of a block's content instead of its form, are absent. And `defaultItems()`, which the Repeater has, is deliberately not here at all: there is no answer to which type a default block would be, so a `Builder` always starts empty and the reader picks the first type themselves.

## Where this differs from Filament

Everything the [Repeater page](14-repeater.md#where-this-differs-from-filament) says about identity, error routing, and the deleted-row bag applies here unchanged, since a `Builder` is built on the same mechanism. The one thing genuinely new to this field, the hardcoded `content.*.type` rule v5 injects and Oriel does not, is covered above under validation rather than here, since it is a rule you write rather than a rendering behaviour.

Design rationale: [ADR-0043 Repeater](../adr/0043-repeater.md), [ADR-0119 Item actions](../adr/0119-repeater-and-builder-item-actions.md).
