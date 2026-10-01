# Pages

A page is the boilerplate free way to serve a schema. Instead of a controller that builds an envelope, wraps it, and hands it to Inertia, you write a class that returns its content and bind it to a route. The page owns the envelope assembly, the Inertia render, and the client wiring, so a screen becomes a class with one method. Hand wiring a controller stays fully supported (see [Rendering schemas](03-rendering-schemas.md)); a page just removes the ceremony.

## Creating a page

Extend `Page` and return your content from `content()`. The content is a flat list of components, exactly what you would otherwise pass to a container's `schema([...])`. The page wraps that list in an implicit root stack for you, so you do not repeat the outer `Stack::make()` on every screen.

```php
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

class UsersPage extends Page
{
    protected static ?string $title = 'Users';

    protected function content(): array
    {
        return [
            Section::make('Users')
                ->schema([
                    Text::make('Everyone with an account.'),
                ]),
        ];
    }
}
```

## Binding a page to a route

A page is an invokable controller, so you bind it with a plain `Route::get()`. Standard Laravel owns the rest: add middleware, a name, or authorization on the route the way you always do, and the page does not reinvent any of it.

```php
use App\Pages\UsersPage;
use Illuminate\Support\Facades\Route;

Route::get('/users', UsersPage::class)->name('users');
```

## Setting the title

Set the page title with the static `$title` property, which travels to the browser as an Inertia prop and fills the document `<title>`. If you leave it unset, `getTitle()` derives a title from the class name, so `UsersPage` reads as "Users Page" until you set your own.

```php
use Oriel\Oriel\Page;

class UsersPage extends Page
{
    protected static ?string $title = 'Team members';
}
```

## Reading the request

Read the current request through the `request()` accessor, which returns the request the page was invoked with. This is where a table page reads its sort, filter, and search query parameters, and where any page branches on the request. The `content()` method takes no request parameter of its own, matching Filament, so the accessor is how request state reaches your content.

```php
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Text;

class UsersPage extends Page
{
    protected function content(): array
    {
        $term = $this->request()->query('q');

        return [
            Text::make($term ? "Searching for {$term}" : 'All users'),
        ];
    }
}
```

## Merging extra props

If a page needs a prop beside the envelope and the title, return it from `extraProps()`. The array is merged into the Inertia response, so an application specific prop such as a breadcrumb trail reaches the page component without dropping back to a hand wired controller. The page's own props are refused by name (`envelope`, `title`, `regions`, `actionScope` and `formScope`), since an extra prop of one of those names would replace the framework's.

```php
use Oriel\Oriel\Page;

class UsersPage extends Page
{
    protected function extraProps(): array
    {
        return [
            'breadcrumbs' => ['Home', 'Users'],
        ];
    }
}
```

## Wiring the client once

The renderer ships a ready page component, and an application wires it once rather than writing a Vue file per page. Three pieces connect a page to the browser.

First, name the component your pages render. The `Page` reads it from config, defaulting to `OrielPage`.

```php
// config/oriel.php
return [
    'inertia' => [
        'page_component' => 'OrielPage',
    ],
];
```

Second, own one thin wrapper page under that name. It imports the package's `OrielPage`, forwards the envelope and the title, and is where you attach your application layout.

```vue
<script setup lang="ts">
import type { OrielEnvelope } from '@oriel/vue3';
import { OrielPage } from '@oriel/vue3';

defineProps<{
    envelope: OrielEnvelope;
    title?: string;
}>();
</script>

<template>
    <OrielPage :envelope="envelope" :title="title" />
</template>
```

Third, attach the layout where your application already maps a page name to a layout. Because every page route renders the one `OrielPage` component, a single branch covers them all.

```ts
// resources/js/app.ts (the Inertia layout resolver)
layout: (name) => (name === 'OrielPage' ? AppLayout : null),
```

That is the whole client side. The glob resolver finds the wrapper by its name, the wrapper attaches the layout, and the package's `OrielPage` renders the title into the head and the envelope through `OrielRenderer`.

## Reloading only the table

When a page carries a table, a sort, filter, search, or pagination change refetches only the envelope rather than the whole prop set. The table's state visit scopes itself to an Inertia partial reload of the `envelope` prop, so a prop the change does not touch is neither serialized nor sent, and its server closure never runs.

The `envelope` prop name is a fixed convention. The package's `OrielPage` provides it to the table so the table scopes its own visits without you naming the prop, and a table hand wired outside `OrielPage` falls back to a full reload unchanged. One thing rides with this: the shared `oriel` bag that carries notifications, effects, and modal chrome IS resent on a scoped visit, because it is shared through `Inertia::always()`. An earlier version of this page said the opposite and argued the loss away; a notification raised just before a sort was destroyed rather than delayed, which is why it now always rides along.

When a table sits in a [region](#regions-reloading-one-part-of-a-page), its state visits narrow further still, to that region alone.

## Regions: reloading one part of a page

A region is a named part of a page that reloads on its own. Paging, sorting, or filtering a table inside a region refetches that region and nothing else, so the rest of the page is never rebuilt on the server and never re-rendered in the browser.

Regions are opt-in. A page that declares none behaves exactly as it always has, and sends no extra props.

Declare a region with `regions()`, returning the same flat list of components `content()` returns, and mark where it renders with `Region::make()`.

```php
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Section;

class EditProjectPage extends Page
{
    protected function content(): array
    {
        return [
            Section::make('Tasks')->schema([
                Region::make('tasks'),
            ]),
        ];
    }

    protected function regions(): array
    {
        return [
            'tasks' => fn (): array => [TasksRelationManager::editableTable($this->project())],
        ];
    }
}
```

The content is declared separately from `content()` on purpose, and that separation is the whole point. A region reload never calls `content()`, so the form above the table is not rebuilt, not refilled, and its queries never run. If the table were written inline in `content()`, reloading it would mean running `content()` again and the saving would disappear.

### A region's name is its table's identity

The region name must equal the `queryStringIdentifier()` of the table inside it, and this is checked when the page serializes. That keeps one name for two jobs: the table's state parameters nest under it, and its reloads address it. A relation manager already carries an identifier, so `Region::make(TasksRelationManager::getQueryStringIdentifier())` names the region without writing the string at all.

### One wiring step for your wrapper page

Your thin wrapper page forwards `regions` alongside the envelope. A page that declares no region sends no such prop, so adding this line is free and changes nothing until you use it. Without it, a region placeholder renders as a permanent blank.

```vue
<script setup lang="ts">
import type { OrielEnvelope, OrielNode } from '@oriel/vue3';
import { OrielPage } from '@oriel/vue3';

defineProps<{
    envelope: OrielEnvelope;
    title?: string;
    regions?: Record<string, OrielNode[]>;
}>();
</script>

<template>
    <OrielPage :envelope="envelope" :title="title" :regions="regions" />
</template>
```

### What it costs and what it saves

Measured on the playground's project edit page, one page change of its tasks table went from 7 queries and 6510 bytes to 5 queries and 3943 bytes. The queries that remain are the region's own work (resolving the parent to scope the relation, counting for pagination, fetching the page's rows, and computing the two summary rows); the ones that go are the parent form's record lookup and its fill. The payload saving is the larger of the two, because a serialized form is bigger than a table page.

One cost is worth naming: the parent record is resolved twice on a full visit, once by the form and once by the region's own factory. That independence is exactly what makes the partial cheap.

### Nothing else remounts

A region reload replaces that region's subtree and leaves everything around it alone. A form beside it keeps unsaved edits, its DOM is patched rather than rebuilt, and a second region on the same page is untouched. A validation error already showing on a neighbouring form also survives, because a table's state visit preserves the error bag.

### Outside a page

Hand-wiring an envelope yourself stays supported, but a `Region` cannot go in one: a hand-wired envelope has no `regions` prop for the placeholder to resolve against, so it is refused rather than left to render blank. A table that is on a page but not in a region reloads the whole envelope, as it did before regions existed, and a table outside a page entirely does a full reload. Nothing you have already written changes behaviour.

Design rationale: [ADR-0039 Per-region partial reloads](adr/0039-per-region-partial-reloads.md).

## Composing a page header

A page has no header region of its own, and that is decided rather than missing ([ADR-0100](adr/0100-the-page-header-doctrine-sitting.md)): Filament's heading, subheading, header actions and header and footer widgets are ordinary components at the top and bottom of `content()`. Filament draws the heading and its subheading as one group with the actions beside it, stacked on a narrow screen and in a row from `sm` upward, and this is that shape:

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Text;

Flex::make([
    Stack::make()->gap(2)->schema([
        Heading::make('Projects')->level(1),
        Text::make('Everything your team is working on.')->color('gray')->size('lg'),
    ]),
    Flex::make([
        Action::make('New project')->url('/projects/create'),
    ])->grow(false),
])->from('sm')
```

Two details carry the layout. The actions sit in their own `Flex` with `grow(false)`: every child of a `Flex` fills the free space by default, so without it the title and the actions split the row in half and the button paints in the middle of the page rather than at its edge. And the actions stay one row on a phone because they are grouped, where a flat list of actions would stack one per line. The resource pages build exactly this row for you ([Resources](16-resources.md#the-page-header-and-widgets)).

One difference from Filament is measured and deliberate. Filament centres its actions against a two line title from `sm` upward, and `Flex` has no cross axis alignment per breakpoint, so here they sit level with the heading's top edge: about 20px higher than Filament beside a heading and subheading, and about 4px higher beside a heading alone. Asking for `verticalAlignment('center')` would centre them on wide screens and also push them to the middle of the column on a phone, which is the worse trade.

Header widgets are a `Grid` placed before the body, and footer widgets one placed after it, each with its own column count and its own `visible()`:

```php
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Stat;

Grid::make(3)->schema([
    Stat::make('Open', 12),
    Stat::make('In review', 4),
    Stat::make('Shipped this week', 9),
])
```

A band like this re-renders with the page when a table in `content()` changes its state. To keep it apart from those re-renders, put the widgets (not the table) in a [region](#regions-reloading-one-part-of-a-page), which reloads on its own.

## What a page is not yet

A page removes the render boilerplate and nothing more. It does not provide navigation, menus, panels or breadcrumbs beyond a raw extra prop, and those stay with your own layout: they are application shell, which Oriel does not draw ([ADR-0052](adr/0052-global-search-and-the-registry.md)). Where you need a page Oriel does not model, reach for a hand wired controller (see [Rendering schemas](03-rendering-schemas.md)), which stays a fully supported path.

When the screens you are wiring are a model's List, Create, and Edit, reach for a [Resource](16-resources.md) instead of three hand built pages: a Resource is pages, composed, and it closes the record binding gap a bare page has (a page's `__invoke(Request)` leaves no room for a bound model, so a Resource's edit page resolves its record from the route parameter for you).

Design rationale: [ADR-0021 Pages and partial reloads](adr/0021-pages.md).

Related pages: [Rendering schemas](03-rendering-schemas.md), [Resources](16-resources.md), [Relation managers](18-relation-managers.md), [Tables getting started](10-tables/01-getting-started.md), [Modals and effects](14-modals-and-effects.md).
