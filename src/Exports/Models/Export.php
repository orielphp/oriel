<?php

declare(strict_types=1);

namespace Oriel\Oriel\Exports\Models;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Oriel\Oriel\Exports\Exporter;

/**
 * v5's export record: who asked, which exporter, where the files are and how far the jobs got.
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
    protected $guarded = [];

    /** @var array<string, string> */
    private array $columnMap = [];

    /** @var array<string, mixed> */
    private array $options = [];

    protected function casts(): array
    {
        return [
            'completed_at' => 'timestamp',
            'processed_rows' => 'integer',
            'total_rows' => 'integer',
            'successful_rows' => 'integer',
        ];
    }

    /** @return BelongsTo<Model&Authenticatable, $this> */
    public function user(): BelongsTo
    {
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

    public function deleteFileDirectory(): void
    {
        $disk = $this->getFileDisk();

        if ($disk->directoryExists($this->getFileDirectory())) {
            $disk->deleteDirectory($this->getFileDirectory());
        }
    }
}
