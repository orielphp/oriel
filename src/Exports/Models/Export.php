<?php

declare(strict_types=1);

namespace Oriel\Oriel\Exports\Models;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Oriel\Oriel\Exports\Exporter;

/**
 * The export record: who asked, which exporter, where the files are and how far the jobs got.
 * The table is the `create_exports_table` migration this package publishes.
 *
 * @property int $id
 * @property ?int $completed_at
 * @property string $file_disk
 * @property ?string $file_name
 * @property class-string<Exporter> $exporter
 * @property int $processed_rows
 * @property int $total_rows
 * @property int $successful_rows
 * @property int|string $user_id
 */
class Export extends Model
{
    use Prunable;

    #[\Override]
    protected $guarded = [];

    /** @var array<string, string> */
    private array $columnMap = [];

    /** @var array<string, mixed> */
    private array $options = [];

    #[\Override]
    protected function casts(): array
    {
        return [
            'completed_at' => 'timestamp',
            'processed_rows' => 'integer',
            'total_rows' => 'integer',
            'successful_rows' => 'integer',
        ];
    }

    protected static bool $hasPolymorphicUserRelationship = false;

    /**
     * Switch for an application whose readers are more than one model: `user` becomes a MorphTo,
     * over a `user_type` column beside `user_id`.
     */
    public static function polymorphicUserRelationship(bool $condition = true): void
    {
        static::$hasPolymorphicUserRelationship = $condition;
    }

    public static function hasPolymorphicUserRelationship(): bool
    {
        return static::$hasPolymorphicUserRelationship;
    }

    /** @return BelongsTo<Model&Authenticatable, $this>|MorphTo<Model, $this> */
    public function user(): BelongsTo|MorphTo
    {
        if (static::hasPolymorphicUserRelationship()) {
            return $this->morphTo();
        }

        $authenticatable = config('auth.providers.users.model');

        if (! is_string($authenticatable) || ! is_a($authenticatable, Model::class, true) || ! is_a($authenticatable, Authenticatable::class, true)) {
            throw new LogicException('An export belongs to a user, and auth.providers.users.model names no authenticatable Eloquent model.');
        }

        return $this->belongsTo($authenticatable);
    }

    /**
     * @param  array<string, string>  $columnMap
     * @param  array<string, mixed>  $options
     */
    public function getExporter(array $columnMap, array $options): Exporter
    {
        $this->columnMap = $columnMap;
        $this->options = $options;

        return new $this->exporter($this, $columnMap, $options);
    }

    /** @return array<string, string> */
    public function getColumnMap(): array
    {
        return $this->columnMap;
    }

    /** @return array<string, mixed> */
    public function getOptions(): array
    {
        return $this->options;
    }

    public function getFailedRowsCount(): int
    {
        return $this->total_rows - $this->successful_rows;
    }

    public function getFileDisk(): Filesystem
    {
        return Storage::disk($this->file_disk);
    }

    public function getFileDirectory(): string
    {
        return 'oriel_exports'.DIRECTORY_SEPARATOR.$this->id;
    }

    /**
     * Nothing is pruned until `oriel.exports.retention_days` names an age, as v5 keeps every
     * export; `model:prune --model=` then deletes the older ones.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        $days = filter_var(config('oriel.exports.retention_days'), FILTER_VALIDATE_INT);

        return is_int($days) && $days > 0
            ? static::query()->where('created_at', '<=', now()->subDays($days))
            : static::query()->whereRaw('1 = 0');
    }

    protected function pruning(): void
    {
        $this->deleteFileDirectory();
    }

    public function deleteFileDirectory(): void
    {
        $disk = $this->getFileDisk();

        if ($disk->directoryExists($this->getFileDirectory())) {
            $disk->deleteDirectory($this->getFileDirectory());
        }
    }
}
