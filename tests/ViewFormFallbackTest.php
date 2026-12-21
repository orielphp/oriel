<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\ViewAction;
use Oriel\Oriel\Schema\Entries\TextEntry;

/*
 * v5's ViewAction and ViewRecord draw the form disabled when no infolist is declared
 * (`getDefaultActionSchemaResolver()`), and the action's mutateRecordDataUsing() reshapes the data
 * that fills it.
 */

class VfbPost extends Model
{
    protected $table = 'vfb_posts';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<VfbNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(VfbNote::class, 'post_id');
    }
}

class VfbNote extends Model
{
    protected $table = 'vfb_notes';

    protected $guarded = [];

    public $timestamps = false;
}

class VfbNotesManager extends RelationManager
{
    protected static string $relationship = 'notes';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('body')]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('body')]);
    }
}

class VfbPostResource extends Resource
{
    protected static ?string $model = VfbPost::class;

    protected static ?string $slug = 'vfb-posts';

    public static bool $withInfolist = false;

    public static bool $withViewPage = true;

    public static ?ViewAction $rowAction = null;

    public static function table(Table $table): Table
    {
        return $table->query(VfbPost::query())->columns([TextColumn::make('title')])->recordActions(static::$rowAction === null ? [] : [static::$rowAction]);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return static::$withInfolist ? $infolist->schema([TextEntry::make('title')]) : $infolist;
    }

    public static function getPages(): array
    {
        return static::$withViewPage ? ['index' => VfbListPosts::class, 'view' => VfbViewPost::class] : ['index' => VfbListPosts::class];
    }
}

class VfbListPosts extends ListRecords {}

class VfbViewPost extends ViewRecord {}

const VFB_INERTIA = ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'];

beforeEach(function (): void {
    VfbPostResource::$withInfolist = false;
    VfbPostResource::$withViewPage = true;
    VfbPostResource::$rowAction = null;

    Schema::create('vfb_posts', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
    });
    Schema::create('vfb_notes', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('post_id');
        $table->string('body');
    });
    VfbPost::insert([['id' => 1, 'title' => 'Hello']]);
    VfbPostResource::routes();
});

/** @return array<string, mixed> */
function vfbViewContent(mixed $test, string $type): array
{
    $children = $test->get('/vfb-posts/1', VFB_INERTIA)->assertOk()->json('props.envelope.schema.children');

    return collect($children)->firstWhere('type', $type) ?? [];
}

/** @return array<string, mixed> */
function vfbRowAction(mixed $test, ViewAction $action): array
{
    VfbPostResource::$rowAction = $action;

    $children = $test->get('/vfb-posts', VFB_INERTIA)->assertOk()->json('props.envelope.schema.children');

    return collect($children)->firstWhere('type', 'table')['props']['recordActions'][0];
}

it('draws the resource form disabled, filled from the record and with no submit, when the resource declares no infolist', function (): void {
    $form = vfbViewContent($this, 'form');
    $field = $form['children'][0];

    expect($form['type'])->toBe('form')
        ->and($form['props']['hideSubmitAction'])->toBeTrue()
        ->and($form['props']['method'])->toBe('get')
        ->and($field['props']['name'])->toBe('title')
        ->and($field['props']['default'])->toBe('Hello')
        ->and($field['props']['disabled'])->toBeTrue();
});

it('keeps drawing the infolist when the resource declares one', function (): void {
    VfbPostResource::$withInfolist = true;

    expect(vfbViewContent($this, 'infolist'))->not->toBe([])->and(vfbViewContent($this, 'form'))->toBe([]);
});

it('fills a ViewAction over fields from the record through mutateRecordDataUsing(), the fields disabled and no submit', function (): void {
    $action = ViewAction::make()
        ->schema([TextInput::make('title')])
        ->mutateRecordDataUsing(static fn (array $data): array => [...$data, 'title' => strtoupper($data['title'])]);

    $node = vfbRowAction($this, $action);

    expect($action->recordData(new VfbPost(['title' => 'Hello'])))->toBe(['title' => 'HELLO'])
        ->and($action->declaresPrefill())->toBeTrue()
        ->and(collect($action->subtreeComponents())->first(fn ($c): bool => $c instanceof TextInput)->toNode()['props']['disabled'] ?? false)->toBeTrue()
        ->and($node['props']['modal'])->toHaveKey('submitAction', false);
});

it('leaves a ViewAction over entries an infolist, with no prefill', function (): void {
    $action = ViewAction::make()->schema([TextEntry::make('title')]);

    $node = vfbRowAction($this, $action);

    expect($action->declaresPrefill())->toBeFalse()
        ->and($node['props'])->toHaveKey('formless', true)->not->toHaveKey('prefill');
});

it('falls back to the manager\'s form for a manager viewAction() with no infolist, filled and disabled', function (): void {
    $action = VfbNotesManager::viewAction(VfbPostResource::class, VfbPost::find(1));

    expect($action->declaresPrefill())->toBeTrue()
        ->and($action->recordData(new VfbNote(['body' => 'x'])))->toBe(['body' => 'x']);
});

it('opens a list ViewAction with no view page and no infolist as the disabled form modal', function (): void {
    VfbPostResource::$withViewPage = false;
    VfbPostResource::routes();

    $props = vfbRowAction($this, ViewAction::make())['props'];

    expect($props)->not->toHaveKey('url')->and($props)->toHaveKey('action');
});
