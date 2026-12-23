<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Enums\SubNavigationPosition;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Support\OrielView;
use Oriel\Oriel\Support\PanelsRenderHook;

/*
 * The sub navigation and list tab hooks (ADR-0179 amendment): ten sub navigation points as slots
 * of the sub-navigation node, four tab points as the table's tabs-start and tabs-end slots.
 */

class RshPost extends Model
{
    protected $table = 'rsh_posts';

    protected $guarded = [];

    public $timestamps = false;
}

class RshRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['title' => ['required']];
    }
}

class RshList extends ListRecords
{
    public function getTabs(): array
    {
        return ['all' => Tab::make('All'), 'one' => Tab::make('One')->modifyQueryUsing(fn ($query) => $query->where('id', 1))];
    }
}

class RshPlainList extends ListRecords {}

class RshEdit extends EditRecord {}

class RshView extends ViewRecord {}

class RshResource extends Resource
{
    protected static ?string $model = RshPost::class;

    protected static ?string $slug = 'rsh-posts';

    protected static ?string $updateRequest = RshRequest::class;

    public static ?SubNavigationPosition $position = null;

    public static bool $tabs = true;

    public static function getSubNavigationPosition(): SubNavigationPosition
    {
        return static::$position ?? parent::getSubNavigationPosition();
    }

    public static function table(Table $table): Table
    {
        return $table->query(RshPost::query())->columns([TextColumn::make('title')]);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }

    public static function getRecordSubNavigation(Page $page): array
    {
        return $page->generateNavigationItems([RshView::class, RshEdit::class]);
    }

    public static function getPages(): array
    {
        return ['index' => static::$tabs ? RshList::class : RshPlainList::class, 'view' => RshView::class, 'edit' => RshEdit::class];
    }
}

/** @return array<string, array{string, string, SubNavigationPosition}> */
function rshHooks(): array
{
    return [
        'start before' => ['page.sub-navigation.start.before', 'before', SubNavigationPosition::Start],
        'start after' => ['page.sub-navigation.start.after', 'after', SubNavigationPosition::Start],
        'top before' => ['page.sub-navigation.top.before', 'before', SubNavigationPosition::Top],
        'top after' => ['page.sub-navigation.top.after', 'after', SubNavigationPosition::Top],
        'end before' => ['page.sub-navigation.end.before', 'before', SubNavigationPosition::End],
        'end after' => ['page.sub-navigation.end.after', 'after', SubNavigationPosition::End],
        'sidebar before at start' => ['page.sub-navigation.sidebar.before', 'sidebar-before', SubNavigationPosition::Start],
        'sidebar after at end' => ['page.sub-navigation.sidebar.after', 'sidebar-after', SubNavigationPosition::End],
        'mobile before at top' => ['page.sub-navigation.mobile-menu.before', 'mobile-before', SubNavigationPosition::Top],
        'mobile after at start' => ['page.sub-navigation.mobile-menu.after', 'mobile-after', SubNavigationPosition::Start],
    ];
}

/** @return array<string, mixed> */
function rshSubNavigation(string $url = '/rsh-posts/1'): array
{
    return collect(inertiaPage($url)['props']['envelope']['schema']['children'])->firstWhere('type', 'sub-navigation') ?? [];
}

function rshTextsIn(array $nodes): array
{
    return array_values(array_map(static fn (array $node): string => $node['props']['content'], $nodes));
}

beforeEach(function (): void {
    RshResource::$position = null;
    RshResource::$tabs = true;
    Schema::create('rsh_posts', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
    });
    RshPost::insert([['id' => 1, 'title' => 'Hello'], ['id' => 2, 'title' => 'Other']]);
    RshResource::routes();
});

afterEach(fn () => OrielView::flushRenderHooks());

it('fills the slot each sub navigation hook names, where the position matches', function (string $hook, string $slot, SubNavigationPosition $position): void {
    RshResource::$position = $position;
    OrielView::registerRenderHook(PanelsRenderHook::from($hook), fn (): Text => Text::make('hooked'));

    expect(rshTextsIn(rshSubNavigation()['slots'][$slot] ?? []))->toBe(['hooked']);
})->with(rshHooks());

it('draws a position\'s outer hooks only at that position', function (): void {
    foreach (['start', 'top', 'end'] as $named) {
        foreach (['before', 'after'] as $side) {
            OrielView::registerRenderHook(PanelsRenderHook::from("page.sub-navigation.{$named}.{$side}"), fn (): Text => Text::make("{$named} {$side}"));
        }
    }

    foreach ([SubNavigationPosition::Start, SubNavigationPosition::Top, SubNavigationPosition::End] as $position) {
        RshResource::$position = $position;
        $slots = rshSubNavigation()['slots'];

        expect(rshTextsIn($slots['before']))->toBe(["{$position->value} before"])
            ->and(rshTextsIn($slots['after']))->toBe(["{$position->value} after"]);
    }
});

it('draws the sidebar hooks beside the list only, never for the top bar, and the mobile hooks always', function (): void {
    OrielView::registerRenderHook(PanelsRenderHook::from('page.sub-navigation.sidebar.before'), fn (): Text => Text::make('sidebar'));
    OrielView::registerRenderHook(PanelsRenderHook::from('page.sub-navigation.mobile-menu.after'), fn (): Text => Text::make('mobile'));

    RshResource::$position = SubNavigationPosition::Top;
    $top = rshSubNavigation()['slots'];

    expect($top)->not->toHaveKey('sidebar-before')->and(rshTextsIn($top['mobile-after']))->toBe(['mobile']);

    RshResource::$position = SubNavigationPosition::Start;

    expect(rshTextsIn(rshSubNavigation()['slots']['sidebar-before']))->toBe(['sidebar']);
});

it('sends no slot and changes no byte when no sub navigation hook is registered', function (): void {
    $without = json_encode(rshSubNavigation(), JSON_THROW_ON_ERROR);
    OrielView::registerRenderHook(PanelsRenderHook::from('page.sub-navigation.start.before'), fn (): ?Text => null);

    expect(json_decode($without, true))->not->toHaveKey('slots')
        ->and(json_encode(rshSubNavigation(), JSON_THROW_ON_ERROR))->toBe($without);
});

it('refuses a string, and a table, region or form node, in a sub navigation slot', function (Closure $returns, string $exception, string $message): void {
    $this->withoutExceptionHandling();
    OrielView::registerRenderHook(PanelsRenderHook::from('page.sub-navigation.start.before'), $returns);

    expect(fn () => rshSubNavigation())->toThrow($exception, $message);
})->with([
    'string' => [fn (): string => '<b>x</b>', RuntimeException::class, 'never returns markup'],
    'table' => [fn (): Table => Table::make('t')->records(fn (): array => []), InvalidArgumentException::class, 'cannot go in the sub navigation'],
    'region' => [fn (): Region => Region::make('r'), InvalidArgumentException::class, 'cannot go in the sub navigation'],
    'form' => [fn (): Form => Form::make()->schema([]), InvalidArgumentException::class, 'cannot go in the sub navigation'],
]);

it('scopes a sub navigation hook to a resource or a page', function (): void {
    OrielView::registerRenderHook(PanelsRenderHook::from('page.sub-navigation.start.before'), fn (): Text => Text::make('mine'), RshResource::class);
    OrielView::registerRenderHook(PanelsRenderHook::from('page.sub-navigation.start.after'), fn (): Text => Text::make('edit only'), RshEdit::class);

    expect(rshTextsIn(rshSubNavigation('/rsh-posts/1/edit')['slots']['before']))->toBe(['mine'])
        ->and(rshTextsIn(rshSubNavigation('/rsh-posts/1/edit')['slots']['after']))->toBe(['edit only'])
        ->and(rshSubNavigation('/rsh-posts/1')['slots'])->not->toHaveKey('after');
});

it('hands a sub navigation hook the record', function (): void {
    $seen = [];
    OrielView::registerRenderHook(PanelsRenderHook::from('page.sub-navigation.start.before'), function (RshPost $record) use (&$seen): null {
        $seen[] = $record->title;

        return null;
    });

    rshSubNavigation();

    expect($seen)->toBe(['Hello']);
});

it('fills the table\'s tab slots, the resource\'s hooks before the list page\'s, on a list that has tabs', function (): void {
    OrielView::registerRenderHook(PanelsRenderHook::from('resource.pages.list-records.tabs.start'), fn (): Text => Text::make('list start'));
    OrielView::registerRenderHook(PanelsRenderHook::from('resource.tabs.start'), fn (): Text => Text::make('resource start'));
    OrielView::registerRenderHook(PanelsRenderHook::from('resource.tabs.end'), fn (): Text => Text::make('resource end'));
    OrielView::registerRenderHook(PanelsRenderHook::from('resource.pages.list-records.tabs.end'), fn (): Text => Text::make('list end'));

    $table = firstChildNodeOfType(inertiaPage('/rsh-posts')['props']['envelope']['schema'], 'table');

    expect(rshTextsIn($table['slots']['tabs-start']))->toBe(['resource start', 'list start'])
        ->and(rshTextsIn($table['slots']['tabs-end']))->toBe(['resource end', 'list end']);
});

it('draws no tab slot on a list without tabs', function (): void {
    RshResource::$tabs = false;
    OrielView::registerRenderHook(PanelsRenderHook::from('resource.tabs.start'), fn (): Text => Text::make('resource start'));

    $table = firstChildNodeOfType(inertiaPage('/rsh-posts')['props']['envelope']['schema'], 'table');

    expect($table['slots'] ?? [])->not->toHaveKey('tabs-start');
});

it('refuses a string in a tab slot', function (): void {
    $this->withoutExceptionHandling();
    OrielView::registerRenderHook(PanelsRenderHook::from('resource.tabs.end'), fn (): string => 'x');

    expect(fn () => inertiaPage('/rsh-posts'))->toThrow(RuntimeException::class, 'never returns markup');
});
