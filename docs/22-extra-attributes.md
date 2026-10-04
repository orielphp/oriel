# Extra attributes

Oriel lets you put your own HTML attributes onto the elements it draws. This is Filament v5's `extraAttributes()` family, and it is the escape hatch you reach for when a component is right but the markup needs one more hook on it: a test id, an analytics marker, a `data-` attribute your own JavaScript reads.

Read the security note at the bottom of this page before you compute an attribute name.

## The surfaces

Each surface has its own setter, because each names a different element. The table says which element a setter reaches and which components carry it.

| Setter | Lands on | Carried by |
| --- | --- | --- |
| `extraAttributes()` | the trigger button | `Action`, and `ActionGroup` for its menu button and a nested group's submenu trigger |
| `extraModalWindowAttributes()` | the modal card | any action that opens a modal |
| `extraModalOverlayAttributes()` | the modal backdrop | any action that opens a modal |
| `extraFieldWrapperAttributes()` | the frame around a field | every field type, and `FusedGroup` for its frame |
| `extraInputAttributes()` | the control inside the field | text input, textarea, checkbox, colour picker, the native date, date and time and time pickers, radio, checkbox list, toggle buttons, select, tags input, file upload, and the text input, checkbox and select columns |
| `extraTriggerAttributes()` | the button that opens a calendar | the date and the date and time pickers, when not native |
| `extraEntryWrapperAttributes()` | the frame around an entry | every entry type |
| `extraImgAttributes()` | each image | `ImageColumn` and `ImageEntry` |
| `extraHeaderAttributes()` | a heading cell | `ColumnGroup` for its group heading, and every column for its own heading |
| `extraCellAttributes()` | a body cell | every column |
| `extraRecordLinkAttributes()` | the anchor that opens a record | `Table` |

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Archive project')
    ->action('/projects/1/archive')
    ->extraAttributes(['data-testid' => 'archive-trigger']);
```

`Action::extraAttributes()` lands on the trigger itself, the button or link a reader clicks.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Archive project')
    ->action('/projects/1/archive')
    ->requiresConfirmation()
    ->extraModalWindowAttributes(['data-testid' => 'archive-window'])
    ->extraModalOverlayAttributes(['data-testid' => 'archive-overlay']);
```

`extraModalWindowAttributes()` lands on the modal's own card. `extraModalOverlayAttributes()` lands on the backdrop behind it. They are separate bags on separate elements and they never merge.

```php
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Action;

ActionGroup::make([
    ActionGroup::make([Action::make('Archive')->action('/archive')])
        ->label('More')
        ->extraAttributes(['data-testid' => 'submenu-trigger']),
    Action::make('Duplicate')->action('/duplicate'),
])
    ->label('Manage')
    ->extraAttributes(['data-testid' => 'menu-trigger']);
```

An action group's `extraAttributes()` lands on the button its menu opens from, and a nested group's lands on the submenu trigger inside its parent. A group that `dropdown(false)` flattens into its parent draws no trigger, so it refuses the bag rather than dropping it. Filament's `extraDropdownAttributes()`, the wrapper around the trigger and the panel, is not built: the menu's root here draws no element of its own, so there is nothing to land on.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('reference')
    ->label('Reference')
    ->extraFieldWrapperAttributes(['data-column' => 'reference'])
    ->extraInputAttributes(['data-testid' => 'reference-control']);
```

`Field::extraFieldWrapperAttributes()` lands on the wrapper around a field, the element that holds its label, its helper text and its error together with the control. Every field type carries it. `extraInputAttributes()` lands on the control itself and only on the field types listed above, the ones Filament gives it. What the control is differs by field, because each draws its own element. A text input, a textarea, a tags input, a file upload and the native pickers draw an `<input>` or a `<textarea>`. A checkbox and a radio option draw a `<button role="checkbox">` or `<button role="radio">`. A select draws its listbox trigger, or its search input when it is searchable, which is the element that carries the label, where Filament binds its native `<select>`. A radio group, a checkbox list and toggle buttons draw one control per option, and the one bag goes on every option. A picker that draws a calendar button or separate time units has no single input, so `extraInputAttributes()` is refused on it: use `extraTriggerAttributes()` for the calendar button.

```php
use Oriel\Oriel\Schema\Components\Fields\DatePicker;

DatePicker::make('due')
    ->label('Due')
    ->native(false)
    ->extraTriggerAttributes(['data-testid' => 'open-calendar']);
```

`extraTriggerAttributes()` lands on the button that opens the calendar. A native picker draws no such button, so it refuses the bag, and a time picker has no calendar and no setter.

```php
use Oriel\Oriel\Schema\Entries\TextEntry;

TextEntry::make('reference')
    ->label('Reference')
    ->extraEntryWrapperAttributes(['data-column' => 'reference']);
```

`Entry::extraEntryWrapperAttributes()` is the read-only twin of the field wrapper, and every entry type carries it.

```php
use Oriel\Oriel\Schema\Columns\ColumnGroup;
use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('people')
    ->columns([
        ColumnGroup::make('Contact', [
            TextColumn::make('name')
                ->extraHeaderAttributes(['data-testid' => 'name-heading'])
                ->extraCellAttributes(['data-testid' => 'name-cell']),
            ImageColumn::make('avatar')->extraImgAttributes(['loading' => 'lazy']),
        ])->extraHeaderAttributes(['data-testid' => 'contact-heading']),
    ])
    ->recordUrl('/people/{key}')
    ->extraRecordLinkAttributes(['data-testid' => 'open-person'])
    ->records([['_key' => '1', 'name' => 'Ada', 'avatar' => '/ada.png']]);
```

A column's `extraHeaderAttributes()` lands on its own heading cell, and a `ColumnGroup`'s lands on the heading cell spanning its columns, which are different elements. `extraCellAttributes()` lands on every body cell of the column. `extraImgAttributes()` lands on each `<img>` the cell or entry draws, and on no overflow count beside a stack. `Table::extraRecordLinkAttributes()` lands on the anchor that opens a record, which Oriel draws on the first eligible text cell of each row, where Filament anchors the whole record content.

A table of layout columns draws no heading row and no table cell, so a column in one refuses the header and the cell bag. These bags are resolved once when the table serializes, so a closure cannot read a record, where Filament evaluates a cell bag and a record link bag for each row. A closure that asks for `$record` is refused with a message that says so.

## Replacing and merging

Calling a setter twice replaces what came before, which is Filament's behaviour exactly.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Save')
    ->action('/save')
    ->extraAttributes(['data-a' => '1'])
    ->extraAttributes(['data-b' => '2']);
```

That action carries `data-b` and not `data-a`. To add a layer instead, pass `merge: true`, and later keys win over earlier ones.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Save')
    ->action('/save')
    ->extraAttributes(['data-a' => '1'])
    ->extraAttributes(['data-b' => '2'], merge: true);
```

A closure works anywhere an array does, and resolves once when the schema serializes, like any other prop.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('reference')
    ->extraFieldWrapperAttributes(fn (): array => ['data-column' => 'reference']);
```

## When your key collides with Oriel's own

**Your key wins**, on every surface. If you write `data-slot`, `role` or anything else the component already sets, yours is the one that reaches the page.

`class` is the exception, and it is the useful one: your class is added to the component's own rather than replacing it, so a wrapper keeps its layout and gains whatever you wrote. Collisions between your class and the component's resolve by stylesheet source order, the way any two classes on one element do, not by which attribute came first.

The one narrowing is a handful of attributes the renderer's own code reads to find an element, which it keeps whatever the bag names: a column heading's `data-oriel-col`, `data-oriel-col-key` and `data-oriel-reorderable`, a group heading's drag identity, an editable cell's `data-oriel-editable-cell`, an editable control's `data-slot` and `data-oriel-pending`, and the record anchor's `data-slot`. Overwriting one of those would break sorting, reordering, the row click or the pending state without any error, so the bag is bound ahead of them and they win. Everything else is yours to overwrite.

The cost of the rule is worth knowing before you use it. A `role` you overwrite is a `role` the component was relying on, and nothing will tell you: an accessibility checker sees a valid `role`, just not the one that was there. On a control the same is true of `id`, `aria-labelledby` and `aria-describedby`, which tie a control to its label, its error and its help text: a bag that names one can sever that tie, and the checker only sees a control with a valid id. On a radio group, a checkbox list or toggle buttons the one bag goes on every option, so an `id` in it repeats. The `disabled` attribute is yours too, and a control the server disabled can be drawn enabled by a bag that says so, though the write route still refuses the change. Overwrite these deliberately or not at all.

Filament v5 has no single answer here to be faithful to, which is worth saying because the two frameworks will sometimes differ: v5's `Toggle` lets the framework win and v5's `Textarea` lets the author win, depending on which side each one happens to build its bag from.

## What Oriel refuses

A few shapes throw at build time, and none is a filter on what you may write.

An attribute name that cannot be one is refused, because it is almost always a typo. `extraAttributes(['data-flag'])` is a list rather than a map, so its key is the integer `0`; write `['data-flag' => true]`. A name with whitespace or one of `" ' > / =` is refused too, because the browser would throw while drawing it, and so is a key Vue reads as a prop and not an attribute: `ref`, `key`, `innerHTML`, `textContent`, `outerHTML`, `className`, `modelValue` and anything starting with `onVnode`.

A bag with nothing to land on is refused, the same way every other setter that would reach nothing is: a control that does nothing is worse than one that is absent. That covers a modal bag on an action that opens no modal, a trigger bag on a flattened action group, a calendar trigger bag or a control bag on a picker that draws no such element, and a header or cell bag on a column of a layout table.

A bag closure that asks for the record is refused on the column, input and record link bags, because those bags resolve once when the table serializes and have no record to hand it.

There are two silences worth knowing about rather than guessing at. `modalClickThrough()` removes the backdrop element entirely, so a bag set with `extraModalOverlayAttributes()` beside it lands on nothing. Filament v5 has the same hole, for the same reason. And a table with no `recordUrl()` draws no record anchor, so an `extraRecordLinkAttributes()` bag on it lands on nothing; it is not refused, because a resource's table is built before its list page supplies the default record url.

## What is not here yet

Filament v5 has eighteen of these setters. Oriel builds twelve of them in the table above, and five are refused because the thing they attach to does not exist in Oriel: `extraAlpineAttributes()` (there is no Alpine), `extraSidebarAttributes()` and `extraTopbarAttributes()` (there is no panel), `Js::extraAttributes()` (there is no asset registry) and the mention provider's `extraAttributes()` (there are no mentions). `extraDropdownAttributes()` is refused for the reason given under action groups.

What is still unbuilt is the base `extraAttributes()` on every component other than an action and an action group, which Filament spreads across eighty-odd components, each needing its own binding; `extraInputAttributes()` on the rich editor, where Filament binds the editor's container; and Filament's per-record evaluation of a cell, input or record link bag. [ADR-0085](adr/0085-the-author-attribute-bag.md) and [ADR-0134](adr/0134-the-attribute-bag-surfaces.md) record which are built, which are filed, and which are refused.

## Security: your values are safe, your keys are not

**Oriel writes these attributes to the page exactly as you give them, without escaping either half.** So does Filament v5, deliberately and for the same reason: the whole point of the channel is to write attribute names the framework has never heard of, and a framework that filtered them could not do that.

This is safe as long as YOU decide the attribute names, which is the ordinary case, and only under a plain `data-` or `aria-` name. A computed value is the same hole under a name that is itself a sink, such as `href`, `src`, `srcdoc`, `formaction`, `style` or any `on*` handler. It stops being safe the moment a name is computed from something a reader can influence.

This is fine. The attribute name is a literal you wrote, and only the value comes from the record.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

$slug = 'atlas-migration';

TextInput::make('reference')
    ->extraFieldWrapperAttributes(['data-project' => $slug]);
```

This is an XSS. The reader chose the attribute NAME, so the reader chose `onerror`.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

$readerChosenKey = 'onerror';

TextInput::make('reference')
    ->extraFieldWrapperAttributes([$readerChosenKey => 'alert(1)']);
```

The second form is not something Oriel can catch. Escaping only ever touches an attribute's value, so no amount of it helps when the name is the problem, and a filter that could tell `onerror` from a legitimate attribute you invented would have to be an allow-list, which is the design this channel exists to avoid.

The rule is one line: **compute values only under `data-` and `aria-` names, and never compute names.** Two more things are worth knowing. Vue, which draws the page, gives a few keys powers an HTML attribute does not have, so Oriel refuses `innerHTML`, `textContent`, `outerHTML`, `className`, `modelValue`, `ref`, `key` and `onVnode*` outright, and a name that cannot be an attribute at all, such as one with a space. And the `href` of a record link bag in new tab mode is followed as written, so a `javascript:` value there runs when the link is clicked. Oriel's [security audit](security-audit.md) carries this channel as its fifth outbound sink, with the threat model it sits in.
