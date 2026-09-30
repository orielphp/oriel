<?php

declare(strict_types=1);

namespace Oriel\Oriel\Imports;

use Carbon\CarbonInterface;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use LogicException;
use Oriel\Oriel\Imports\Downloaders\Contracts\Downloader;
use Oriel\Oriel\Imports\Downloaders\CsvDownloader;
use Oriel\Oriel\Imports\Exceptions\RowImportFailedException;
use Oriel\Oriel\Imports\Models\Import;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Support\GroupedScope;
use Oriel\Oriel\Testing\TestableImport;

/**
 * v5's Importer: the columns a file can fill and how one row becomes one record. A row is remapped
 * from the file's headers to the columns, cast, resolved to a record, validated, filled and saved;
 * a lifecycle hook runs between each step when the importer declares it (`beforeValidate()`,
 * `afterSave()`, `beforeCreate()`, and so on).
 *
 * No step consults a policy, as in v5: an importer that must authorize a row does it in its own
 * resolveRecord() or a hook, and one that may only touch some records scopes the default
 * resolveRecord() through modifyQuery().
 *
 *     class ProjectImporter extends Importer
 *     {
 *         protected static ?string $model = Project::class;
 *
 *         public static function getColumns(): array
 *         {
 *             return [ImportColumn::make('name')->requiredMapping()->rules(['required'])];
 *         }
 *
 *         public static function getCompletedNotificationBody(Import $import): string
 *         {
 *             return "{$import->successful_rows} projects imported.";
 *         }
 *     }
 */
abstract class Importer
{
    /** @var class-string<Model>|null */
    protected static ?string $model = null;

    protected static bool $shouldPreventFormulaInjection = false;

    /** @var list<ImportColumn> */
    private array $cachedColumns;

    /** @var array<string, mixed> */
    protected array $originalData = [];

    /** @var array<string, mixed> */
    protected array $data = [];

    protected ?Model $record = null;

    /**
     * @param  array<string, string>  $columnMap  column name => file header
     * @param  array<string, mixed>  $options
     */
    final public function __construct(
        protected Import $import,
        protected array $columnMap,
        protected array $options,
    ) {}

    /**
     * @param  array<string, string>|null  $columnMap
     * @param  array<string, mixed>  $options
     */
    public static function test(?array $columnMap = null, array $options = [], ?Import $import = null): TestableImport
    {
        return TestableImport::make(static::class, $columnMap, $options, $import);
    }

    /** @param  array<string, mixed>  $data  one file row, keyed by header */
    public function __invoke(array $data): void
    {
        $this->originalData = $this->data = $data;
        $this->record = null;

        $this->remapData();
        $this->castData();

        $this->record = $this->resolveRecord();

        if ($this->record === null) {
            return;
        }

        $exists = $this->record->exists;

        if (! $exists) {
            $this->checkColumnMappingRequirementsForNewRecords();
        }

        $this->callHook('beforeValidate');
        $this->validateData();
        $this->callHook('afterValidate');

        $this->callHook('beforeFill');
        $this->fillRecord();
        $this->callHook('afterFill');

        $this->callHook('beforeSave');
        $this->callHook($exists ? 'beforeUpdate' : 'beforeCreate');
        $this->saveRecord();
        $this->callHook('afterSave');
        $this->callHook($exists ? 'afterUpdate' : 'afterCreate');
    }

    public function remapData(): void
    {
        $data = $this->data;

        foreach ($this->getCachedColumns() as $column) {
            $header = $this->columnMap[$column->getName()] ?? null;

            if (blank($header) || ! array_key_exists($header, $this->data)) {
                continue;
            }

            $data[$column->getName()] = $this->data[$header];
        }

        $this->data = $data;
    }

    public function checkColumnMappingRequirementsForNewRecords(): void
    {
        foreach ($this->getCachedColumns() as $column) {
            $name = $column->getName();

            if (filled($this->columnMap[$name] ?? null) || ! $column->isMappingRequiredForNewRecordsOnly()) {
                continue;
            }

            Validator::validate(
                data: [$name => null],
                rules: [$name => ['required']],
                messages: ["{$name}.required" => trans('oriel::imports.failure_csv.column_mapping_required_for_new_record')],
                attributes: [$name => $column->getLabel() ?? $name],
            );
        }
    }

    public function castData(): void
    {
        foreach ($this->getCachedColumns() as $column) {
            $name = $column->getName();

            if (array_key_exists($name, $this->data)) {
                $this->data[$name] = $column->castState($this->data[$name]);
            }
        }
    }

    /**
     * The record this row writes. v5's default finds the model by its key column, and a row without
     * one fails; a null answer skips the row. Resolution runs through the model's own scopes, so a soft-deleted record is
     * not found unless this override asks for `withTrashed()`.
     */
    public function resolveRecord(): ?Model
    {
        $model = static::getModel();
        $keyName = new $model()->getKeyName();
        $header = $this->columnMap[$keyName] ?? $keyName;

        if (! array_key_exists($header, $this->data)) {
            throw new RowImportFailedException(sprintf('The row has no %s to find its record by.', $header));
        }

        $query = $model::query();

        GroupedScope::run($query, static fn (Builder $scope): Builder => static::modifyQuery($scope));

        return $query->whereKey($this->data[$header])->first();
    }

    /**
     * The query the default resolveRecord() searches, as the exporter's hook narrows what it
     * exports. The default is the whole model, as v5's is: a row naming any key updates that
     * record, so an importer that may only touch some records returns its scope here.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    public static function modifyQuery(Builder $query): Builder
    {
        return $query;
    }

    public function validateData(): void
    {
        Validator::validate($this->data, $this->getValidationRules(), $this->getValidationMessages(), $this->getValidationAttributes());
    }

    /** @return array<string, mixed> */
    public function getValidationRules(): array
    {
        $rules = [];

        foreach ($this->getCachedColumns() as $column) {
            $name = $column->getName();

            if (blank($this->columnMap[$name] ?? null)) {
                continue;
            }

            $rules[$name] = $column->getDataValidationRules();

            if ($column->isMultiple() && ($nested = $column->getNestedRecursiveDataValidationRules()) !== []) {
                $rules["{$name}.*"] = $nested;
            }
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function getValidationMessages(): array
    {
        return [];
    }

    /** @return array<string, string> */
    public function getValidationAttributes(): array
    {
        $attributes = [];

        foreach ($this->getCachedColumns() as $column) {
            $name = $column->getName();
            $attribute = $column->getValidationAttribute();

            if (filled($this->columnMap[$name] ?? null) && $attribute !== null && $attribute !== '') {
                $attributes[$name] = $attribute;
            }
        }

        return $attributes;
    }

    public function fillRecord(): void
    {
        foreach ($this->writableColumns() as $column => $state) {
            $column->fillRecord($state);
        }
    }

    public function saveRecord(): void
    {
        $this->record?->save();

        foreach ($this->writableColumns() as $column => $state) {
            $column->saveRelationships($state);
        }
    }

    /** @return list<ImportColumn> */
    abstract public static function getColumns(): array;

    abstract public static function getCompletedNotificationBody(Import $import): string;

    /**
     * Fields drawn in the modal under the columns; their values reach every row as `$options`.
     *
     * @return list<Component>
     */
    public static function getOptionsFormComponents(): array
    {
        return [];
    }

    /** @return class-string<Model> */
    public static function getModel(): string
    {
        if (static::$model !== null) {
            return static::$model;
        }

        $model = app()->getNamespace().'Models\\'.Str::beforeLast(class_basename(static::class), 'Importer');

        return is_subclass_of($model, Model::class) ? $model : throw new LogicException(sprintf('%s names no $model, and %s is not a model.', static::class, $model));
    }

    /**
     * Neutralizes formula cells in the failure file, as the export column's own switch does. Off by
     * default, as in v5, because the failure file is meant to be corrected and uploaded again.
     */
    public static function preventFormulaInjection(bool $condition = true): void
    {
        static::$shouldPreventFormulaInjection = $condition;
    }

    public static function shouldPreventFormulaInjection(): bool
    {
        return static::$shouldPreventFormulaInjection;
    }

    public static function getFailedRowsDownloader(): Downloader
    {
        return app(CsvDownloader::class);
    }

    public static function getCompletedNotificationTitle(Import $import): string
    {
        return trans('oriel::imports.notifications.completed.title');
    }

    public static function modifyCompletedNotification(Notification $notification, Import $import): Notification
    {
        return $notification;
    }

    /** @return list<object> */
    public function getJobMiddleware(): array
    {
        return [new WithoutOverlapping("import{$this->import->id}")->expireAfter(600)];
    }

    public function getJobRetryUntil(): ?CarbonInterface
    {
        return now()->addDay();
    }

    /** @return int|list<int>|null */
    public function getJobBackoff(): int|array|null
    {
        return [60, 120, 300, 600];
    }

    /** @return list<string> */
    public function getJobTags(): array
    {
        return ["import{$this->import->id}"];
    }

    public function getJobQueue(): ?string
    {
        return null;
    }

    public function getJobConnection(): ?string
    {
        return null;
    }

    public function getJobBatchName(): ?string
    {
        return null;
    }

    /** @return list<ImportColumn> */
    public function getCachedColumns(): array
    {
        return $this->cachedColumns ??= array_map(fn (ImportColumn $column): ImportColumn => $column->importer($this), static::getColumns());
    }

    public function getRecord(): ?Model
    {
        return $this->record;
    }

    /** @return array<string, mixed> */
    public function getOriginalData(): array
    {
        return $this->originalData;
    }

    /** @return array<string, mixed> */
    public function getData(): array
    {
        return $this->data;
    }

    /** @return array<string, mixed> */
    public function getOptions(): array
    {
        return $this->options;
    }

    public function getImport(): Import
    {
        return $this->import;
    }

    /** @return array<string, string> */
    public function getColumnMap(): array
    {
        return $this->columnMap;
    }

    /**
     * The mapped columns this row carries a value for, a blank one skipped when its column says so.
     *
     * @return Generator<ImportColumn, mixed>
     */
    private function writableColumns(): Generator
    {
        foreach ($this->getCachedColumns() as $column) {
            $name = $column->getName();

            if (blank($this->columnMap[$name] ?? null) || ! array_key_exists($name, $this->data)) {
                continue;
            }

            $state = $this->data[$name];

            if (blank($state) && $column->isBlankStateIgnored()) {
                continue;
            }

            yield $column => $state;
        }
    }

    /** v5's CanCallHooks: the importer's own hook, then one per trait, named hook plus trait. */
    private function callHook(string $hook): void
    {
        if (method_exists($this, $hook)) {
            $this->{$hook}();
        }

        foreach (array_unique(array_map(static fn (string $trait): string => $hook.class_basename($trait), class_uses_recursive($this))) as $method) {
            if (method_exists($this, $method)) {
                $this->{$method}();
            }
        }
    }
}
