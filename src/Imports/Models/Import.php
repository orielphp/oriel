<?php

declare(strict_types=1);

namespace Oriel\Oriel\Imports\Models;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;
use Oriel\Oriel\Imports\Importer;

/**
 * The import record: who uploaded which file, through which importer, and how many of its rows
 * went in. The table is the `create_imports_table` migration this package publishes.
 *
 * @property int $id
 * @property ?int $completed_at
 * @property string $file_name
 * @property string $file_path
 * @property class-string<Importer> $importer
 * @property int $processed_rows
 * @property int $total_rows
 * @property int $successful_rows
 * @property int|string $user_id
 */
class Import extends Model
{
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
            throw new LogicException('An import belongs to a user, and auth.providers.users.model names no authenticatable Eloquent model.');
        }

        return $this->belongsTo($authenticatable);
    }

    /** @return HasMany<FailedImportRow, $this> */
    public function failedRows(): HasMany
    {
        return $this->hasMany(FailedImportRow::class);
    }

    /**
     * @param  array<string, string>  $columnMap
     * @param  array<string, mixed>  $options
     */
    public function getImporter(array $columnMap, array $options): Importer
    {
        $this->columnMap = $columnMap;
        $this->options = $options;

        return new $this->importer($this, $columnMap, $options);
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
}
