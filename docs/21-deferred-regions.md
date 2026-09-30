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

## Deferring without a region

A table or a display container can defer its own loading without belonging to a named region at all. `Table::deferLoading()`, documented in [Deferring the loading of records](10-tables/01-getting-started.md#deferring-the-loading-of-records), and `deferLoading()` on [Section](04-components/02-section.md#deferring-the-loading-of-content), [Fieldset](04-components/07-fieldset.md#deferring-the-loading-of-content), [Grid](04-components/06-grid.md#deferring-the-loading-of-content), [Flex](04-components/09-flex.md#deferring-the-loading-of-content), and a [Tabs](04-components/08-tabs.md#deferring-the-loading-of-content) tab, withhold one node's own expensive part rather than a whole named slice of the page. This section covers the mechanism underneath all of them, which a region shares.

### How it works

The page decides, on every request, whether a deferred node's expensive part is withheld. A full response, a first load, an in-app arrival, or the redirect after a same-page action, withholds every deferred node it finds. The renderer remembers which nodes it has already loaded and names them in an `X-Oriel-Loaded` request header on every partial reload the page makes: the table's own follow-up, a reactive form's re-evaluation, a poll, or a region refresh. A partial fills only the nodes named in that header, so a sort or a placeholder scrolling into view fills what was asked for and nothing else. However many deferred nodes ask to load within the same tick, one follow-up goes out per scope, the envelope as a whole, or one per region, and that follow-up re-renders the page's content, the same cost any table sort outside a region already pays today.

### Keys

Every deferred node needs a key the renderer can address it by. A table uses its id, the string passed to `Table::make()`, and a container uses `key()`. A `Tabs` tab and a wizard step are the exceptions: each derives a key from its label automatically, the same slug [persisting the active tab in the URL](04-components/08-tabs.md#keeping-the-active-tab-in-the-url) reads, so you only need `key()` on a tab if you plan to reword the label later. A deferred container with no key, or two deferred nodes sharing one, is refused with a `LogicException` when the page serializes. That check covers one scope, the page's content or one region, because a region's content is built on its own request; a key used in two scopes is asked for in each, but it is one entry in the loaded set, so whichever loads first names both. The check also does not evaluate visibility, so two deferred nodes sharing a key are refused even when a condition would hide one of them.

### What is refused

Five placements are refused, and each one would accept `deferLoading()` and do nothing with it, or worse. A table fed by `records()` is refused: its data is already built by the time the page serializes, so deferring it would withhold no work. A deferred table inside a deferred region is refused, because the region already defers the same work; drop one of the two. A deferred table inside a deferred container's content is refused for the same reason; a container's named slots, such as a section's footer, are sent at once, so a table there may defer. A deferred container inside a modal action's schema or a filter's schema is refused, because no follow-up ever fills those: an open modal keeps the schema it opened with, and a filter's schema is drawn by the filter rather than by the page. A deferred container inside a repeater item, a builder block or a wizard step is refused, even inside a form that accepts a deferred layout (below), because each of those needs its own addressing and its own answer for a submit sent before it arrives. And a deferred container inside a select's create or edit option form is refused, because the option form opens in a modal outside the page, which no follow-up reaches. Each refusal applies as soon as `deferLoading()` is called, even with a closure, and holds whether or not the form or schema around it sits inside a deferred container. A table inside a form is not form state itself, so it may still defer.

### Inside a form

A layout container may defer inside a page form: a Section, a Fieldset, a Grid, a Flex row, a Tabs tab or a [Wizard step](04-components/10-wizard.md#deferring-a-step). The form paints with every field outside the container, and the container's fields arrive with its content when its placeholder scrolls into view. Three rules make that safe.

- **A submit waits for them.** Pressing the form's submit before every deferred container in the form has arrived holds the submit: the form asks at once for each container still withheld, including one below the fold or in a tab nobody opened, disables its submit button, and sends the submit when they have all arrived. A [non-navigating save](05-forms/23-saving-without-navigating.md) sends the same body and waits the same way. Sent earlier, the request would post none of those fields, so a required one would fail validation for a field the reader never saw, and on an edit screen the record's values would be missing from the body. If a fetch fails, nothing is sent, and the next press asks again.
- **The server stays strict.** Validation reads the whole schema, so a request that arrives without a deferred container's fields, however it was sent, fails every rule those fields carry. Nothing a request carries can tell the server to skip them.
- **Conditions read what the reader holds.** When the form is reactive, the container's content is fetched through that form's own re-evaluation rather than a plain reload, so a condition inside it sees what the reader has entered in the form rather than its defaults. Until the reader has been sent a deferred field, a condition elsewhere in the form that reads it sees the field's default, exactly as it did on the first render; once the field is posted, a repeater's rows included, the posted value decides. A `$set` that writes into a field whose container has not arrived sends that container on the same response, carrying the written value.
- **A refusal is never hidden.** The response to a refused submit withholds the form's deferred containers again, as every full response does. Their fields keep the reader's entries and the server's messages while they are away, and a container holding a refused field is asked for at once, so its message is drawn beside the field, or its tab is marked, even when that tab is closed.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;

Form::make('/projects/1')
    ->method('put')
    ->schema([
        TextInput::make('name')->required(),
        Section::make('Budget')
            ->key('budget')
            ->deferLoading()
            ->schema([
                TextInput::make('budget')->required(),
            ]),
    ]);
```

### Only inside a Page

Deferring only withholds anything when a `Page` serializes a node against a real request. `envelope()` called directly, and an envelope wired by hand outside a `Page`, serialize every deferred node eagerly: with no request there is nothing to decide against, so every deferred node ships in full, exactly as it did before this feature existed.

### Forward compatibility

A withheld node carries one wire prop, `withheld`, naming the trigger its follow-up waits for. A renderer that ignores that prop draws a withheld table's empty state and a withheld container with no content at all, because the rows and the children are simply absent from the response rather than marked as pending. The renderer this package ships understands the prop and paints the loading states described on the pages linked above instead.

### Divergences from Filament v5

Five choices depart from v5's own `deferLoading()` and `Schema::deferLoading()`, deliberately. The table keeps its header row while its rows are withheld; v5 withholds its header row too, so a reader there sees no columns until the table finishes loading, while here the columns are visible from the first response. A table may defer inside an eager region, which has no analogue in v5: its follow-up reloads that region alone rather than the whole page. And v5 defers a table once per component lifetime and never again, while Oriel withholds it again on every full response, so a table briefly shows its loader again after a bulk action. v5 keeps a form's state on the server, so a submit sent before a deferred container loads still carries that container's fields; Oriel's form state lives in the browser, so the form holds the submit until the fields arrive instead. And v5 lets a repeater item, a builder block and a wizard step defer their schemas too; Oriel refuses those, for the reason above.

Design rationale: [ADR-0070 Deferred, lazy, and polled regions](adr/0070-deferred-lazy-and-polled-regions.md), [ADR-0099 Deferring without a region](adr/0099-deferring-without-a-region.md), [ADR-0103 Deferring inside a form](adr/0103-deferring-inside-a-form.md), and [ADR-0120 The small tails](adr/0120-the-small-tails.md) for a wizard step.

Related pages: [Tables getting started](10-tables/01-getting-started.md#deferring-the-loading-of-records), [Section](04-components/02-section.md#deferring-the-loading-of-content), [Fieldset](04-components/07-fieldset.md#deferring-the-loading-of-content), [Grid](04-components/06-grid.md#deferring-the-loading-of-content), [Tabs](04-components/08-tabs.md#deferring-the-loading-of-content), [Wizard](04-components/10-wizard.md#deferring-a-step), [Flex](04-components/09-flex.md#deferring-the-loading-of-content), [Pages](15-pages.md).
