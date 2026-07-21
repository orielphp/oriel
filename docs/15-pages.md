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

If a page needs a prop beside the envelope and the title, return it from `extraProps()`. The array is merged into the Inertia response, so an application specific prop such as a breadcrumb trail reaches the page component without dropping back to a hand wired controller.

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

The `envelope` prop name is a fixed convention. The package's `OrielPage` provides it to the table so the table scopes its own visits without you naming the prop, and a table hand wired outside `OrielPage` falls back to a full reload unchanged. One thing rides with this: the shared `oriel` bag that carries notifications, effects, and modal chrome is not resent on a scoped visit, which is correct, since a state change flashes nothing and effects arrive on the full visit a server action redirects to.

## What a page is not yet

A page removes the render boilerplate and nothing more. It does not yet provide navigation, menus, panels, breadcrumbs beyond a raw extra prop, or page level header actions. Each of those is its own future addition, and until one lands you compose it in your own layout or reach for a hand wired controller (see [Rendering schemas](03-rendering-schemas.md)), which stays a fully supported path.

When the screens you are wiring are a model's List, Create, and Edit, reach for a [Resource](16-resources.md) instead of three hand built pages: a Resource is pages, composed, and it closes the record binding gap a bare page has (a page's `__invoke(Request)` leaves no room for a bound model, so a Resource's edit page resolves its record from the route parameter for you).

Design rationale: [ADR-0021 Pages and partial reloads](adr/0021-pages.md).

Related pages: [Rendering schemas](03-rendering-schemas.md), [Resources](16-resources.md), [Tables getting started](10-tables/01-getting-started.md), [Modals and effects](14-modals-and-effects.md).
