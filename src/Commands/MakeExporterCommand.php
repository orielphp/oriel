<?php

declare(strict_types=1);

namespace Oriel\Oriel\Commands;

use Illuminate\Support\Str;
use Oriel\Oriel\Exports\ExportColumn;
use Oriel\Oriel\Exports\Exporter;
use Oriel\Oriel\Exports\Models\Export;
use RuntimeException;

/** v5's `make:filament-exporter`. */
final class MakeExporterCommand extends MakeCommand
{
    #[\Override]
    protected $signature = 'make:oriel-exporter
        {model : The model, such as Post}
        {--G|generate : Write the columns from the model\'s database table}
        {--model-namespace= : The namespace of the model, App\\Models by default}
        {--F|force : Overwrite the file if it exists}';

    #[\Override]
    protected $description = 'Create a new Oriel exporter';

    #[\Override]
    public function handle(): ?bool
    {
        $name = $this->studlyName('model', 'Exporter');
        $model = $this->modelClass($name);
        $class = $this->namespaced('Exports', "{$name}Exporter");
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

        $this->import(Exporter::class);
        $this->import(Export::class);
        $this->import(Str::class);
        $lines = [];

        foreach ($columns as $column) {
            if ($column->isHidden || $column->isPassword || $column->isToken || $column->kind === 'binary') {
                continue;
            }

            $make = $this->import(ExportColumn::class)."::make('".($column->relation === null ? $column->name : "{$column->relation['name']}.{$column->relation['title']}")."')";

            $lines[] = $make
                .(in_array($column->name, ['id', 'sku', 'uuid'], true) ? "->label('".strtoupper($column->name)."')" : '')
                .($column->kind === 'json' ? '->listAsJson()' : '');
        }

        $this->write([$class => $this->build('exporter', $class, [
            'model' => $this->import($model),
            'label' => Str::snake(class_basename($name), ' '),
            'columns' => $this->lines($lines),
        ])]);

        $this->nextSteps([
            'Add the action to a table\'s headerActions():',
            '    \\Oriel\\Oriel\\Schema\\Components\\ExportAction::make()->exporter(\\'.$class.'::class)',
            'Exports are queued and need the exports table: php artisan vendor:publish --tag=oriel-migrations',
        ]);

        return null;
    }
}
