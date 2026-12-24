<?php

declare(strict_types=1);

namespace Oriel\Oriel\Commands;

use Illuminate\Support\Str;
use Oriel\Oriel\Imports\ImportColumn;
use Oriel\Oriel\Imports\Importer;
use Oriel\Oriel\Imports\Models\Import;
use RuntimeException;

/** v5's `make:filament-importer`. */
final class MakeImporterCommand extends MakeCommand
{
    #[\Override]
    protected $signature = 'make:oriel-importer
        {model : The model, such as Post}
        {--G|generate : Write the columns from the model\'s database table}
        {--model-namespace= : The namespace of the model, App\\Models by default}
        {--F|force : Overwrite the file if it exists}';

    #[\Override]
    protected $description = 'Create a new Oriel importer';

    #[\Override]
    public function handle(): ?bool
    {
        $name = $this->studlyName('model', 'Importer');
        $model = $this->modelClass($name);
        $class = $this->namespaced('Imports', "{$name}Importer");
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
            $this->components->warn("{$model} does not exist yet. The class cannot load without it.");
        }

        $this->import(Importer::class);
        $this->import(Import::class);
        $this->import(Str::class);
        $lines = [];

        foreach ($columns as $column) {
            if ($column->isManaged || $column->isToken || ($column->isHidden && ! $column->isPassword) || in_array($column->kind, ['json', 'binary'], true)) {
                continue;
            }

            $lines[] = $this->importColumn($column);
        }

        $this->write([$class => $this->build('importer', $class, [
            'model' => $this->import($model),
            'label' => Str::snake(class_basename($name), ' '),
            'columns' => $this->lines($lines),
        ])]);

        $this->nextSteps([
            'Add the action to a table\'s headerActions():',
            '    \\Oriel\\Oriel\\Schema\\Components\\ImportAction::make()->importer(\\'.$class.'::class)',
            'Imports are queued and need the imports tables: php artisan vendor:publish --tag=oriel-migrations',
            'resolveRecord() creates a new record for every row. Change it to update existing ones.',
        ]);

        return null;
    }

    private function importColumn(ModelColumns $column): string
    {
        $name = $column->relation['name'] ?? $column->name;
        $line = $this->import(ImportColumn::class)."::make('{$name}')";
        $rules = [];

        if (in_array($column->name, ['sku', 'uuid'], true)) {
            $line .= "->label('".strtoupper($column->name)."')";
        }

        if (! $column->nullable) {
            $line .= '->requiredMapping()';
            $rules[] = 'required';
        }

        if ($column->relation !== null) {
            $line .= '->relationship()';
        } elseif ($column->kind === 'enum' && is_string($column->options)) {
            $line .= '->enum('.$this->import($column->options).'::class)';
        } else {
            [$cast, $type] = match ($column->kind) {
                'boolean' => ['->boolean()', ['boolean']],
                'integer' => ['->integer()', ['integer']],
                'decimal' => ['->numeric()', ['numeric']],
                'date', 'datetime' => ['', ['date']],
                'enum' => ['', ['in:'.implode(',', array_keys(is_array($column->options) ? $column->options : []))]],
                default => ['', [
                    ...(str_contains($column->name, 'email') ? ['email'] : []),
                    ...($column->length === null ? [] : ["max:{$column->length}"]),
                ]],
            };

            $line .= $cast;
            array_push($rules, ...$type);
        }

        if ($column->nullable && $rules !== []) {
            array_unshift($rules, 'nullable');
        }

        return $line.($rules === [] ? '' : '->rules(['.implode(', ', array_map(static fn (string $rule): string => var_export($rule, true), $rules)).'])');
    }
}
