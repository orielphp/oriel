# Summaries

A column can carry one or more summaries, rendered in a footer region beneath the table. Four summarizers ship, named as Filament names them, plus a closure escape hatch for anything they cannot express.

```php
use Oriel\Oriel\Schema\Columns\Summarizers\Average;
use Oriel\Oriel\Schema\Columns\Summarizers\Count;
use Oriel\Oriel\Schema\Columns\Summarizers\Range;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('budget')
    ->label('Budget')
    ->numeric()
    ->alignEnd()
    ->summarize([
        Sum::make()->label('Total')->money('USD'),
        Average::make()->label('Average')->money('USD'),
    ])
```

`summarize()` takes one summarizer or an array of them. Several on one column stack inside that column's single footer cell.

## What a summary covers

Two rows, matching Filament exactly.

**This page** covers the rows currently visible: the filtered, sorted set windowed to the current pagination page. It changes as the reader pages.

**Total** covers the whole filtered set, every page. It does not change as the reader pages.

The page row appears only when the filtered set spans more than one page. On a single page the two rows would report identical numbers, and the second one would be noise. Either row can be turned off at the table level.

```php
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('projects')
    ->summaries(page: false)
    ->columns([
        TextColumn::make('name'),
        TextColumn::make('budget')->summarize(Sum::make()),
    ])
```

## Filters and search narrow a summary by construction

This is the property worth understanding, because it is structural rather than something the implementation has to remember.

A summary is computed from the same query the rows are computed from. Not an equivalent query, not a query built by parallel code that applies the same filters: literally the one builder, with the one search applier and the one filter applier, that the visible rows were paginated out of. Applying a filter narrows the footer for the same reason it narrows the rows, and there is no code path in which one could happen without the other.

So a table filtered to active projects totals active projects. A search for "Apollo" totals the matches. Neither needs anything on the summarizer.

The same holds on the `records()` path, and it lands somewhere that surprises people, so it is worth stating directly. A `records()` table never consults the request, which keeps a static table deterministic. Its rows are therefore unfiltered, and its summary covers every declared row. That is the invariant holding, not an exception to it: filtering the footer while the rows above it stayed whole would make the two disagree, which is exactly what the invariant exists to prevent.

## What a summary does not reflect

- **An uncommitted, or just committed, cell edit.** An editable cell posts its own change and patches its own cell back; it does not re-serialize the table. The footer keeps the value it was rendered with until the next navigation.
- **A stale table generally.** The footer is exactly as fresh as the envelope that carried it, and no fresher.
- **Rows the reader cannot see for a reason other than filtering.** Hiding a column through the column manager hides its summary along with it, but hiding is a client concern and never changes what was aggregated.

## Cost

A summarized table costs **two extra aggregate queries per render**: one for the page window, one for the total. That figure is flat in the number of summarizers, because every built-in summarizer's aggregate is merged into a single `select` per row. Four summarizers across three columns still cost two queries.

A custom summarizer built with `using()` cannot be merged, so it adds one round trip per summary row on top.

A grouped table adds a summary row per group, at one more query in total, whatever the number of groups. See [grouping](11-grouping.md#a-summary-row-per-group).

This is opt-in per table. A table with no summarizer emits no summary block on the wire, runs no extra query, and renders no footer.

## Formatting

A summarizer formats itself, independently of the column it sits under.

```php
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('budget')
    ->numeric()
    ->summarize(Sum::make()->money('USD'))
```

The cells read `12,000` and the footer reads `$24,000.00`, which is usually what you want. It is also the only workable design: the column's `formatStateUsing()` closure receives `state`, `record`, and `column`, and a summary has no record, so reusing that slot would hand `null` to closures that legitimately expect a model.

`numeric()` and `money()` are available on every summarizer, along with `prefix()` and `suffix()`. `Sum` and `Average` are numeric-formatted by default, as Filament's are. `Count` and `Range` are not, since a row count reads oddly with thousands separators.

## Custom summarizers

`Summarizer::make()->using()` computes anything the built-ins cannot.

```php
use Oriel\Oriel\Schema\Columns\Summarizers\Summarizer;
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('budget')->summarize(
    Summarizer::make()
        ->label('Highest')
        ->using(fn ($query) => $query->max('budget')),
)
```

The closure's argument depends on the data source, which is the only place in Oriel where one method takes a different signature per source. A `query()` table hands it an Eloquent builder, matching Filament. A `records()` table has no builder, so it hands a `Collection` of the row arrays instead.

## The first column cannot be summarized

The first column's footer cell renders the summary row's heading ("This page", "Total"), spanning across the leading run of columns that carry no summary. So `summarize()` on the first declared column is refused at construction, matching Filament, which documents the same constraint.

That guard sees the declared order only. A reader can hide columns or drag a summarized column into first position through the column manager, and the server never learns it happened. In that case the renderer puts the heading and the value in the same cell rather than dropping the value: losing an author's number to protect a layout rule would be the worse trade.
