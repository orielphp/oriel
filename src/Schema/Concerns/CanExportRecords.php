<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use AnourValar\EloquentSerialize\Facades\EloquentSerializeFacade;
use Closure;
use Illuminate\Bus\PendingBatch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\PendingChain;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Exports\Enums\ExportFormat;
use Oriel\Oriel\Exports\ExportColumn;
use Oriel\Oriel\Exports\Exporter;
use Oriel\Oriel\Exports\Jobs\CreateXlsxFile;
use Oriel\Oriel\Exports\Jobs\ExportCompletion;
use Oriel\Oriel\Exports\Jobs\PrepareCsvExport;
use Oriel\Oriel\Exports\Models\Export;
use Oriel\Oriel\Http\Precognition;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fieldset;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Support\GroupedScope;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * v5's CanExportRecords, shared by ExportAction and ExportBulkAction: the modal that picks the
 * columns and names them, and the start of the queued export its submit makes.
 *
 * The submit posts to a route that calls {@see self::startExport()}: a resource's or a relation
 * manager's own export route, or an application's route calling Table::export(). The export runs as
 * v5's does, a job batch on the application's queue: a prepare job splits the query's keys into
 * chunk jobs, each writing one CSV file, then the completion job notifies the reader with a signed
 * download link per format, after the XLSX job when XLSX is one.
 */
trait CanExportRecords
{
    /** @var class-string<Exporter>|null */
    private ?string $exporterClass = null;

    /** @var class-string<PrepareCsvExport>|null */
    private ?string $job = null;

    private int|Closure $chunkSize = 100;

    private int|Closure|null $maxRows = null;

    private int|Closure $columnMappingColumns = 1;

    /** @var array<string, mixed>|Closure */
    private array|Closure $exportOptions = [];

    private string|Closure|null $fileDisk = null;

    private string|Closure|null $fileName = null;

    /** @var list<ExportFormat>|Closure|null */
    private array|Closure|null $formats = null;

    private string|Closure|null $csvDelimiter = null;

    private ?Closure $modifyQueryUsing = null;

    private bool|Closure $hasColumnMapping = true;

    private bool|Closure $isEnablingVisibleTableColumnsByDefault = false;

    private string|Closure|null $authGuard = null;

    /** @var list<string>|null the table's own visible columns, handed over by the table */
    private ?array $visibleTableColumnNames = null;

    public function exporter(string $exporter): static
    {
        if (! is_subclass_of($exporter, Exporter::class)) {
            throw new InvalidArgumentException(sprintf('%s is not an Exporter.', $exporter));
        }

        $this->exporterClass = $exporter;

        return $this->composeExportSchema();
    }

    /** @param  class-string<PrepareCsvExport>|null  $job */
    public function job(?string $job): static
    {
        $this->job = $job;

        return $this;
    }

    public function chunkSize(int|Closure $size): static
    {
        $this->chunkSize = $size;

        return $this;
    }

    public function maxRows(int|Closure|null $rows): static
    {
        $this->maxRows = $rows;

        return $this;
    }

    public function columnMappingColumns(int|Closure $columns): static
    {
        $this->columnMappingColumns = $columns;

        return $this->composeExportSchema();
    }

    /** @param  array<string, mixed>|Closure  $options */
    public function options(array|Closure $options): static
    {
        $this->exportOptions = $options;

        return $this;
    }

    public function fileDisk(string|Closure|null $disk): static
    {
        $this->fileDisk = $disk;

        return $this;
    }

    public function fileName(string|Closure|null $name): static
    {
        $this->fileName = $name;

        return $this;
    }

    /** @param  list<ExportFormat>|Closure|null  $formats */
    public function formats(array|Closure|null $formats): static
    {
        $this->formats = $formats;

        return $this;
    }

    /**
     * The delimiter this action's files are written and read with, in place of the exporter's
     * `getCsvDelimiter()`. v5 keeps the value and never reads it; here it reaches the file.
     */
    public function csvDelimiter(string|Closure|null $delimiter): static
    {
        if (is_string($delimiter)) {
            self::csvDelimiterOf($delimiter);
        }

        $this->csvDelimiter = $delimiter;

        return $this;
    }

    public function modifyQueryUsing(?Closure $callback): static
    {
        $this->modifyQueryUsing = $callback;

        return $this;
    }

    public function columnMapping(bool|Closure $condition = true): static
    {
        $this->hasColumnMapping = $condition;

        return $this->composeExportSchema();
    }

    /**
     * Only the table's own visible columns start ticked. They are the ones the table declares
     * visible; a column the reader hid in the column manager is hidden in the browser alone, so it
     * still starts ticked here.
     */
    public function enableVisibleTableColumnsByDefault(bool|Closure $condition = true): static
    {
        $this->isEnablingVisibleTableColumnsByDefault = $condition;

        return $this->composeExportSchema();
    }

    public function authGuard(string|Closure|null $authGuard): static
    {
        $this->authGuard = $authGuard;

        return $this;
    }

    /**
     * The table's declared visible columns, and its export route unless the author named one.
     * Called by the table.
     *
     * @param  list<string>  $visibleColumns
     */
    public function prepareExport(array $visibleColumns, ?string $url): static
    {
        $this->visibleTableColumnNames = $visibleColumns;

        if ($url !== null && ! $this->hasProp('action')) {
            $this->action($url);
        }

        return $this->composeExportSchema();
    }

    /** @return class-string<Exporter> */
    public function getExporter(): string
    {
        return $this->exporterClass ?? throw new LogicException('An export action names no exporter(): pass the Exporter class it exports with.');
    }

    public function exportsSelection(): bool
    {
        return false;
    }

    /**
     * Starts the export the modal's submit asked for: validates the column map and options against
     * the modal's own fields, creates the Export, dispatches the batch and flashes v5's started
     * notification. A selection's keys, when given, replace the query's rows.
     *
     * @param  Builder<covariant Model>|null  $query  null exports every record of the exporter's model
     * @param  list<string>|null  $keys
     */
    public function startExport(Request $request, ?Builder $query = null, ?array $keys = null): SymfonyResponse
    {
        $exporter = $this->getExporter();
        $form = Form::make()->schema($this->componentChildren());
        $rules = $form->getValidationRules($request);

        if ($request->isAttemptingPrecognition()) {
            return Precognition::answer($request, static fn (): array => Validator::make($request->all(), $request->filterPrecognitiveRules($rules), $form->getValidationMessages($request), $form->getValidationAttributes($request))->validate());
        }

        /** @var array<string, mixed> $data */
        $data = Validator::make($request->all(), $rules, $form->getValidationMessages($request), $form->getValidationAttributes($request))->validate();

        $query ??= $exporter::getModel()::query();
        $options = [...$this->getOptions(), ...Arr::except($data, ['columnMap'])];
        $delimiter = self::csvDelimiterOf($this->evaluate($this->csvDelimiter));

        GroupedScope::run($query, static function (Builder $scope) use ($exporter): void {
            self::refuseAnotherBuilder($exporter::modifyQuery($scope), $scope, $exporter.'::modifyQuery()');
        });

        if ($this->modifyQueryUsing !== null) {
            GroupedScope::run($query, function (Builder $scope) use ($options): void {
                self::refuseAnotherBuilder($this->evaluateBuilder($this->modifyQueryUsing, ['query' => $scope, 'options' => $options], $scope, 'modifyQueryUsing()'), $scope, 'modifyQueryUsing()');
            });
        }

        if ($keys !== null) {
            $keys = array_values(array_unique(array_map(static fn (mixed $key): string => is_scalar($key) ? (string) $key : '', $query->clone()->whereKey($keys)->pluck($query->getModel()->getQualifiedKeyName())->all())));
        }

        $totalRows = $keys !== null ? count($keys) : $query->toBase()->getCountForPagination();
        $limit = $query->getQuery()->limit;

        if ($keys === null && is_int($limit)) {
            $totalRows = min($totalRows, $limit);
        }

        $maxRows = $this->evaluate($this->maxRows);

        if (is_int($maxRows) && $maxRows < $totalRows) {
            Notification::make()
                ->title(self::chrome('exports.notifications.max_rows.title'))
                ->body(trans_choice('oriel::exports.notifications.max_rows.body', $maxRows, ['count' => Number::format($maxRows)]))
                ->danger()
                ->send();

            return redirect()->back();
        }

        $columnMap = $this->columnMapFrom($data);

        if ($columnMap === []) {
            Notification::make()
                ->title(self::chrome('exports.notifications.no_columns.title'))
                ->body(self::chrome('exports.notifications.no_columns.body'))
                ->danger()
                ->send();

            return redirect()->back();
        }

        $guard = $this->getAuthGuard();
        $user = auth($guard)->user();

        if (! $user instanceof Model) {
            throw new LogicException('An export belongs to the reader who asked for it, and this request has no authenticated user. Register the export route inside the middleware group that authenticates your readers.');
        }

        // Otherwise the export would belong to the users model's record holding the same id.
        $owner = new Export()->user()->getRelated();

        if (! Export::hasPolymorphicUserRelationship() && ! $user instanceof $owner) {
            throw new LogicException(sprintf('This export is asked for by a %s under the "%s" guard, and an export belongs to the %s model auth.providers.users.model names. For readers of more than one model, call Export::polymorphicUserRelationship().', $user::class, $guard, $owner::class));
        }

        $export = new Export;
        $export->user()->associate($user);
        $export->exporter = $exporter;
        $export->total_rows = $totalRows;

        $instance = $export->getExporter($columnMap, $options);

        $disk = $this->evaluate($this->fileDisk);
        $export->file_disk = is_string($disk) ? $disk : $instance->getFileDisk();
        // Saved once for the key the file name and directory carry.
        $export->save();
        $export->deleteFileDirectory();

        $name = $this->evaluate($this->fileName, ['export' => $export]);
        $export->file_name = is_string($name) ? $name : $instance->getFileName($export);
        $export->save();

        $formats = $this->evaluate($this->formats) ?? $instance->getFormats();
        /** @var list<ExportFormat> $formats */
        $hasCsv = in_array(ExportFormat::Csv, $formats, true);
        $hasXlsx = in_array(ExportFormat::Xlsx, $formats, true);

        $serialized = EloquentSerializeFacade::serialize($query);
        $queue = $instance->getJobQueue();
        $connection = $instance->getJobConnection();
        $batchName = $instance->getJobBatchName();
        $job = $this->job ?? PrepareCsvExport::class;

        // The user relation stays out of the job payloads.
        $export->unsetRelation('user');

        $xlsx = static fn (): CreateXlsxFile => new CreateXlsxFile($export, $columnMap, $options, $delimiter);

        Bus::chain([
            Bus::batch([new $job($export, $serialized, $columnMap, $options, $this->getChunkSize(), $keys, $delimiter)])
                ->allowFailures()
                ->when($queue !== null, static fn (PendingBatch $batch): PendingBatch => $batch->onQueue($queue))
                ->when($connection !== null, static fn (PendingBatch $batch): PendingBatch => $batch->onConnection((string) $connection))
                ->when($batchName !== null, static fn (PendingBatch $batch): PendingBatch => $batch->name((string) $batchName)),
            ...($hasXlsx && ! $hasCsv ? [$xlsx()] : []),
            new ExportCompletion($export, $columnMap, $formats, $options, $guard),
            ...($hasXlsx && $hasCsv ? [$xlsx()] : []),
        ])
            ->when($queue !== null, static fn (PendingChain $chain): PendingChain => $chain->onQueue($queue))
            ->when($connection !== null, static fn (PendingChain $chain): PendingChain => $chain->onConnection($connection))
            ->dispatch();

        // A synchronous export has already notified its reader, persistently.
        if ($connection === 'sync' || ($connection === null && config('queue.default') === 'sync')) {
            return redirect()->back();
        }

        Notification::make()
            ->title(self::chrome('exports.notifications.started.title'))
            ->body(trans_choice('oriel::exports.notifications.started.body', $export->total_rows, ['count' => Number::format($export->total_rows)]))
            ->success()
            ->send();

        return redirect()->back();
    }

    /**
     * v5's label, disabled while its column is unticked and required while ticked, which needs the
     * page's round trip. A modal no page wires draws the label plain; the submit validates it the
     * same way either way.
     */
    private function exportLabelField(ExportColumn $column, bool $reactive): TextInput
    {
        $field = TextInput::make("columnMap.{$column->getName()}.label")
            ->label(self::chrome('exports.modal.label', ['column' => $column->getLabel()]))
            ->hiddenLabel()
            ->default($column->getLabel())
            ->placeholder($column->getLabel());

        return $reactive
            ? $field->disabled(static fn (Get $get): bool => ! (bool) $get('isEnabled'))->required(static fn (Get $get): bool => (bool) $get('isEnabled'))
            : $field;
    }

    /** Before serializing: a modal no page wired is drawn without the round trip. */
    private function composeUnwiredExportSchema(): void
    {
        if (! $this->hasProp('reactive')) {
            $this->composeExportSchema(reactive: false);
        }
    }

    /**
     * v5's label, heading, submit label and width, each only where the author set nothing, read at
     * serialization so the order of the author's calls does not matter.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function withExportChrome(array $props): array
    {
        if ($this->exporterClass === null) {
            return $props;
        }

        $label = Str::of(class_basename($this->exporterClass::getModel()))->headline()->plural();
        $columns = $this->mappingColumns();

        $props['label'] ??= self::chrome('exports.label', ['label' => (string) $label->lower()]);

        /** @var array<string, mixed> $modal */
        $modal = is_object($props['modal'] ?? null) ? (array) $props['modal'] : [];
        $modal['heading'] ??= self::chrome('exports.modal.heading', ['label' => (string) $label]);
        $modal['submitLabel'] ??= self::chrome('exports.modal.submit');
        $modal['width'] ??= match (true) {
            $columns <= 1 => Width::Medium->value,
            $columns === 2 => Width::ThreeExtraLarge->value,
            $columns === 3 => Width::FiveExtraLarge->value,
            default => Width::SevenExtraLarge->value,
        };

        $props['modal'] = (object) $modal;

        return $props;
    }

    /** @return array<string, mixed> */
    public function getOptions(): array
    {
        $options = $this->evaluate($this->exportOptions);

        return is_array($options) ? $options : [];
    }

    private function mappingColumns(): int
    {
        $columns = $this->evaluate($this->columnMappingColumns);

        return is_int($columns) ? $columns : 1;
    }

    public function getChunkSize(): int
    {
        $size = $this->evaluate($this->chunkSize);

        return is_int($size) && $size > 0 ? $size : 100;
    }

    public function getAuthGuard(): string
    {
        $guard = $this->evaluate($this->authGuard) ?? config('auth.defaults.guard');

        return is_string($guard) ? $guard : 'web';
    }

    /**
     * The enabled columns, each with the label the reader gave it, in the exporter's order.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function columnMapFrom(array $data): array
    {
        $map = [];
        $mapping = (bool) $this->evaluate($this->hasColumnMapping);

        foreach ($this->getExporter()::getVisibleColumns() as $column) {
            if (! $mapping) {
                if ($this->startsEnabled($column)) {
                    $map[$column->getName()] = $column->getLabel();
                }

                continue;
            }

            if (! (bool) data_get($data, "columnMap.{$column->getName()}.isEnabled", false)) {
                continue;
            }

            $label = data_get($data, "columnMap.{$column->getName()}.label");
            $map[$column->getName()] = is_string($label) && $label !== '' ? $label : $column->getLabel();
        }

        return $map;
    }

    private function startsEnabled(ExportColumn $column): bool
    {
        if (! (bool) $this->evaluate($this->isEnablingVisibleTableColumnsByDefault) || $this->visibleTableColumnNames === null) {
            return $column->isEnabledByDefault();
        }

        return in_array($column->getName(), $this->visibleTableColumnNames, true) && $column->isEnabledByDefault();
    }

    /**
     * v5's modal: a checkbox and a label per column, the label required while its column is ticked,
     * then the exporter's option fields. v5 also draws select-all and deselect-all links, which are
     * server closures on nested actions; Oriel's actions post to routes, so they are not drawn.
     */
    private function composeExportSchema(bool $reactive = true): static
    {
        if ($this->exporterClass === null) {
            return $this;
        }

        $exporter = $this->exporterClass;
        $fields = [];

        if ((bool) $this->evaluate($this->hasColumnMapping)) {
            $columns = $this->mappingColumns();

            $fields[] = Fieldset::make(self::chrome('exports.modal.columns'))
                ->columns(match (true) {
                    $columns <= 1 => 1,
                    $columns === 2 => ['sm' => 2],
                    $columns === 3 => ['sm' => 2, 'lg' => 3],
                    default => ['sm' => 2, 'md' => 3, 'lg' => $columns],
                })
                ->schema(array_map(fn (ExportColumn $column): Flex => Flex::make([
                    Checkbox::make("columnMap.{$column->getName()}.isEnabled")
                        ->label(self::chrome('exports.modal.is_enabled', ['column' => $column->getLabel()]))
                        ->hiddenLabel()
                        ->default($this->startsEnabled($column))
                        ->live(condition: $reactive)
                        ->grow(false),
                    $this->exportLabelField($column, $reactive),
                ])->verticalAlignment('center'), $exporter::getVisibleColumns()));
        }

        return $this->schema([...$fields, ...$exporter::getOptionsFormComponents()]);
    }

    private static function csvDelimiterOf(mixed $delimiter): ?string
    {
        return match (true) {
            $delimiter === null => null,
            is_string($delimiter) && strlen($delimiter) === 1 => $delimiter,
            default => throw new InvalidArgumentException(sprintf('csvDelimiter() takes a single character such as ";", %s given.', is_string($delimiter) ? '"'.$delimiter.'"' : get_debug_type($delimiter))),
        };
    }

    /**
     * A hook narrows the query it is given in place; a different builder would slip out from under
     * the table's scope, so it is refused as the table's own modifyQueryUsing() refuses it.
     *
     * @param  Builder<covariant Model>  $returned
     * @param  Builder<covariant Model>  $given
     */
    private static function refuseAnotherBuilder(Builder $returned, Builder $given, string $context): void
    {
        if ($returned !== $given) {
            throw new InvalidArgumentException(sprintf('%s must return the builder it was given or nothing; it narrows the query in place, so a different builder would slip out from under the table\'s scope.', $context));
        }
    }
}
