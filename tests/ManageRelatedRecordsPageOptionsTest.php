<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ManageRelatedRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\CreateAction;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * A searchable relationship select in the form of v5's own ManageRelatedRecords (ADR-0167
 * amendment 3), as the demo's comment form's customer select: the page answers its search on an
 * options route of its own, as a page registered through Page::route() does.
 */

class MroPost extends Model
{
    protected $table = 'mro_posts';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<MroComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(MroComment::class, 'post_id');
    }
}

class MroAuthor extends Model
{
    protected $table = 'mro_authors';

    protected $guarded = [];

    public $timestamps = false;
}

class MroComment extends Model
{
    protected $table = 'mro_comments';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<MroAuthor, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(MroAuthor::class, 'author_id');
    }
}

class MroPostResource extends Resource
{
    protected static ?string $model = MroPost::class;

    protected static ?string $slug = 'mro-posts';

    protected static ?string $recordTitleAttribute = 'title';

    public static function table(Table $table): Table
    {
        return $table->query(MroPost::query())->columns([TextColumn::make('title')]);
    }

    public static function getPages(): array
    {
        return ['index' => MroListPosts::class, 'comments' => MroManageComments::class];
    }
}

class MroListPosts extends ListRecords {}

class MroManageComments extends ManageRelatedRecords
{
    protected static string $relationship = 'comments';

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('title')->required(),
            Select::make('author_id')->relationship('author', 'name')->searchable()->required(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make()]);
    }
}

class MroCommentPolicy
{
    public static bool $viewAny = true;

    public function viewAny(?object $user): bool
    {
        return self::$viewAny;
    }

    public function create(?object $user): bool
    {
        return true;
    }
}

beforeEach(function (): void {
    MroCommentPolicy::$viewAny = true;

    Schema::create('mro_posts', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
    });
    Schema::create('mro_authors', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('mro_comments', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('post_id');
        $table->foreignId('author_id');
        $table->string('title');
    });

    MroPost::insert([['id' => 1, 'title' => 'Hello']]);
    MroAuthor::insert([['id' => 1, 'name' => 'Ada'], ['id' => 2, 'name' => 'Grace']]);
    MroComment::insert([['id' => 1, 'post_id' => 1, 'author_id' => 1, 'title' => 'First']]);

    MroPostResource::routes();
});

it('draws a searchable relationship select in the page\'s form against the page\'s own options route, which answers its search', function (): void {
    $props = $this->get('/mro-posts/1/comments', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props');
    $table = collect($props['envelope']['schema']['children'])->firstWhere('type', 'table');
    $select = collect($table['props']['headerActions'][0]['children'])->firstWhere('props.name', 'author_id');

    expect($select['props']['optionsUrl'])->toBe('/mro-posts/1/comments/_oriel/options/author_id');

    $this->getJson($select['props']['optionsUrl'].'?search=gra')->assertOk()->assertExactJson([['value' => 2, 'label' => 'Grace']]);
    $this->post('/mro-posts/1/comments/_oriel/call/create', ['title' => 'Added', 'author_id' => 2])->assertRedirect();

    expect(MroComment::query()->where('title', 'Added')->value('author_id'))->toBe(2);
});

it('refuses the page\'s option search to a reader the page refuses, as it refuses the page', function (): void {
    Gate::policy(MroComment::class, MroCommentPolicy::class);
    $url = '/mro-posts/1/comments/_oriel/options/author_id?search=gra';

    // The positive control: the reader the related model's viewAny allows searches.
    $this->getJson($url)->assertOk()->assertExactJson([['value' => 2, 'label' => 'Grace']]);

    MroCommentPolicy::$viewAny = false;

    $this->get('/mro-posts/1/comments', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertForbidden();
    $this->getJson($url)->assertForbidden();
});
