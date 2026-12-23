# Infolists and layout

An `Infolist` shows one record read only. Give it the record with `record()`, or let a resource's view page do so. A resource with no `infolist()` draws its form disabled.

```php
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Entries\TextEntry;

Infolist::make()
    ->record($project)
    ->schema([
        Section::make('Overview')->columns(2)->schema([
            TextEntry::make('name'),
            TextEntry::make('owner.name')->label('Owner'),
        ]),
    ]);
```

- Entries: `TextEntry`, `IconEntry`, `ImageEntry`, `ColorEntry`, `CodeEntry`, `KeyValueEntry` and `RepeatableEntry`.
- Layout, shared by forms, infolists and pages: `Section`, `Grid`, `Flex`, `Fieldset`, `Tabs`, `Wizard`, `FusedGroup` and `Stack`.
- Display: `Text`, `Heading`, `Badge`, `Callout`, `EmptyState`, `Icon`, `Image` and `UnorderedList`.

Docs: https://oriel.mintlify.site/infolists/overview and https://oriel.mintlify.site/schemas/overview
