# Importing records

`ImportAction` reads a CSV the reader uploads, maps its headers to your importer's columns, and writes each row to a record in the background. The rows it refuses are kept, and the reader downloads them with the reason for each. It is Filament v5's action, with its importer classes, its column mapper and its queued jobs.

## Defining an importer

An importer names the model and the columns a file can fill. Each column is named by the attribute it writes.

```php
use App\Models\Project;
use Oriel\Oriel\Imports\ImportColumn;
use Oriel\Oriel\Imports\Importer;
use Oriel\Oriel\Imports\Models\Import;

class ProjectImporter extends Importer
{
    protected static ?string $model = Project::class;

    public static function getColumns(): array
    {
        return [
            ImportColumn::make('name')->requiredMapping()->rules(['required', 'max:255']),
            ImportColumn::make('budget')->integer()->rules(['nullable', 'integer']),
            ImportColumn::make('owner')->relationship(resolveUsing: 'email'),
        ];
    }

    public function resolveRecord(): Project
    {
        return Project::query()->firstOrNew(['code' => $this->data['code'] ?? null]);
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        return "{$import->successful_rows} projects imported.";
    }
}
```

A row is remapped from the file's headers to your columns, cast, resolved to a record, validated against each column's `rules()`, filled and saved. `resolveRecord()` decides which record a row writes: return a new model to create, find one to update, or return `null` to skip the row. Declare `beforeValidate()`, `afterValidate()`, `beforeFill()`, `afterFill()`, `beforeSave()`, `afterSave()`, `beforeCreate()`, `afterCreate()`, `beforeUpdate()` or `afterUpdate()` on the importer to run code between the steps. Throw `RowImportFailedException` from any of them to refuse the row with your own message. No step checks a policy, as in Filament, so an importer that must authorize a row does it in `resolveRecord()` or a hook.

The default `resolveRecord()` finds a record by its key column across the whole model, as Filament's does, so a row naming any key updates that record, including records your list never shows. An importer that may only touch some records returns its scope from `modifyQuery(Builder $query): Builder`, the same hook an exporter has, and the default resolution searches through it: a row whose key falls outside it is skipped. The default with no `modifyQuery()` stays unscoped, so scope it whenever the importer targets existing rows.

A column takes `label()`, `rules()` and `nestedRecursiveRules()`, `numeric()` with optional decimal places, `integer()`, `boolean()`, `multiple()` (or `array()`) with a separator, `castStateUsing()`, `fillRecordUsing()`, `ignoreBlankState()`, `relationship()` for a BelongsTo or a BelongsToMany (matched by key, by the columns you name in `resolveUsing`, or by a closure), `sensitive()` to keep a value out of the failed rows file, `enum()` for a backed enum, `example()` or `examples()` and `exampleHeader()` for the example file, and `helperText()` for the mapper.

`enum()` refuses a cell that is not one of the enum's values, before the model's cast would throw on it, and lists the values in the example file:

```php
use App\Enums\ProjectStatus;
use Oriel\Oriel\Imports\ImportColumn;

ImportColumn::make('status')->enum(ProjectStatus::class);
```

A blank cell passes, so add a `required` rule to refuse one. Under `multiple()` each value is checked. The cell is written as read, and the model's own cast turns it into a case. An int-backed case must be written as its own digits, so `1.5`, `01` and `+1` are refused. `examples()` replaces the listed values, and `examples([])` or `example(null)` lists none. An enum given as a closure lists nothing, since it may depend on the row.

A numeric cell is cast as a numeric form field's value is, so `1e2` is `100`. A cell that is not a number keeps Filament's clean up of currency symbols and separators when that leaves a number, so `$1,234.50` is `1234.5`, and otherwise stays as written for the column's rules to refuse.

`getOptionsFormComponents()` adds fields under the mapper, and their values reach every row as `$options`. The `getJob*()` hooks, `getCompletedNotificationTitle()`, `modifyCompletedNotification()` and `getFailedRowsDownloader()` tune the rest, as in Filament.

## Adding the action

Put the action in a table's header actions.

```php
use Oriel\Oriel\Schema\Components\ImportAction;
use Oriel\Oriel\Schema\Components\Table;

public static function table(Table $table): Table
{
    return $table->headerActions([ImportAction::make()->importer(ProjectImporter::class)]);
}
```

The modal asks for the file and links to an example file with each column's header and examples. Once the file is uploaded, it shows a select per column listing the file's headers, each started on Filament's guess: the header matching the column's label, its name or one of its `guess()` values, ignoring case and treating spaces, dashes and underscores alike. A column marked `requiredMapping()` must be mapped. A modal drawn outside a page has no mapper, and the submit maps each column by the same guess, refusing a file that has no header for a required column.

`maxRows()` refuses a longer file, `chunkSize()` sets how many rows each job imports, `headerOffset()` skips rows above the headers, `csvDelimiter()` fixes the delimiter the action otherwise guesses, `options()` passes values to every row, and `fileRules()` adds rules the uploaded file must pass. A file whose headers repeat, or whose content is not text, is refused. The file is read in UTF-8, or converted from the first of Filament's encodings its opening lines are valid in. A hidden or disabled import action answers none of its routes.

On a resource's list table the action posts to routes the resource registers, so there is nothing more to wire. In a relation manager, give it the manager's route, as its other actions have: `->action(static::getUrl($resource, 'import', $parent))`, with the parent's key in `options()` for the importer to write. A manager whose owner is a nested resource's record has no import routes, and neither has a nested resource, because the importer writes in a queued job that does not carry the parent chain. For a table on your own page, the action answers three routes under the url you give it, the submit, `/upload` for the file and `/example` for the example file, so register all three:

```php
Route::post('/projects/import/{action}', fn (Request $request, string $action) => ProjectsPage::projectsTable()->import($action, $request));
Route::post('/projects/import/{action}/upload', fn (Request $request, string $action) => ProjectsPage::projectsTable()->receiveImportUpload($action, $request));
Route::get('/projects/import/{action}/example', fn (string $action) => ProjectsPage::projectsTable()->importExample($action));
```

## What the application provides

Imports are queued, as in Filament, so they need a working queue and the job batches table (`php artisan make:queue-batches-table`). The `sync` connection runs an import inside the request. Publish and run Oriel's migrations for the `imports` and `failed_import_rows` tables:

```bash
php artisan vendor:publish --tag=oriel-migrations
php artisan migrate
```

An application whose readers are more than one model calls `Import::polymorphicUserRelationship()` in a service provider's `boot()`, which makes the import's `user` a morph relation; replace the published migration's `user_id` column with `$table->morphs('user')` first. Without it, an import made under a guard whose user is not the configured users model is refused, since it would belong to that model's record holding the same id.

An import belongs to the reader who uploaded the file, so its routes must sit behind authentication. Register the failed rows download in the same middleware group:

```php
use Oriel\Oriel\Imports\OrielImports;

OrielImports::routes();
```

The uploaded file is capped at 12 MB, the cap Filament inherits from Livewire. Change it with `oriel.imports.max_file_size`, in kilobytes. The upload route sits in your own middleware group, so put `throttle` there to bound how many files one reader parks, and schedule `oriel:prune-uploads` as [File upload](05-forms/13-file-upload.md) describes, since the package never schedules anything. A file that `maxRows()` refuses is deleted at once, as no retry could use it.

## When the import finishes

A queued import tells its reader with a [database notification](07-notifications.md#database-notifications), a warning when some rows failed and a danger when all did, whose stored `downloads` hold a signed link to the failed rows. A synchronous import flashes the same notification as a toast with a download button. Only the reader who uploaded the file can download its failed rows, the same model and not only the same id, unless an `ImportPolicy` with a `view()` method says otherwise.

The failed rows file carries each refused row as uploaded, without its sensitive columns, and an error column. A cell starting with `=`, `+`, `-` or `@` can be read as a formula by spreadsheet software. The file is meant to be corrected and uploaded again, so it is written as uploaded unless the importer calls `preventFormulaInjection()` (or sets `$shouldPreventFormulaInjection`), which prefixes those cells with a quote by the export column's own rule.

A row whose record is soft deleted is not found unless `resolveRecord()` asks for `withTrashed()`: resolution runs through the model's own scopes, so the trashed record stays as it was.

## Events

Three events tell the application about an import's life, each dispatched through Laravel's `event()` so a listener sits in your own service provider. `Oriel\Oriel\Imports\Events\ImportStarted` fires when the reader confirms the column map and the import is created, `ImportChunkProcessed` after each queued chunk with `getProcessedRows()` and `getSuccessfulRows()` for that chunk, and `ImportCompleted` once the last chunk is done, just before the reader is told. All three carry `getImport()`, `getColumnMap()` and `getOptions()`.

```php
use Illuminate\Support\Facades\Event;
use Oriel\Oriel\Imports\Events\ImportCompleted;

Event::listen(ImportCompleted::class, function (ImportCompleted $event): void {
    logger()->info('Import finished', ['import' => $event->getImport()->getKey()]);
});
```

## Testing an importer

`Importer::test()` runs one row through your importer the way a job does, from the remap to the save, hooks included, and asserts how it ended:

```php
use App\Imports\ProjectImporter;
use App\Models\Project;

it('imports a project and refuses a bad budget', function () {
    ProjectImporter::test()
        ->import(['name' => 'Apollo', 'code' => 'AP-1', 'budget' => '1200'])
        ->assertImported();

    expect(Project::query()->where('code', 'AP-1')->value('budget'))->toBe(1200);

    ProjectImporter::test()
        ->import(['name' => 'Gemini', 'code' => 'GE-1', 'budget' => 'lots'])
        ->assertHasErrors(['budget' => 'integer']);
});
```

Each column reads the header of its own name unless you pass a map, `test(['name' => 'Project name'])`, and `options` reach every hook as `$options`. `assertImported()` and `assertSkipped()` tell a saved row from one `resolveRecord()` skipped, `assertHasRowFailure()` catches a `RowImportFailedException` with or without its message, and `assertHasErrors()`, `assertOnlyHasErrors()` and `assertHasNoErrors()` read the row's validation by key, by rule or by message. A rule object is named by its class, so an `enum()` failure is `assertHasErrors(['status' => Enum::class])` with `Illuminate\Validation\Rules\Enum`. `errors()`, `failedRules()` and `getRecord()` return what the row left. The row is really saved, so the test needs the model's table.

Asserting that an import was queued needs nothing from Oriel: the action dispatches through Laravel's bus, so `Bus::fake()` and `Bus::assertBatched()` see its jobs, `ImportCsv` each.

## Differences from Filament

Filament casts a numeric cell by stripping every character but digits, points and minus signs, so `1e2` becomes `12` and a word becomes `0`. Oriel casts a number as a numeric field's value is cast, keeps the strip for a cell it turns into a number, and leaves any other cell for the rules to refuse. The upload lands in Oriel's temporary store under a token bound to the importer and to the action (its key and url), so a token another upload field minted, or a sibling import action's, is refused, and the file is deleted once its rows are queued. The example file is a route rather than a server closure on a nested action. `multiple()` splits on any separator but an empty one, a space included, where Filament treats a blank separator as none. Filament lets an int-backed `enum()` accept `1.5` or `01` as its first case and writes the cell as read; Oriel refuses both.
