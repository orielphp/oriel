<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/**
 * ADR-0094, closing the last residue of the reordering row: v5's BelongsToMany
 * branch, which reorders a column on the PIVOT rather than on the related model.
 *
 * Why it needed a branch at all rather than a parameter. Oriel's write is a
 * PERMUTE of the values the claimed rows already hold (ADR-0055 D4), so it
 * touches the sequence column in three places — the held-value read, the
 * null-normalising maximum, and the update — and on a pivot all three address a
 * different table from the one the base query selects from. v5's write is an
 * assign-1..N, so it has ONE place to fork; that asymmetry is the whole of why
 * this is three edits rather than one.
 *
 * v5's own branch re-verified at v5.8.4 (`168ecae`),
 * `tables/src/Concerns/CanReorderRecords.php:29-46`: it gates on
 * `$relationship instanceof BelongsToMany && in_array($orderColumn,
 * $relationship->getPivotColumns())` and forks the key column exactly as this
 * does — the pivot class key under duplicates, `getRelatedPivotKeyName()`
 * otherwise (`:33-35`).
 */
class RpProject extends Model
{
    protected $table = 'rp_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsToMany<RpTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(RpTag::class, 'rp_project_tag', 'project_id', 'tag_id')
            ->withPivot('position');
    }
}

class RpTag extends Model
{
    protected $table = 'rp_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class RpTagsRelationManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $recordTitleAttribute = 'name';

    public function table(Table $table): Table
    {
        return $table
            ->reorderable('position')
            ->reorderUsing('/projects/1/tags/reorder')
            ->columns([TextColumn::make('name')]);
    }
}

/** The same relation under the duplicates regime, which keys rows by the pivot's own id. */
class RpDuplicateTagsRelationManager extends RpTagsRelationManager
{
    protected static bool $allowsDuplicates = true;
}

beforeEach(function (): void {
    Schema::create('rp_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    // The related table carries a `position` of its OWN, deliberately. Without
    // it the wrong-table write fails with a missing-column error, which reads
    // like a schema problem; with it the write SUCCEEDS against the wrong rows,
    // which is the defect this closes and the only shape that proves it.
    Schema::create('rp_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->integer('position')->nullable();
    });

    Schema::create('rp_project_tag', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->foreignId('tag_id');
        $table->integer('position')->nullable();
    });

    RpProject::insert([['id' => 1, 'name' => 'Apollo'], ['id' => 2, 'name' => 'Gemini']]);
    RpTag::insert([
        ['id' => 1, 'name' => 'alpha', 'position' => 901],
        ['id' => 2, 'name' => 'bravo', 'position' => 902],
        ['id' => 3, 'name' => 'charlie', 'position' => 903],
    ]);
    DB::table('rp_project_tag')->insert([
        ['id' => 1, 'project_id' => 1, 'tag_id' => 1, 'position' => 10],
        ['id' => 2, 'project_id' => 1, 'tag_id' => 2, 'position' => 20],
        ['id' => 3, 'project_id' => 1, 'tag_id' => 3, 'position' => 30],
        // Another parent's row, which the permute must never touch.
        ['id' => 4, 'project_id' => 2, 'tag_id' => 1, 'position' => 99],
    ]);
});

afterEach(function (): void {
    Schema::dropIfExists('rp_project_tag');
    Schema::dropIfExists('rp_tags');
    Schema::dropIfExists('rp_projects');
});

/** Every pivot row's position, keyed by the pivot id, read straight off the database. */
function pivotPositions(): array
{
    return DB::table('rp_project_tag')->orderBy('id')->pluck('position', 'id')->all();
}

function tagPositions(): array
{
    return RpTag::query()->orderBy('id')->pluck('position', 'id')->all();
}

function pivotTable(string $manager = RpTagsRelationManager::class): Table
{
    app()->instance('request', Request::create('/projects/1/tags'));

    return $manager::getTable(RpProject::query()->findOrFail(1));
}

it('permutes the PIVOT column and leaves the related table alone', function () {
    $table = pivotTable();

    // Row identity is the related model's key when duplicates are off, which is
    // what v5 keys its own non-duplicate branch by.
    $table->applyReorder(['3', '1', '2']);

    expect(pivotPositions())->toBe([1 => 20, 2 => 30, 3 => 10, 4 => 99])
        ->and(tagPositions())->toBe([1 => 901, 2 => 902, 3 => 903]);
});

it('keys by the pivot\'s own id under the duplicates regime', function () {
    $table = pivotTable(RpDuplicateTagsRelationManager::class);

    // Pivot ids here, not tag ids — and the two happen to coincide for rows 1-3,
    // so the discriminating assertion is the one below it.
    $table->applyReorder(['2', '3', '1']);

    expect(pivotPositions())->toBe([1 => 30, 2 => 10, 3 => 20, 4 => 99]);
});

it('refuses a key belonging to another parent, exactly as the model branch does', function () {
    $table = pivotTable();

    // Pivot row 4 is Gemini's. Its tag key (1) IS in scope for Apollo, so the
    // claim that must fail is one naming a tag Apollo does not have.
    RpTag::insert([['id' => 9, 'name' => 'orphan', 'position' => null]]);

    expect(fn () => $table->validateReorder(Request::create('/x', 'PATCH', ['keys' => ['1', '2', '9']])))
        ->toThrow(ValidationException::class);

    expect(pivotPositions())->toBe([1 => 10, 2 => 20, 3 => 30, 4 => 99]);
});

it('normalises a null pivot sequence from the pivot table\'s own maximum', function () {
    DB::table('rp_project_tag')->where('id', 2)->update(['position' => null]);

    pivotTable()->applyReorder(['2', '1', '3']);

    // The maximum is taken over the PIVOT (30, plus Gemini's 99), never over the
    // related table's 900s — which is what the wrong-table read would have found.
    $positions = pivotPositions();

    // The null normalises to 31, which is one above 30 — the maximum over THIS
    // PARENT's pivot rows. Not 902 (the related table's maximum, which the
    // wrong-table read would have found) and not 100 (one above Gemini's 99,
    // which an unscoped pivot query would have given), so the two numbers that
    // could have been wrong are both excluded by the one this asserts.
    // Claimed order is tag 2, tag 1, tag 3 over the sorted multiset [10, 30, 31].
    expect($positions)->toBe([1 => 30, 2 => 10, 3 => 31, 4 => 99])
        ->and(tagPositions())->toBe([1 => 901, 2 => 902, 3 => 903]);
});
