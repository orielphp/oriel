<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Concerns\InteractsWithHeader;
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
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Support\OrielView;
use Oriel\Oriel\Support\PanelsRenderHook;
use Oriel\Oriel\Support\TablesRenderHook;

/*
 * The render hooks on the pages RenderHooksTest does not reach (ADR-0179 follow-up): the related
 * records page, a page with lazy widget regions, the relation manager points and a closure typed
 * by an interface or a parent class.
 */

interface RhpMarker {}

class RhpPost extends Model
{
    protected $table = 'rhp_posts';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<RhpComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(RhpComment::class, 'post_id');
    }
}

class RhpComment extends Model
{
    protected $table = 'rhp_comments';

    protected $guarded = [];

    public $timestamps = false;
}

class RhpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['body' => ['required']];
    }
}

class RhpCommentsManager extends RelationManager
{
    protected static ?string $storeRequest = RhpRequest::class;

    protected static ?string $updateRequest = RhpRequest::class;

    protected static string $relationship = 'comments';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('body')]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('body')]);
    }
}

class RhpOtherManager extends RhpCommentsManager {}

class RhpResource extends Resource
{
    protected static ?string $updateRequest = RhpRequest::class;

    protected static ?string $model = RhpPost::class;

    protected static ?string $slug = 'rhp-posts';

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(RhpPost::query())->columns([TextColumn::make('title')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'edit' => RhpEdit::class, 'view' => RhpView::class, 'comments' => RhpManageComments::class];
    }
}

class RhpManageComments extends ManageRelatedRecords
{
    protected static string $relationship = 'comments';

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('body')]);
    }

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('body')]);
    }
}

class RhpEdit extends EditRecord implements RhpMarker
{
    protected function content(): array
    {
        return [...parent::content(), RhpCommentsManager::getTable($this->getRecord())];
    }
}

class RhpView extends ViewRecord
{
    protected function content(): array
    {
        return $this->withHeader([$this->relationTable(RhpCommentsManager::class)]);
    }
}

class RhpLazyPage extends Page
{
    use InteractsWithHeader;

    protected function getHeaderWidgets(): array
    {
        return [Table::make('latest')->queryStringIdentifier('latest')->columns([TextColumn::make('body')])->records([['_key' => '1', 'body' => 'one']])];
    }

    protected function content(): array
    {
        return $this->withHeader([Text::make('body')]);
    }
}

/** @return list<string> */
function rhpTexts(array $node): array
{
    $found = ($node['type'] ?? null) === 'text' ? [$node['props']['content']] : [];

    foreach ([...($node['children'] ?? []), ...array_merge([], ...array_values($node['slots'] ?? []))] as $child) {
        $found = [...$found, ...rhpTexts($child)];
    }

    return $found;
}

beforeEach(function (): void {
    Schema::create('rhp_posts', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
    });
    Schema::create('rhp_comments', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('post_id');
        $table->string('body');
    });
    RhpPost::insert([['id' => 1, 'title' => 'Hello']]);
    RhpComment::insert([['id' => 1, 'post_id' => 1, 'body' => 'First']]);
    RhpCommentsManager::routes(RhpResource::class);
    RhpResource::routes();
});

afterEach(fn () => OrielView::flushRenderHooks());

it('draws the related records page table hooks around its table, scoped to its resource', function (): void {
    OrielView::registerRenderHook(PanelsRenderHook::ResourcePagesManageRelatedRecordsTableBefore, fn (): Text => Text::make('before comments'), RhpResource::class);
    OrielView::registerRenderHook(PanelsRenderHook::ResourcePagesManageRelatedRecordsTableAfter, fn (): Text => Text::make('after comments'), RhpManageComments::class);
    OrielView::registerRenderHook(PanelsRenderHook::ResourcePagesListRecordsTableBefore, fn (): Text => Text::make('list only'));

    $children = inertiaPage('/rhp-posts/1/comments')['props']['envelope']['schema']['children'];
    $types = array_column($children, 'type');
    $table = array_search('table', $types, true);

    expect(rhpTexts($children[$table - 1]))->toBe(['before comments'])
        ->and(rhpTexts($children[$table + 1]))->toBe(['after comments'])
        ->and(json_encode($children))->not->toContain('list only');
});

it('draws a page hook once on first load, and not again inside a deferred region\'s own reload', function (): void {
    OrielView::registerRenderHook(PanelsRenderHook::PageHeaderWidgetsStart, fn (): Text => Text::make('band start'));
    OrielView::registerRenderHook(PanelsRenderHook::PageStart, fn (): Text => Text::make('page start'));
    OrielView::registerRenderHook(TablesRenderHook::ToolbarEnd, fn (): Text => Text::make('table end'));

    $page = new RhpLazyPage;
    $first = invokePage($page, inertiaRequest('/'))['props']['envelope']['schema'];
    $texts = array_count_values(rhpTexts($first));

    expect($texts['page start'])->toBe(1)
        ->and($texts['band start'])->toBe(1)
        // The lazy table is a placeholder on the first load, so its own hook waits for its region.
        ->and($texts)->not->toHaveKey('table end');

    $reload = invokePage(new RhpLazyPage, regionPartialRequest(['regions.latest']))['props']['regions']['latest'];
    $inside = array_count_values(rhpTexts(['children' => $reload]));

    expect($inside['table end'])->toBe(1)
        ->and($inside)->not->toHaveKey('page start')
        ->and($inside)->not->toHaveKey('band start');
});

it('draws the relation manager hooks around a manager table, on an edit page and a view page', function (): void {
    OrielView::registerRenderHook(PanelsRenderHook::ResourceRelationManagerBefore, fn (string $relationManager): Text => Text::make('before '.class_basename($relationManager)));
    OrielView::registerRenderHook(PanelsRenderHook::ResourceRelationManagerAfter, fn (): Text => Text::make('after'), RhpCommentsManager::class);
    OrielView::registerRenderHook(PanelsRenderHook::ResourceRelationManagerAfter, fn (): Text => Text::make('other manager'), RhpOtherManager::class);

    foreach (['/rhp-posts/1/edit', '/rhp-posts/1'] as $url) {
        $table = firstChildNodeOfType(inertiaPage($url)['props']['envelope']['schema'], 'table');

        expect(rhpTexts(['slots' => ['x' => $table['slots']['above-content']]]))->toBe(['before RhpCommentsManager'])
            ->and(rhpTexts(['slots' => ['x' => $table['slots']['below-content']]]))->toBe(['after']);
    }
});

it('hands a closure a page by an interface or a parent class, whatever the parameter is named', function (): void {
    $seen = [];
    OrielView::registerRenderHook(PanelsRenderHook::PageStart, function (RhpMarker $marked, Page $any) use (&$seen): null {
        $seen[] = [$marked::class, $any::class];

        return null;
    });

    inertiaPage('/rhp-posts/1/edit');

    expect($seen)->toBe([[RhpEdit::class, RhpEdit::class]]);
});
