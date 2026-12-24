# Relation managers

`Oriel\Oriel\Resources\RelationManagers\RelationManager` manages one relationship. `table()` and `form()` are instance methods.

Start with `php artisan make:oriel-relation-manager ProjectResource tasks title --generate`. It writes the manager and its form requests.

```php
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

class TasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $storeRequest = StoreTaskRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')->required()]);
    }
}
```

Two steps that Filament does for you are yours here:

1. Register the routes after the owner resource's: `TasksRelationManager::routes(ProjectResource::class)`.
2. Place the table on a page: put `TasksRelationManager::getTable($project)` in an edit or view page's `content()`. Filament's `getRelations` does not exist, and a manager that is not placed draws nothing.

`getOwnerRecord()` reads the parent. Writes ask the related model's policy, after the owner's `update`.

Docs: https://oriel.mintlify.site/resources/relation-managers
