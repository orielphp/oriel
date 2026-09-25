<?php

declare(strict_types=1);

namespace Oriel\Oriel\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The model the `nodes/rule-builder.json` fixture's relationship constraints are bound to.
 *
 * It lets the fixture describe a relationship constraint without a database: `Model::isRelation()`
 * calls the method and inspects what it returns, and constructing a HasMany queries nothing. A
 * `selectable()` constraint resolves its picker options from the related table at serialization,
 * so a fixture built with no schema cannot describe it, and `tests/QueryBuilderTest.php` pins the
 * picker's wire shape against a real in-memory table instead.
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
