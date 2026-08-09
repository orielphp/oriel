<?php

declare(strict_types=1);

namespace Oriel\Oriel\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The related side of FixtureProject::tasks(), carrying the `estimate` column
 * the fixture's relationship-qualified number constraint aggregates.
 */
class FixtureTask extends Model
{
    protected $table = 'fixture_tasks';

    protected $guarded = [];

    public $timestamps = false;

    /**
     * @return BelongsTo<FixtureProject, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(FixtureProject::class, 'project_id');
    }
}
