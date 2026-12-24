<?php

declare(strict_types=1);

namespace Oriel\Oriel\Commands;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Filters\TrashedFilter;
use RuntimeException;

/** v5's `make:filament-relation-manager`. */
final class MakeRelationManagerCommand extends MakeCommand
{
    use GeneratesSchema;

    #[\Override]
    protected $signature = 'make:oriel-relation-manager
        {resource : The resource, such as PostResource}
        {relationship : The relationship method on its model, such as comments}
        {recordTitleAttribute : The attribute that names a related record}
        {--view : Add a view action}
        {--attach : Add attach and detach actions, for a BelongsToMany or MorphToMany}
        {--associate : Add associate and dissociate actions, for a HasMany or MorphMany}
        {--soft-deletes : The related model soft deletes}
        {--G|generate : Write the form and table from the related model\'s database table}
        {--F|force : Overwrite the file if it exists}';

    #[\Override]
    protected $description = 'Create a new Oriel relation manager';

    #[\Override]
    public function handle(): ?bool
    {
        $name = $this->studlyName('resource', 'Resource');
        $base = class_basename($name);
        $directory = str_contains($name, '\\') ? Str::beforeLast($name, '\\') : '';
        $resource = $this->namespaced('Resources', "{$name}Resource");
        $relationship = $this->argument('relationship');
        $relationship = is_string($relationship) ? $relationship : '';
        $title = $this->argument('recordTitleAttribute');
        $title = is_string($title) ? $title : '';

        $class = $this->namespaced('Resources\\'.($directory === '' ? '' : $directory.'\\').'RelationManagers', Str::studly($relationship).'RelationManager');
        $owner = class_exists($resource) && is_subclass_of($resource, \Oriel\Oriel\Resources\Resource::class) ? $resource::getModel() : $this->modelClass($name);
        $relation = class_exists($owner) ? ModelColumns::invoke(new $owner, $relationship) : null;
        $related = $relation?->getRelated();

        if (($error = $this->mismatch($relation, $owner, $relationship)) !== null) {
            $this->fail($error);
        }

        $softDeletes = $this->option('soft-deletes') || ($related !== null && $this->softDeletes($related::class));
        $columns = [];

        if ($this->option('generate') && $related !== null) {
            // The relation writes its own keys, so they are no field of the child's.
            $written = match (true) {
                $relation instanceof MorphOneOrMany => [$relation->getForeignKeyName(), $relation->getMorphType()],
                $relation instanceof HasOneOrMany => [$relation->getForeignKeyName()],
                default => [],
            };

            try {
                $columns = array_values(array_filter(ModelColumns::of($related), static fn (ModelColumns $column): bool => ! in_array($column->name, $written, true)));
            } catch (RuntimeException $exception) {
                $this->fail($exception->getMessage());
            }
        }

        $requestBase = $base.Str::studly(Str::singular($relationship));
        $requestNamespace = $this->namespaced('Http\\Requests', $directory);
        $store = "{$requestNamespace}\\Store{$requestBase}Request";
        $update = "{$requestNamespace}\\Update{$requestBase}Request";

        $this->import(RelationManager::class);
        $this->import(Form::class);
        $this->import(Table::class);
        $resourceName = $this->import($resource);
        $storeName = $this->import($store);
        $updateName = $this->import($update);

        // createAction() draws form(), so it must declare a field.
        $fields = $this->formFields($columns) ?: [$this->import(TextInput::class)."::make('{$title}')->required()"];
        $tableColumns = $this->tableColumns($columns) ?: [$this->import(TextColumn::class)."::make('{$title}')->searchable()->sortable()"];

        $header = ['createAction'];
        $record = $this->option('view') ? ['viewAction', 'editAction'] : ['editAction'];
        $toolbar = [];

        if ($this->option('attach')) {
            $header[] = 'attachAction';
            $record[] = 'detachAction';
            $toolbar[] = 'detachBulkAction';
        }

        if ($this->option('associate')) {
            $header[] = 'associateAction';
            $record[] = 'dissociateAction';
            $toolbar[] = 'dissociateBulkAction';
        }

        $record[] = 'deleteAction';
        $toolbar[] = 'deleteBulkAction';
        $filters = '';
        $methods = '';

        if ($softDeletes) {
            array_push($record, 'forceDeleteAction', 'restoreAction');
            array_push($toolbar, 'forceDeleteBulkAction', 'restoreBulkAction');
            $filters = "\n            ->filters([\n                ".$this->import(TrashedFilter::class)."::make(),\n            ])";
            $methods = "\n\n    protected static function recordRouteBindingWithoutScopes(): array\n    {\n        return [".$this->import(SoftDeletingScope::class)."::class];\n    }";
        }

        $call = static fn (string $action): string => "\$owned->{$action}()";
        $actions = $filters;

        foreach (['headerActions' => $header, 'recordActions' => $record, 'toolbarActions' => $toolbar] as $method => $list) {
            $actions .= "\n            ->{$method}([\n".$this->lines(array_map($call, $list), 16)."\n            ])";
        }

        $files = [$class => $this->build('relation-manager', $class, [
            'relationship' => $relationship,
            'title' => $title,
            'resource' => $resourceName,
            'storeRequest' => $storeName,
            'updateRequest' => $updateName,
            'fields' => $this->lines($fields),
            'columns' => $this->lines($tableColumns, 16),
            'actions' => $actions,
            'methods' => $methods,
        ])];

        $schemas = [];

        foreach ([$store => 'Create', $update => 'Edit'] as $request => $operation) {
            $schemas[$request] = fn (): string => $this->import($class).'::relationshipForm('.$this->import(Operation::class)."::{$operation})"
                .($related === null ? '' : '->model('.$this->import($related::class).'::class)');
        }

        $files += $this->requests($schemas);

        $this->write($files);

        if (! class_exists($resource)) {
            $this->components->warn("{$resource} does not exist yet.");
        }

        $steps = [
            'Register the routes in routes/web.php, after the resource\'s own:',
            "    \\{$class}::routes(\\{$resource}::class);",
            'Then place the table in the content() of the resource\'s edit page:',
            "    \\{$class}::getTable(\$this->getRecord())",
        ];

        if ($softDeletes && $related !== null && ! $this->softDeletes($related::class)) {
            $steps[] = 'Add the SoftDeletes trait to '.$related::class.', or the table throws on its restore actions.';
        }

        $this->nextSteps($steps);

        return null;
    }

    /**
     * Why the relationship cannot take what was asked of it, or nothing.
     *
     * @param  Relation<Model, Model, mixed>|null  $relation
     */
    private function mismatch(?Relation $relation, string $owner, string $relationship): ?string
    {
        if ($relation === null) {
            return $this->option('generate') ? "--generate needs {$owner}::{$relationship}() to find the related model." : null;
        }

        if ($this->option('attach') && ! $relation instanceof BelongsToMany) {
            return '--attach is for a BelongsToMany or MorphToMany relationship.';
        }

        if ($this->option('associate') && ! $relation instanceof HasMany && ! $relation instanceof MorphMany) {
            return '--associate is for a HasMany or MorphMany relationship.';
        }

        return null;
    }
}
