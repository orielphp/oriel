# Deferred regions

A region (see [Pages](15-pages.md)) is a named part of a page that reloads on its own. By default its content is built with the rest of the page, so an expensive region makes the whole page wait for it. A deferred region is one that is not built on the first paint at all: the page paints without it, the browser asks for it on a second request, and the region draws a placeholder in its own space until the content arrives.

This is a perceived performance feature rather than a capability. Nothing you can express in a deferred region is unavailable in an ordinary one, and a page whose regions are all cheap should leave them alone.

## Declaring one

Deferral is declared on the factory in `regions()`, by wrapping it in `DeferredRegion::make()`. The placeholder in `content()` is unchanged.

```php
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Support\DeferredRegion;

Region::make('activity')->skeleton(height: '12rem', lines: 4);
```

```php
use Oriel\Oriel\Schema\Support\DeferredRegion;
use Oriel\Oriel\Schema\Components\Text;

DeferredRegion::make(fn (): array => [Text::make('Expensive content')]);
```

The name still appears exactly twice, in `content()` and in `regions()`, as it always has. The deferral itself is written once. The renderer learns that a region is deferred from a marker the serializer derives from your declaration, so the two can never disagree.

Deferral is declared beside the factory rather than on the placeholder for a concrete reason: the `regions` prop is assembled on every request, before the framework has decided which parts of the page to send. Reading the answer off the placeholder would mean building `content()` every time, which would rebuild the page on every region reload and undo the saving regions exist for.

## What it costs the first paint, and what it does not

On the first paint a deferred region's factory is never called. None of its queries run, none of its components are built, and its key is absent from the response entirely. That is the whole of the feature and it is worth stating plainly, because it is also the whole of the risk: anything your region factory does as a side effect will now happen later than it used to, and on a different request.

Everything else is unchanged. The content that arrives is built by the same factory, rendered through the same renderer, and subject to the same visibility rules as an ordinary region. A table inside a deferred region still reads its own query string, and a form inside one still validates through your own FormRequest.

## The two triggers

```php
use Oriel\Oriel\Schema\Support\DeferredRegion;
use Oriel\Oriel\Schema\Components\Text;

DeferredRegion::make(fn (): array => [Text::make('Below the fold')])->whenVisible();
```

**On load** (the default) asks for the region immediately after the page paints. Use it for content the reader is going to look at, which is most content.

**On visible** (`whenVisible()`) asks for it only when the region scrolls into view, and never asks at all if the reader never scrolls to it. Use it for content below the fold on a long page.

The two are not interchangeable, and the difference that matters most is not the timing. See the failure section below.

## The skeleton

`skeleton()` takes a height, a line count, or both, and every part is optional. A region with no `skeleton()` call still draws a placeholder; the hint only shapes it.

```php
use Oriel\Oriel\Schema\Components\Region;

Region::make('summary')->skeleton(lines: 3);
```

A height is a CSS length and reserves that much space, which is what stops the rest of the page jumping when the content lands. A line count draws that many shimmer bars, which reads as a paragraph rather than a box. The bars are a hint about shape and never a promise about what arrives.

The placeholder is not decoration. It carries `role="status"`, `aria-busy="true"` and an announced label, and the bars themselves are hidden from assistive technology, so the announcement is the entire content of the loading state. A reader who cannot see the shimmer is told the section is loading.

`skeleton()` on a region you did not defer is refused when the page serializes, because it could never paint.

## When a region fails

A deferred region's factory runs on its own request, so it can fail on its own, after the page around it has already painted. The two triggers answer that differently and you should choose with this in mind.

A **load triggered** region that throws is contained. The exception is reported through your application's own error handling, the region paints a failure state with an announced message and a retry control, and the rest of the page is untouched. The retry re-requests that region alone; if it succeeds the failure state is replaced by the content.

A **visible triggered** region that throws is not contained. It surfaces the way any other failed request in your application does, and the region stays empty without a retry control of its own. This is a real difference in behaviour rather than an omission, and it comes from the transport: the two triggers ride different mechanisms, and only one of them can carry a per region rescue.

So if a region does work that can plausibly fail, prefer the load trigger.

## Polling a deferred region

A deferred region composes with [polling](20-widgets.md) with nothing to configure. The lifecycle is: the region is deferred, its content arrives, and only then do the timers its nodes declared begin, because until then those nodes do not exist. Every stop condition is inherited unchanged. A `Table` takes the same setter a widget does, so a deferred region holding a live table is the two features composed rather than a third one.

```php
use Oriel\Oriel\Schema\Components\Stat;

Stat::make('Open tasks', 12)->pollingInterval('30s');
```

## Interactions worth knowing

**A table inside a region must declare `queryStringIdentifier()` equal to the region name**, which is an existing rule and not a new one. It has a consequence that only becomes visible with saved views: because the identifier namespaces every state parameter the table reads, a saved view applied to a table inside a region is addressed `?<region>[view]=<key>` rather than the bare `?view=<key>` an unnamespaced table uses. Both are correct. If you share links to views, share the namespaced form.

**A reactive form inside a region** works, and re-evaluates against its own region rather than the page. This required a fix in both halves of the framework and was previously broken for eager regions too, so if you are upgrading and had avoided putting reactive forms in regions, you no longer need to.

**A form that saves without navigating** behaves identically inside a deferred region. It posts its own body to its own endpoint and consults no region at all.

**Deferring one table rather than a region** is not built. Filament has a table-level `deferLoading()` that skips the query on the first request and runs it on a second, with no region involved. Oriel's unit of deferral is the region, so the way to defer a table today is to put it in one, and that is a deliberate difference rather than an omission: a region is addressable on its own and a table inside a page's envelope is not.

## Filament parity

Filament v5 has a close equivalent in `CanBeLazy`, which every widget uses. Three deliberate differences:

Deferral here is **opt in**, where v5's `$isLazy` defaults to `true` for every widget. A page that quietly becomes a two request page is a cost nobody asked for, and this is the same call already made about v5's five second default polling interval.

The unit is a **region** rather than a widget, because a region is the only part of an Oriel page that can be addressed on its own. A widget is a node inside one.

Both triggers ship. v5 has only the viewport triggered one, because it rides an intersection observer.

The accessible busy state is a port rather than an improvement. v5's own placeholder carries `role="status"`, `aria-busy` and a screen reader label, and so does this one.
