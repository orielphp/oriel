# Extra attributes

Oriel lets you put your own HTML attributes onto the elements it draws. This is Filament v5's `extraAttributes()` family, and it is the escape hatch you reach for when a component is right but the markup needs one more hook on it: a test id, an analytics marker, a `data-` attribute your own JavaScript reads.

Read the security note at the bottom of this page before you compute an attribute name.

## The six surfaces

Each surface has its own setter, because each names a different element.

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
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('reference')
    ->label('Reference')
    ->extraFieldWrapperAttributes(['data-column' => 'reference']);
```

`Field::extraFieldWrapperAttributes()` lands on the wrapper around a field, the element that holds its label, its helper text and its error together with the control. Every field type carries it.

```php
use Oriel\Oriel\Schema\Entries\TextEntry;

TextEntry::make('reference')
    ->label('Reference')
    ->extraEntryWrapperAttributes(['data-column' => 'reference']);
```

`Entry::extraEntryWrapperAttributes()` is the read-only twin of the field wrapper, and every entry type carries it.

```php
use Oriel\Oriel\Schema\Columns\ColumnGroup;
use Oriel\Oriel\Schema\Columns\TextColumn;

ColumnGroup::make('Amounts', [TextColumn::make('net')->label('Net')])
    ->extraHeaderAttributes(['data-testid' => 'amounts-heading']);
```

`ColumnGroup::extraHeaderAttributes()` lands on a [column group's](10-tables/02-columns.md#grouping-columns-under-a-heading) heading cell, the `<th>` spanning its columns.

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

**Your key wins**, on every one of the six surfaces. If you write `data-slot`, `role` or anything else the component already sets, yours is the one that reaches the page.

`class` is the exception, and it is the useful one: your class is added to the component's own rather than replacing it, so a wrapper keeps its layout and gains whatever you wrote. Collisions between your class and the component's resolve by stylesheet source order, the way any two classes on one element do, not by which attribute came first.

The cost of the rule is worth knowing before you use it. A `role` you overwrite is a `role` the component was relying on, and nothing will tell you: an accessibility checker sees a valid `role`, just not the one that was there. The same goes for `data-slot`, which Oriel's own styles and tests select on. Overwrite those deliberately or not at all.

Filament v5 has no single answer here to be faithful to, which is worth saying because the two frameworks will sometimes differ: v5's `Toggle` lets the framework win and v5's `Textarea` lets the author win, depending on which side each one happens to build its bag from.

## What Oriel refuses

Two shapes throw at build time, and neither is a filter on what you may write.

An attribute name that cannot be one is refused, because it is almost always a typo. `extraAttributes(['data-flag'])` is a list rather than a map, so its key is the integer `0`; write `['data-flag' => true]`.

A modal bag on an action that opens no modal is refused, the same way every other modal setter is: the attributes would reach nothing, and a control that does nothing is worse than one that is absent.

There is one silence worth knowing about rather than guessing at. `modalClickThrough()` removes the backdrop element entirely, so a bag set with `extraModalOverlayAttributes()` beside it lands on nothing. Filament v5 has the same hole, for the same reason.

## What is not here yet

Filament v5 has eighteen of these setters across roughly fourteen elements. Oriel has six. The absent ones are ordinary unbuilt work rather than refusals, and the two you are most likely to want are `extraInputAttributes()`, which reaches the control inside a field rather than its wrapper, and a column's own `extraCellAttributes()`/`extraHeaderAttributes()`, which reach a table's cells and leaf headers (the column group's heading bag above is built). [ADR-0085](adr/0085-the-author-attribute-bag.md) records which are built, which are filed, and which are refused because the thing they attach to does not exist in Oriel at all.

## Security: your values are safe, your keys are not

**Oriel writes these attributes to the page exactly as you give them, without escaping either half.** So does Filament v5, deliberately and for the same reason: the whole point of the channel is to write attribute names the framework has never heard of, and a framework that filtered them could not do that.

This is safe as long as YOU decide the attribute names, which is the ordinary case. It stops being safe the moment a name is computed from something a reader can influence.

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

The rule is one line: **compute values if you like, never compute names.** Oriel's [security audit](security-audit.md) carries this channel as its fifth outbound sink, with the threat model it sits in.
