<?php

declare(strict_types=1);

namespace Oriel\Oriel\Commands;

use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\TimePicker;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Enums\Operation;

/**
 * The form fields and table columns `--generate` writes for a resource or a relation manager.
 *
 * @internal
 */
trait GeneratesSchema
{
    /**
     * @param  list<ModelColumns>  $columns
     * @return list<string>
     */
    private function formFields(array $columns): array
    {
        $fields = [];

        foreach ($columns as $column) {
            if ($column->isManaged || $column->isToken || ($column->isHidden && ! $column->isPassword)) {
                continue;
            }

            if ($column->kind === 'json' || $column->kind === 'binary') {
                $this->components->warn(sprintf('No field generated for the %s column "%s".', $column->kind, $column->name));

                continue;
            }

            $required = $column->nullable ? '' : '->required()';
            $make = fn (string $field): string => $this->import($field)."::make('{$column->name}')";

            $fields[] = match (true) {
                $column->relation !== null => $make(Select::class)."->relationship('{$column->relation['name']}', '{$column->relation['title']}')".$required,
                $column->kind === 'enum' => $make(Select::class).'->options('.$this->optionsExpression($column).')'.$required,
                $column->kind === 'boolean' => $make(Toggle::class),
                $column->kind === 'date' => $make(DatePicker::class).$required,
                $column->kind === 'datetime' => $make(DateTimePicker::class).$required,
                $column->kind === 'time' => $make(TimePicker::class).$required,
                $column->kind === 'text' => $make(Textarea::class).$required.'->columnSpanFull()',
                // Hidden attributes never prefill an edit form, so a password is asked for on create alone.
                $column->isPassword => $make(TextInput::class).'->password()'.$required.'->visibleOn('.$this->import(Operation::class).'::Create)',
                default => $make(TextInput::class)
                    .match (true) {
                        $column->kind === 'integer' => '->integer()',
                        $column->kind === 'decimal' => '->numeric()',
                        str_contains($column->name, 'email') => '->email()',
                        str_contains($column->name, 'phone') || $column->name === 'tel' => '->tel()',
                        $column->name === 'url' || str_ends_with($column->name, '_url') || $column->name === 'website' => '->url()',
                        default => '',
                    }
                .$required
                .($column->kind === 'string' && $column->length !== null ? "->maxLength({$column->length})" : ''),
            };
        }

        return $fields;
    }

    /**
     * @param  list<ModelColumns>  $columns
     * @return list<string>
     */
    private function tableColumns(array $columns): array
    {
        $lines = [];

        foreach ($columns as $column) {
            if ($column->isKey || $column->isToken || $column->isHidden || $column->isPassword || in_array($column->kind, ['text', 'json', 'binary'], true)) {
                continue;
            }

            $make = fn (string $class, ?string $name = null): string => $this->import($class)."::make('".($name ?? $column->name)."')";
            $date = match ($column->kind) {
                'date' => '->date()',
                'datetime' => '->dateTime()',
                default => '',
            };

            $lines[] = match (true) {
                $column->relation !== null => $make(TextColumn::class, "{$column->relation['name']}.{$column->relation['title']}").'->searchable()->sortable()',
                // The timestamps and soft delete stamp Eloquent keeps: there, but off until asked for.
                $column->isManaged => $make(TextColumn::class)."{$date}->sortable()->toggleable(isToggledHiddenByDefault: true)",
                $column->kind === 'boolean' => $make(IconColumn::class).'->boolean()',
                $column->kind === 'enum' => $make(TextColumn::class).'->badge()->sortable()',
                $column->kind === 'integer', $column->kind === 'decimal' => $make(TextColumn::class).'->numeric()->sortable()',
                $column->kind === 'string' && $column->isImage() => $make(ImageColumn::class),
                $column->kind === 'string' => $make(TextColumn::class).'->searchable()',
                default => $make(TextColumn::class).$date.'->sortable()',
            };
        }

        return $lines;
    }

    private function optionsExpression(ModelColumns $column): string
    {
        if (is_string($column->options)) {
            return $this->import($column->options).'::class';
        }

        $pairs = [];

        foreach ($column->options ?? [] as $value => $label) {
            $pairs[] = var_export((string) $value, true).' => '.var_export($label, true);
        }

        return '['.implode(', ', $pairs).']';
    }
}
