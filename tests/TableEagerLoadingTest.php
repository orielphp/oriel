<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Table;

/*
 * v5's applyEagerLoading() (`tables/src/Columns/Concerns/InteractsWithTableQuery.php`, called per
 * visible column from `HasRecords::filterTableQuery()`): a column named through a relationship
 * loads that relationship with the rows, so `author.name` is one query for the page, not one per
 * row (ADR-0165 part 3).
 */
class ElCompany extends Model
{
    protected $table = 'el_companies';

    protected $guarded = [];

    public $timestamps = false;
}

class ElAuthor extends Model
{
    protected $table = 'el_authors';

    protected $guarded = [];

    public $timestamps = false;

    /** @var array<string, string> */
    protected $casts = ['meta' => 'array'];

    /** @return BelongsTo<ElCompany, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(ElCompany::class, 'company_id');
    }

    /** @return HasMany<ElPost, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(ElPost::class, 'author_id');
    }
}

class ElComment extends Model
{
    protected $table = 'el_comments';

    protected $guarded = [];

    public $timestamps = false;
}

class ElPost extends Model
{
    protected $table = 'el_posts';

    protected $guarded = [];

    public $timestamps = false;

    /** @var array<string, string> */
    protected $casts = ['meta' => 'array'];

    /** @return BelongsTo<ElAuthor, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(ElAuthor::class, 'author_id');
    }

    /** @return HasMany<ElComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(ElComment::class, 'post_id');
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo('subject');
    }
}

beforeEach(function (): void {
    Schema::create('el_companies', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('el_authors', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('company_id');
        $table->string('name');
        $table->text('meta')->nullable();
    });
    Schema::create('el_posts', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('author_id');
        $table->nullableMorphs('subject');
        $table->string('title');
        $table->text('meta')->nullable();
    });
    Schema::create('el_comments', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('post_id');
        $table->string('body');
    });

    ElCompany::insert([['id' => 1, 'name' => 'Acme'], ['id' => 2, 'name' => 'Zenith']]);
    ElAuthor::insert([
        ['id' => 1, 'company_id' => 1, 'name' => 'Ada', 'meta' => null],
        ['id' => 2, 'company_id' => 2, 'name' => 'Mo', 'meta' => null],
        ['id' => 3, 'company_id' => 1, 'name' => 'Lin', 'meta' => null],
    ]);

    foreach (range(1, 6) as $id) {
        ElPost::insert(['id' => $id, 'author_id' => $id % 3 + 1, 'subject_type' => ElAuthor::class, 'subject_id' => $id % 3 + 1, 'title' => "Post {$id}", 'meta' => json_encode(['tag' => "t{$id}"])]);
        ElComment::insert(['post_id' => $id, 'body' => "Comment {$id}"]);
    }
});

afterEach(function (): void {
    foreach (['el_comments', 'el_posts', 'el_authors', 'el_companies'] as $table) {
        Schema::dropIfExists($table);
    }
});

/**
 * The rows and every statement that read the given table while drawing them.
 *
 * @return array{0: list<array<string, mixed>>, 1: int}
 */
function elDraw(Table $table, string $readsTable): array
{
    $reads = 0;

    DB::listen(function (QueryExecuted $query) use (&$reads, $readsTable): void {
        if (str_contains($query->sql, "from \"{$readsTable}\"")) {
            $reads++;
        }
    });

    app()->instance('request', Request::create('/posts', 'GET'));

    return [$table->toNode()['props']['rows'], $reads];
}

function elPosts(): Table
{
    return Table::make('posts')->query(ElPost::query());
}

it('loads a column\'s relationship with the rows, in one query', function (): void {
    [$rows, $reads] = elDraw(elPosts()->columns([TextColumn::make('title'), TextColumn::make('author.name')]), 'el_authors');

    expect(array_column($rows, 'author.name'))->toBe(['Mo', 'Lin', 'Ada', 'Mo', 'Lin', 'Ada'])
        ->and($reads)->toBe(1);
});

it('loads every hop of a two hop column once', function (): void {
    [$rows, $reads] = elDraw(elPosts()->columns([TextColumn::make('author.company.name')]), 'el_companies');

    expect(array_column($rows, 'author.company.name'))->toBe(['Zenith', 'Acme', 'Acme', 'Zenith', 'Acme', 'Acme'])
        ->and($reads)->toBe(1);
});

it('loads a to-many column\'s relationship once, as v5 does', function (): void {
    [, $reads] = elDraw(elPosts()->columns([TextColumn::make('comments.body')]), 'el_comments');

    expect($reads)->toBe(1);
});

it('loads a polymorphic relationship once per type, and nothing past it', function (): void {
    [$rows, $reads] = elDraw(elPosts()->columns([TextColumn::make('subject.name')]), 'el_authors');

    expect(array_column($rows, 'subject.name'))->toBe(['Mo', 'Lin', 'Ada', 'Mo', 'Lin', 'Ada'])
        ->and($reads)->toBe(1);
});

it('stops at a polymorphic hop, whose related model is unknown until each row names it', function (): void {
    // A blank post's subject() resolves to the post itself, so without the stop the walk would
    // read the post's own author() and ask every subject type for an author it does not have.
    [$rows, $reads] = elDraw(elPosts()->columns([TextColumn::make('subject.author.name')]), 'el_authors');

    expect(array_column($rows, 'subject.author.name'))->toBe([null, null, null, null, null, null])
        ->and($reads)->toBe(1);
});

it('draws a path over a relationship the model lacks as blank, as before, rather than failing the page', function (): void {
    [$rows] = elDraw(elPosts()->columns([TextColumn::make('missing.name')]), 'el_authors');

    expect(array_column($rows, 'missing.name'))->toBe([null, null, null, null, null, null]);
});

it('leaves a JSON path alone, which is no relationship', function (): void {
    [$rows] = elDraw(elPosts()->columns([TextColumn::make('meta.tag')]), 'el_authors');

    expect(array_column($rows, 'meta.tag'))->toBe(['t1', 't2', 't3', 't4', 't5', 't6']);
});

it('keeps an eager load the author declared, constraints included', function (): void {
    $table = Table::make('posts')
        ->query(ElPost::query()->with(['author' => fn (BelongsTo $query) => $query->where('name', '!=', 'Ada')]))
        ->columns([TextColumn::make('author.name')]);

    [$rows, $reads] = elDraw($table, 'el_authors');

    expect(array_column($rows, 'author.name'))->toBe(['Mo', 'Lin', null, 'Mo', 'Lin', null])
        ->and($reads)->toBe(1);
});

it('loads a column\'s relationship on the selection a bulk handler reads, as v5 does', function (string $selection): void {
    $table = elPosts()->columns([TextColumn::make('author.name')])->toolbarActions([BulkAction::make('Archive')->action('/posts/archive')]);

    expect($table->selectedQuery(Request::create('/posts/archive?'.$selection, 'POST'))?->getEagerLoads())->toHaveKey('author');
})->with(['explicit' => 'mode=explicit&records[]=1&records[]=2', 'all' => 'mode=all']);

it('hands a bulk action\'s records the loads, the aggregates and the sort of the table, as v5 does', function (): void {
    $table = elPosts()
        ->columns([TextColumn::make('title')->sortable(), TextColumn::make('author.name'), TextColumn::make('comments_count')->counts('comments')])
        ->toolbarActions([BulkAction::make('Archive')->action('/posts/archive')]);

    $reads = 0;
    DB::listen(function (QueryExecuted $query) use (&$reads): void {
        if (str_contains($query->sql, 'el_authors')) {
            $reads++;
        }
    });

    $records = $table->selectedRecords(Request::create('/posts/archive?mode=explicit&records[]=1&records[]=2&records[]=3&sort=-title', 'POST'));
    $names = $records->map(fn (Model $post): mixed => $post->author?->name)->all();

    expect($records->map(fn (Model $post): mixed => $post->getAttribute('title'))->all())->toBe(['Post 3', 'Post 2', 'Post 1'])
        ->and($records->map(fn (Model $post): mixed => $post->getAttribute('comments_count'))->all())->toBe([1, 1, 1])
        ->and($names)->toHaveCount(3)
        ->and($reads)->toBe(1);
});

it('adds a column\'s aggregate to the selection query a bulk handler streams, in both modes', function (string $selection): void {
    $table = elPosts()
        ->columns([TextColumn::make('title'), TextColumn::make('comments_count')->counts('comments')])
        ->toolbarActions([BulkAction::make('Archive')->action('/posts/archive')]);

    $counts = $table->selectedQuery(Request::create('/posts/archive?'.$selection, 'POST'))?->orderBy('id')->get()
        ->map(fn (Model $post): mixed => $post->getAttribute('comments_count'))->all();

    expect($counts)->toBe([1, 1, 1]);
})->with(['explicit' => 'mode=explicit&records[]=1&records[]=2&records[]=3', 'all' => 'mode=all&deselected[]=4&deselected[]=5&deselected[]=6']);

it('loads a column\'s relationship on a relation scoped query, as a relation manager\'s table is', function (): void {
    [$rows, $reads] = elDraw(Table::make('posts')->query(ElAuthor::query()->findOrFail(1)->posts()->getQuery())->columns([TextColumn::make('author.company.name')]), 'el_companies');

    expect(array_column($rows, 'author.company.name'))->toBe(['Acme', 'Acme'])
        ->and($reads)->toBe(1);
});

it('loads no relationship for a hidden column, as v5 loads only its visible columns\' (positive control: the shown one)', function (): void {
    [, $hidden] = elDraw(elPosts()->columns([TextColumn::make('title'), TextColumn::make('author.name')->hidden()]), 'el_authors');
    [, $shown] = elDraw(elPosts()->columns([TextColumn::make('title'), TextColumn::make('author.name')->hidden(false)]), 'el_authors');

    expect($hidden)->toBe(0)
        ->and($shown)->toBe(1);
});

it('loads a toggled hidden column\'s relationship, since its cells ride the page for the reader\'s client side toggle', function (): void {
    [$rows, $reads] = elDraw(elPosts()->columns([TextColumn::make('title'), TextColumn::make('author.name')->toggleable(isToggledHiddenByDefault: true)]), 'el_authors');

    expect($rows[0]['author.name'])->toBe('Mo')
        ->and($reads)->toBe(1);
});
