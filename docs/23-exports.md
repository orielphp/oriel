# Exporting records

`ExportAction` writes a table's rows to a CSV and an XLSX file in the background and tells the reader when the files are ready. `ExportBulkAction` does the same for the selected rows. Both are Filament v5's actions, with its exporter classes, its column picker and its queued jobs.

## Defining an exporter

An exporter names the model and the columns a file can carry. Each column is named by the attribute it reads, and a dotted name reads through a relation, which is eager loaded.

```php
use App\Models\User;
use Oriel\Oriel\Exports\ExportColumn;
use Oriel\Oriel\Exports\Exporter;
use Oriel\Oriel\Exports\Models\Export;

class UserExporter extends Exporter
{
    protected static ?string $model = User::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('name'),
            ExportColumn::make('email')->label('Email address'),
            ExportColumn::make('team.name'),
            ExportColumn::make('posts_count')->counts('posts')->enabledByDefault(false),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        return "{$export->successful_rows} users exported.";
    }
}
```

A column takes `label()`, `state()` (a value, or a closure receiving the record), `default()`, `formatStateUsing()`, `limit()`, `words()`, `prefix()`, `suffix()`, `listAsJson()` for a list value, the relation aggregates `counts()`, `exists()`, `avg()`, `max()`, `min()` and `sum()`, `hidden()` and `enabledByDefault()`. A value that starts with `=`, `+`, `-` or `@` can be read as a formula by spreadsheet software, so a column holding user input should call `preventFormulaInjection()`, which prefixes a quote. The header row is treated differently: its labels are typed by the reader in the export modal, so a label that starts that way always gets the quote, whatever a column opts into (Filament writes the labels as typed).

`getOptionsFormComponents()` adds fields under the column list, and their values reach every column closure as `$options`. `modifyQuery()` changes the query the rows come from (what it adds to the where clause is grouped apart from the rest, so an `orWhere` cannot widen the table's own scope, and the action's `modifyQueryUsing()` runs the same way), `getFormats()` chooses the files, and `getFileName()`, `getFileDisk()`, `getCsvDelimiter()` and the `getJob*()` hooks tune the rest, as in Filament.

## Adding the action

Put the action in a table's header or toolbar actions.

```php
use Oriel\Oriel\Schema\Components\ExportAction;
use Oriel\Oriel\Schema\Components\ExportBulkAction;
use Oriel\Oriel\Schema\Components\Table;

public static function table(Table $table): Table
{
    return $table
        ->headerActions([ExportAction::make()->exporter(UserExporter::class)])
        ->toolbarActions([ExportBulkAction::make()->exporter(UserExporter::class)]);
}
```

The modal lists the exporter's columns with a checkbox and a label each, and the reader picks and renames them. `columnMapping(false)` skips the list and exports the columns enabled by default, `columnMappingColumns()` lays the list out in columns, and `enableVisibleTableColumnsByDefault()` starts only the table's visible columns ticked. `maxRows()` refuses a larger export, `chunkSize()` sets how many rows each job writes, `formats()`, `fileName()` and `fileDisk()` override the exporter's, and `modifyQueryUsing()` narrows the query.

`ExportAction` exports the rows the reader sees, searched, filtered and sorted, because its submit carries the page's query string. `ExportBulkAction` exports the selection in the reader's sort. A grouped table exports in the sort alone, as Filament does, without the grouping.

On a resource's list table the action posts to a route the resource registers, so there is nothing more to wire. In a relation manager, give it the manager's route, as its other actions have: `->action(static::getUrl($resource, 'export', $parent))`, or `getUrl($resource, 'export', $parent, ExportBulkAction::KEY)` for the bulk action. For a table on your own page, register a route that rebuilds the table and hands the request over:

```php
Route::post('/users/export/{action}', fn (Request $request, string $action) => UsersPage::usersTable()->export($action, $request));
```

## What the application provides

Exports are queued, as in Filament, so they need a working queue and the job batches table (`php artisan make:queue-batches-table`). The `sync` connection runs an export inside the request. Publish and run Oriel's migration for the `exports` table:

```bash
php artisan vendor:publish --tag=oriel-migrations
php artisan migrate
```

An application whose readers are more than one model calls `Export::polymorphicUserRelationship()` in a service provider's `boot()`, which makes the export's `user` a morph relation; replace the published migration's `user_id` column with `$table->morphs('user')` first. Without it, an export made under a guard whose user is not the configured users model is refused, since it would belong to that model's record holding the same id.

An export belongs to the reader who asked for it, so the route must sit behind authentication. Register the download route in the same middleware group:

```php
use Oriel\Oriel\Exports\OrielExports;

OrielExports::routes();
```

## When the files are ready

A queued export tells its reader with a [database notification](07-notifications.md#database-notifications) whose stored `downloads` hold a signed link per file, and a reader table shows them as links. A synchronous export flashes the same notification as a toast with a download button per file. Only the reader who made the export can download it, the same model and not only the same id, unless an `ExportPolicy` with a `view()` method says otherwise.

The signed link has no expiry because it does not authorize the download: the request must still come from a signed in reader who passes that owner or policy check every time, and the signature only names the guard. Nothing deletes an export by default, as in Filament. Set `oriel.exports.retention_days` in the published config to an age in days, and schedule the prune for the model so the rows and their files go together: `Schedule::command('model:prune', ['--model' => [Export::class]])->daily();`.

## Testing an exporter

`Exporter::test()` formats one record as the file writes it, through your columns:

```php
use App\Exports\UserExporter;
use App\Models\User;

it('writes a user as the file does', function () {
    $user = User::query()->withCount('posts')->firstOrFail();

    expect(UserExporter::test()->export($user))->toBe([$user->name, $user->email, $user->team->name]);
    expect(UserExporter::test(['posts_count' => 'Posts'])->export($user))->toBe([$user->posts_count]);
});
```

Without a map it writes the visible columns that are enabled by default, which is what a reader gets without touching the picker. The record is written as you pass it, so load any count or other aggregate a column reads, as the export's own query does for the file.

Asserting that an export was queued needs nothing from Oriel: the action dispatches a chain through Laravel's bus, so `Bus::fake()` and `Bus::assertChained()` see it, a `PrepareCsvExport` batch followed by the completion.

## Differences from Filament

The modal has no select all and deselect all links: in Filament they are server closures on nested actions, and Oriel's actions post to routes. `enableVisibleTableColumnsByDefault()` reads the columns the table declares visible, since a column the reader hid in the column manager is hidden in the browser only. The action's `csvDelimiter()` is not ported, because Filament's never reaches the file; set the delimiter on the exporter.
