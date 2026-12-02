<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\QueryBuilder\Aggregate;
use Oriel\Oriel\Schema\QueryBuilder\NumberConstraint;

class RaPost extends Model
{
    protected $table = 'ra_posts';

    public $timestamps = false;

    /** @return MorphMany<RaComment, $this> */
    public function comments(): MorphMany
    {
        return $this->morphMany(RaComment::class, 'commentable');
    }

    /** @return HasManyThrough<RaComment, RaTask, $this> */
    public function throughComments(): HasManyThrough
    {
        return $this->hasManyThrough(RaComment::class, RaTask::class, 'parent_id', 'commentable_id');
    }

    /** @return MorphMany<RaComment, $this> */
    public function approvedComments(): MorphMany
    {
        return $this->morphMany(RaComment::class, 'commentable')->where('approved', true);
    }
}

class RaComment extends Model
{
    use SoftDeletes;

    protected $table = 'ra_comments';

    public $timestamps = false;

    protected $guarded = [];
}

class RaTask extends Model
{
    protected $table = 'ra_tasks';

    public $timestamps = false;

    protected $guarded = [];

    /** @return HasMany<RaTask, $this> */
    public function subtasks(): HasMany
    {
        return $this->hasMany(RaTask::class, 'parent_id');
    }
}

beforeEach(function (): void {
    Schema::create('ra_posts', fn (Blueprint $table) => $table->id());
    Schema::create('ra_comments', function (Blueprint $table): void {
        $table->id();
        $table->morphs('commentable');
        $table->integer('score');
        $table->boolean('approved');
        $table->softDeletes();
    });
    Schema::create('ra_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('parent_id')->nullable();
        $table->integer('estimate');
    });
});

/** @return list<int> */
function raMatching(Model $model, string $attribute, Aggregate $aggregate, string $comparison, int $number): array
{
    $constraint = NumberConstraint::make('n')->attribute($attribute);
    $constraint->bindModel($model);

    return $constraint->aggregation()->compare($model->newQuery(), $aggregate, $comparison, $number)->pluck('id')->all();
}

it('aggregates only the morph type of a MorphMany and the relation method\'s own constraints, as v5 does', function (): void {
    RaPost::query()->insert([['id' => 1], ['id' => 2]]);
    RaComment::query()->insert([
        ['commentable_type' => RaPost::class, 'commentable_id' => 1, 'score' => 1, 'approved' => false],
        ['commentable_type' => RaPost::class, 'commentable_id' => 2, 'score' => 60, 'approved' => true],
        // A video that shares post 1's id: its comment is no comment of post 1.
        ['commentable_type' => 'video', 'commentable_id' => 1, 'score' => 100, 'approved' => true],
    ]);

    expect(raMatching(new RaPost, 'comments.score', Aggregate::Sum, '>=', 50))->toBe([2])
        ->and(raMatching(new RaPost, 'approvedComments.score', Aggregate::Sum, '>=', 1))->toBe([2])
        // POSITIVE CONTROL: post 1's own unapproved comment is aggregated by the unconstrained relation.
        ->and(raMatching(new RaPost, 'comments.score', Aggregate::Sum, '=', 1))->toBe([1]);
});

it('correlates a self relation to the outer row, not the inner row to itself', function (): void {
    RaTask::query()->insert([
        ['id' => 1, 'parent_id' => null, 'estimate' => 1],
        ['id' => 2, 'parent_id' => 1, 'estimate' => 5],
    ]);

    expect(raMatching(new RaTask, 'subtasks.estimate', Aggregate::Sum, '>=', 5))->toBe([1]);
});

it('leaves a soft deleted related row out of the aggregate, as the relation\'s own query does', function (): void {
    RaPost::query()->insert([['id' => 1]]);
    RaComment::query()->insert([
        ['commentable_type' => RaPost::class, 'commentable_id' => 1, 'score' => 40, 'approved' => true],
        ['commentable_type' => RaPost::class, 'commentable_id' => 1, 'score' => 30, 'approved' => true],
    ]);

    expect(raMatching(new RaPost, 'comments.score', Aggregate::Sum, '=', 70))->toBe([1]);

    RaComment::query()->whereKey(2)->delete();

    expect(raMatching(new RaPost, 'comments.score', Aggregate::Sum, '=', 70))->toBe([])
        ->and(raMatching(new RaPost, 'comments.score', Aggregate::Sum, '=', 40))->toBe([1]);
});

it('refuses an aggregate over a through relation, whose sub-select would not correlate', function (): void {
    $constraint = NumberConstraint::make('n')->attribute('throughComments.score');

    expect(fn () => $constraint->bindModel(new RaPost))->toThrow(InvalidArgumentException::class, 'HasManyThrough');
});
