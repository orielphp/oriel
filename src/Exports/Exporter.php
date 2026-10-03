<?php

declare(strict_types=1);

namespace Oriel\Oriel\Exports;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Str;
use LogicException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Oriel\Oriel\Exports\Enums\ExportFormat;
use Oriel\Oriel\Exports\Models\Export;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Testing\TestableExport;

/**
 * v5's Exporter: the columns a file can carry and how the export behaves. An application subclasses
 * it per model and names it on ExportAction::exporter().
 *
 *     class UserExporter extends Exporter
 *     {
 *         protected static ?string $model = User::class;
 *
 *         public static function getColumns(): array
 *         {
 *             return [ExportColumn::make('name'), ExportColumn::make('email')];
 *         }
 *
 *         public static function getCompletedNotificationBody(Export $export): string
 *         {
 *             return "{$export->successful_rows} users exported.";
 *         }
 *     }
 */
abstract class Exporter
{
    /** @var class-string<Model>|null */
    protected static ?string $model = null;

    /** @var array<string, ExportColumn>|null */
    private ?array $cachedColumns = null;

    private ?Model $record = null;

    /**
     * @param  array<string, string>  $columnMap  the enabled columns' names, each with the label the reader gave it
     * @param  array<string, mixed>  $options
     */
    final public function __construct(
        protected Export $export,
        protected array $columnMap,
        protected array $options,
    ) {}

    /**
     * @param  array<string, string>|null  $columnMap
     * @param  array<string, mixed>  $options
     */
    public static function test(?array $columnMap = null, array $options = [], ?Export $export = null): TestableExport
    {
        return TestableExport::make(static::class, $columnMap, $options, $export);
    }

    /**
     * One row: each mapped column's value for the record, in the column map's order.
     *
     * @return list<mixed>
     */
    public function __invoke(Model $record): array
    {
        $this->record = $record;

        $row = [];

        foreach ($this->getCachedColumns() as $column) {
            $row[] = $column->record($record)->getFormattedState();
        }

        return $row;
    }

    /** @return list<ExportColumn> */
    abstract public static function getColumns(): array;

    abstract public static function getCompletedNotificationBody(Export $export): string;

    /** @return list<ExportColumn> */
    public static function getVisibleColumns(): array
    {
        return array_values(array_filter(static::getColumns(), static fn (ExportColumn $column): bool => ! $column->isHidden()));
    }

    /**
     * Extra fields drawn under the column list, whose values reach getOptions().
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
        return static::$model ?? throw new LogicException(sprintf('%s names no $model.', static::class));
    }

    public static function getCompletedNotificationTitle(Export $export): string
    {
        return (string) trans('oriel::exports.notifications.completed.title');
    }

    public static function modifyCompletedNotification(Notification $notification, Export $export): Notification
    {
        return $notification;
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    public static function modifyQuery(Builder $query): Builder
    {
        return $query;
    }

    public static function getCsvDelimiter(): string
    {
        return ',';
    }

    /** @return list<object> */
    public function getJobMiddleware(): array
    {
        return [
            (new WithoutOverlapping("export{$this->export->id}"))->expireAfter(600),
        ];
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
        return ["export{$this->export->id}"];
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

    /**
     * The mapped columns, keyed by name, in the column map's order.
     *
     * @return array<string, ExportColumn>
     */
    public function getCachedColumns(): array
    {
        if ($this->cachedColumns !== null) {
            return $this->cachedColumns;
        }

        $declared = [];

        foreach (static::getColumns() as $column) {
            $declared[$column->getName()] = $column;
        }

        $columns = [];

        foreach (array_keys($this->columnMap) as $name) {
            if (isset($declared[$name])) {
                $columns[$name] = $declared[$name]->exporter($this);
            }
        }

        return $this->cachedColumns = $columns;
    }

    public function getRecord(): ?Model
    {
        return $this->record;
    }

    /** @return array<string, mixed> */
    public function getOptions(): array
    {
        return $this->options;
    }

    /** The public disk is refused for files readers download through a signed route. */
    public function getFileDisk(): string
    {
        $disk = config('oriel.exports.disk') ?? config('filesystems.default');
        $disks = config('filesystems.disks');

        if ($disk === 'public' && is_array($disks) && array_key_exists('local', $disks)) {
            return 'local';
        }

        return is_string($disk) ? $disk : 'local';
    }

    public function getFileName(Export $export): string
    {
        return (string) trans('oriel::exports.file_name', [
            'export_id' => $export->id,
            'model' => (string) Str::of(class_basename(static::getModel()))->beforeLast('Resource')->plural()->kebab(),
        ]);
    }

    /** @return list<ExportFormat> */
    public function getFormats(): array
    {
        return [ExportFormat::Csv, ExportFormat::Xlsx];
    }

    public function getXlsxCellStyle(): ?Style
    {
        return null;
    }

    public function getXlsxHeaderCellStyle(): ?Style
    {
        return null;
    }

    public function getXlsxWriterOptions(): ?Options
    {
        return null;
    }

    /** @param  list<mixed>  $values */
    public function makeXlsxHeaderRow(array $values, ?Style $style = null): Row
    {
        return $this->makeXlsxRow($values, $style);
    }

    /** @param  list<mixed>  $values */
    public function makeXlsxRow(array $values, ?Style $style = null): Row
    {
        $cells = array_map(static fn (mixed $value): mixed => is_scalar($value) || $value === null ? $value : (string) json_encode($value), $values);

        return $style === null ? Row::fromValues($cells) : Row::fromValuesWithStyle($cells, $style);
    }

    public function configureXlsxWriterAfterOpen(Writer $writer): Writer
    {
        return $writer;
    }

    public function configureXlsxWriterBeforeClose(Writer $writer): Writer
    {
        return $writer;
    }
}
