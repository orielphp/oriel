<?php

declare(strict_types=1);

namespace Oriel\Oriel\Commands;

use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ManageRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\CreateAction;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\ForceDeleteBulkAction;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\RestoreBulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\ViewAction;
use Oriel\Oriel\Schema\Filters\TrashedFilter;
use RuntimeException;

/** v5's `make:filament-resource`. */
final class MakeResourceCommand extends MakeCommand
{
    use GeneratesSchema;

    #[\Override]
    protected $signature = 'make:oriel-resource
        {model : The model, such as Post}
        {--view : Add a View page}
        {--S|simple : Manage records in modals on one page}
        {--soft-deletes : The model soft deletes}
        {--G|generate : Write the form and table from the model\'s database table}
        {--C|cluster= : The cluster the resource belongs to}
        {--record-title-attribute= : The attribute that names a record}
        {--model-namespace= : The namespace of the model, App\\Models by default}
        {--F|force : Overwrite files that exist}';

    #[\Override]
    protected $description = 'Create a new Oriel resource and its pages';

    #[\Override]
    public function handle(): ?bool
    {
        $name = $this->studlyName('model', 'Resource');
        $base = class_basename($name);
        $plural = Str::pluralStudly($base);
        $directory = str_contains($name, '\\') ? Str::beforeLast($name, '\\') : '';
        $model = $this->modelClass($name);
        $resource = $this->namespaced('Resources', "{$name}Resource");
        $pageNamespace = $this->namespaced('Resources\\'.($directory === '' ? '' : $directory.'\\').'Pages');
        $requestNamespace = $this->namespaced('Http\\Requests', $directory);

        $simple = (bool) $this->option('simple');
        $view = (bool) $this->option('view');
        $softDeletes = $this->option('soft-deletes') || $this->softDeletes($model);
        $title = $this->option('record-title-attribute');
        $title = is_string($title) && $title !== '' ? $title : null;

        $columns = [];

        if ($this->option('generate')) {
            if (! class_exists($model)) {
                $this->fail("--generate reads the table of {$model}, which does not exist.");
            }

            try {
                $columns = ModelColumns::of(new $model);
            } catch (RuntimeException $exception) {
                $this->fail($exception->getMessage());
            }
        } elseif (! class_exists($model)) {
            $this->components->warn("{$model} does not exist yet.");
        }

        $pages = $simple
            ? ['index' => ["Manage{$plural}", ManageRecords::class]]
            : array_filter([
                'index' => ["List{$plural}", ListRecords::class],
                'create' => ["Create{$base}", CreateRecord::class],
                'view' => $view ? ["View{$base}", ViewRecord::class] : null,
                'edit' => ["Edit{$base}", EditRecord::class],
            ]);

        $files = [];
        $requests = $simple ? [] : [
            'store' => "{$requestNamespace}\\Store{$base}Request",
            'update' => "{$requestNamespace}\\Update{$base}Request",
        ];

        // The resource.
        $this->import(Resource::class);
        $this->import(Form::class);
        $this->import(Table::class);

        $pageLines = [];
        $properties = '';

        foreach ($requests as $kind => $request) {
            $properties .= "\n    protected static ?string \${$kind}Request = ".$this->import($request)."::class;\n";
        }

        foreach ($pages as $key => [$page]) {
            $pageLines[] = "'{$key}' => ".$this->import("{$pageNamespace}\\{$page}").'::class';
        }

        if ($title !== null) {
            $properties .= "\n    protected static ?string \$recordTitleAttribute = '{$title}';\n";
        }

        $properties .= $this->clusterProperty();

        $fields = $this->formFields($columns);
        $tableColumns = $this->tableColumns($columns);

        if ($tableColumns === []) {
            $attribute = $title ?? (class_exists($model) ? (new $model)->getKeyName() : 'id');
            $tableColumns = [$this->import(TextColumn::class)."::make('{$attribute}')"];
        }

        $record = [];
        $toolbar = [DeleteBulkAction::class];

        if ($view) {
            $record[] = ViewAction::class;
        }

        $record[] = EditAction::class;

        if ($simple) {
            $record[] = DeleteAction::class;
        }

        $methods = '';
        $filters = '';

        if ($softDeletes) {
            if ($simple) {
                array_push($record, ForceDeleteAction::class, RestoreAction::class);
            } else {
                $methods = "\n\n    protected static function recordRouteBindingWithoutScopes(): array\n    {\n        return [".$this->import(SoftDeletingScope::class)."::class];\n    }";
            }

            array_push($toolbar, ForceDeleteBulkAction::class, RestoreBulkAction::class);
            $filters = "\n            ->filters([\n                ".$this->import(TrashedFilter::class)."::make(),\n            ])";
        }

        $make = fn (string $action): string => $this->import($action).'::make()';
        $actions = $filters
            ."\n            ->recordActions([\n".$this->lines(array_map($make, $record), 16)."\n            ])"
            ."\n            ->toolbarActions([\n".$this->lines(array_map($make, $toolbar), 16)."\n            ])";

        $files[$resource] = $this->build('resource', $resource, [
            'model' => $this->import($model),
            'properties' => $properties,
            'fields' => $this->lines($fields),
            'columns' => $this->lines($tableColumns, 16),
            'actions' => $actions,
            'pages' => $this->lines($pageLines),
            'methods' => $methods,
        ]);

        foreach ($pages as $key => [$page, $parent]) {
            $class = "{$pageNamespace}\\{$page}";
            $body = '    //';
            $header = [];

            if ($key === 'index' && $simple) {
                $header = [CreateAction::class];
            } elseif ($key === 'edit') {
                $header = [...($view ? [ViewAction::class] : []), DeleteAction::class, ...($softDeletes ? [ForceDeleteAction::class, RestoreAction::class] : [])];
            }

            $this->import($parent);

            if ($header !== []) {
                $body = "    protected function getHeaderActions(): array\n    {\n        return [\n".$this->lines(array_map($make, $header))."\n        ];\n    }";
            }

            $files[$class] = $this->build('record-page', $class, ['parent' => class_basename($parent), 'body' => $body]);
        }

        $schemas = [];

        foreach ($requests as $request) {
            $schemas[$request] = fn (): string => $this->import($resource).'::requestForm()';
        }

        $files += $this->requests($schemas);

        $this->write($files);

        $steps = [
            'Register the routes in routes/web.php, inside the middleware that should own them:',
            "    \\{$resource}::routes();",
            'A model with no policy lets every request through. Write one to restrict it.',
        ];

        if ($softDeletes && class_exists($model) && ! $this->softDeletes($model)) {
            $steps[] = "Add the SoftDeletes trait to {$model}, or the restore routes are not bound.";
        }

        $this->nextSteps($steps);

        return null;
    }
}
