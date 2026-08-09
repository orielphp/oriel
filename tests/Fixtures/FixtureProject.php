<?php

declare(strict_types=1);

namespace Oriel\Oriel\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The model the `nodes/rule-builder.json` fixture's relationship constraints
 * are bound to (ADR-0054 slice 2).
 *
 * It exists so the fixture can DESCRIBE a relationship constraint without a
 * database: `Model::isRelation()` calls the method and inspects what it
 * returns, and constructing a HasMany queries nothing. That is also the limit —
 * a `selectable()` constraint resolves its picker options from the related
 * TABLE at serialization, so it cannot be described by a fixture built in a
 * suite with no schema, and the picker's wire shape is pinned by
 * `tests/QueryBuilderTest.php` against a real in-memory table instead.
 */
class FixtureProject extends Model
{
    protected $table = 'fixture_projects';

    protected $guarded = [];

    public $timestamps = false;

    /**
     * @return HasMany<FixtureTask, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(FixtureTask::class, 'project_id');
    }
}
