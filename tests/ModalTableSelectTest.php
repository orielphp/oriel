<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder as Builder_;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Configurations\SavedView;
use Oriel\Oriel\Schema\Support\DeferredRegion;

/**
 * v5's ModalTableSelect, single mode: a select whose record is picked from a table in its own
 * slide-over, composed as a select node, its action and a table.
 */
class MtsCategory extends Model
{
    protected $table = 'mts_categories';

    protected $guarded = [];

    public $timestamps = false;
}

class MtsCover extends Model
{
    protected $table = 'mts_covers';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasOne<MtsFrame, $this> */
    public function frame(): HasOne
    {
        return $this->hasOne(MtsFrame::class, 'cover_id');
    }

    /** @return BelongsTo<MtsPost, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(MtsPost::class, 'post_id');
    }
}

class MtsFrame extends Model
{
    protected $table = 'mts_frames';

    protected $guarded = [];

    public $timestamps = false;
}

class MtsBadge extends Model
{
    protected $table = 'mts_badges';

    protected $guarded = [];

    public $timestamps = false;
}

class MtsPost extends Model
{
    protected $table = 'mts_posts';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<MtsCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MtsCategory::class, 'category_id');
    }

    /** @return BelongsTo<MtsCategory, $this> */
    public function codedCategory(): BelongsTo
    {
        return $this->belongsTo(MtsCategory::class, 'category_code', 'code');
    }

    /** @return HasOne<MtsCover, $this> */
    public function cover(): HasOne
    {
        return $this->hasOne(MtsCover::class, 'post_id');
    }

    /** @return MorphOne<MtsBadge, $this> */
    public function badge(): MorphOne
    {
        return $this->morphOne(MtsBadge::class, 'badgeable');
    }

    /** @return HasOneThrough<MtsFrame, MtsCover, $this> */
    public function frame(): HasOneThrough
    {
        return $this->hasOneThrough(MtsFrame::class, MtsCover::class, 'post_id', 'cover_id');
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsToMany<MtsCategory, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(MtsCategory::class, 'mts_post_tag', 'post_id', 'tag_id');
    }
}

/** A shared table class, as a resource's own would be, carrying what a picker strips. */
class MtsCategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label($table->getArguments()['label'] ?? 'Name')->searchable(),
                TextColumn::make('code'),
            ])
            ->recordUrl('/categories/{key}')
            ->recordActions([Action::make('Edit')->url('/categories/{key}/edit')])
            ->headerActions([Action::make('New')->url('/categories/create')])
            ->savedViews([SavedView::make('alpha', 'Alpha')->parameters(['search' => 'a'])]);
    }
}

/** A picker with no relationship names its own query. */
class MtsQueriedCategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table->query(MtsCategory::query())->columns([TextColumn::make('name')->searchable()]);
    }
}

class MtsCoversTable
{
    public static function configure(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

class MtsFramesTable
{
    public static function configure(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

class MtsBadgesTable
{
    public static function configure(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

/** A picker without relationship(): the table's own query is what it picks from. */
class MtsActiveCategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table->query(MtsCategory::query()->where('active', true))->columns([TextColumn::make('name')]);
    }
}

beforeEach(function (): void {
    Schema::create('mts_categories', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('code')->unique();
        $table->boolean('active')->default(true);
    });

    Schema::create('mts_posts', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
        $table->foreignId('category_id')->nullable();
        $table->string('category_code')->nullable();
    });

    Schema::create('mts_covers', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('post_id')->nullable();
        $table->string('name');
    });

    Schema::create('mts_frames', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('cover_id');
        $table->string('name');
    });

    Schema::create('mts_badges', function (Blueprint $table): void {
        $table->id();
        $table->nullableMorphs('badgeable');
        $table->string('name');
    });

    Schema::create('mts_post_tag', function (Blueprint $table): void {
        $table->foreignId('post_id');
        $table->foreignId('tag_id');
    });

    MtsCategory::insert([
        ['id' => 1, 'name' => 'Astronomy', 'code' => 'AST', 'active' => true],
        ['id' => 2, 'name' => 'Biology', 'code' => 'BIO', 'active' => true],
        ['id' => 3, 'name' => 'Chemistry', 'code' => 'CHE', 'active' => false],
    ]);
    MtsPost::insert([
        ['id' => 1, 'title' => 'Hubble', 'category_id' => 1, 'category_code' => 'AST'],
        ['id' => 2, 'title' => 'Darwin', 'category_id' => null, 'category_code' => null],
    ]);
    MtsCover::insert([
        ['id' => 10, 'post_id' => 1, 'name' => 'Nebula'],
        ['id' => 11, 'post_id' => null, 'name' => 'Galaxy'],
        ['id' => 12, 'post_id' => 2, 'name' => 'Finch'],
    ]);
    MtsFrame::insert([['id' => 100, 'cover_id' => 10, 'name' => 'Oak']]);
    MtsBadge::insert([
        ['id' => 50, 'badgeable_type' => MtsPost::class, 'badgeable_id' => 1, 'name' => 'Gold'],
        ['id' => 51, 'badgeable_type' => 'other', 'badgeable_id' => 1, 'name' => 'Silver'],
    ]);
});

function mtsCategoryPicker(string $name = 'category_id'): ModalTableSelect
{
    return ModalTableSelect::make($name)
        ->label('Category')
        ->relationship('category', 'name')
        ->tableConfiguration(MtsCategoriesTable::class);
}

/**
 * @param  list<mixed>  $schema
 */
function mtsForm(array $schema, ?MtsPost $record = null): Form
{
    $form = Form::make('/mts-posts')->schema($schema);

    if ($record !== null) {
        $form->record($record);
    }

    return $form->model(MtsPost::class);
}

/** @return array<string, mixed> */
function mtsNode(ModalTableSelect $picker, array $fill = []): array
{
    return mtsForm([$picker])->fill($fill)->toNode()['children'][0];
}

/**
 * @param  array<string, mixed>  $data
 */
function mtsValidates(Form $form, array $data): bool
{
    $request = Request::create('/mts-posts', 'POST', $data);

    return Validator::make($data, $form->getValidationRules($request))->passes();
}

it('serializes as a select carrying its select action, whose modal holds the table', function (): void {
    $node = mtsNode(mtsCategoryPicker());
    $action = $node['slots'][ModalTableSelect::SELECT_ACTION_SLOT][0];

    expect($node['type'])->toBe('select')
        ->and($action['type'])->toBe('action')
        ->and($action['props']['label'])->toBe('Select')
        ->and((array) $action['props']['modal'])->toMatchArray(['heading' => 'Category', 'submitLabel' => 'Select', 'slideOver' => true])
        ->and($action['slots']['modal-content'][0]['type'])->toBe('table');
});

it('strips the shared table\'s actions, record url and saved views, and caps it at one', function (): void {
    $table = mtsNode(mtsCategoryPicker())['slots'][ModalTableSelect::SELECT_ACTION_SLOT][0]['slots']['modal-content'][0]['props'];

    expect($table)->not->toHaveKeys(['recordActions', 'headerActions', 'toolbarActions', 'savedViews'])
        ->and($table['maxSelectableRecords'])->toBe(1)
        ->and(array_column($table['rows'], '_url'))->toBe([])
        ->and(array_column($table['rows'], '_label', '_key'))->toBe(['1' => 'Astronomy', '2' => 'Biology', '3' => 'Chemistry']);

    // The positive control: the same class, outside a picker, draws all of them.
    $plain = MtsCategoriesTable::configure(Table::make('plain')->query(MtsCategory::query()))->toNode()['props'];

    expect($plain)->toHaveKeys(['recordActions', 'headerActions', 'savedViews'])
        ->and(array_column($plain['rows'], '_url'))->not->toBe([])
        // A linked row is named by the model label, v5's last fallback for a record's title.
        ->and(array_column($plain['rows'], '_label'))->toBe(['mts category', 'mts category', 'mts category']);
});

it('labels the current value on the server, and omits the label for a value nothing resolves', function (): void {
    expect(mtsNode(mtsCategoryPicker(), ['category_id' => 2])['props']['selectedOptions'])->toBe([['value' => 2, 'label' => 'Biology']])
        ->and(mtsNode(mtsCategoryPicker(), ['category_id' => 999])['props'])->not->toHaveKey('selectedOptions');
});

it('labels the value and every row through getOptionLabelFromRecordUsing()', function (): void {
    $node = mtsNode(mtsCategoryPicker()->getOptionLabelFromRecordUsing(fn (MtsCategory $record): string => "{$record->name} ({$record->code})"), ['category_id' => 1]);
    $rows = $node['slots'][ModalTableSelect::SELECT_ACTION_SLOT][0]['slots']['modal-content'][0]['props']['rows'];

    expect($node['props']['selectedOptions'])->toBe([['value' => 1, 'label' => 'Astronomy (AST)']])
        ->and($rows[1]['_label'])->toBe('Biology (BIO)');
});

it('keys the rows by a BelongsTo\'s custom owner key, the value the foreign key holds', function (): void {
    $picker = ModalTableSelect::make('category_code')->relationship('codedCategory', 'name')->tableConfiguration(MtsCategoriesTable::class);
    $node = mtsNode($picker, ['category_code' => 'BIO']);
    $rows = $node['slots'][ModalTableSelect::SELECT_ACTION_SLOT][0]['slots']['modal-content'][0]['props']['rows'];

    expect(array_column($rows, '_key'))->toBe(['AST', 'BIO', 'CHE'])
        ->and($node['props']['selectedOptions'])->toBe([['value' => 'BIO', 'label' => 'Biology']]);
});

it('hands tableArguments() to the configuration before it runs', function (): void {
    $table = mtsNode(mtsCategoryPicker()->tableArguments(['label' => 'Field']))['slots'][ModalTableSelect::SELECT_ACTION_SLOT][0]['slots']['modal-content'][0]['props'];

    expect($table['columns'][0]['label'])->toBe('Field');
});

// The picker's action and table are built once the form has handed the field its context, so the
// closures they read ($record, the operation) see it. Built during the context walk, they saw null.
it('hands the form\'s record to a tableArguments() and a maxItems() closure on an edit form', function (): void {
    $post = MtsPost::create(['title' => 'Hello', 'category_id' => 1]);
    $seen = [];
    $picker = ModalTableSelect::make('tags')
        ->relationship('tags', 'name')
        ->tableConfiguration(MtsCategoriesTable::class)
        ->multiple()
        ->tableArguments(function (?Model $record) use (&$seen): array {
            $seen[] = $record?->getKey();

            return ['label' => 'Owner '.($record?->getKey() ?? 'none')];
        })
        ->maxItems(fn (?Model $record): int => $record === null ? 1 : 7);

    $table = mtsForm([$picker], $post)->fill([])->toNode()['children'][0]['slots'][ModalTableSelect::SELECT_ACTION_SLOT][0]['slots']['modal-content'][0]['props'];

    expect($table['columns'][0]['label'])->toBe('Owner '.$post->getKey())
        ->and($table['maxSelectableRecords'] ?? null)->toBe(7)
        ->and(array_unique($seen))->toBe([$post->getKey()]);
});

it('hands a picker inside a relation container that container\'s record, not the form\'s', function (): void {
    $post = MtsPost::create(['title' => 'Hello']);
    $cover = MtsCover::create(['post_id' => $post->getKey(), 'name' => 'Front']);
    $picker = ModalTableSelect::make('post_id')
        ->relationship('post', 'title')
        ->tableConfiguration(MtsCategoriesTable::class)
        ->tableArguments(fn (?Model $record): array => ['label' => 'Owner '.($record === null ? 'none' : $record::class.$record->getKey())]);

    $node = mtsForm([Section::make('Cover')->relationship('cover')->schema([$picker])], $post)->fill([])->toNode();
    $table = $node['children'][0]['children'][0]['slots'][ModalTableSelect::SELECT_ACTION_SLOT][0]['slots']['modal-content'][0]['props'];

    expect($table['columns'][0]['label'])->toBe('Owner '.MtsCover::class.$cover->getKey());
});

it('lets selectAction() restyle the action and its modal', function (): void {
    $action = mtsNode(mtsCategoryPicker()->selectAction(fn (Action $action): Action => $action->label('Choose')->modalHeading('Find a category')->modalSubmitActionLabel('Use it')->slideOver(false)))['slots'][ModalTableSelect::SELECT_ACTION_SLOT][0];

    expect($action['props']['label'])->toBe('Choose')
        ->and((array) $action['props']['modal'])->toMatchArray(['heading' => 'Find a category', 'submitLabel' => 'Use it'])
        ->and((array) $action['props']['modal'])->not->toHaveKey('slideOver');
});

it('draws a badge only when asked, with its colour', function (): void {
    expect(mtsNode(mtsCategoryPicker())['props'])->not->toHaveKey('badge')
        ->and(mtsNode(mtsCategoryPicker()->badge()->badgeColor('success'))['props'])->toMatchArray(['badge' => true, 'badgeColor' => 'success']);
});

it('fills a list of keys and ignores a list holding anything else', function (): void {
    $picker = fn (): ModalTableSelect => ModalTableSelect::make('category_id')->tableConfiguration(MtsActiveCategoriesTable::class)->multiple();

    expect(mtsNode($picker(), ['category_id' => [1, '2']])['props']['default'])->toBe([1, '2'])
        ->and(mtsNode($picker(), ['category_id' => [[1], null]])['props'])->not->toHaveKey('default');
});

it('picks from the table\'s own query without a relationship, and labels through the record', function (): void {
    $picker = ModalTableSelect::make('category_id')->tableConfiguration(MtsActiveCategoriesTable::class)
        ->getOptionLabelFromRecordUsing(fn (MtsCategory $record): string => $record->name);
    $node = mtsForm([$picker])->fill(['category_id' => 2])->toNode()['children'][0];

    expect($node['props']['selectedOptions'])->toBe([['value' => 2, 'label' => 'Biology']])
        ->and(array_column($node['slots'][ModalTableSelect::SELECT_ACTION_SLOT][0]['slots']['modal-content'][0]['props']['rows'], '_key'))->toBe(['1', '2']);
});

it('refuses a forged key and one modifyQueryUsing excludes, beside keys it offers', function (): void {
    $scoped = fn (): Form => mtsForm([
        ModalTableSelect::make('category_id')->relationship('category', 'name', fn (Builder $query): Builder => $query->where('active', true))->tableConfiguration(MtsCategoriesTable::class),
    ]);

    expect(mtsValidates($scoped(), ['category_id' => 2]))->toBeTrue()
        ->and(mtsValidates($scoped(), ['category_id' => 999]))->toBeFalse()
        ->and(mtsValidates($scoped(), ['category_id' => 3]))->toBeFalse()
        ->and(mtsValidates($scoped(), ['category_id' => null]))->toBeTrue()
        ->and(mtsValidates($scoped(), ['category_id' => ['1']]))->toBeFalse();
});

it('scopes the table to the same query validation uses', function (): void {
    $node = mtsNode(ModalTableSelect::make('category_id')->relationship('category', 'name', fn (Builder $query): Builder => $query->where('active', true))->tableConfiguration(MtsCategoriesTable::class));

    expect(array_column($node['slots'][ModalTableSelect::SELECT_ACTION_SLOT][0]['slots']['modal-content'][0]['props']['rows'], '_key'))->toBe(['1', '2']);
});

it('refuses a key outside the table\'s own query when there is no relationship', function (): void {
    $form = fn (): Form => mtsForm([ModalTableSelect::make('category_id')->tableConfiguration(MtsActiveCategoriesTable::class)]);

    expect(mtsValidates($form(), ['category_id' => 1]))->toBeTrue()
        ->and(mtsValidates($form(), ['category_id' => 3]))->toBeFalse();
});

it('leaves a BelongsTo named for its foreign key to the record\'s attributes', function (): void {
    $form = mtsForm([mtsCategoryPicker()]);

    expect($form->withoutRelationships(['category_id' => 2]))->toBe(['category_id' => 2]);
});

it('associates a BelongsTo named otherwise after the record saves, and fills it from the relation', function (): void {
    $picker = fn (): ModalTableSelect => ModalTableSelect::make('category')->relationship('category', 'name')->tableConfiguration(MtsCategoriesTable::class);
    $post = MtsPost::findOrFail(1);

    expect(mtsForm([$picker()], $post)->fillRelationships($post)->toNode()['children'][0]['props']['default'])->toBe(1);

    $form = mtsForm([$picker()], $post);
    expect($form->withoutRelationships(['category' => 2, 'title' => 'x']))->toBe(['title' => 'x']);

    $form->saveRelationships($post, ['category' => 2]);
    expect($post->fresh()?->category_id)->toBe(2);

    mtsForm([$picker()], $post)->saveRelationships($post, ['category' => null]);
    expect($post->fresh()?->category_id)->toBeNull();
});

it('keeps a new record\'s foreign key when something else already set it, as v5 does', function (): void {
    $post = MtsPost::create(['title' => 'New', 'category_id' => 1]);

    mtsForm([ModalTableSelect::make('category')->relationship('category', 'name')->tableConfiguration(MtsCategoriesTable::class)], $post)
        ->saveRelationships($post, ['category' => 2]);

    expect($post->fresh()?->category_id)->toBe(1);
});

it('fills a HasOne from its child, and re-parents on save: the old child released, the picked one claimed', function (): void {
    $picker = fn (): ModalTableSelect => ModalTableSelect::make('cover')->relationship('cover', 'name')->tableConfiguration(MtsCoversTable::class);
    $post = MtsPost::findOrFail(1);

    expect(mtsForm([$picker()], $post)->fillRelationships($post)->toNode()['children'][0]['props']['default'])->toBe(10);

    mtsForm([$picker()], $post)->saveRelationships($post, ['cover' => 11]);

    expect(MtsCover::findOrFail(10)->post_id)->toBeNull()
        ->and(MtsCover::findOrFail(11)->post_id)->toBe(1)
        ->and(MtsCover::findOrFail(12)->post_id)->toBe(2);
});

it('releases a HasOne\'s child when the picker is cleared, and leaves it when the key is absent', function (): void {
    $picker = fn (): ModalTableSelect => ModalTableSelect::make('cover')->relationship('cover', 'name')->tableConfiguration(MtsCoversTable::class);
    $post = MtsPost::findOrFail(1);

    mtsForm([$picker()], $post)->saveRelationships($post, []);
    expect(MtsCover::findOrFail(10)->post_id)->toBe(1);

    mtsForm([$picker()], $post)->saveRelationships($post, ['cover' => null]);
    expect(MtsCover::findOrFail(10)->post_id)->toBeNull();
});

it('re-parents a MorphOne with its morph type, which v5 leaves pointing at the old one', function (): void {
    $post = MtsPost::findOrFail(1);

    mtsForm([ModalTableSelect::make('badge')->relationship('badge', 'name')->tableConfiguration(MtsBadgesTable::class)], $post)
        ->saveRelationships($post, ['badge' => 51]);

    $claimed = MtsBadge::findOrFail(51);

    expect(MtsBadge::findOrFail(50)->badgeable_id)->toBeNull()
        ->and($claimed->badgeable_id)->toBe(1)
        ->and($claimed->badgeable_type)->toBe(MtsPost::class);
});

it('fills a HasOneThrough and never writes it, as v5\'s through relations are read-only', function (): void {
    $picker = fn (): ModalTableSelect => ModalTableSelect::make('frame')->relationship('frame', 'name')->tableConfiguration(MtsFramesTable::class);
    $post = MtsPost::findOrFail(1);

    expect(mtsForm([$picker()], $post)->fillRelationships($post)->toNode()['children'][0]['props']['default'])->toBe(100);

    mtsForm([$picker()], $post)->saveRelationships($post, ['frame' => null]);
    expect(MtsFrame::findOrFail(100)->cover_id)->toBe(10);
});

it('withholds the picker\'s table on the page and serves it when the renderer names it loaded', function (Closure $form): void {
    $page = new class($form) extends Page
    {
        public function __construct(private Closure $form) {}

        protected function content(): array
        {
            return [($this->form)()];
        }
    };

    $key = 'category-id-table-select';
    $first = invokePage($page, tap(Request::create('/', 'GET', server: ['HTTP_X_INERTIA' => 'true']), fn (Request $request) => app()->instance('request', $request)));
    $table = function (array $page) use ($key): array {
        $walk = function (array $node) use (&$walk, $key): ?array {
            if (($node['type'] ?? null) === 'table' && ($node['props']['id'] ?? null) === $key) {
                return $node;
            }

            foreach ($node as $value) {
                $found = is_array($value) ? $walk($value) : null;

                if ($found !== null) {
                    return $found;
                }
            }

            return null;
        };

        return $walk($page['props']['envelope']) ?? throw new RuntimeException('No picker table in the envelope.');
    };

    expect($table($first)['props']['withheld'] ?? null)->toBe('load')
        ->and($table($first)['props'])->not->toHaveKey('rows');

    $follow = Request::create('/', 'GET', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_PARTIAL_DATA' => 'envelope', 'HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'OrielPage', 'HTTP_X_ORIEL_LOADED' => $key]);
    app()->instance('request', $follow);

    expect(array_column($table(invokePage($page, $follow))['props']['rows'], '_key'))->toBe(['1', '2', '3']);
})->with([
    'a bare form' => fn (): Form => mtsForm([mtsCategoryPicker()]),
    'an edit form filled from its record, as a page draws it' => function (): Form {
        $post = MtsPost::findOrFail(1);

        return mtsForm([mtsCategoryPicker()], $post)->fill($post->attributesToArray())->fillRelationships($post);
    },
]);

it('withholds the table of a picker inside an action modal and serves it when the renderer names it loaded', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [Action::make('Assign')->key('assign')->action('/assign')->schema([
                ModalTableSelect::make('category_id')->label('Category')->tableConfiguration(MtsQueriedCategoriesTable::class)->getOptionLabelUsing(fn (mixed $value): string => 'Category '.$value),
            ])];
        }
    };

    $key = 'category-id-table-select';
    $table = static function (array $envelope) use ($key): array {
        $walk = static function (array $node) use (&$walk, $key): ?array {
            if (($node['type'] ?? null) === 'table' && ($node['props']['id'] ?? null) === $key) {
                return $node;
            }

            foreach ($node as $value) {
                $found = is_array($value) ? $walk($value) : null;

                if ($found !== null) {
                    return $found;
                }
            }

            return null;
        };

        return $walk($envelope) ?? throw new RuntimeException('No picker table in the envelope.');
    };

    $first = Request::create('/', 'GET', server: ['HTTP_X_INERTIA' => 'true']);
    app()->instance('request', $first);
    $initial = invokePage($page, $first)['props']['envelope'];

    expect($table($initial)['props']['withheld'] ?? null)->toBe('load')
        ->and($table($initial)['props'])->not->toHaveKey('rows');

    $follow = Request::create('/', 'GET', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_PARTIAL_DATA' => 'envelope', 'HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'OrielPage', 'HTTP_X_ORIEL_LOADED' => $key]);
    app()->instance('request', $follow);

    $rows = $table(invokePage($page, $follow)['props']['envelope'])['props']['rows'];

    // A picker with no relationship labels a picked row through its own getOptionLabelUsing().
    expect(array_column($rows, '_key'))->toBe(['1', '2', '3'])
        ->and(array_column($rows, '_label'))->toBe(['Category 1', 'Category 2', 'Category 3']);
});

it('withholds the table of a picker inside a table\'s header action, as on a relation manager', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [Table::make('t')->records(fn (): array => [])->columns([TextColumn::make('name')])->headerActions([Action::make('Assign')->key('assign')->action('/assign')->schema([
                ModalTableSelect::make('category_id')->label('Category')->tableConfiguration(MtsQueriedCategoriesTable::class)->getOptionLabelUsing(fn (mixed $value): string => 'Category '.$value),
            ])])];
        }
    };

    $key = 'category-id-table-select';
    $table = static function (array $envelope) use ($key): array {
        $walk = static function (array $node) use (&$walk, $key): ?array {
            if (($node['type'] ?? null) === 'table' && ($node['props']['id'] ?? null) === $key) {
                return $node;
            }

            foreach ($node as $value) {
                $found = is_array($value) ? $walk($value) : null;

                if ($found !== null) {
                    return $found;
                }
            }

            return null;
        };

        return $walk($envelope) ?? throw new RuntimeException('No picker table in the envelope.');
    };

    $first = Request::create('/', 'GET', server: ['HTTP_X_INERTIA' => 'true']);
    app()->instance('request', $first);
    $initial = invokePage($page, $first)['props']['envelope'];

    expect($table($initial)['props']['withheld'] ?? null)->toBe('load')
        ->and($table($initial)['props'])->not->toHaveKey('rows');

    $follow = Request::create('/', 'GET', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_PARTIAL_DATA' => 'envelope', 'HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'OrielPage', 'HTTP_X_ORIEL_LOADED' => $key]);
    app()->instance('request', $follow);

    $rows = $table(invokePage($page, $follow)['props']['envelope'])['props']['rows'];

    // A picker with no relationship labels a picked row through its own getOptionLabelUsing().
    expect(array_column($rows, '_key'))->toBe(['1', '2', '3'])
        ->and(array_column($rows, '_label'))->toBe(['Category 1', 'Category 2', 'Category 3']);
});

it('refuses tableSelect(), MorphTo, a one relation under multiple(), and a nested name', function (): void {
    expect(fn () => mtsCategoryPicker()->tableSelect(fn () => null))->toThrow(LogicException::class, 'no TableSelect component')
        ->and(fn () => mtsNode(ModalTableSelect::make('subject')->relationship('subject', 'name')->tableConfiguration(MtsCategoriesTable::class)))->toThrow(InvalidArgumentException::class, 'MorphTo')
        ->and(fn () => mtsNode(mtsCategoryPicker()->multiple()))->toThrow(InvalidArgumentException::class, 'holds one record')
        ->and(fn () => ModalTableSelect::make('x')->relationship('category.parent', 'name'))->toThrow(InvalidArgumentException::class, 'nested relationship');
});

it('refuses a picker with no table configuration, and a relationship with no model context', function (): void {
    expect(fn () => Form::make('/x')->schema([ModalTableSelect::make('category_id')->relationship('category', 'name')])->model(MtsPost::class)->toNode())->toThrow(LogicException::class, 'needs tableConfiguration()')
        ->and(fn () => Form::make('/x')->schema([mtsCategoryPicker()])->toNode())->toThrow(LogicException::class, 'needs model context');
});

it('refuses a select action that posts somewhere or sets chrome its slide-over does not draw', function (): void {
    expect(fn () => mtsNode(mtsCategoryPicker()->selectAction(fn (Action $action): Action => $action->action('/elsewhere'))))->toThrow(LogicException::class, 'posts nowhere')
        ->and(fn () => mtsNode(mtsCategoryPicker()->selectAction(fn (Action $action): Action => $action->modalClickThrough())))->toThrow(LogicException::class, 'does not draw');
});

it('refuses presentation the select action\'s trigger does not draw', function (Closure $modify, string $setting): void {
    expect(fn () => mtsNode(mtsCategoryPicker()->selectAction($modify)))
        ->toThrow(LogicException::class, "The select action of the modal table select \"category_id\" sets {$setting}, which its trigger does not draw: the trigger draws the action's label and nothing else.");
})->with([
    'an icon' => [fn (Action $action): Action => $action->icon('heroicon-o-magnifying-glass'), 'icon'],
    'a tooltip' => [fn (Action $action): Action => $action->tooltip('Pick a category'), 'tooltip'],
    'a color' => [fn (Action $action): Action => $action->color('danger'), 'color'],
    'an icon button' => [fn (Action $action): Action => $action->icon('heroicon-o-magnifying-glass')->iconButton(), 'variant, icon'],
]);

/** A scoped picker without relationship(), the kind a repeater item or a builder block holds. */
function mtsItemPicker(): ModalTableSelect
{
    return ModalTableSelect::make('category_id')
        ->tableConfiguration(MtsQueriedCategoriesTable::class)
        ->scopeQueryUsing(fn (Builder $query): Builder => $query->where('active', true));
}

/** Scopes by the arguments a row hands it, and echoes the rest into a column label. */
class MtsArgsTable
{
    public static function configure(Table $table): Table
    {
        $arguments = $table->getArguments();

        return $table
            ->query(MtsCategory::query()->where('code', $arguments['code'] ?? '-'))
            ->columns([TextColumn::make('name')->label($arguments['seen'] ?? 'Name')->searchable()->sortable()]);
    }
}

/** A picker whose table differs from row to row. */
function mtsRowPicker(string $name = 'category_id'): ModalTableSelect
{
    return ModalTableSelect::make($name)
        ->tableConfiguration(MtsArgsTable::class)
        ->tableArguments(fn (Get $get, mixed $state, ?string $operation, mixed $record): array => [
            'code' => $get('code'),
            'seen' => implode('|', [(string) $get('../../region'), is_scalar($state) ? (string) $state : '-', (string) $operation, $record instanceof Model ? (string) $record->getKey() : '-']),
        ]);
}

/** The page the picker requests post to; each test says what it draws. */
class MtsPickPage extends Page
{
    public static ?Closure $build = null;

    protected function content(): array
    {
        return (self::$build)();
    }
}

/**
 * Every node of the tree matching the test, by the order drawn.
 *
 * @param  Closure(array<array-key, mixed>): bool  $matches
 * @return list<array<array-key, mixed>>
 */
function mtsNodes(array $node, Closure $matches): array
{
    $found = $matches($node) ? [$node] : [];

    foreach ($node as $child) {
        if (is_array($child)) {
            array_push($found, ...mtsNodes($child, $matches));
        }
    }

    return $found;
}

/** @return array{0: list<array<array-key, mixed>>, 1: list<array<array-key, mixed>>} the pickers' select nodes and the tables of the page */
function mtsPickPage(Closure $content, ?string $loaded = null): array
{
    MtsPickPage::$build = $content;
    Page::route('mts-picks', MtsPickPage::class);

    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'];

    if ($loaded !== null) {
        $headers += ['X-Inertia-Partial-Data' => 'envelope', 'X-Inertia-Partial-Component' => 'OrielPage', 'X-Oriel-Loaded' => $loaded];
    }

    $envelope = test()->get('/mts-picks', $headers)->assertOk()->json('props.envelope');

    return [
        mtsNodes($envelope, fn (array $node): bool => isset($node['props']['tablePost'])),
        mtsNodes($envelope, fn (array $node): bool => ($node['type'] ?? null) === 'table'),
    ];
}

/** @param  array<string, mixed>  $state */
function mtsAsk(string $path, array $state, string $query = '', bool $table = true): TestResponse
{
    return test()->postJson('/mts-picks/_oriel/options/'.rawurlencode($path).$query, [
        'path' => $path,
        ...($table ? ['table' => true] : []),
        Page::REACTIVE_KEY => ['state' => $state],
    ]);
}

/** @return list<string> */
function mtsRowKeys(TestResponse $response): array
{
    return array_column($response->assertOk()->json('table.props.rows'), '_key');
}

dataset('mts item containers', [
    'a repeater' => [fn (): array => [mtsForm([Repeater::make('lines')->schema([mtsItemPicker()])])], 'lines.0.category_id', ['lines' => [['category_id' => null]]], 'category-id-table-select'],
    'a builder block' => [fn (): array => [mtsForm([Builder_::make('content')->blocks([Block::make('line')->schema([mtsItemPicker()])])])->fill(['content' => [['type' => 'line', 'data' => []]]])], 'content.0.data.category_id', ['content' => [['type' => 'line', 'data' => []]]], 'category-id-table-select'],
    'a repeater in an action modal' => [fn (): array => [Action::make('Assign')->key('assign')->action('/assign')->schema([Repeater::make('lines')->schema([mtsItemPicker()])])], 'lines.0.category_id', ['lines' => [[]]], 'category-id-table-select'],
]);

it('draws no table for an item picker: the field says where to ask, and the answer is its row\'s', function (Closure $content, string $path, array $state, string $id): void {
    [$pickers, $tables] = mtsPickPage($content);

    expect($tables)->toBe([])
        ->and($pickers)->not->toBeEmpty()
        ->and($pickers[0]['props']['tablePost'])->toContain('_oriel/options/');

    $query = str_contains($pickers[0]['props']['tablePost'], 'action=') ? '?action=assign' : '';
    $answer = mtsAsk($path, $state, $query);

    expect($answer->assertOk()->json('table.props.id'))->toBe($id)
        ->and($answer->json('table.props'))->not->toHaveKey('withheld')
        ->and(mtsRowKeys($answer))->toBe(['1', '2']);
})->with('mts item containers');

it('keeps a closure free picker outside an item on the page\'s own deferred table', function (): void {
    [$pickers, $tables] = mtsPickPage(fn (): array => [mtsForm([mtsCategoryPicker()])]);

    expect($pickers)->toBe([])
        ->and($tables[0]['props']['withheld'] ?? null)->toBe('load')
        ->and($tables[0]['props']['id'])->toBe('category-id-table-select');
});

it('resolves tableArguments() per row, with that row\'s $get, $state, $record and $operation', function (): void {
    mtsPickPage(fn (): array => [mtsForm([TextInput::make('region'), Repeater::make('lines')->schema([TextInput::make('code'), mtsRowPicker()])], MtsPost::find(1))->operation('edit')]);
    $state = ['region' => 'north', 'lines' => [['code' => 'AST', 'category_id' => 1], ['code' => 'BIO']]];

    $first = mtsAsk('lines.0.category_id', $state);
    $second = mtsAsk('lines.1.category_id', $state);

    expect(mtsRowKeys($first))->toBe(['1'])
        ->and(mtsRowKeys($second))->toBe(['2'])
        ->and($first->json('table.props.columns.0.label'))->toBe('north|1|edit|1')
        ->and($second->json('table.props.columns.0.label'))->toBe('north|-|edit|1');
});

it('answers a row added in the browser, and reads the table\'s search, sort and page from the query', function (): void {
    mtsPickPage(fn (): array => [mtsForm([Repeater::make('lines')->schema([mtsItemPicker()])])]);
    $state = ['lines' => [[], []]];
    $ask = fn (string $query): TestResponse => mtsAsk('lines.1.category_id', $state, $query);

    expect(mtsRowKeys($ask('')))->toBe(['1', '2'])
        ->and(mtsRowKeys($ask('?category_id_table_select%5Bsearch%5D=bio')))->toBe(['2']);
});

it('resolves ignoreRelatedRecords() per row', function (): void {
    MtsPost::find(1)->tags()->attach(1);
    $picker = ModalTableSelect::make('tags')->multiple()->relationship('tags', 'name')->tableConfiguration(MtsCategoriesTable::class)
        ->ignoreRelatedRecords(fn (Get $get): bool => (bool) $get('hide'))->getOptionLabelsUsing(fn (array $values): array => []);
    mtsPickPage(fn (): array => [mtsForm([Repeater::make('lines')->schema([Toggle::make('hide'), $picker])], MtsPost::find(1))]);
    $state = ['lines' => [['hide' => true], ['hide' => false]]];

    expect(mtsRowKeys(mtsAsk('lines.0.tags', $state)))->toBe(['2', '3'])
        ->and(mtsRowKeys(mtsAsk('lines.1.tags', $state)))->toBe(['1', '2', '3']);
});

it('resolves a tableArguments() closure reading $get outside an item too', function (): void {
    [$pickers, $tables] = mtsPickPage(fn (): array => [mtsForm([TextInput::make('code'), mtsRowPicker()])]);

    expect($tables)->toBe([])->and($pickers)->toHaveCount(1)
        ->and(mtsRowKeys(mtsAsk('category_id', ['code' => 'BIO'])))->toBe(['2']);
});

it('validates each row\'s pick against that row\'s own scope', function (): void {
    $form = fn (): Form => mtsForm([Repeater::make('lines')->schema([TextInput::make('code'), mtsRowPicker()])]);
    $rows = fn (int $second): array => ['lines' => [['code' => 'AST', 'category_id' => 1], ['code' => 'BIO', 'category_id' => $second]]];

    expect(mtsValidates($form(), $rows(2)))->toBeTrue()
        ->and(mtsValidates($form(), $rows(1)))->toBeFalse();
});

it('refuses a key the scope leaves out, on the row that holds it, beside one it offers', function (): void {
    $form = fn (): Form => mtsForm([Repeater::make('lines')->schema([mtsItemPicker()])]);

    expect(mtsValidates($form(), ['lines' => [['category_id' => 1]]]))->toBeTrue()
        ->and(mtsValidates($form(), ['lines' => [['category_id' => 1], ['category_id' => 3]]]))->toBeFalse();
});

it('answers no table for a path that names no answerable picker', function (string $path): void {
    mtsPickPage(fn (): array => [mtsForm([
        Repeater::make('lines')->schema([TextInput::make('code'), mtsRowPicker(), mtsRowPicker('hidden_one')->hidden(), mtsRowPicker('disabled_one')->disabled()]),
        Repeater::make('locked')->disabled()->schema([mtsRowPicker()]),
        Repeater::make('gone')->hidden()->schema([mtsRowPicker()]),
        Repeater::make('capped')->maxItems(1)->schema([mtsRowPicker()]),
        Repeater::make('plain')->schema([Select::make('pick')->searchable()->getSearchResultsUsing(fn (): array => ['a' => 'A'])]),
        mtsCategoryPicker(),
    ])]);
    $rows = [['code' => 'AST'], ['code' => 'BIO']];
    $state = ['lines' => $rows, 'locked' => $rows, 'gone' => $rows, 'capped' => $rows, 'plain' => $rows];

    expect(mtsRowKeys(mtsAsk('lines.0.category_id', $state)))->toBe(['1'])
        ->and(mtsRowKeys(mtsAsk('capped.0.category_id', $state)))->toBe(['1']);

    mtsAsk($path, $state)->assertNotFound();
})->with([
    'a row that was not posted' => 'lines.7.category_id',
    'a row beyond maxItems()' => 'capped.1.category_id',
    'a hidden field' => 'lines.0.hidden_one',
    'a disabled field' => 'lines.0.disabled_one',
    'a disabled list' => 'locked.0.category_id',
    'a hidden list' => 'gone.0.category_id',
    'a text input' => 'lines.0.code',
    'a select' => 'plain.0.pick',
    'no such field' => 'lines.0.nothing',
    'a list' => 'lines.0',
    'a picker served by the page itself' => 'category_id',
]);

it('keeps select and picker requests apart', function (): void {
    mtsPickPage(fn (): array => [mtsForm([Repeater::make('lines')->schema([TextInput::make('code'), mtsRowPicker(), Select::make('pick')->searchable()->getSearchResultsUsing(fn (): array => ['a' => 'A'])])])]);
    $state = ['lines' => [['code' => 'AST']]];

    mtsAsk('lines.0.pick', $state, table: false)->assertOk()->assertJson([['value' => 'a', 'label' => 'A']]);
    mtsAsk('lines.0.category_id', $state, table: false)->assertNotFound();
    mtsAsk('lines.0.pick', $state)->assertNotFound();
    mtsAsk('@lines.0.category_id', $state, table: false)->assertNotFound();
    test()->getJson('/mts-picks/_oriel/options/category_id?search=')->assertNotFound();
});

it('refuses a picker request without the CSRF token, and takes it with one', function (): void {
    MtsPickPage::$build = fn (): array => [mtsForm([Repeater::make('lines')->schema([mtsItemPicker()])])];

    enforceCsrf();
    app('router')->getRoutes()->refreshNameLookups();
    Page::route('mts-web', MtsPickPage::class)->middleware('web');

    $url = '/mts-web/_oriel/options/lines.0.category_id';
    $body = ['path' => 'lines.0.category_id', 'table' => true, Page::REACTIVE_KEY => ['state' => ['lines' => [[]]]]];

    $this->post($url, $body, ['Accept' => 'application/json'])->assertStatus(419);
    $this->withSession(['_token' => 'tok'])->post($url, [...$body, '_token' => 'tok'], ['Accept' => 'application/json'])->assertOk();
});

it('serves a picker in a select\'s option form, reading that form\'s own state', function (): void {
    [$pickers, $tables] = mtsPickPage(fn (): array => [mtsForm([Select::make('other')->options(['a' => 'A'])->createOptionForm([TextInput::make('code'), mtsRowPicker()])->createOptionUrl('/o')])]);

    expect($tables)->toBe([])->and($pickers)->toHaveCount(1)
        ->and(mtsRowKeys(mtsAsk('category_id', ['code' => 'BIO'])))->toBe(['2']);
});

it('refuses a picker that needs to ask where no options route can answer it', function (): void {
    $toNode = fn (Component ...$schema): Closure => fn () => mtsForm($schema)->toNode();

    expect($toNode(Repeater::make('lines')->schema([mtsItemPicker()])))->toThrow(LogicException::class, 'options route');

    $toNode(mtsCategoryPicker(), mtsCategoryPicker('other')->tableArguments(fn (): array => []))();
});

it('refuses a picker saving through its relation inside a relation container, beside one riding its attributes', function (): void {
    $contained = fn (ModalTableSelect $picker): Form => Form::make('/x')->schema([
        Section::make('Cover')->relationship('cover')->schema([$picker]),
    ])->model(MtsPost::class);

    expect(fn () => $contained(ModalTableSelect::make('frame')->relationship('frame', 'name')->tableConfiguration(MtsFramesTable::class))->withoutRelationships([]))
        ->toThrow(LogicException::class, 'relation container');

    expect($contained(ModalTableSelect::make('post_id')->relationship('post', 'title')->tableConfiguration(MtsFramesTable::class))->withoutRelationships(['cover' => ['post_id' => 1]]))
        ->toBe([]);
});

class MtsPostRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return MtsPostResource::prepareForm(MtsPostResource::form(Form::make()));
    }
}

class MtsPostResource extends Resource
{
    protected static ?string $model = MtsPost::class;

    protected static ?string $slug = 'mts-posts';

    protected static ?string $storeRequest = MtsPostRequest::class;

    protected static ?string $updateRequest = MtsPostRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')->required(), mtsCategoryPicker()]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(MtsPost::query())->columns([TextColumn::make('title')]);
    }
}

it('renders a resource\'s edit page with a relationship picker, which reads the relation before model context arrived', function (): void {
    MtsPostResource::routes();

    $field = $this->get('/mts-posts/1/edit', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope.schema.children.1.children.1.props');

    expect($field)->toMatchArray(['name' => 'category_id', 'default' => 1]);
});

it('saves a resource\'s picker on edit and on create, whose save-side forms carry the model', function (): void {
    MtsPostResource::routes();

    $this->put('/mts-posts/1', ['title' => 'Hubble', 'category_id' => '2'])->assertRedirect();
    expect(MtsPost::findOrFail(1)->category_id)->toBe(2);

    $this->post('/mts-posts', ['title' => 'Kepler', 'category_id' => '1'])->assertRedirect();
    expect(MtsPost::where('title', 'Kepler')->firstOrFail()->category_id)->toBe(1);
});

it('keeps an orWhere in modifyQueryUsing inside the scope, in validation and in both writes', function (): void {
    $category = fn (): Form => mtsForm([
        ModalTableSelect::make('category_id')->relationship('category', 'name', fn (Builder $query): Builder => $query->where('code', 'AST')->orWhere('code', 'BIO'))->tableConfiguration(MtsCategoriesTable::class),
    ]);

    expect(mtsValidates($category(), ['category_id' => 3]))->toBeFalse()
        ->and(mtsValidates($category(), ['category_id' => 2]))->toBeTrue();

    $post = MtsPost::findOrFail(1);
    MtsCover::insert(['id' => 13, 'post_id' => 2, 'name' => 'Spare']);

    mtsForm([ModalTableSelect::make('cover')->relationship('cover', 'name', fn (Builder $query): Builder => $query->where('name', 'Galaxy')->orWhere('name', 'Spare'))->tableConfiguration(MtsCoversTable::class)], $post)
        ->saveRelationships($post, ['cover' => 11]);

    // Post 2's spare is outside post 1's release and is not the pick, so it stays post 2's.
    expect(MtsCover::findOrFail(13)->post_id)->toBe(2)
        ->and(MtsCover::findOrFail(11)->post_id)->toBe(1);
});

it('writes no picker that is disabled, hidden or dehydrated(false), beside the one that is offered', function (): void {
    $post = MtsPost::findOrFail(1);
    $cover = fn (): ModalTableSelect => ModalTableSelect::make('cover')->relationship('cover', 'name')->tableConfiguration(MtsCoversTable::class);

    mtsForm([$cover()->disabled()], $post)->saveRelationships($post, ['cover' => 12]);
    mtsForm([$cover()->hidden()], $post)->saveRelationships($post, ['cover' => 12]);
    mtsForm([Section::make('Hidden')->hidden()->schema([$cover()])], $post)->saveRelationships($post, ['cover' => 12]);
    mtsForm([$cover()->dehydrated(false)], $post)->saveRelationships($post, ['cover' => 12]);

    expect(MtsCover::findOrFail(12)->post_id)->toBe(2)
        ->and(MtsCover::findOrFail(10)->post_id)->toBe(1);

    mtsForm([$cover()], $post)->saveRelationships($post, ['cover' => 12]);

    expect(MtsCover::findOrFail(12)->post_id)->toBe(1);
});

it('refuses a dotted name on a relationship picker, whose key would land where the relation never reads', function (): void {
    expect(fn () => ModalTableSelect::make('meta.category')->relationship('category', 'name'))->toThrow(InvalidArgumentException::class, 'dotted name')
        ->and(ModalTableSelect::make('category_id')->relationship('category', 'name'))->toBeInstanceOf(ModalTableSelect::class);
});

it('names the picker when it sits inside a deferred container, whose follow-up it cannot share', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [mtsForm([Section::make('Later')->key('later')->deferLoading()->schema([mtsCategoryPicker()])])];
        }
    };

    expect(fn () => invokePage($page, tap(Request::create('/', 'GET', server: ['HTTP_X_INERTIA' => 'true']), fn (Request $request) => app()->instance('request', $request))))
        ->toThrow(LogicException::class, 'modal table select "category_id"');
});

it('names the picker when it sits inside a deferred region', function (): void {
    Exceptions::fake();

    $page = new class extends Page
    {
        protected function content(): array
        {
            return [Region::make('picker')];
        }

        protected function regions(): array
        {
            return ['picker' => DeferredRegion::make(fn (): array => [mtsForm([mtsCategoryPicker()])])];
        }
    };

    $request = Request::create('/', 'GET', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_PARTIAL_DATA' => 'regions.picker', 'HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'OrielPage']);
    app()->instance('request', $request);

    expect(invokePage($page, $request)['rescuedProps'])->toBe(['regions.picker']);
    Exceptions::assertReported(fn (LogicException $e): bool => str_contains($e->getMessage(), 'modal table select "category_id" sits inside a deferred region'));
});

it('resolves a relationship select in a plain repeater or builder on the form\'s model', function (Closure $list, Closure $row): void {
    $select = fn (): Select => Select::make('category_id')->relationship('category', 'name');
    $form = fn (): Form => mtsForm([$list($select())])->fill(['rows' => [$row(1)]]);

    $item = $form()->toNode()['children'][0]['children'][0];

    expect(array_column($item['children'][0]['props']['options'], 'label'))->toBe(['Astronomy', 'Biology', 'Chemistry'])
        ->and(mtsValidates($form(), ['rows' => [$row(2)]]))->toBeTrue()
        ->and(mtsValidates($form(), ['rows' => [$row(999)]]))->toBeFalse();
})->with([
    'a repeater' => [fn (Select $select): Repeater => Repeater::make('rows')->schema([$select]), fn (int $id): array => ['category_id' => $id]],
    'a builder block' => [fn (Select $select): Builder_ => Builder_::make('rows')->blocks([Block::make('row')->schema([$select])]), fn (int $id): array => ['type' => 'row', 'data' => ['category_id' => $id]]],
]);

it('serves a picker in the option form of a row\'s select, by name and under that form\'s state', function (): void {
    $select = Select::make('other')->options(['a' => 'A'])->createOptionForm([TextInput::make('code'), mtsRowPicker()])->createOptionUrl('/o');
    [$pickers, $tables] = mtsPickPage(fn (): array => [mtsForm([Repeater::make('lines')->schema([$select])])]);

    expect($tables)->toBe([])->and($pickers)->not->toBeEmpty()
        ->and(mtsRowKeys(mtsAsk('category_id', ['code' => 'BIO'])))->toBe(['2']);
});
