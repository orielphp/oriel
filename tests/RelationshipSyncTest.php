<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Oriel\Oriel\Http\Concerns\ComposesSchemaValidation;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Enums\GridDirection;

// The relationship lifecycle a relationship Select, a CheckboxList and a multiple modal table
// select share: fill from the relation, validate against one query, and write back through it.

class RsyPost extends Model
{
    protected $table = 'rsy_posts';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsToMany<RsyTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(RsyTag::class, 'rsy_post_tag', 'post_id', 'tag_id')->withPivot('weight', 'note');
    }

    /** @return MorphToMany<RsyTag, $this> */
    public function labels(): MorphToMany
    {
        return $this->morphToMany(RsyTag::class, 'taggable', 'rsy_taggables', 'taggable_id', 'tag_id');
    }

    /** @return HasMany<RsyComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(RsyComment::class, 'post_id');
    }

    /** @return HasOne<RsyComment, $this> */
    public function pinned(): HasOne
    {
        return $this->hasOne(RsyComment::class, 'post_id');
    }

    /** @return MorphMany<RsyNote, $this> */
    public function notes(): MorphMany
    {
        return $this->morphMany(RsyNote::class, 'noteable');
    }

    /** @return HasManyThrough<RsyReply, RsyComment, $this> */
    public function replies(): HasManyThrough
    {
        return $this->hasManyThrough(RsyReply::class, RsyComment::class, 'post_id', 'comment_id');
    }

    /** @return BelongsTo<RsyAuthor, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(RsyAuthor::class, 'author_id');
    }

    /** @return BelongsTo<RsyPost, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(RsyPost::class, 'parent_id');
    }

    /** @return BelongsToMany<RsyTag, $this> */
    public function teamATags(): BelongsToMany
    {
        return $this->belongsToMany(RsyTag::class, 'rsy_post_tag', 'post_id', 'tag_id')->where('rsy_tags.team', 'a');
    }

    /** @return BelongsToMany<RsyTag, $this> */
    public function featuredTags(): BelongsToMany
    {
        return $this->belongsToMany(RsyTag::class, 'rsy_post_tag', 'post_id', 'tag_id')->wherePivot('note', 'featured');
    }

    /** @return BelongsToMany<RsyTag, $this> */
    public function featuredTeamATags(): BelongsToMany
    {
        return $this->belongsToMany(RsyTag::class, 'rsy_post_tag', 'post_id', 'tag_id')->wherePivot('note', 'featured')->where('rsy_tags.team', 'a');
    }

    /** @return BelongsToMany<RsyTag, $this> */
    public function weightedTags(): BelongsToMany
    {
        return $this->belongsToMany(RsyTag::class, 'rsy_post_tag', 'post_id', 'tag_id')->wherePivotIn('weight', [1, 2]);
    }

    /** @return HasMany<RsyComment, $this> */
    public function teamAComments(): HasMany
    {
        return $this->hasMany(RsyComment::class, 'post_id')->where('team', 'a');
    }
}

class RsyTag extends Model
{
    use SoftDeletes;

    protected $table = 'rsy_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class RsyComment extends Model
{
    protected $table = 'rsy_comments';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<RsyPost, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(RsyPost::class, 'post_id');
    }

    /** @return MorphToMany<RsyTag, $this> */
    public function labels(): MorphToMany
    {
        return $this->morphToMany(RsyTag::class, 'taggable', 'rsy_taggables', 'taggable_id', 'tag_id');
    }
}

class RsyNote extends Model
{
    protected $table = 'rsy_notes';

    protected $guarded = [];

    public $timestamps = false;
}

class RsyReply extends Model
{
    protected $table = 'rsy_replies';

    protected $guarded = [];

    public $timestamps = false;
}

class RsyAuthor extends Model
{
    protected $table = 'rsy_authors';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<RsyPost, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(RsyPost::class, 'author_id');
    }

    /** @return BelongsTo<RsyAuthor, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(RsyAuthor::class, 'team_lead_id');
    }
}

class RsyTagsTable
{
    public static function configure(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

class RsyQueriedTagsTable
{
    public static function configure(Table $table): Table
    {
        return $table->query(RsyTag::query())->columns([TextColumn::make('name')]);
    }
}

class RsyCommentsTable
{
    public static function configure(Table $table): Table
    {
        return $table->columns([TextColumn::make('body')]);
    }
}

final class RsyPostRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return RsyPostResource::prepareForm(RsyPostResource::form(Form::make()));
    }
}

class RsyPostResource extends Resource
{
    protected static ?string $model = RsyPost::class;

    protected static ?string $storeRequest = RsyPostRequest::class;

    protected static ?string $updateRequest = RsyPostRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('title')->required(),
            Select::make('tags')->multiple()->relationship(titleAttribute: 'name')->pivotData(['note' => 'form']),
            CheckboxList::make('labels')->relationship(titleAttribute: 'name')->disabledOn('create'),
            Select::make('author_id')->relationship('author', 'name'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(RsyPost::query())->columns([TextColumn::make('title')]);
    }
}

beforeEach(function (): void {
    Schema::create('rsy_posts', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
        $table->foreignId('author_id')->nullable();
        $table->foreignId('parent_id')->nullable();
        $table->string('team')->nullable();
    });
    Schema::create('rsy_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('team')->default('a');
        $table->softDeletes();
    });
    Schema::create('rsy_post_tag', function (Blueprint $table): void {
        $table->foreignId('post_id');
        $table->foreignId('tag_id');
        $table->integer('weight')->nullable();
        $table->string('note')->nullable();
    });
    Schema::create('rsy_taggables', function (Blueprint $table): void {
        $table->foreignId('tag_id');
        $table->morphs('taggable');
    });
    Schema::create('rsy_comments', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('post_id')->nullable();
        $table->string('body');
        $table->string('team')->default('a');
    });
    Schema::create('rsy_notes', function (Blueprint $table): void {
        $table->id();
        $table->nullableMorphs('noteable');
        $table->string('body');
    });
    Schema::create('rsy_replies', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('comment_id');
        $table->string('body');
    });
    Schema::create('rsy_authors', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('team')->default('a');
    });

    RsyAuthor::insert([['id' => 1, 'name' => 'Ada', 'team' => 'a'], ['id' => 2, 'name' => 'Grace', 'team' => 'b']]);
    RsyPost::insert([['id' => 1, 'title' => 'One', 'author_id' => 1, 'parent_id' => null, 'team' => 'a'], ['id' => 2, 'title' => 'Two', 'author_id' => null, 'parent_id' => null, 'team' => null]]);
    RsyTag::insert([
        ['id' => 1, 'name' => 'Alpha', 'team' => 'a', 'deleted_at' => null],
        ['id' => 2, 'name' => 'Beta', 'team' => 'a', 'deleted_at' => null],
        ['id' => 3, 'name' => 'Gamma', 'team' => 'b', 'deleted_at' => null],
        ['id' => 4, 'name' => 'Delta', 'team' => 'a', 'deleted_at' => '2026-01-01 00:00:00'],
    ]);
    DB::table('rsy_post_tag')->insert([
        ['post_id' => 1, 'tag_id' => 1, 'weight' => 5, 'note' => null],
        ['post_id' => 1, 'tag_id' => 3, 'weight' => null, 'note' => null],
        ['post_id' => 1, 'tag_id' => 4, 'weight' => null, 'note' => null],
        ['post_id' => 2, 'tag_id' => 2, 'weight' => null, 'note' => null],
    ]);
    DB::table('rsy_taggables')->insert([
        ['tag_id' => 1, 'taggable_type' => RsyPost::class, 'taggable_id' => 1],
        ['tag_id' => 2, 'taggable_type' => 'other', 'taggable_id' => 1],
    ]);
    RsyComment::insert([
        ['id' => 10, 'post_id' => 1, 'body' => 'First', 'team' => 'a'],
        ['id' => 11, 'post_id' => null, 'body' => 'Loose', 'team' => 'a'],
        ['id' => 12, 'post_id' => 2, 'body' => 'Other', 'team' => 'a'],
        ['id' => 13, 'post_id' => 1, 'body' => 'Foreign', 'team' => 'b'],
    ]);
    RsyNote::insert([
        ['id' => 20, 'noteable_type' => RsyPost::class, 'noteable_id' => 1, 'body' => 'Kept'],
        ['id' => 21, 'noteable_type' => null, 'noteable_id' => null, 'body' => 'Free'],
    ]);
    RsyReply::insert([['id' => 30, 'comment_id' => 10, 'body' => 'Reply']]);
});

afterEach(function (): void {
    foreach (['rsy_replies', 'rsy_notes', 'rsy_comments', 'rsy_taggables', 'rsy_post_tag', 'rsy_tags', 'rsy_posts', 'rsy_authors'] as $table) {
        Schema::dropIfExists($table);
    }
});

/**
 * @param  list<mixed>  $schema
 */
function rsyForm(array $schema, ?RsyPost $record = null): Form
{
    $form = Form::make('/rsy-posts')->schema($schema);

    if ($record !== null) {
        $form->record($record);
    }

    return $form->model(RsyPost::class);
}

/**
 * @param  array<string, mixed>  $data
 */
function rsyValidates(Form $form, array $data): bool
{
    return Validator::make($data, $form->getValidationRules(Request::create('/rsy-posts', 'POST', $data)))->passes();
}

/** @return list<int> */
function rsyTagIds(int $post, string $table = 'rsy_post_tag'): array
{
    return DB::table($table)->where($table === 'rsy_post_tag' ? 'post_id' : 'taggable_id', $post)
        ->when($table === 'rsy_taggables', fn ($query) => $query->where('taggable_type', RsyPost::class))
        ->orderBy('tag_id')->pluck('tag_id')->map(fn (mixed $id): int => (int) $id)->all();
}

function rsyTags(): Select
{
    return Select::make('tags')->multiple()->relationship(titleAttribute: 'name');
}

/** @return array<string, mixed> */
function rsyNode(mixed $field, ?RsyPost $record = null): array
{
    $form = rsyForm([$field], $record);

    if ($record !== null) {
        $form->fillRelationships($record);
    }

    return $form->toNode()['children'][0];
}

it('fills a multiple select from its BelongsToMany and syncs it on save, leaving another record\'s rows alone', function (): void {
    $post = RsyPost::findOrFail(1);

    expect(rsyNode(rsyTags(), $post)['props']['default'])->toBe([1, 3]);

    rsyForm([rsyTags()], $post)->saveRelationships($post, ['tags' => ['2', '3']]);

    expect(rsyTagIds(1))->toBe([2, 3, 4])
        ->and(rsyTagIds(2))->toBe([2]);
});

it('writes pivotData() on every row it adds and every row it keeps, as v5\'s syncWithPivotValues does', function (): void {
    $post = RsyPost::findOrFail(1);

    rsyForm([rsyTags()->pivotData(['weight' => 9])], $post)->saveRelationships($post, ['tags' => [1, 2]]);

    expect(DB::table('rsy_post_tag')->where('post_id', 1)->orderBy('tag_id')->pluck('weight', 'tag_id')->all())->toBe([1 => 9, 2 => 9, 4 => null]);
});

it('detaches only what its scope can see, and attaches only what its scope returns', function (): void {
    $post = RsyPost::findOrFail(1);
    $teamA = fn (): Select => rsyTags()->relationship(titleAttribute: 'name', modifyQueryUsing: fn (Builder $query): Builder => $query->where('team', 'a'));

    expect(rsyNode($teamA(), $post)['props']['default'])->toBe([1])
        ->and(rsyValidates(rsyForm([$teamA()]), ['tags' => [1, 2]]))->toBeTrue()
        ->and(rsyValidates(rsyForm([$teamA()]), ['tags' => [1, 3]]))->toBeFalse();

    // Called straight, past validation: team b's Gamma stays attached, and is not attached twice.
    rsyForm([$teamA()], $post)->saveRelationships($post, ['tags' => [2, 3]]);

    expect(rsyTagIds(1))->toBe([2, 3, 4]);

    $fresh = RsyPost::findOrFail(2);
    rsyForm([$teamA()], $fresh)->saveRelationships($fresh, ['tags' => [3, 999]]);

    expect(rsyTagIds(2))->toBe([]);
});

it('cannot attach a trashed record through an orWhere in modifyQueryUsing', function (): void {
    $post = RsyPost::findOrFail(2);
    $widening = fn (): Select => rsyTags()->relationship(titleAttribute: 'name', modifyQueryUsing: fn (Builder $query): Builder => $query->where('team', 'b')->orWhere('name', 'Delta'));

    expect(rsyValidates(rsyForm([$widening()]), ['tags' => [4]]))->toBeFalse()
        ->and(rsyValidates(rsyForm([$widening()]), ['tags' => [3]]))->toBeTrue();

    rsyForm([$widening()], $post)->saveRelationships($post, ['tags' => [3, 4]]);

    expect(rsyTagIds(2))->toBe([2, 3]);
});

it('attaches no record an orWhere would add beside the ones asked for', function (): void {
    $post = RsyPost::findOrFail(2);
    RsyTag::insert(['id' => 5, 'name' => 'Epsilon', 'team' => 'b']);

    rsyForm([rsyTags()->relationship(titleAttribute: 'name', modifyQueryUsing: fn (Builder $query): Builder => $query->where('team', 'b')->orWhere('name', 'Alpha'))], $post)
        ->saveRelationships($post, ['tags' => [3]]);

    expect(rsyTagIds(2))->toBe([2, 3]);
});

it('keeps a trashed record attached, neither filled nor detached, as v5 does', function (): void {
    $post = RsyPost::findOrFail(1);

    rsyForm([rsyTags()], $post)->saveRelationships($post, ['tags' => []]);

    expect(rsyTagIds(1))->toBe([4])
        ->and(rsyNode(rsyTags(), $post)['props'])->not->toHaveKey('default');
});

it('refuses a forged, out-of-scope, non-scalar or single-shaped value, beside the ones it accepts', function (): void {
    $form = fn (): Form => rsyForm([rsyTags()]);

    expect(rsyValidates($form(), ['tags' => ['1', 2]]))->toBeTrue()
        ->and(rsyValidates($form(), ['tags' => []]))->toBeTrue()
        ->and(rsyValidates($form(), ['tags' => [999]]))->toBeFalse()
        ->and(rsyValidates($form(), ['tags' => [4]]))->toBeFalse()
        ->and(rsyValidates($form(), ['tags' => [[1]]]))->toBeFalse()
        ->and(rsyValidates($form(), ['tags' => [true]]))->toBeFalse()
        ->and(rsyValidates($form(), ['tags' => '1']))->toBeFalse()
        ->and(rsyValidates(rsyForm([Select::make('tags')->relationship(titleAttribute: 'name')]), ['tags' => [1]]))->toBeFalse();
});

it('syncs a MorphToMany with its morph type, leaving another type\'s rows alone', function (): void {
    $post = RsyPost::findOrFail(1);
    $labels = fn (): Select => Select::make('labels')->multiple()->relationship(titleAttribute: 'name');

    expect(rsyNode($labels(), $post)['props']['default'])->toBe([1]);

    rsyForm([$labels()], $post)->saveRelationships($post, ['labels' => [2]]);

    expect(rsyTagIds(1, 'rsy_taggables'))->toBe([2])
        ->and(DB::table('rsy_taggables')->where('taggable_type', 'other')->pluck('tag_id')->all())->toBe([2]);
});

it('syncs a single select\'s BelongsToMany to the one record it holds', function (): void {
    $post = RsyPost::findOrFail(2);

    rsyForm([Select::make('tags')->relationship(titleAttribute: 'name')], $post)->saveRelationships($post, ['tags' => '1']);

    expect(rsyTagIds(2))->toBe([1]);
});

it('re-parents a HasMany: every in-scope child released, the picked ones claimed', function (): void {
    $post = RsyPost::findOrFail(1);
    $comments = fn (): Select => Select::make('comments')->multiple()->relationship(titleAttribute: 'body', modifyQueryUsing: fn (Builder $query): Builder => $query->where('team', 'a'));

    expect(rsyNode($comments(), $post)['props']['default'])->toBe([10]);

    rsyForm([$comments()], $post)->saveRelationships($post, ['comments' => [11, 12]]);

    expect(RsyComment::query()->orderBy('id')->pluck('post_id', 'id')->all())->toBe([10 => null, 11 => 1, 12 => 1, 13 => 1]);
});

it('keeps an orWhere inside the HasMany scope: another record\'s child is neither released nor claimed', function (): void {
    $post = RsyPost::findOrFail(1);
    RsyComment::insert(['id' => 14, 'post_id' => null, 'body' => 'Stray', 'team' => 'b']);
    $comments = Select::make('comments')->multiple()->relationship(titleAttribute: 'body', modifyQueryUsing: fn (Builder $query): Builder => $query->where('team', 'a')->orWhere('body', 'Other'));

    rsyForm([$comments], $post)->saveRelationships($post, ['comments' => [10, 14]]);

    expect(RsyComment::query()->orderBy('id')->pluck('post_id', 'id')->all())->toBe([10 => 1, 11 => null, 12 => 2, 13 => 1, 14 => null]);
});

it('claims a MorphMany child with its morph type, an extension v5 never saves', function (): void {
    $post = RsyPost::findOrFail(1);

    rsyForm([Select::make('notes')->multiple()->relationship(titleAttribute: 'body')], $post)->saveRelationships($post, ['notes' => [21]]);

    expect(RsyNote::findOrFail(20)->noteable_id)->toBeNull()
        ->and(RsyNote::findOrFail(21)->only(['noteable_type', 'noteable_id']))->toBe(['noteable_type' => RsyPost::class, 'noteable_id' => 1]);
});

it('fills a HasManyThrough and never writes it, as v5\'s through relations are read-only', function (): void {
    $post = RsyPost::findOrFail(1);
    $replies = fn (): Select => Select::make('replies')->multiple()->relationship(titleAttribute: 'body');

    expect(rsyNode($replies(), $post)['props']['default'])->toBe([30]);

    rsyForm([$replies()], $post)->saveRelationships($post, ['replies' => []]);

    expect(RsyReply::findOrFail(30)->comment_id)->toBe(10);
});

it('claims a HasOne through a single select, as the single picker does', function (): void {
    $post = RsyPost::findOrFail(2);

    rsyForm([Select::make('pinned')->relationship(titleAttribute: 'body')], $post)->saveRelationships($post, ['pinned' => 11]);

    expect(RsyComment::findOrFail(12)->post_id)->toBeNull()
        ->and(RsyComment::findOrFail(11)->post_id)->toBe(2);
});

it('associates a BelongsTo named for its relation, and strips it from the record\'s attributes', function (): void {
    $post = RsyPost::findOrFail(2);
    $form = rsyForm([Select::make('author')->relationship(titleAttribute: 'name'), Select::make('author_id')->relationship('author', 'name')], $post);

    expect($form->withoutRelationships(['author' => 1, 'author_id' => 1, 'title' => 'x']))->toBe(['author_id' => 1, 'title' => 'x']);

    $form->saveRelationships($post, ['author' => '2']);

    expect($post->fresh()->author_id)->toBe(2);
});

it('validates a foreign-key relationship select against its query, which it did not before', function (): void {
    $scoped = fn (): Form => rsyForm([Select::make('author_id')->relationship('author', 'name', fn (Builder $query): Builder => $query->where('team', 'a'))]);

    expect(rsyValidates($scoped(), ['author_id' => 1]))->toBeTrue()
        ->and(rsyValidates($scoped(), ['author_id' => 2]))->toBeFalse()
        ->and(rsyValidates($scoped(), ['author_id' => 999]))->toBeFalse()
        ->and(rsyValidates($scoped(), ['author_id' => null]))->toBeTrue();
});

it('leaves the form\'s own record out under ignoreRecord, in the options and in validation', function (): void {
    $post = RsyPost::findOrFail(1);
    $parent = fn (bool $ignore): Select => Select::make('parent_id')->relationship('parent', 'title', ignoreRecord: $ignore);

    expect(array_column(rsyNode($parent(true), $post)['props']['options'], 'value'))->toBe([2])
        ->and(array_column(rsyNode($parent(false), $post)['props']['options'], 'value'))->toBe([1, 2])
        ->and(rsyValidates(rsyForm([$parent(true)], $post), ['parent_id' => 1]))->toBeFalse()
        ->and(rsyValidates(rsyForm([$parent(true)], $post), ['parent_id' => 2]))->toBeTrue();
});

it('labels options and the current values through getOptionLabelFromRecordUsing(), with no title attribute', function (): void {
    $post = RsyPost::findOrFail(1);
    $node = rsyNode(Select::make('tags')->multiple()->preload()->relationship()->getOptionLabelFromRecordUsing(fn (RsyTag $record): string => "#{$record->name}")->searchable(['name']), $post);

    expect(array_column($node['props']['options'], 'label'))->toContain('#Alpha', '#Beta', '#Gamma')
        ->and($node['props']['default'])->toBe([1, 3]);
});

it('hands $record to modifyQueryUsing on the fill and on the save', function (): void {
    $post = RsyPost::findOrFail(1);
    $seen = [];
    $field = function () use (&$seen): Select {
        return rsyTags()->relationship(titleAttribute: 'name', modifyQueryUsing: function (Builder $query, ?Model $record) use (&$seen): Builder {
            $seen[] = $record?->getKey();

            return $query;
        });
    };

    rsyNode($field(), $post);
    rsyForm([$field()], $post)->saveRelationships($post, ['tags' => [1]]);

    expect(array_unique($seen))->toBe([1]);
});

it('saves no sync field that is disabled, hidden or dehydrated(false), and none disabled even under dehydrated()', function (): void {
    $post = RsyPost::findOrFail(2);

    foreach ([rsyTags()->disabled(), rsyTags()->hidden(), rsyTags()->dehydrated(false), rsyTags()->disabled()->dehydrated()] as $field) {
        rsyForm([$field], $post)->saveRelationships($post, ['tags' => [1]]);
    }

    expect(rsyTagIds(2))->toBe([2]);

    rsyForm([rsyTags()], $post)->saveRelationships($post, ['tags' => [1]]);

    expect(rsyTagIds(2))->toBe([1]);
});

it('refuses a sync field inside a relation container, beside a foreign-key select there', function (): void {
    $contained = fn (mixed $field): Form => Form::make('/x')->schema([Section::make('Author')->relationship('author')->schema([$field])])->model(RsyPost::class);

    expect(fn () => $contained(Select::make('posts')->multiple()->relationship(titleAttribute: 'title'))->withoutRelationships([]))->toThrow(LogicException::class, 'sits in a relation container')
        ->and($contained(Select::make('team_lead_id')->relationship('lead', 'name'))->withoutRelationships(['title' => 'x']))->toBe(['title' => 'x']);
});

it('saves a resource\'s sync fields on update, and writes nothing a disabled one was sent', function (): void {
    RsyPostResource::routes();

    $this->put('/rsy-posts/1', ['title' => 'One', 'tags' => [2], 'labels' => [2], 'author_id' => 2])->assertRedirect()->assertSessionHasNoErrors();

    expect(rsyTagIds(1))->toBe([2, 4])
        ->and(DB::table('rsy_post_tag')->where(['post_id' => 1, 'tag_id' => 2])->value('note'))->toBe('form')
        ->and(rsyTagIds(1, 'rsy_taggables'))->toBe([2])
        ->and(RsyPost::findOrFail(1)->author_id)->toBe(2);

    $this->post('/rsy-posts', ['title' => 'Three', 'tags' => [1], 'labels' => [1]])->assertRedirect()->assertSessionHasNoErrors();

    $three = RsyPost::query()->where('title', 'Three')->sole();

    expect(rsyTagIds($three->id))->toBe([1])
        ->and(rsyTagIds($three->id, 'rsy_taggables'))->toBe([]);
});

it('renders a resource\'s edit page with its sync fields filled from the relations', function (): void {
    RsyPostResource::routes();

    $fields = $this->get('/rsy-posts/1/edit', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope.schema.children.1.children');

    expect(array_column(array_column($fields, 'props'), 'default', 'name'))->toMatchArray(['tags' => [1, 3], 'labels' => [1], 'author_id' => 1]);
});

it('rejects a resource save carrying a forged key, and writes nothing', function (): void {
    RsyPostResource::routes();

    $this->from('/back')->put('/rsy-posts/1', ['title' => 'Changed', 'tags' => [1, 999]])->assertSessionHasErrors(['tags']);

    expect(rsyTagIds(1))->toBe([1, 3, 4])
        ->and(RsyPost::findOrFail(1)->title)->toBe('One');
});

it('offers a checkbox list the BelongsToMany\'s records ordered by title, filled from the relation', function (): void {
    $post = RsyPost::findOrFail(1);
    RsyTag::insert(['id' => 6, 'name' => 'Aardvark', 'team' => 'a']);
    $node = rsyNode(CheckboxList::make('tags')->relationship(titleAttribute: 'name'), $post);

    expect($node['props']['options'])->toBe([['value' => 6, 'label' => 'Aardvark'], ['value' => 1, 'label' => 'Alpha'], ['value' => 2, 'label' => 'Beta'], ['value' => 3, 'label' => 'Gamma']])
        ->and(array_column(rsyNode(CheckboxList::make('tags')->relationship(titleAttribute: 'name', modifyQueryUsing: fn (Builder $query): Builder => $query->orderByDesc('id')))['props']['options'], 'value'))->toBe([6, 3, 2, 1])
        ->and($node['props']['default'])->toBe([1, 3]);

    rsyForm([CheckboxList::make('tags')->relationship(titleAttribute: 'name')->pivotData(['weight' => 1])], $post)->saveRelationships($post, ['tags' => [2]]);

    expect(DB::table('rsy_post_tag')->where('post_id', 1)->orderBy('tag_id')->pluck('weight', 'tag_id')->all())->toBe([2 => 1, 4 => null]);
});

it('describes each option from its record, and carries a static descriptions() map', function (): void {
    $described = rsyNode(CheckboxList::make('tags')->relationship(titleAttribute: 'name')->getOptionDescriptionFromRecordUsing(fn (RsyTag $record): string => "Team {$record->team}"));
    $static = CheckboxList::make('channels')->options(['mail' => 'Mail', 'sms' => 'SMS'])->descriptions(['sms' => 'Text messages'])->toNode();

    expect((array) $described['props']['descriptions'])->toBe([1 => 'Team a', 2 => 'Team a', 3 => 'Team b'])
        ->and(json_encode($described['props']['descriptions']))->toBe('{"1":"Team a","2":"Team a","3":"Team b"}')
        ->and((array) $static['props']['descriptions'])->toBe(['sms' => 'Text messages']);
});

it('flows columns down each column by default, as v5 does, and says so on the wire only for rows', function (): void {
    $list = fn (): CheckboxList => CheckboxList::make('channels')->options(['a' => 'A', 'b' => 'B'])->columns(2);

    expect($list()->toNode()['props'])->not->toHaveKey('gridDirection')
        ->and($list()->gridDirection(GridDirection::Column)->toNode()['props'])->not->toHaveKey('gridDirection')
        ->and($list()->gridDirection(GridDirection::Row)->toNode()['props']['gridDirection'])->toBe('row')
        ->and($list()->gridDirection('row')->toNode()['props']['gridDirection'])->toBe('row')
        ->and(fn () => $list()->gridDirection('diagonal'))->toThrow(InvalidArgumentException::class, 'row" or "column');
});

it('draws a relationship checkbox list\'s affordances over a relation with no records yet, which a static list without options refuses', function (): void {
    RsyTag::query()->forceDelete();

    $node = rsyNode(CheckboxList::make('tags')->relationship(titleAttribute: 'name')->bulkToggleable()->searchable());

    expect($node['props'])->toMatchArray(['bulkToggleable' => true, 'searchable' => true])
        ->and($node['props'])->not->toHaveKey('options')
        ->and(fn () => CheckboxList::make('tags')->bulkToggleable()->toNode())->toThrow(InvalidArgumentException::class, 'no options() to toggle');
});

it('refuses a checkbox list over anything but a BelongsToMany, beside options, and a description closure with no records', function (): void {
    expect(fn () => rsyNode(CheckboxList::make('comments')->relationship(titleAttribute: 'body')))->toThrow(InvalidArgumentException::class, 'syncs a BelongsToMany')
        ->and(fn () => CheckboxList::make('tags')->options(['a' => 'A'])->relationship(titleAttribute: 'name'))->toThrow(InvalidArgumentException::class, 'mutually exclusive')
        ->and(fn () => rsyNode(CheckboxList::make('tags')->relationship(titleAttribute: 'name')->options(['a' => 'A'])))->toThrow(InvalidArgumentException::class, 'mutually exclusive')
        ->and(fn () => CheckboxList::make('tags')->options(['a' => 'A'])->getOptionDescriptionFromRecordUsing(fn (): string => 'x')->toNode())->toThrow(InvalidArgumentException::class, 'no record to describe');
});

function rsyPicker(): ModalTableSelect
{
    return ModalTableSelect::make('tags')->multiple()->relationship(titleAttribute: 'name')->tableConfiguration(RsyTagsTable::class);
}

it('serializes a multiple picker as a multiple select, badged, its table uncapped, every value labelled', function (): void {
    $post = RsyPost::findOrFail(1);
    $node = rsyNode(rsyPicker(), $post);
    $table = $node['slots'][ModalTableSelect::SELECT_ACTION_SLOT][0]['slots']['modal-content'][0]['props'];

    expect($node['props'])->toMatchArray(['multiple' => true, 'badge' => true, 'default' => [1, 3]])
        ->and($node['props']['selectedOptions'])->toBe([['value' => 1, 'label' => 'Alpha'], ['value' => 3, 'label' => 'Gamma']])
        ->and($table)->not->toHaveKey('maxSelectableRecords')
        ->and(rsyNode(rsyPicker()->maxItems(2)->badge(false), $post)['props'])->not->toHaveKey('badge');
});

it('caps a multiple picker\'s table at maxItems(), and validates minItems() and maxItems()', function (): void {
    $table = rsyNode(rsyPicker()->maxItems(2))['slots'][ModalTableSelect::SELECT_ACTION_SLOT][0]['slots']['modal-content'][0]['props'];
    $form = fn (): Form => rsyForm([rsyPicker()->minItems(1)->maxItems(2)]);

    expect($table['maxSelectableRecords'])->toBe(2)
        ->and(rsyValidates($form(), ['tags' => [1]]))->toBeTrue()
        ->and(rsyValidates($form(), ['tags' => [1, 2, 3]]))->toBeFalse()
        ->and(rsyValidates($form(), ['tags' => []]))->toBeFalse();
});

it('syncs a multiple picker with its pivot data, and re-parents a HasMany one', function (): void {
    $post = RsyPost::findOrFail(2);

    rsyForm([rsyPicker()->pivotData(['note' => 'picked'])], $post)->saveRelationships($post, ['tags' => [1, 2]]);

    expect(DB::table('rsy_post_tag')->where('post_id', 2)->orderBy('tag_id')->pluck('note', 'tag_id')->all())->toBe([1 => 'picked', 2 => 'picked']);

    rsyForm([ModalTableSelect::make('comments')->multiple()->relationship(titleAttribute: 'body')->tableConfiguration(RsyCommentsTable::class)], $post)
        ->saveRelationships($post, ['comments' => [11]]);

    expect(RsyComment::findOrFail(12)->post_id)->toBeNull()
        ->and(RsyComment::findOrFail(11)->post_id)->toBe(2);
});

it('labels a multiple picker without a relationship through getOptionLabelsUsing()', function (): void {
    $node = rsyForm([ModalTableSelect::make('tag_ids')->multiple()->tableConfiguration(RsyQueriedTagsTable::class)->getOptionLabelsUsing(fn (array $values): array => array_combine($values, array_map(fn (mixed $value): string => "Tag {$value}", $values)))])
        ->fill(['tag_ids' => [1, 2]])->toNode()['children'][0];

    expect($node['props']['selectedOptions'])->toBe([['value' => 1, 'label' => 'Tag 1'], ['value' => 2, 'label' => 'Tag 2']])
        ->and(rsyValidates(rsyForm([ModalTableSelect::make('tag_ids')->multiple()->tableConfiguration(RsyQueriedTagsTable::class)]), ['tag_ids' => [1, 4]]))->toBeFalse();
});

it('leaves the record\'s attached records out of the table under ignoreRelatedRecords(), keeping them picked', function (): void {
    $post = RsyPost::findOrFail(1);
    $node = rsyNode(rsyPicker()->ignoreRelatedRecords(), $post);
    $rows = $node['slots'][ModalTableSelect::SELECT_ACTION_SLOT][0]['slots']['modal-content'][0]['props']['rows'];

    expect(array_column($rows, '_key'))->toBe(['2'])
        ->and($node['props']['default'])->toBe([1, 3])
        ->and(array_column(rsyNode(rsyPicker())['slots'][ModalTableSelect::SELECT_ACTION_SLOT][0]['slots']['modal-content'][0]['props']['rows'], '_key'))->toBe(['1', '2', '3']);
});

it('refuses the multiple picker\'s members on a single one, and ignoreRelatedRecords() off a BelongsToMany', function (): void {
    $single = fn (): ModalTableSelect => ModalTableSelect::make('author_id')->relationship('author', 'name')->tableConfiguration(RsyTagsTable::class);

    expect(fn () => rsyNode($single()->maxItems(2)))->toThrow(LogicException::class, 'maxItems()')
        ->and(fn () => rsyNode($single()->getOptionLabelsUsing(fn (): array => [])))->toThrow(LogicException::class, 'getOptionLabelsUsing()')
        ->and(fn () => rsyNode(ModalTableSelect::make('comments')->multiple()->relationship(titleAttribute: 'body')->tableConfiguration(RsyCommentsTable::class)->ignoreRelatedRecords()))->toThrow(LogicException::class, 'ignoreRelatedRecords()')
        ->and(fn () => rsyNode(rsyPicker()->default(1)))->toThrow(InvalidArgumentException::class, 'list of keys');
});

it('keeps a leading orWhere and a raw OR in modifyQueryUsing inside their group, in the fill, the release, the claim and the attach', function (): void {
    $post = RsyPost::findOrFail(1);
    RsyComment::insert(['id' => 14, 'post_id' => null, 'body' => 'Stray', 'team' => 'b']);

    // A lone orWhere is one group, so it narrows like a where: the fill is team b's alone.
    // Ungrouped, it would OR the parent's constraint away and fill every team b comment of every
    // post.
    foreach ([[fn (Builder $query): Builder => $query->orWhere('team', 'b'), [13]], [fn (Builder $query): Builder => $query->whereRaw("team = 'a' or team = 'b'"), [10, 13]]] as [$scope, $filled]) {
        $comments = fn (): Select => Select::make('comments')->multiple()->relationship(titleAttribute: 'body', modifyQueryUsing: $scope);

        expect(rsyNode($comments(), $post)['props']['default'])->toBe($filled);

        rsyForm([$comments()], $post)->saveRelationships($post, ['comments' => [10]]);

        expect(RsyComment::query()->orderBy('id')->pluck('post_id', 'id')->all())->toBe([10 => 1, 11 => null, 12 => 2, 13 => null, 14 => null]);

        RsyComment::query()->whereKey(13)->update(['post_id' => 1]);
    }

    $fresh = RsyPost::findOrFail(2);
    rsyForm([rsyTags()->relationship(titleAttribute: 'name', modifyQueryUsing: fn (Builder $query): Builder => $query->orWhere('team', 'b'))], $fresh)->saveRelationships($fresh, ['tags' => [1]]);

    // Alpha is team a, outside the group, and team b's Gamma was not asked for.
    expect(rsyTagIds(2))->toBe([2]);
});

it('honours constraints the relation itself declares, in the options, validation, the attach and the claim', function (): void {
    $post = RsyPost::findOrFail(2);

    expect(array_column(rsyNode(CheckboxList::make('teamATags')->relationship(titleAttribute: 'name'))['props']['options'], 'value'))->toBe([1, 2])
        ->and(rsyValidates(rsyForm([Select::make('teamATags')->multiple()->relationship(titleAttribute: 'name')]), ['teamATags' => [3]]))->toBeFalse();

    rsyForm([Select::make('teamATags')->multiple()->relationship(titleAttribute: 'name')], $post)->saveRelationships($post, ['teamATags' => [1, 3]]);
    rsyForm([Select::make('teamAComments')->multiple()->relationship(titleAttribute: 'body')], $post)->saveRelationships($post, ['teamAComments' => [11, 13]]);

    expect(rsyTagIds(2))->toBe([1])
        ->and(RsyComment::findOrFail(11)->post_id)->toBe(2)
        ->and(RsyComment::findOrFail(13)->post_id)->toBe(1);
});

it('bounds a save by ignoreRecord too, whatever validation said', function (): void {
    $post = RsyPost::findOrFail(1);

    rsyForm([Select::make('parent')->relationship('parent', 'title', ignoreRecord: true)], $post)->saveRelationships($post, ['parent' => 1]);

    expect($post->fresh()->parent_id)->toBeNull();

    rsyForm([Select::make('parent')->relationship('parent', 'title', ignoreRecord: true)], $post)->saveRelationships($post, ['parent' => 2]);

    expect($post->fresh()->parent_id)->toBe(2);
});

it('refuses a dotted name on a field that saves through its relation, beside a dotted foreign-key select', function (): void {
    expect(fn () => rsyForm([Select::make('meta.tags')->multiple()->relationship('tags', 'name')])->withoutRelationships([]))->toThrow(LogicException::class, 'dotted name')
        ->and(fn () => rsyForm([CheckboxList::make('meta.tags')->relationship('tags', 'name')])->withoutRelationships([]))->toThrow(LogicException::class, 'dotted name')
        ->and(rsyForm([Select::make('meta.author_id')->relationship('author', 'name')])->withoutRelationships(['title' => 'x']))->toBe(['title' => 'x']);
});

class RsyCommentsManager extends RelationManager
{
    protected static string $relationship = 'comments';

    protected static ?string $recordTitleAttribute = 'body';

    protected static ?string $storeRequest = RsyPostRequest::class;

    protected static ?string $updateRequest = RsyPostRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('body')]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('body'), Select::make('post_id')->relationship('post', 'title')]);
    }
}

it('prefills a relation manager\'s edit modal whose form carries a relationship select', function (): void {
    RsyPostResource::routes();
    RsyCommentsManager::routes(RsyPostResource::class);

    $this->getJson('/rsy-posts/1/comments/10')->assertOk()->assertJsonFragment(['body' => 'First', 'post_id' => 1]);
});

final class RsyScopedPostRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return RsyScopedPostResource::prepareForm(RsyScopedPostResource::form(Form::make()));
    }
}

/**
 * A sync field whose scope reads a disabled sibling, which the reader sees filled from the record.
 */
class RsyScopedPostResource extends Resource
{
    protected static ?string $model = RsyPost::class;

    protected static ?string $slug = 'rsy-scoped-posts';

    protected static ?string $storeRequest = RsyScopedPostRequest::class;

    protected static ?string $updateRequest = RsyScopedPostRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Select::make('team')->options(['a' => 'A', 'b' => 'B'])->disabled(),
            Select::make('tags')->multiple()->relationship(titleAttribute: 'name', modifyQueryUsing: fn (Builder $query, Get $get): Builder => $query->when($get('team'), fn (Builder $query, string $team): Builder => $query->where('team', $team))),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(RsyPost::query())->columns([TextColumn::make('title')]);
    }
}

it('judges a sync field\'s scope by the record\'s value of a disabled sibling, on the page, in validation and on the save', function (): void {
    RsyScopedPostResource::routes();

    $options = $this->get('/rsy-scoped-posts/1/edit', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope.schema.children.1.children.1.props.options');

    expect(array_column($options, 'value'))->toBe([1, 2]);

    $this->from('/back')->put('/rsy-scoped-posts/1', ['team' => 'b', 'tags' => [3]])->assertSessionHasErrors(['tags']);

    expect(rsyTagIds(1))->toBe([1, 3, 4]);

    // The refusal's flashed errors would otherwise still be in the session.
    $this->flushSession();
    $this->put('/rsy-scoped-posts/1', ['team' => 'b', 'tags' => [2]])->assertSessionHasNoErrors();

    expect(rsyTagIds(1))->toBe([2, 3, 4])
        ->and(RsyPost::findOrFail(1)->team)->toBe('a');
});

final class RsyCommentRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return RsyLabelledCommentsManager::relationshipForm()->model(RsyComment::class);
    }
}

class RsyLabelledCommentsManager extends RsyCommentsManager
{
    protected static ?string $storeRequest = RsyCommentRequest::class;

    protected static ?string $updateRequest = RsyCommentRequest::class;

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('body'), CheckboxList::make('labels')->relationship(titleAttribute: 'name')]);
    }
}

it('refuses a manager modal drawing a sync field its form() does not declare, beside one whose form() does', function (): void {
    RsyPostResource::routes();
    RsyCommentsManager::routes(RsyPostResource::class);
    RsyLabelledCommentsManager::routes(RsyPostResource::class, 'labelled');
    $post = RsyPost::findOrFail(1);
    $fields = fn (): array => [TextInput::make('body'), CheckboxList::make('labels')->relationship(titleAttribute: 'name')];

    expect(fn () => Action::make('New comment')->action(RsyCommentsManager::getUrl(RsyPostResource::class, 'store', $post))->schema($fields())->toNode())
        ->toThrow(LogicException::class, 'This modal posts labels to RsyCommentsManager\'s store route, which does not save it')
        ->and(Action::make('New comment')->action('/labelled/1/comments')->schema($fields())->toNode()['type'])->toBe('action');
});

it('syncs a relation manager child\'s relationship checkbox list on store and update, and prefills it', function (): void {
    RsyPostResource::routes();
    RsyLabelledCommentsManager::routes(RsyPostResource::class);

    $this->post('/rsy-posts/1/comments', ['body' => 'New', 'labels' => [2]])->assertRedirect()->assertSessionHasNoErrors();
    $comment = RsyComment::query()->where('body', 'New')->sole();

    expect($comment->labels()->pluck('rsy_tags.id')->all())->toBe([2]);

    $this->put("/rsy-posts/1/comments/{$comment->id}", ['body' => 'New', 'labels' => [1, 3]])->assertRedirect()->assertSessionHasNoErrors();

    expect($comment->labels()->orderBy('rsy_tags.id')->pluck('rsy_tags.id')->all())->toBe([1, 3])
        ->and($this->getJson("/rsy-posts/1/comments/{$comment->id}")->assertOk()->json('labels'))->toBe([1, 3]);
});

it('offers every candidate past the relation\'s pivot constraint, and writes the constraint on every row it adds', function (): void {
    $post = RsyPost::findOrFail(2);
    DB::table('rsy_post_tag')->insert(['post_id' => 2, 'tag_id' => 1, 'weight' => null, 'note' => 'featured']);
    $featured = fn (): Select => Select::make('featuredTags')->multiple()->relationship(titleAttribute: 'name');

    expect(array_column(rsyNode($featured(), $post)['props']['options'], 'value'))->toBe([1, 2, 3])
        ->and(rsyNode($featured(), $post)['props']['default'])->toBe([1]);

    rsyForm([$featured()], $post)->saveRelationships($post, ['featuredTags' => [1, 3]]);
    rsyForm([$featured()], $post)->saveRelationships($post, ['featuredTags' => [1, 3]]);

    // Beta's plain row is outside the relation, so it is neither detached nor duplicated.
    expect(DB::table('rsy_post_tag')->where('post_id', 2)->orderBy('tag_id')->get(['tag_id', 'note'])->map(fn (object $row): array => [(int) $row->tag_id, $row->note])->all())
        ->toBe([[1, 'featured'], [2, null], [3, 'featured']]);
});

it('refuses to sync a relation whose pivot constraint a row cannot be written to satisfy', function (): void {
    $post = RsyPost::findOrFail(2);

    expect(fn () => rsyForm([Select::make('weightedTags')->multiple()->relationship(titleAttribute: 'name')], $post)->saveRelationships($post, ['weightedTags' => [1]]))
        ->toThrow(LogicException::class, 'constrains its pivot with a where a sync cannot write');
});

it('keys a through relation\'s options by the far record, whose middle table shares its column names', function (): void {
    $node = rsyNode(Select::make('replies')->multiple()->preload()->relationship()->getOptionLabelFromRecordUsing(fn (RsyReply $record): string => "#{$record->getKey()} {$record->body}")->searchable(['body']), RsyPost::findOrFail(1));

    expect($node['props']['options'])->toBe([['value' => 30, 'label' => '#30 Reply']]);
});

it('keeps the bindings of the relation\'s own wheres when its pivot wheres are sliced out before them', function (): void {
    expect(array_column(rsyNode(CheckboxList::make('featuredTeamATags')->relationship(titleAttribute: 'name'))['props']['options'], 'value'))->toBe([1, 2]);
});

/** @return list<mixed> a header action's modal drawing every kind of relationship write */
function rsyModalWrites(): array
{
    return [
        rsyTags(),
        Repeater::make('comments')->schema([TextInput::make('body')])->relationship('comments'),
        Section::make('Author')->relationship('author')->schema([TextInput::make('name')]),
    ];
}

it('keeps the relationship writes of a header action\'s modal out of the form that holds the action', function (): void {
    $post = RsyPost::findOrFail(1);
    $form = rsyForm([
        TextInput::make('title'),
        Section::make('S')->headerActions([Action::make('Edit')->key('edit')->action('/rsy-posts/edit')->schema(rsyModalWrites())])->schema([TextInput::make('team')]),
    ], $post);
    $posted = ['title' => 'T', 'tags' => ['2'], 'comments' => [['body' => 'Forged']], 'author' => ['name' => 'Forged']];

    $form->fillRelationships($post);
    $form->saveRelationships($post, $posted);

    expect($form->relationshipSyncFieldNames())->toBe([])
        ->and($form->relationshipFieldNames())->toBe([])
        ->and($form->relationshipFieldNamesUnderOperation())->toBe([])
        ->and($form->savedRelations())->toBe([])
        ->and($form->withoutRelationships($posted))->toBe($posted)
        ->and(rsyTagIds(1))->toBe([1, 3, 4])
        ->and(RsyComment::query()->where('post_id', 1)->pluck('body')->all())->toBe(['First', 'Foreign'])
        ->and(RsyAuthor::findOrFail(1)->name)->toBe('Ada')
        ->and(Form::relationshipSaveFieldsIn([Action::make('Nested')->schema(rsyModalWrites())]))->toBe([])
        ->and(Form::relationshipFieldNamesIn([Action::make('Nested')->schema(rsyModalWrites())]))->toBe([]);
});

it('still finds the same writes in the form that draws them itself', function (): void {
    $form = rsyForm(rsyModalWrites());

    expect($form->relationshipSyncFieldNames())->toBe(['tags'])
        ->and(array_column($form->savedRelations(), 'relationship'))->toBe(['tags', 'author'])
        ->and(Form::relationshipSaveFieldsIn(rsyModalWrites()))->toHaveCount(1);
});

it('syncs the relationship writes of a field\'s slot as the form\'s own, and applies their rules', function (): void {
    $post = RsyPost::findOrFail(1);
    $form = rsyForm([TextInput::make('title')->belowErrorMessage([rsyTags()])], $post);
    $posted = ['title' => 'T', 'tags' => ['2']];

    $form->fillRelationships($post);
    $form->saveRelationships($post, $posted);

    expect($form->relationshipSyncFieldNames())->toBe(['tags'])
        ->and($form->savedRelations())->toBe([['kind' => 'field', 'name' => 'tags', 'relationship' => 'tags']])
        ->and($form->withoutRelationships($posted))->toBe(['title' => 'T'])
        ->and(rsyTagIds(1))->toBe([2, 4])
        ->and(array_keys($form->getValidationRules(Request::create('/rsy-posts', 'POST'))))->toContain('title', 'tags')
        ->and(rsyValidates($form, ['title' => 'T', 'tags' => ['999999']]))->toBeFalse()
        ->and(rsyValidates($form, ['title' => 'T', 'tags' => ['2']]))->toBeTrue();
});

it('writes the relationships a field\'s slot draws in a container and a repeater as the form\'s own', function (): void {
    $post = RsyPost::findOrFail(1);
    $form = rsyForm([TextInput::make('title')->belowErrorMessage(rsyModalWrites())], $post);
    $posted = ['title' => 'T', 'tags' => ['2'], 'comments' => [['body' => 'Fresh']], 'author' => ['name' => 'Fresh']];

    $form->fillRelationships($post);
    $form->saveRelationships($post, $posted);

    expect($form->relationshipSyncFieldNames())->toBe(['tags'])
        ->and($form->relationshipFieldNames())->toBe(['author.name'])
        ->and(rsyTagIds(1))->toBe([2, 4])
        ->and(RsyAuthor::query()->where('name', 'Fresh')->exists())->toBeTrue();
});

it('syncs the relationship a relationship field\'s own slot draws, as the form\'s own', function (): void {
    $post = RsyPost::findOrFail(1);
    $owner = Select::make('labels')->multiple()->relationship(titleAttribute: 'name')->belowErrorMessage([rsyTags()]);
    $form = rsyForm([$owner], $post);

    expect($form->relationshipSyncFieldNames())->toBe(['tags', 'labels']);
});
