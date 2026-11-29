<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Actions\ActionLifecycle;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Get;

/*
 * v5's create and edit pages (`filament/src/Resources/Pages/CreateRecord.php` create() and
 * fillForm(), `EditRecord.php` save() and fillFormWithDataAndCallHooks()): lifecycle hooks the page
 * declares, called by name in v5's order, the page's mutators and handlers, its notifications, and
 * halt() stopping the rest.
 */

class RphPost extends Model
{
    protected $table = 'rph_posts';

    protected $guarded = [];

    public $timestamps = false;
}

class RphRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['title' => ['required', 'string', 'min:2']];
    }
}

trait RphLogs
{
    /** @var list<string> */
    public static array $log = [];

    /** Which hook halts, and whether it rolls back. */
    public static ?string $haltIn = null;

    public static bool $rollBack = false;

    private function hook(string $name): void
    {
        self::$log[] = $name;

        if (self::$haltIn === $name) {
            $this->halt(self::$rollBack);
        }
    }

    protected function beforeFill(): void
    {
        $this->hook('beforeFill');
    }

    protected function afterFill(): void
    {
        $this->hook('afterFill');
    }

    protected function beforeValidate(): void
    {
        $this->hook('beforeValidate');
    }

    protected function afterValidate(): void
    {
        $this->hook('afterValidate');
    }
}

class RphCreate extends CreateRecord
{
    use RphLogs;

    public static ?string $title = 'Made';

    protected function beforeCreate(): void
    {
        $this->hook('beforeCreate');
    }

    /** The created record, read as v5's afterCreate() reads it. */
    public static ?string $created = null;

    protected function afterCreate(): void
    {
        $this->hook('afterCreate');
        self::$created = $this->record?->getAttribute('title');
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->hook('mutateFormDataBeforeCreate');

        return [...$data, 'title' => strtoupper((string) $data['title'])];
    }

    protected function handleRecordCreation(array $data): Model
    {
        $this->hook('handleRecordCreation');

        return parent::handleRecordCreation($data);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return self::$title;
    }
}

class RphEdit extends EditRecord
{
    use RphLogs;

    /** A modal that re-evaluates, so the page answers an action scope request. */
    protected function getHeaderActions(): array
    {
        return [Action::make('Note')->key('note')->action('/rph-note')->schema([TextInput::make('reason')->visible(static fn (Get $get): bool => $get('reason') !== 'hide')])];
    }

    protected function beforeSave(): void
    {
        $this->hook('beforeSave');
    }

    protected function afterSave(): void
    {
        $this->hook('afterSave');
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->hook('mutateFormDataBeforeFill');

        return [...$data, 'title' => 'Filled '.$data['title']];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->hook('mutateFormDataBeforeSave');

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $this->hook('handleRecordUpdate');

        return parent::handleRecordUpdate($record, $data);
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()->title('Stored')->success();
    }
}

class RphPostResource extends Resource
{
    protected static ?string $model = RphPost::class;

    protected static ?string $slug = 'rph-posts';

    protected static ?string $storeRequest = RphRequest::class;

    protected static ?string $updateRequest = RphRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('title')->live(),
            TextInput::make('subtitle')->visible(static fn (Get $get): bool => $get('title') !== 'hide'),
            Select::make('tag')->searchable()->getSearchResultsUsing(static fn (string $search): array => ['news' => 'News']),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(RphPost::query())->columns([TextColumn::make('title')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'create' => RphCreate::class, 'edit' => RphEdit::class];
    }
}

beforeEach(function (): void {
    Schema::create('rph_posts', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
    });

    RphCreate::$log = RphEdit::$log = [];
    RphCreate::$haltIn = RphEdit::$haltIn = null;
    RphCreate::$rollBack = RphEdit::$rollBack = false;
    RphCreate::$title = 'Made';
    RphPostResource::routes();
});

afterEach(fn () => Schema::dropIfExists('rph_posts'));

/** @return list<string> */
function rphToasts(): array
{
    return array_column(Notification::flashed(), 'title');
}

it('creates in v5\'s order: validate hooks, the mutator, beforeCreate, the handler, afterCreate, then the page\'s notification', function (): void {
    $this->post('/rph-posts', ['title' => 'Hello'])->assertRedirect();

    expect(RphCreate::$log)->toBe(['beforeValidate', 'afterValidate', 'mutateFormDataBeforeCreate', 'beforeCreate', 'handleRecordCreation', 'afterCreate'])
        ->and(RphPost::query()->value('title'))->toBe('HELLO')
        ->and(rphToasts())->toBe(['Made'])
        ->and(RphCreate::$created)->toBe('HELLO');
});

it('sends no created notification when its title is blank, as v5\'s getCreatedNotification() does', function (): void {
    RphCreate::$title = null;

    $this->post('/rph-posts', ['title' => 'Hello'])->assertRedirect();

    expect(rphToasts())->toBe([]);
});

it('runs beforeValidate and no later hook when validation fails', function (): void {
    $this->from('/rph-posts/create')->post('/rph-posts', ['title' => 'H'])->assertRedirect('/rph-posts/create')->assertSessionHasErrors('title');

    expect(RphCreate::$log)->toBe(['beforeValidate']);
});

it('saves in v5\'s order and sends the page\'s saved notification', function (): void {
    $post = RphPost::create(['title' => 'Old']);

    $this->put('/rph-posts/'.$post->id, ['title' => 'New'])->assertRedirect();

    expect(RphEdit::$log)->toBe(['beforeValidate', 'afterValidate', 'beforeSave', 'mutateFormDataBeforeSave', 'handleRecordUpdate', 'afterSave'])
        ->and($post->fresh()->title)->toBe('New')
        ->and(rphToasts())->toBe(['Stored']);
});

it('fills in v5\'s order: beforeFill, the page\'s mutator, afterFill', function (): void {
    $post = RphPost::create(['title' => 'Old']);

    $page = $this->get('/rph-posts/'.$post->id.'/edit', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->getContent();

    expect(RphEdit::$log)->toBe(['beforeFill', 'mutateFormDataBeforeFill', 'afterFill'])
        ->and($page)->toContain('Filled Old');

    $this->get('/rph-posts/create', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk();

    expect(RphCreate::$log)->toBe(['beforeFill', 'afterFill']);
});

it('stops at halt(): no notification, back to the form with the halt flashed, the work so far kept unless it rolls back', function (string $hook, bool $rollBack, int $kept): void {
    RphCreate::$haltIn = $hook;
    RphCreate::$rollBack = $rollBack;

    $this->from('/rph-posts/create')->post('/rph-posts', ['title' => 'Hello'])
        ->assertRedirect('/rph-posts/create')
        ->assertSessionHas(ActionLifecycle::HALTED_FLASH_KEY, true)
        ->assertSessionHasNoErrors();

    expect(rphToasts())->toBe([])
        ->and(RphPost::query()->count())->toBe($kept)
        ->and(end(RphCreate::$log))->toBe($hook);
})->with([
    'before the create' => ['beforeCreate', false, 0],
    'after the create, kept' => ['afterCreate', false, 1],
    'after the create, rolled back' => ['afterCreate', true, 0],
]);

it('stops a save at halt() the same way', function (): void {
    $post = RphPost::create(['title' => 'Old']);
    RphEdit::$haltIn = 'afterSave';
    RphEdit::$rollBack = true;

    $this->from('/rph-posts/'.$post->id.'/edit')->put('/rph-posts/'.$post->id, ['title' => 'New'])
        ->assertRedirect('/rph-posts/'.$post->id.'/edit')
        ->assertSessionHas(ActionLifecycle::HALTED_FLASH_KEY, true);

    expect($post->fresh()->title)->toBe('Old')->and(rphToasts())->toBe([]);
});

/**
 * @param  array<mixed>  $tree
 * @return array<string, mixed>|null
 */
function rphNode(array $tree, string $type): ?array
{
    if (($tree['type'] ?? null) === $type) {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = rphNode($value, $type)) !== null) {
            return $found;
        }
    }

    return null;
}

/** @param  array<string, mixed>  $payload */
function rphReevaluate(mixed $test, string $uri, string $prop, array $payload): mixed
{
    return $test->post($uri.'/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => $payload], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => $prop,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.$prop);
}

it('runs the fill hooks on the page visit alone, as v5 runs them once on mount', function (): void {
    $post = RphPost::create(['title' => 'Old']);
    $uri = '/rph-posts/'.$post->id.'/edit';

    $envelope = $this->get($uri, ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');
    $form = rphNode($envelope, 'form');
    $visit = RphEdit::$log;
    RphEdit::$log = [];

    // Each positive control proves the request rebuilt the page's content.
    $formScope = rphReevaluate($this, $uri, Page::FORM_SCOPE_PROP, ['state' => ['title' => 'Typed'], 'updated' => 'title', Page::REACTIVE_FORM_KEY => $form['props']['action']]);
    $reactive = RphEdit::$log;
    RphEdit::$log = [];

    $actionScope = rphReevaluate($this, $uri, Page::ACTION_SCOPE_PROP, ['state' => [], 'updated' => null, Page::REACTIVE_ACTION_KEY => 'note']);
    $modal = RphEdit::$log;
    RphEdit::$log = [];

    $optionsUrl = rphNode($form, 'select')['props']['optionsUrl'];
    $options = $this->getJson($optionsUrl.'?search=n')->assertOk()->json();
    $search = RphEdit::$log;

    $this->get('/rph-posts/create', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk();
    $createVisit = RphCreate::$log;
    RphCreate::$log = [];
    rphReevaluate($this, '/rph-posts/create', Page::FORM_SCOPE_PROP, ['state' => ['title' => 'Typed'], 'updated' => 'title', Page::REACTIVE_FORM_KEY => '/rph-posts']);

    expect($visit)->toBe(['beforeFill', 'mutateFormDataBeforeFill', 'afterFill'])
        ->and($formScope)->not->toBeNull()
        ->and($reactive)->toBe([])
        ->and($actionScope)->not->toBeNull()
        ->and($modal)->toBe([])
        ->and($options)->toBe([['value' => 'news', 'label' => 'News']])
        ->and($search)->toBe([])
        ->and($createVisit)->toBe(['beforeFill', 'afterFill'])
        ->and(RphCreate::$log)->toBe([]);
});

it('stops the fill at halt() on the page visit and still draws the page, where v5 lets the halt escape mount()', function (string $hook, bool $filled): void {
    $post = RphPost::create(['title' => 'Old']);
    RphEdit::$haltIn = $hook;

    $page = $this->get('/rph-posts/'.$post->id.'/edit', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->getContent();

    expect(end(RphEdit::$log))->toBe($hook)
        ->and(str_contains($page, 'Filled Old'))->toBe($filled)
        ->and($page)->toContain('"title"');

    RphCreate::$haltIn = $hook;
    $this->get('/rph-posts/create', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk();

    expect(RphCreate::$log)->toBe($hook === 'beforeFill' ? ['beforeFill'] : ['beforeFill', 'afterFill']);
})->with([
    'in beforeFill, before the record fills the form' => ['beforeFill', false],
    'in afterFill, once it has' => ['afterFill', true],
]);
