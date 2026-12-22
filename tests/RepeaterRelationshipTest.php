<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Schema\Components\Fields\Hidden;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Repeater\TableColumn;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Enums\Operation;

/**
 * The Repeater's relationship() and orderColumn().
 *
 * Every test here traverses the real join: a test named after a relation that builds its own rows
 * and asserts against them is a tautology wearing the feature's name. So the rows are read back
 * out of the database through the relation itself, and every refusal ships beside an assertion
 * about what was not written.
 */
class RrProject extends Model
{
    protected $table = 'rr_projects';

    protected $guarded = [];

    public $timestamps = false;

    /**
     * @return HasMany<RrTask, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(RrTask::class, 'project_id');
    }

    /**
     * The relation type the boundary refuses: v5 accepts one here and then
     * DELETES the related model rather than detaching it.
     *
     * @return BelongsToMany<RrTag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(RrTag::class, 'rr_project_tag', 'project_id', 'tag_id');
    }

    /**
     * @return MorphMany<RrComment, $this>
     */
    public function comments(): MorphMany
    {
        return $this->morphMany(RrComment::class, 'commentable');
    }
}

class RrComment extends Model
{
    protected $table = 'rr_comments';

    protected $guarded = [];

    public $timestamps = false;
}

class RrTask extends Model
{
    protected $table = 'rr_tasks';

    protected $guarded = [];

    public $timestamps = false;

    /**
     * @return BelongsTo<RrProject, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(RrProject::class, 'project_id');
    }

    /** @return BelongsToMany<RrTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(RrTag::class, 'rr_task_tag', 'task_id', 'tag_id');
    }
}

class RrTag extends Model
{
    protected $table = 'rr_tags';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('rr_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    Schema::create('rr_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('title');
        $table->integer('position')->nullable();
    });

    Schema::create('rr_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    Schema::create('rr_task_tag', function (Blueprint $table): void {
        $table->foreignId('task_id');
        $table->foreignId('tag_id');
    });

    Schema::create('rr_comments', function (Blueprint $table): void {
        $table->id();
        $table->morphs('commentable');
        $table->string('title');
        $table->integer('position')->nullable();
    });

    Schema::create('rr_project_tag', function (Blueprint $table): void {
        $table->foreignId('project_id');
        $table->foreignId('tag_id');
    });
});

/**
 * Two parents whose children are distinguishable, which is what makes the
 * cross-parent claim assertable at all. The positions are stamped in TENS, as
 * `ProjectSeeder` stamps the playground's, so a permute that preserves the
 * multiset and a renumber that collapses it to 1..N are told apart.
 */
function rrSeed(): array
{
    $ours = RrProject::create(['name' => 'Ours']);
    $theirs = RrProject::create(['name' => 'Theirs']);

    $a = RrTask::create(['project_id' => $ours->id, 'title' => 'Alpha', 'position' => 10]);
    $b = RrTask::create(['project_id' => $ours->id, 'title' => 'Beta', 'position' => 20]);
    $c = RrTask::create(['project_id' => $ours->id, 'title' => 'Gamma', 'position' => 30]);

    $foreign = RrTask::create(['project_id' => $theirs->id, 'title' => 'Not ours', 'position' => 10]);

    return [$ours, $theirs, $a, $b, $c, $foreign];
}

function rrRepeater(): Repeater
{
    return Repeater::make('tasks')
        ->schema([TextInput::make('title')])
        ->relationship('tasks')
        ->orderColumn('position');
}

function rrRequest(array $items): Request
{
    return Request::create('/', 'POST', ['tasks' => $items]);
}

it('carries each existing row identity on the item node, beside the index', function (): void {
    [$ours] = rrSeed();

    $node = rrRepeater()->fillFromRelationship($ours->tasks()->orderBy('position')->get())->toNode();

    $items = $node['children'];

    expect(array_column($items, 'type'))->toBe(['repeater-item', 'repeater-item', 'repeater-item'])
        ->and(array_map(fn (array $i): mixed => $i['props']['recordKey'], $items))
        ->toBe([1, 2, 3]);

    // Identity rides BESIDE the index and never replaces it: the field names are
    // still built from position, which is what error routing resolves through.
    expect($items[1]['children'][0]['props']['name'])->toBe('tasks.1.title');
});

it('gives the template no identity, because every row built from it is new', function (): void {
    [$ours] = rrSeed();

    $node = rrRepeater()->fillFromRelationship($ours->tasks()->orderBy('position')->get())->toNode();

    expect($node['slots']['template'][0])->not->toHaveKey('props.recordKey')
        ->and($node['slots']['template'][0]['props'] ?? [])->not->toHaveKey('recordKey');
});

it('puts no identity on a repeater that is not relationship-backed', function (): void {
    $plain = Repeater::make('items')->schema([TextInput::make('title')]);

    Form::make('/p')->schema([$plain])->fill([
        'items' => [['title' => 'One'], ['title' => 'Two']],
    ]);

    $node = $plain->toNode();

    foreach ($node['children'] as $item) {
        expect($item['props'] ?? [])->not->toHaveKey('recordKey');
    }

    // The positive control the suppression needs: the same assertion on the
    // relationship-backed build finds the key, so "absent" above means absent
    // rather than broken.
    [$ours] = rrSeed();
    $backed = rrRepeater()->fillFromRelationship($ours->tasks()->get())->toNode();

    expect($backed['children'][0]['props'])->toHaveKey('recordKey');
});

it('never binds the reserved key as one of the item fields', function (): void {
    [$ours] = rrSeed();

    $node = rrRepeater()->fillFromRelationship($ours->tasks()->orderBy('position')->get())->toNode();

    $names = array_map(
        static fn (array $child): mixed => $child['props']['name'],
        $node['children'][0]['children'],
    );

    expect($names)->toBe(['tasks.0.title'])
        ->and($names)->not->toContain('tasks.0.'.Repeater::RECORD_KEY);
});

it('refuses WHOLE when a row claims another parent\'s child, and writes nothing', function (): void {
    [$ours, $theirs, $a, $b, $c, $foreign] = rrSeed();

    $request = rrRequest([
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Renamed'],
        [Repeater::RECORD_KEY => $foreign->id, 'title' => 'Stolen'],
    ]);

    expect(fn () => rrRepeater()->validateRelationship($request, $ours))
        ->toThrow(ValidationException::class);

    // The refusal is only worth something if nothing moved. Asserted at the
    // rows, on BOTH sides of the boundary.
    expect($foreign->fresh()->title)->toBe('Not ours')
        ->and($foreign->fresh()->project_id)->toBe($theirs->id)
        ->and($a->fresh()->title)->toBe('Alpha')
        ->and($ours->tasks()->count())->toBe(3)
        ->and($theirs->tasks()->count())->toBe(1);
});

it('accepts the same shape when every claim is a member, which is the refusal\'s positive control', function (): void {
    [$ours, , $a, $b] = rrSeed();

    $rows = rrRepeater()->validateRelationship(rrRequest([
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Renamed'],
        [Repeater::RECORD_KEY => $b->id, 'title' => 'Beta'],
    ]), $ours);

    expect($rows)->toHaveCount(2)
        ->and($rows[0][Repeater::RECORD_KEY])->toBe($a->id);
});

it('refuses a key that names no record at all', function (): void {
    [$ours] = rrSeed();

    expect(fn () => rrRepeater()->validateRelationship(rrRequest([
        [Repeater::RECORD_KEY => 99999, 'title' => 'Ghost'],
    ]), $ours))->toThrow(ValidationException::class);

    expect($ours->tasks()->count())->toBe(3);
});

it('refuses two rows claiming one record', function (): void {
    [$ours, , $a] = rrSeed();

    expect(fn () => rrRepeater()->validateRelationship(rrRequest([
        [Repeater::RECORD_KEY => $a->id, 'title' => 'First'],
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Second'],
    ]), $ours))->toThrow(ValidationException::class);

    expect($a->fresh()->title)->toBe('Alpha');
});

it('refuses items that are not a list, and rows that are not fields', function (): void {
    [$ours] = rrSeed();

    expect(fn () => rrRepeater()->validateRelationship(Request::create('/', 'POST', []), $ours))
        ->toThrow(ValidationException::class);

    expect(fn () => rrRepeater()->validateRelationship(rrRequest(['not-a-row']), $ours))
        ->toThrow(ValidationException::class);
});

it('treats a missing key and an explicit null key alike, as a create', function (): void {
    [$ours] = rrSeed();

    $rows = rrRepeater()->validateRelationship(rrRequest([
        ['title' => 'No key at all'],
        [Repeater::RECORD_KEY => null, 'title' => 'Null key'],
    ]), $ours);

    expect($rows)->toHaveCount(2);
});

it('updates the keyed, creates the keyless, and deletes the absent', function (): void {
    [$ours, $theirs, $a, $b, $c, $foreign] = rrSeed();

    $repeater = rrRepeater();

    $rows = $repeater->validateRelationship(rrRequest([
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha renamed'],
        ['title' => 'Brand new'],
        [Repeater::RECORD_KEY => $c->id, 'title' => 'Gamma'],
    ]), $ours);

    $repeater->saveRelationship($ours, $rows);

    $titles = $ours->tasks()->orderBy('position')->pluck('title')->all();

    expect($titles)->toBe(['Alpha renamed', 'Brand new', 'Gamma']);

    // UPDATED IN PLACE, not deleted and recreated: the primary key survives,
    // which is the whole reason the identity exists.
    expect(RrTask::find($a->id))->not->toBeNull()
        ->and(RrTask::find($a->id)->title)->toBe('Alpha renamed');

    expect(RrTask::find($b->id))->toBeNull()
        ->and($theirs->tasks()->count())->toBe(1)
        ->and($foreign->fresh()->title)->toBe('Not ours');
});

it('deletes through the relation, so another parent\'s identical row survives', function (): void {
    [$ours, $theirs, , , , $foreign] = rrSeed();

    $repeater = rrRepeater();
    $repeater->saveRelationship($ours, $repeater->validateRelationship(rrRequest([]), $ours));

    expect($ours->tasks()->count())->toBe(0)
        ->and($theirs->tasks()->count())->toBe(1)
        ->and($foreign->fresh())->not->toBeNull();
});

// modifyQueryUsing narrows the fill, the claims and the delete alike.

function rrScopedRepeater(): Repeater
{
    return Repeater::make('tasks')
        ->schema([TextInput::make('title')])
        ->relationship(modifyQueryUsing: fn (Builder $query) => $query->where('position', '<', 30))
        ->orderColumn('position');
}

it('defaults the relation name to the field name, as v5 does', function (): void {
    [$ours] = rrSeed();

    expect(Repeater::make('tasks')->schema([TextInput::make('title')])->relationship()->getRelationshipName())->toBe('tasks')
        ->and(Repeater::make('tasks')->schema([TextInput::make('title')])->relationship()->relatedRecords($ours)->pluck('title')->all())
        ->toBe(['Alpha', 'Beta', 'Gamma']);
});

it('fills only the records the scope returns, in order', function (): void {
    [$ours] = rrSeed();

    expect(rrScopedRepeater()->relatedRecords($ours)->pluck('title')->all())->toBe(['Alpha', 'Beta'])
        ->and(array_column(rrScopedRepeater()->stateFromRelationship($ours), 'title'))->toBe(['Alpha', 'Beta']);
});

it('keeps a record the scope hides when the save deletes the absent', function (): void {
    [$ours, , $a, $b, $c] = rrSeed();

    $repeater = rrScopedRepeater();
    $repeater->saveRelationship($ours, $repeater->validateRelationship(rrRequest([
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha'],
    ]), $ours));

    // The hidden Gamma survives; Beta, shown and dropped, is deleted (the positive control).
    expect($c->fresh())->not->toBeNull()
        ->and($b->fresh())->toBeNull()
        ->and($ours->tasks()->orderBy('position')->pluck('title')->all())->toBe(['Alpha', 'Gamma']);
});

it('refuses a claim on a record the scope hides, and writes nothing', function (): void {
    [$ours, , $a, , $c] = rrSeed();

    expect(fn () => rrScopedRepeater()->validateRelationship(rrRequest([
        [Repeater::RECORD_KEY => $c->id, 'title' => 'Gamma renamed'],
    ]), $ours))->toThrow(ValidationException::class, __('oriel::forms.relationship_out_of_scope'));

    expect($c->fresh()->title)->toBe('Gamma');

    // Positive control: a record inside the scope is claimable.
    expect(rrScopedRepeater()->validateRelationship(rrRequest([[Repeater::RECORD_KEY => $a->id, 'title' => 'A']]), $ours))->toHaveCount(1);
});

it('judges deletable(false) against the scope, so a hidden record is not missing', function (): void {
    [$ours, , $a, $b] = rrSeed();

    $all = rrRequest([
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha'],
        [Repeater::RECORD_KEY => $b->id, 'title' => 'Beta'],
    ]);

    expect(rrScopedRepeater()->deletable(false)->validateRelationship($all, $ours))->toHaveCount(2);

    // Positive control: dropping a record the scope shows is still refused.
    expect(fn () => rrScopedRepeater()->deletable(false)->validateRelationship(rrRequest([[Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha']]), $ours))
        ->toThrow(ValidationException::class, 'cannot be removed');
});

it('hands the scope the parent as its record', function (): void {
    [$ours, $theirs] = rrSeed();
    $seen = null;

    Repeater::make('tasks')->schema([TextInput::make('title')])
        ->relationship('tasks', function (Builder $query, Model $record) use (&$seen): void {
            $seen = $record;
        })
        ->relatedRecords($ours);

    expect($seen?->is($ours))->toBeTrue()
        ->and($seen?->is($theirs))->toBeFalse();
});

it('refuses a scope that returns something other than a builder', function (): void {
    [$ours] = rrSeed();

    expect(fn () => Repeater::make('tasks')->schema([TextInput::make('title')])
        ->relationship('tasks', fn (): string => 'nope')
        ->relatedRecords($ours))
        ->toThrow(InvalidArgumentException::class, "The modifyQueryUsing() on Repeater::make('tasks') closure must return an Eloquent builder or nothing (mutating the one it was given); it returned string.");
});

it('permutes the values the rows already hold rather than renumbering them', function (): void {
    [$ours, , $a, $b, $c] = rrSeed();

    $repeater = rrRepeater();

    // Reversed order. The same multiset is handed back out, so the tens stay tens; a 1..N renumber
    // would collapse them.
    $repeater->saveRelationship($ours, $repeater->validateRelationship(rrRequest([
        [Repeater::RECORD_KEY => $c->id, 'title' => 'Gamma'],
        [Repeater::RECORD_KEY => $b->id, 'title' => 'Beta'],
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha'],
    ]), $ours));

    expect($ours->tasks()->orderBy('position')->pluck('title')->all())
        ->toBe(['Gamma', 'Beta', 'Alpha'])
        ->and($ours->tasks()->orderBy('position')->pluck('position')->all())
        ->toBe([10, 20, 30]);
});

it('writes no order at all when the set is unchanged', function (): void {
    [$ours, , $a, $b, $c] = rrSeed();

    $repeater = rrRepeater();

    $writes = 0;
    DB::listen(function ($query) use (&$writes): void {
        if (str_starts_with(strtolower(trim($query->sql)), 'update')) {
            $writes++;
        }
    });

    $repeater->saveRelationship($ours, $repeater->validateRelationship(rrRequest([
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha'],
        [Repeater::RECORD_KEY => $b->id, 'title' => 'Beta'],
        [Repeater::RECORD_KEY => $c->id, 'title' => 'Gamma'],
    ]), $ours));

    expect($writes)->toBe(0)
        ->and($ours->tasks()->orderBy('position')->pluck('position')->all())->toBe([10, 20, 30]);

    // The positive control the suppression needs: the same listener, the same rows, one changed
    // title. Zero updates above means "nothing needed writing", not "the write path is broken";
    // without this, a saveRelationship() that silently did nothing at all would pass.
    $repeater->saveRelationship($ours, $repeater->validateRelationship(rrRequest([
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha moved'],
        [Repeater::RECORD_KEY => $b->id, 'title' => 'Beta'],
        [Repeater::RECORD_KEY => $c->id, 'title' => 'Gamma'],
    ]), $ours));

    expect($writes)->toBeGreaterThan(0)
        ->and($a->fresh()->title)->toBe('Alpha moved');
});

it('gives a newly created row a value above every row that had one', function (): void {
    [$ours, , $a, $b, $c] = rrSeed();

    $repeater = rrRepeater();

    $repeater->saveRelationship($ours, $repeater->validateRelationship(rrRequest([
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha'],
        [Repeater::RECORD_KEY => $b->id, 'title' => 'Beta'],
        [Repeater::RECORD_KEY => $c->id, 'title' => 'Gamma'],
        ['title' => 'Appended'],
    ]), $ours));

    expect($ours->tasks()->orderBy('position')->pluck('title')->all())
        ->toBe(['Alpha', 'Beta', 'Gamma', 'Appended'])
        ->and($ours->tasks()->orderBy('position')->pluck('position')->all())
        ->toBe([10, 20, 30, 31]);
});

it('leaves the order column alone when none was declared', function (): void {
    [$ours, , $a, $b] = rrSeed();

    $repeater = Repeater::make('tasks')->schema([TextInput::make('title')])->relationship('tasks');

    $repeater->saveRelationship($ours, $repeater->validateRelationship(rrRequest([
        [Repeater::RECORD_KEY => $b->id, 'title' => 'Beta'],
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha'],
    ]), $ours));

    expect($ours->tasks()->orderBy('id')->pluck('position')->all())->toBe([10, 20]);
});

// The guards v5 lacks.

it('refuses simple() beside relationship(), because a bare row cannot carry identity', function (): void {
    expect(fn (): array => Repeater::make('tasks')
        ->simple(TextInput::make('title')->label('Title'))
        ->relationship('tasks')
        ->toNode())->toThrow(InvalidArgumentException::class, 'nowhere to carry the record key');
});

it('refuses a relationship-backed reorderable() with no order column', function (): void {
    expect(fn (): array => Repeater::make('tasks')
        ->schema([TextInput::make('title')])
        ->relationship('tasks')
        ->reorderable()
        ->toNode())->toThrow(InvalidArgumentException::class, 'nowhere to persist its order');

    // The positive control: the same build with an order column serializes.
    expect(Repeater::make('tasks')
        ->schema([TextInput::make('title')])
        ->relationship('tasks')
        ->orderColumn('position')
        ->reorderable()
        ->toNode()['props'])->not->toHaveKey('reorderable');
});

it('refuses a relation that does not exist on the parent', function (): void {
    [$ours] = rrSeed();

    expect(fn (): array => Repeater::make('nope')
        ->schema([TextInput::make('title')])
        ->relationship('nope')
        ->validateRelationship(rrRequest([]), $ours))->toThrow(LogicException::class, 'does not exist on');
});

it('refuses a BelongsToMany, which v5 accepts and then deletes the related model through', function (): void {
    [$ours] = rrSeed();

    expect(fn (): array => Repeater::make('tags')
        ->schema([TextInput::make('name')])
        ->relationship('tags')
        ->validateRelationship(Request::create('/', 'POST', ['tags' => []]), $ours))
        ->toThrow(LogicException::class, 'needs a HasMany or HasOne relation');
});

it('refuses a BelongsTo, so a relationship Repeater can never save through a nested resource\'s inverse and savedRelations() need not list it', function (): void {
    $task = RrTask::create(['project_id' => rrSeed()[0]->getKey(), 'title' => 'Kept', 'position' => 1]);

    expect(fn (): array => Repeater::make('project')
        ->schema([TextInput::make('name')])
        ->relationship('project')
        ->validateRelationship(Request::create('/', 'POST', ['project' => [['name' => 'Moved', Repeater::RECORD_KEY => null]]]), $task))
        ->toThrow(LogicException::class, 'needs a HasMany or HasOne relation');

    expect($task->fresh()->project_id)->not->toBeNull()
        ->and(RrProject::query()->where('name', 'Moved')->exists())->toBeFalse();
});

it('refuses a relation name that is not a plain identifier', function (): void {
    expect(fn (): Repeater => Repeater::make('tasks')->relationship('tasks; drop table'))
        ->toThrow(InvalidArgumentException::class);

    expect(fn (): Repeater => Repeater::make('tasks')->orderColumn('position desc'))
        ->toThrow(InvalidArgumentException::class);
});

it('allows table() beside relationship(), presentation being orthogonal to persistence', function (): void {
    [$ours] = rrSeed();

    $node = Repeater::make('tasks')
        ->schema([TextInput::make('title')])
        ->table([TableColumn::make('Title')])
        ->relationship('tasks')
        ->orderColumn('position')
        ->fillFromRelationship($ours->tasks()->orderBy('position')->get())
        ->toNode();

    expect($node['props']['tableColumns'])->toHaveCount(1)
        ->and($node['children'][0]['props']['recordKey'])->toBe(1);
});

it('turns the default reorder off without an order column, as v5\'s relationship() does, and on with one', function (): void {
    $without = Repeater::make('tasks')->schema([TextInput::make('title')])->relationship('tasks')->toNode()['props'];

    expect($without['reorderable'])->toBeFalse()
        ->and(rrRepeater()->toNode()['props'])->not->toHaveKey('reorderable');
});

it('refuses the buttons on a relationship-backed repeater with no order column', function (): void {
    expect(fn (): array => Repeater::make('tasks')
        ->schema([TextInput::make('title')])
        ->relationship('tasks')
        ->reorderableWithButtons()
        ->toNode())->toThrow(InvalidArgumentException::class, 'nowhere to persist its order');
});

it('refuses WHOLE a keyless row under addable(false), and writes nothing', function (): void {
    [$ours, , $a, $b, $c] = rrSeed();

    $request = rrRequest([
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha'],
        [Repeater::RECORD_KEY => $b->id, 'title' => 'Beta'],
        [Repeater::RECORD_KEY => $c->id, 'title' => 'Gamma'],
        ['title' => 'Smuggled in'],
    ]);

    foreach ([false, fn (): bool => false] as $condition) {
        expect(fn () => rrRepeater()->addable($condition)->validateRelationship($request, $ours))
            ->toThrow(ValidationException::class, 'cannot be added');
    }

    expect($ours->tasks()->count())->toBe(3);

    // Positive control: the same request passes while adding is allowed.
    expect(rrRepeater()->validateRelationship($request, $ours))->toHaveCount(4);
});

it('refuses WHOLE a missing record under deletable(false), and deletes nothing', function (): void {
    [$ours, , $a, $b] = rrSeed();

    $request = rrRequest([
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha'],
        [Repeater::RECORD_KEY => $b->id, 'title' => 'Beta'],
    ]);

    foreach ([false, fn (): bool => false] as $condition) {
        expect(fn () => rrRepeater()->deletable($condition)->validateRelationship($request, $ours))
            ->toThrow(ValidationException::class, 'cannot be removed');
    }

    expect($ours->tasks()->count())->toBe(3);

    // Positive control: the same request passes while deleting is allowed.
    expect(rrRepeater()->validateRelationship($request, $ours))->toHaveCount(2);
});

it('lets deletable(false) and addable(false) through a reorder and an edit of every record', function (): void {
    [$ours, , $a, $b, $c] = rrSeed();

    $rows = rrRepeater()->addable(false)->deletable(false)->validateRelationship(rrRequest([
        [Repeater::RECORD_KEY => $c->id, 'title' => 'Gamma, first now'],
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha'],
        [Repeater::RECORD_KEY => $b->id, 'title' => 'Beta'],
    ]), $ours);

    expect($rows)->toHaveCount(3);
});

it('refuses a key that names a member only after a cast, so validation and save agree on identity', function (): void {
    [$ours, , $a, $b, $c] = rrSeed();

    foreach (['0'.$a->id, $a->id.'.0', ' '.$a->id, $a->id.' ', '+'.$a->id, $a->id.'e0', $a->id.'abc'] as $forged) {
        $request = rrRequest([
            [Repeater::RECORD_KEY => $forged, 'title' => 'Alpha'],
            [Repeater::RECORD_KEY => $b->id, 'title' => 'Beta'],
            [Repeater::RECORD_KEY => $c->id, 'title' => 'Gamma'],
        ]);

        expect(fn () => rrRepeater()->validateRelationship($request, $ours))
            ->toThrow(ValidationException::class, 'does not hold');
    }

    // The record was never deleted and recreated: its key is the one it was seeded with.
    expect($ours->tasks()->orderBy('position')->pluck('id')->all())->toBe([$a->id, $b->id, $c->id]);

    // Positive control: the integer and its canonical string both pass.
    foreach ([$a->id, (string) $a->id] as $canonical) {
        expect(rrRepeater()->validateRelationship(rrRequest([
            [Repeater::RECORD_KEY => $canonical, 'title' => 'Alpha'],
            [Repeater::RECORD_KEY => $b->id, 'title' => 'Beta'],
            [Repeater::RECORD_KEY => $c->id, 'title' => 'Gamma'],
        ]), $ours))->toHaveCount(3);
    }
});

it('evaluates the flags against the parent record at the boundary, as the page did', function (): void {
    [$ours] = rrSeed();
    $ours->update(['name' => 'locked']);

    $lockedOnly = fn (?Model $record): bool => $record?->getAttribute('name') !== 'locked';
    $typed = fn (RrProject $record): bool => $record->name !== 'locked';

    foreach ([$lockedOnly, $typed] as $flag) {
        expect(fn () => rrRepeater()->addable($flag)->validateRelationship(rrRequest([['title' => 'Smuggled']]), $ours))
            ->toThrow(ValidationException::class, 'cannot be added');
    }

    expect($ours->tasks()->count())->toBe(3);
});

it('keeps only the declared fields and the record key in each row it returns', function (): void {
    [$ours, $theirs, $a, $b, $c] = rrSeed();

    $repeater = rrRepeater();
    $rows = $repeater->validateRelationship(rrRequest([
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha', 'project_id' => $theirs->id, 'position' => 999],
        [Repeater::RECORD_KEY => $b->id, 'title' => 'Beta'],
        [Repeater::RECORD_KEY => $c->id, 'title' => 'Gamma'],
    ]), $ours);

    expect(array_keys($rows[0]))->toBe([Repeater::RECORD_KEY, 'title']);

    $repeater->saveRelationship($ours, $rows);

    // Alpha stayed with its own parent, where the raw row would have moved it to another.
    expect($a->fresh()->project_id)->toBe($ours->id)
        ->and($theirs->tasks()->count())->toBe(1);
});

it('holds deletable(false) in the save too, so a record created after validation survives', function (): void {
    [$ours, , $a, $b, $c] = rrSeed();

    $repeater = rrRepeater()->deletable(false);
    $rows = $repeater->validateRelationship(rrRequest([
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha'],
        [Repeater::RECORD_KEY => $b->id, 'title' => 'Beta'],
        [Repeater::RECORD_KEY => $c->id, 'title' => 'Gamma'],
    ]), $ours);

    RrTask::create(['project_id' => $ours->id, 'title' => 'Concurrent', 'position' => 40]);

    $repeater->saveRelationship($ours, $rows);

    expect($ours->tasks()->pluck('title')->sort()->values()->all())->toBe(['Alpha', 'Beta', 'Concurrent', 'Gamma']);
});

it('refuses a new row handed straight to the save under addable(false), writing nothing', function (): void {
    [$ours] = rrSeed();

    expect(fn () => rrRepeater()->addable(false)->saveRelationship($ours, [['title' => 'New']]))
        ->toThrow(InvalidArgumentException::class, 'addable(false)');

    expect($ours->tasks()->count())->toBe(3);
});

it('follows a reorder closure on a relationship-backed repeater with no order column rather than refusing it', function (): void {
    $props = Repeater::make('tasks')
        ->schema([TextInput::make('title')])
        ->relationship('tasks')
        ->reorderable(fn (): bool => true)
        ->toNode()['props'];

    expect($props['reorderable'])->toBeFalse();
});

it('gives a flag closure the operation the page gave it', function (): void {
    // Fresh, as a later request holds it: a parent created in this request is still a create.
    $ours = rrSeed()[0]->fresh();

    $createOnly = fn (?string $operation): bool => $operation !== 'edit';
    $typed = fn (string $operation): bool => $operation === 'create';

    foreach ([$createOnly, $typed] as $flag) {
        expect(fn () => rrRepeater()->addable($flag)->validateRelationship(rrRequest([['title' => 'Smuggled']]), $ours))
            ->toThrow(ValidationException::class, 'cannot be added');
    }
});

it('drops a field the form plainly never saves, and an undeclared foreign key, from every row', function (): void {
    [$ours, $theirs, $a, $b, $c] = rrSeed();

    $repeater = Repeater::make('tasks')
        ->schema([
            TextInput::make('title'),
            TextInput::make('position')->disabled(),
        ])
        ->relationship('tasks')
        ->orderColumn('position')
        ->deletable(false);

    $rows = $repeater->validateRelationship(rrRequest([
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha', 'position' => 999, 'project_id' => $theirs->id],
        [Repeater::RECORD_KEY => $b->id, 'title' => 'Beta'],
        [Repeater::RECORD_KEY => $c->id, 'title' => 'Gamma'],
    ]), $ours);

    expect(array_keys($rows[0]))->toBe([Repeater::RECORD_KEY, 'title']);

    $repeater->saveRelationship($ours, $rows);

    expect($a->fresh()->project_id)->toBe($ours->id)
        ->and($ours->tasks()->count())->toBe(3);
});

/*
 * The relation writes its own foreign key, its record's key and a morph type, so a row can
 * never save a field declared under one of those names: it is refused, as a dotted item name
 * is, rather than dropped from the row in silence along with the reader's value.
 */
function rrKeyNamedRepeater(string $name, string $relation = 'tasks'): Repeater
{
    return Repeater::make($relation)
        ->schema([TextInput::make('title'), Hidden::make($name)])
        ->relationship($relation)
        ->orderColumn('position');
}

it('refuses a declared field named after the relation\'s foreign key wherever the relation is reached', function (): void {
    [$ours, , $a] = rrSeed();

    expect(fn () => rrKeyNamedRepeater('project_id')->validateRelationship(rrRequest([[Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha']]), $ours))
        ->toThrow(InvalidArgumentException::class, 'declares a field named [project_id], the foreign key')
        ->and(fn () => rrKeyNamedRepeater('project_id')->saveRelationship($ours, [[Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha']]))
        ->toThrow(InvalidArgumentException::class, 'declares a field named [project_id], the foreign key')
        ->and(fn () => Form::make('/x')->record($ours)->schema([rrKeyNamedRepeater('project_id')])->toNode())
        ->toThrow(InvalidArgumentException::class, 'declares a field named [project_id], the foreign key')
        ->and(fn () => Form::make('/x')->operation(Operation::Create)->model(RrProject::class)->schema([rrKeyNamedRepeater('project_id')])->toNode())
        ->toThrow(InvalidArgumentException::class, 'declares a field named [project_id], the foreign key');
});

it('refuses a declared field named after the related primary key', function (): void {
    [$ours, , $a] = rrSeed();

    expect(fn () => rrKeyNamedRepeater('id')->validateRelationship(rrRequest([[Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha', 'id' => 999]]), $ours))
        ->toThrow(InvalidArgumentException::class, 'declares a field named [id], the key of each related record');
});

it('refuses a declared field named after a morph relation\'s type column and foreign key', function (): void {
    $ours = RrProject::create(['name' => 'Ours']);

    foreach (['commentable_type' => 'the morph type', 'commentable_id' => 'the foreign key'] as $name => $kind) {
        expect(fn () => rrKeyNamedRepeater($name, 'comments')->validateRelationship(Request::create('/', 'POST', ['comments' => [['title' => 'x']]]), $ours))
            ->toThrow(InvalidArgumentException::class, "declares a field named [{$name}], {$kind}");
    }
});

it('draws a relationship repeater whose fields avoid the key names, the positive control', function (): void {
    [$ours] = rrSeed();

    expect(Form::make('/x')->operation(Operation::Create)->model(RrProject::class)->schema([rrRepeater()])->toNode()['children'][0]['type'])
        ->toBe('repeater')
        ->and(Form::make('/x')->record($ours)->schema([rrRepeater()])->toNode()['children'][0]['type'])
        ->toBe('repeater');
});

it('drops a dehydrated(false) and a hidden() field, and keeps one whose condition is a closure', function (): void {
    [$ours, , $a] = rrSeed();

    $rows = Repeater::make('tasks')
        ->schema([
            TextInput::make('title'),
            TextInput::make('secret')->dehydrated(false),
            TextInput::make('ghost')->hidden(),
            TextInput::make('maybe')->hidden(fn (): bool => false),
        ])
        ->relationship('tasks')
        ->orderColumn('position')
        ->validateRelationship(rrRequest([
            [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha', 'secret' => 's', 'ghost' => 'g', 'maybe' => 'm'],
            ['title' => 'New'],
        ]), $ours);

    expect(array_keys($rows[0]))->toBe([Repeater::RECORD_KEY, 'title', 'maybe']);
});

it('refuses, under addable(false), a row the save cannot match to a record it holds', function (): void {
    [$ours, , $a, $b, $c] = rrSeed();

    foreach ([99999, '', false, '+'.$a->id] as $unmatched) {
        expect(fn () => rrRepeater()->addable(false)->saveRelationship($ours, [
            [Repeater::RECORD_KEY => $unmatched, 'title' => 'Forged'],
            [Repeater::RECORD_KEY => $b->id, 'title' => 'Beta'],
            [Repeater::RECORD_KEY => $c->id, 'title' => 'Gamma'],
        ]))->toThrow(InvalidArgumentException::class, 'addable(false)');
    }

    expect($ours->tasks()->pluck('title')->sort()->values()->all())->toBe(['Alpha', 'Beta', 'Gamma']);
});

it('follows an order-column closure rather than refusing on what it returns', function (): void {
    $absent = Repeater::make('tasks')->schema([TextInput::make('title')])->relationship('tasks')
        ->orderColumn(fn (): ?string => null)->reorderable()->toNode()['props'];
    $present = Repeater::make('tasks')->schema([TextInput::make('title')])->relationship('tasks')
        ->orderColumn(fn (): string => 'position')->reorderableWithDragAndDrop(false)->toNode()['props'];

    expect($absent['reorderable'])->toBeFalse()
        ->and($present['reorderable'])->toBeFalse();
});

it('tells a flag closure the operation is a create while the parent is being created', function (): void {
    $parent = new RrProject(['name' => 'Fresh']);
    $createOnly = fn (string $operation): bool => $operation === 'create';
    $request = rrRequest([['title' => 'First']]);

    $repeater = rrRepeater()->addable($createOnly);
    $rows = $repeater->validateRelationship($request, $parent);

    $parent->save();
    $repeater->saveRelationship($parent, $rows);

    expect($parent->tasks()->pluck('title')->all())->toBe(['First']);
});

it('drops every field under a plainly hidden container, and a field kept out on this operation', function (): void {
    [$seeded, , $a] = rrSeed();
    $ours = $seeded->fresh();

    $rows = Repeater::make('tasks')
        ->schema([
            TextInput::make('title'),
            Grid::make()->hidden()->schema([TextInput::make('buried')]),
            TextInput::make('locked')->disabledOn('edit'),
            TextInput::make('secret')->hiddenOn('edit'),
            TextInput::make('fresh')->disabledOn('create'),
        ])
        ->relationship('tasks')
        ->orderColumn('position')
        ->validateRelationship(rrRequest([
            [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha', 'buried' => 'b', 'locked' => 'l', 'secret' => 's', 'fresh' => 'f'],
        ]), $ours);

    // `$ours` exists, so this is an edit: the edit-only locks hold and the create-only one does
    // not.
    expect(array_keys($rows[0]))->toBe([Repeater::RECORD_KEY, 'title', 'fresh']);
});

it('disables a title another related row holds and refuses it on save (ADR-0158)', function (): void {
    [$ours] = rrSeed();
    $form = fn (): Form => Form::make('/x')->record($ours)->schema([
        Repeater::make('tasks')->relationship('tasks')->orderColumn('position')->schema([
            Select::make('title')->options(['Alpha' => 'Alpha', 'Beta' => 'Beta', 'Gamma' => 'Gamma'])->disableOptionsWhenSelectedInSiblingRepeaterItems(),
        ]),
    ]);

    $node = $form()->fillRelationships($ours)->reactive('/r')->toNode()['children'][0];
    $disabled = fn (array $field): array => array_values(array_map(fn (array $o): string => $o['value'], array_filter($field['props']['options'], fn (array $o): bool => $o['disabled'] ?? false)));
    $payload = ['tasks' => [['_key' => 1, 'title' => 'Alpha'], ['_key' => 2, 'title' => 'Alpha']]];
    $request = Request::create('/x', 'POST', $payload);

    expect($disabled($node['children'][0]['children'][0]))->toBe(['Beta', 'Gamma'])
        ->and(array_keys(Validator::make($payload, $form()->getValidationRules($request))->errors()->toArray()))->toBe(['tasks.0.title', 'tasks.1.title']);
});

it('validates an item field against the item\'s own record and the related model, on a request no fill ran for, as v5 does', function (): void {
    [$ours, , $a, $b] = rrSeed();

    $form = fn (): Form => Form::make('/projects')->record($ours)->schema([
        Repeater::make('tasks')->relationship('tasks')->orderColumn('position')->schema([
            TextInput::make('title')->unique(),
            TextInput::make('position')->visible(fn (?Model $record): bool => $record instanceof RrTask && $record->title === 'Alpha'),
        ]),
    ]);
    // The item rules expand per row inside the validator, as a request's do.
    $rules = fn (array $items): array => Validator::make(['tasks' => $items], $form()->getValidationRules(rrRequest($items)))->getRules();
    $unique = fn (array $rules): string => (string) collect($rules)->first(fn (mixed $rule): bool => str_starts_with((string) $rule, 'unique:'));

    // SQLite reads an unknown quoted column as a string, so the table the rule names is asserted, not only the outcome.
    $keyed = $rules([['__key' => $a->id, 'title' => 'Beta', 'position' => 5], ['title' => 'New']]);

    expect($unique($keyed['tasks.0.title']))->toBe('unique:rr_tasks,title,"'.$a->id.'",rr_tasks.id')
        // A keyless row and the template ignore nothing, against the related table.
        ->and($unique($keyed['tasks.1.title']))->toBe('unique:rr_tasks,title,NULL,id')
        // The item's record answers its visibility: Alpha's position is validated, a new row's is excluded.
        ->and($keyed['tasks.0.position'])->toBe(['nullable'])
        ->and($keyed['tasks.1.position'])->toBe(['exclude']);

    // A claim on Beta is judged against Beta, so Alpha's title is taken.
    $validator = Validator::make(['tasks' => [['__key' => $b->id, 'title' => 'Alpha']]], $form()->getValidationRules(rrRequest([['__key' => $b->id, 'title' => 'Alpha']])));

    expect($validator->errors()->keys())->toBe(['tasks.0.title']);
});

it('lists and fills a relationship repeater placed in another repeater\'s state slot, as form state (D16)', function (): void {
    [$ours] = rrSeed();
    $inner = rrRepeater();
    $outer = Repeater::make('outer')->schema([TextInput::make('label')])->belowErrorMessage([$inner]);
    $form = Form::make('/p')->schema([$outer]);

    $form->fillRelationships($ours);

    expect(array_keys($form->relationshipState($ours)))->toBe(['tasks'])
        ->and(array_column($inner->toNode()['children'], 'type'))->toBe(['repeater-item', 'repeater-item', 'repeater-item'])
        // POSITIVE CONTROL: the same repeater placed in a field's slot is found.
        ->and(array_keys(Form::make('/q')->schema([TextInput::make('owner')->belowErrorMessage([rrRepeater()])])->relationshipState($ours)))->toBe(['tasks']);
});

/** A row holding its own record's relation, narrowed by what that row says. */
function rrTaggedForm(RrProject $project): Form
{
    return Form::make('/x')->model(RrProject::class)->record($project)->operation(Operation::Edit)->schema([
        Repeater::make('tasks')->relationship('tasks')->schema([
            TextInput::make('title'),
            Select::make('tags')->multiple()->relationship('tags', 'name', fn (Builder $query, Get $get) => $query->where('name', 'like', $get('title').'%')),
        ]),
    ]);
}

it('saves and fills a relationship select in a row through that row\'s own record, under that row\'s scope', function (): void {
    [$ours, , $a, $b] = rrSeed();
    [$alpha, $beta] = [RrTag::create(['name' => 'Alpha tag']), RrTag::create(['name' => 'Beta tag'])];
    $rows = [
        [Repeater::RECORD_KEY => $a->id, 'title' => 'Alpha', 'tags' => [$alpha->id]],
        [Repeater::RECORD_KEY => $b->id, 'title' => 'Beta', 'tags' => [$beta->id]],
        ['title' => 'Alpha', 'tags' => [$alpha->id]],
    ];
    $validates = fn (array $items): bool => Validator::make(['tasks' => $items], rrTaggedForm($ours)->getValidationRules(rrRequest($items)))->passes();

    expect($validates($rows))->toBeTrue()
        ->and($validates([[...$rows[0], 'tags' => [$beta->id]]]))->toBeFalse();

    rrTaggedForm($ours)->saveRelationships($ours, ['tasks' => $rows]);

    expect($a->tags()->pluck('rr_tags.id')->all())->toBe([$alpha->id])
        ->and($b->tags()->pluck('rr_tags.id')->all())->toBe([$beta->id])
        ->and($ours->tasks()->orderBy('id')->get()->last()->tags()->pluck('rr_tags.id')->all())->toBe([$alpha->id]);

    expect(rrTaggedForm($ours)->relationshipState($ours)['tasks'][1])->toMatchArray(['title' => 'Beta', 'tags' => [$beta->id]]);

    $filled = rrTaggedForm($ours)->fillRelationships($ours)->toNode();
    expect($filled['children'][0]['children'][1]['children'][1]['props']['default'])->toBe([$beta->id]);
});
