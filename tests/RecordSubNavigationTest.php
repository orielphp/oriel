<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Navigation\OrielNavigation;
use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Enums\SubNavigationPosition;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ManageRelatedRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * v5's record sub navigation (`getRecordSubNavigation()`, `generateNavigationItems()`,
 * `$subNavigationPosition`) and its ManageRelatedRecords page, as the demo's Blog posts use them:
 * View, Edit and Comments, each record page drawing the three in the resource's position.
 */

class RsnPost extends Model
{
    protected $table = 'rsn_posts';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<RsnComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(RsnComment::class, 'post_id');
    }
}

class RsnComment extends Model
{
    protected $table = 'rsn_comments';

    protected $guarded = [];

    public $timestamps = false;
}

class RsnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['title' => ['required', 'string']];
    }
}

class RsnPostResource extends Resource
{
    protected static ?string $model = RsnPost::class;

    protected static ?string $slug = 'rsn-posts';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $updateRequest = RsnRequest::class;

    public static ?SubNavigationPosition $position = null;

    public static function getSubNavigationPosition(): SubNavigationPosition
    {
        return static::$position ?? parent::getSubNavigationPosition();
    }

    public static function table(Table $table): Table
    {
        return $table->query(RsnPost::query())->columns([TextColumn::make('title')]);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }

    public static function getRecordSubNavigation(Page $page): array
    {
        return $page->generateNavigationItems([RsnViewPost::class, RsnEditPost::class, RsnManageComments::class]);
    }

    public static function getPages(): array
    {
        return ['index' => RsnListPosts::class, 'view' => RsnViewPost::class, 'edit' => RsnEditPost::class, 'comments' => RsnManageComments::class];
    }
}

class RsnListPosts extends ListRecords {}

class RsnViewPost extends ViewRecord {}

class RsnEditPost extends EditRecord {}

class RsnCommentsRelationManager extends RelationManager
{
    protected static string $relationship = 'comments';

    protected static ?string $storeRequest = RsnRequest::class;

    protected static ?string $updateRequest = RsnRequest::class;

    public function table(Table $table): Table
    {
        $owner = $this->getOwnerRecord();

        return $table->columns([TextColumn::make('title')])
            ->headerActions([static::createAction(RsnPostResource::class, $owner)])
            ->recordActions([static::editAction(RsnPostResource::class, $owner), static::deleteAction(RsnPostResource::class, $owner)]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }
}

class RsnManageComments extends ManageRelatedRecords
{
    protected static string $relationManager = RsnCommentsRelationManager::class;
}

class RsnPostPolicy
{
    public static bool $update = true;

    public static bool $view = true;

    public function viewAny(mixed $user): bool
    {
        return true;
    }

    public function view(mixed $user, RsnPost $post): bool
    {
        return self::$view;
    }

    public function update(mixed $user, RsnPost $post): bool
    {
        return self::$update;
    }
}

class RsnCommentPolicy
{
    public static bool $viewAny = true;

    public function viewAny(mixed $user): bool
    {
        return self::$viewAny;
    }
}

const RSN_INERTIA = ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'];

beforeEach(function (): void {
    RsnPostResource::$position = null;
    RsnPostPolicy::$update = true;
    RsnPostPolicy::$view = true;
    RsnCommentPolicy::$viewAny = true;

    Schema::create('rsn_posts', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
    });
    Schema::create('rsn_comments', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('post_id');
        $table->string('title');
    });

    RsnPost::insert([['id' => 1, 'title' => 'Hello'], ['id' => 2, 'title' => 'Other']]);
    RsnComment::insert([['id' => 1, 'post_id' => 1, 'title' => 'First'], ['id' => 2, 'post_id' => 2, 'title' => 'Elsewhere']]);

    Gate::policy(RsnPost::class, RsnPostPolicy::class);
    Gate::policy(RsnComment::class, RsnCommentPolicy::class);

    RsnPostResource::routes();
    RsnCommentsRelationManager::routes(RsnPostResource::class);
});

/** @return array<string, mixed> */
function rsnSubNavigation(mixed $test, string $url): array
{
    $children = $test->get($url, RSN_INERTIA)->assertOk()->json('props.envelope.schema.children');

    return collect($children)->firstWhere('type', 'sub-navigation') ?? [];
}

it('draws View, Edit and Comments at the start by default, the current page marked', function (): void {
    $node = rsnSubNavigation($this, '/rsn-posts/1/edit');

    expect($node['props']['items'])->toBe([
        ['label' => 'View', 'url' => '/rsn-posts/1', 'icon' => 'eye'],
        ['label' => 'Edit', 'url' => '/rsn-posts/1/edit', 'icon' => 'square-pen', 'active' => true],
        ['label' => 'Comments', 'url' => '/rsn-posts/1/comments', 'icon' => 'layers'],
    ])
        ->and($node['props'])->not->toHaveKey('position')
        ->and($node['children'])->not->toBeEmpty();

    expect(collect(rsnSubNavigation($this, '/rsn-posts/1')['props']['items'])->firstWhere('active', true)['label'])->toBe('View');
});

it('draws the resource\'s position, top or end', function (SubNavigationPosition $position): void {
    RsnPostResource::$position = $position;

    expect(rsnSubNavigation($this, '/rsn-posts/1')['props']['position'])->toBe($position->value);
})->with([SubNavigationPosition::Top, SubNavigationPosition::End]);

it('leaves out an item the reader may not open, and draws it when they may', function (): void {
    RsnPostPolicy::$update = false;
    RsnCommentPolicy::$viewAny = false;

    expect(array_column(rsnSubNavigation($this, '/rsn-posts/1')['props']['items'], 'label'))->toBe(['View']);

    RsnPostPolicy::$update = true;
    RsnCommentPolicy::$viewAny = true;

    expect(array_column(rsnSubNavigation($this, '/rsn-posts/1')['props']['items'], 'label'))->toBe(['View', 'Edit', 'Comments']);
});

it('draws no sub navigation on a resource that declares none', function (): void {
    $children = $this->get('/rsn-posts', RSN_INERTIA)->assertOk()->json('props.envelope.schema.children');

    expect(collect($children)->firstWhere('type', 'sub-navigation'))->toBeNull();
});

it('serves the related records page under the record: v5\'s title and crumbs, the relationship\'s rows only', function (): void {
    $props = $this->get('/rsn-posts/1/comments', RSN_INERTIA)->assertOk()->json('props');

    $table = collect($props['envelope']['schema']['children'])->firstWhere('type', 'sub-navigation')['children'][0];

    expect($props['title'])->toBe('Manage Hello Comments')
        ->and($props['orielBreadcrumbs'])->toBe([
            ['label' => 'Rsn Posts', 'url' => '/rsn-posts'],
            ['label' => 'Hello', 'url' => '/rsn-posts/1'],
            ['label' => 'Comments'],
        ])
        ->and($table['type'])->toBe('table')
        ->and(array_column($table['props']['rows'], 'title'))->toBe(['First'])
        ->and($table['props']['headerActions'][0]['props']['action'])->toBe('/rsn-posts/1/comments');

    $this->get('/rsn-posts/9/comments')->assertNotFound();
});

it('refuses the related records page when the related model\'s viewAny refuses', function (): void {
    RsnCommentPolicy::$viewAny = false;

    $this->get('/rsn-posts/1/comments')->assertForbidden();
});

it('writes through the manager\'s routes, scoped to the owning record', function (): void {
    $this->post('/rsn-posts/1/comments', ['title' => 'Added'])->assertRedirect();
    $this->delete('/rsn-posts/1/comments/2')->assertNotFound();

    expect(RsnPost::find(1)?->comments()->pluck('title')->all())->toBe(['First', 'Added'])
        ->and(RsnComment::find(2))->not->toBeNull();
});

it('lands a manager\'s write back on the related records, view or edit page it was sent from, the edit page otherwise, as v5\'s stay on their page', function (string $from, string $lands): void {
    $this->post('/rsn-posts/1/comments', ['title' => 'Added'], ['Referer' => $from])->assertRedirect($lands);
})->with([
    'the related records page, keeping its query' => ['http://localhost/rsn-posts/1/comments?page=2', 'http://localhost/rsn-posts/1/comments?page=2'],
    'the view page, keeping its query' => ['http://localhost/rsn-posts/1?rsn-comments_page=2', 'http://localhost/rsn-posts/1?rsn-comments_page=2'],
    'the edit page, keeping its query' => ['http://localhost/rsn-posts/1/edit?rsn-comments_page=2', 'http://localhost/rsn-posts/1/edit?rsn-comments_page=2'],
    'the list page' => ['http://localhost/rsn-posts', 'http://localhost/rsn-posts/1/edit'],
    'another record\'s page' => ['http://localhost/rsn-posts/2/comments', 'http://localhost/rsn-posts/1/edit'],
    'another host' => ['https://elsewhere.test/rsn-posts/1/comments', 'http://localhost/rsn-posts/1/comments'],
    'no referer' => ['', 'http://localhost/rsn-posts/1/edit'],
]);

class RsnReportsPage extends Page
{
    protected function content(): array
    {
        return [];
    }
}

it('leads a plain page\'s sub navigation item to its route with an optional parameter left off, as the sidebar does', function (): void {
    Page::route('/rsn-reports/{year?}', RsnReportsPage::class);
    OrielNavigation::flush();

    expect(RsnReportsPage::getSubNavigationUrl())->toBe('/rsn-reports');
});
