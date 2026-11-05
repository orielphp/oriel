<?php

declare(strict_types=1);

namespace Oriel\Oriel\Imports\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row the import refused, as the file carried it, with the reason. As in v5, it is pruned after
 * a month.
 *
 * @property array<string, mixed> $data
 * @property ?string $validation_error
 * @property int $import_id
 */
class FailedImportRow extends Model
{
    use Prunable;

    #[\Override]
    protected $guarded = [];

    #[\Override]
    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    /** @return BelongsTo<Import, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<=', now()->subMonth());
    }
}
