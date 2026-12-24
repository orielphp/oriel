# Pages and resources

## Pages

Start with `php artisan make:oriel-page Report`.

A page is an invokable class extending `Oriel\Oriel\Page` whose `content()` returns components.

```php
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

class ReportPage extends Page
{
    protected static ?string $title = 'Report';

    protected function content(): array
    {
        return [
            Section::make('Summary')->schema([
                Text::make('Nothing to report.'),
            ]),
        ];
    }
}
```

Register it with `Page::route()`, which also binds the endpoints a reactive form, a searchable select, lazy tab badges and an `action()` closure need. A plain `Route::get()` draws the page only. Override the static `canAccess()` to restrict it.

The app renders the `OrielPage` Inertia component, so a new project needs that page, the modal host and the toaster mounted once. See https://oriel.mintlify.site/introduction/getting-started.

## Resources

Start with `php artisan make:oriel-resource Project --generate`. Add `--view`, `--simple` or `--soft-deletes` as needed. It writes the resource, its pages and its form requests.

A resource extends `Oriel\Oriel\Resources\Resource`. `form()`, `table()` and `infolist()` are static and receive the builder to configure.

```php
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static ?string $storeRequest = StoreProjectRequest::class;

    protected static ?string $updateRequest = UpdateProjectRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name')->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable()->sortable(),
        ]);
    }
}
```

- `ProjectResource::routes()` in the routes file. A second argument, `except:`, leaves routes unbound.
- `Resource::getPages()` names the page class per screen. The base classes are `ListRecords`, `CreateRecord`, `ViewRecord` and `EditRecord` in `Oriel\Oriel\Resources\Pages`. Keep `index`. Omit the others for a resource that edits in modals.
- A form request that derives from the form returns `ProjectResource::requestForm()` from its `schema()`.
- `Resource::authorizeMutation()` changes what a write asks of the policy.

Docs: https://oriel.mintlify.site/resources/overview and https://oriel.mintlify.site/pages/overview
