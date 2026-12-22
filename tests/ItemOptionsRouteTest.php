<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as AuthUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder as FormBuilder;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Repeater\TableColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Get;

/*
 * An async select inside a repeater item or builder block (ADR-0031 amendment). The options route
 * answers a POST that names the field by its item path and carries the form state, so the search
 * closure reads the reader's own row and the form.
 */
class IoLine extends Model
{
    protected $table = 'io_lines';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<IoOrder, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(IoOrder::class, 'product');
    }
}

class IoOrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

/** Echoes everything the closure was given, so a label proves what it read. */
function ioSearch(string $name = 'product'): Select
{
    return Select::make($name)->searchable()->getSearchResultsUsing(
        fn (string $search, Get $get, mixed $state, ?string $operation, mixed $record): array => [
            'r' => implode('|', [
                (string) $get('category'),
                (string) $get('../../region'),
                (string) $get('../region'),
                is_scalar($state) ? (string) $state : '-',
                (string) $operation,
                $record instanceof Model ? (string) $record->getKey() : '-',
                $search,
            ]),
        ],
    )->getOptionLabelUsing(fn (mixed $value, Get $get): string => $get('category').':'.$value);
}

class IoPage extends Page
{
    protected function content(): array
    {
        return [
            Form::make()->key('io')->action('/io')->schema([
                TextInput::make('region'),
                Select::make('outer')->searchable()->getSearchResultsUsing(fn (string $search): array => ['o' => $search]),
                Repeater::make('lines')->schema([
                    TextInput::make('category'),
                    ioSearch(),
                    ioSearch('hidden_one')->hidden(),
                    ioSearch('disabled_one')->disabled(),
                    ioSearch('record_gated')->visible(fn (?Model $record): bool => $record !== null),
                ]),
                Repeater::make('locked')->disabled()->schema([ioSearch()]),
                Repeater::make('gone')->hidden()->schema([ioSearch()]),
                Repeater::make('capped')->maxItems(1)->schema([ioSearch()]),
                Repeater::make('grid')->table([TableColumn::make('A'), TableColumn::make('B')])->schema([
                    TextInput::make('category'),
                    ioSearch(),
                ]),
                Repeater::make('tags')->simple(ioSearch('tag')),
                FormBuilder::make('content')->blocks([
                    Block::make('row')->schema([TextInput::make('category'), ioSearch()]),
                    Block::make('other')->schema([TextInput::make('category')]),
                ]),
            ]),
            Action::make('Pick')->key('pick')->action('/io/pick')->schema([
                Repeater::make('picks')->schema([TextInput::make('category'), ioSearch()]),
            ]),
        ];
    }
}

class IoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['nullable', 'string']];
    }
}

class IoOrderResource extends Resource
{
    protected static ?string $storeRequest = IoRequest::class;

    protected static ?string $updateRequest = IoRequest::class;

    protected static ?string $model = IoOrder::class;

    protected static ?string $slug = 'io-orders';

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('region'),
            Repeater::make('lines')->relationship()->schema([
                TextInput::make('category'),
                ioSearch(),
            ]),
        ]);
    }

    /** @return array<string, class-string> */
    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'create' => CreateRecord::class, 'edit' => EditRecord::class];
    }

    public static function table(Table $table): Table
    {
        return $table->query(IoOrder::query())->columns([TextColumn::make('name')])
            ->recordActions([
                Action::make('Assign')->key('assign')->action('/io-orders/{key}')->schema([
                    Repeater::make('rows')->schema([TextInput::make('category'), ioSearch()]),
                ]),
            ]);
    }
}

/** A relationship picker whose scope reads its row: the row's region field and the row's own record. */
class IoPickResource extends IoOrderResource
{
    protected static ?string $slug = 'io-picks';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Repeater::make('lines')->relationship()->schema([
                TextInput::make('category'),
                ModalTableSelect::make('product')->tableConfiguration(IoOrdersTable::class)
                    ->relationship('owner', 'name', fn (Builder $query, Get $get, ?Model $record) => $query
                        ->where('region', $get('category'))
                        ->whereKeyNot($record?->getAttribute('product') ?? 0)),
            ]),
        ]);
    }
}

class IoOrder extends Model
{
    protected $table = 'io_orders';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<IoLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(IoLine::class, 'order_id');
    }
}

class IoLinesRelationManager extends RelationManager
{
    protected static string $relationship = 'lines';

    protected static ?string $storeRequest = IoRequest::class;

    protected static ?string $updateRequest = IoRequest::class;

    protected static ?string $recordTitleAttribute = 'name';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([Repeater::make('parts')->schema([TextInput::make('category'), ioSearch()])]);
    }
}

class IoPolicy
{
    public function viewAny(): bool
    {
        return true;
    }

    public function view(): bool
    {
        return true;
    }

    public function create(AuthUser $user): bool
    {
        return (bool) $user->getAttribute('writer');
    }

    public function update(AuthUser $user): bool
    {
        return (bool) $user->getAttribute('writer');
    }
}

beforeEach(function (): void {
    Schema::create('io_orders', function (Blueprint $table): void {
        $table->id();
        $table->string('name')->nullable();
        $table->string('region')->nullable();
    });
    Schema::create('io_lines', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('order_id')->nullable();
        $table->string('category')->nullable();
        $table->string('product')->nullable();
    });
    IoOrder::insert([['id' => 1, 'name' => 'First', 'region' => 'eu'], ['id' => 2, 'name' => 'Second', 'region' => 'us']]);
    IoLine::insert([
        ['id' => 11, 'order_id' => 1, 'category' => 'own'],
        ['id' => 12, 'order_id' => 2, 'category' => 'foreign'],
    ]);

    Page::route('io', IoPage::class);
    IoOrderResource::routes();
    IoPickResource::routes();
    IoLinesRelationManager::routes(IoOrderResource::class);
});

afterEach(function (): void {
    Schema::dropIfExists('io_lines');
    Schema::dropIfExists('io_orders');
});

/**
 * @param  array<string, mixed>  $state
 * @param  array<string, mixed>  $body
 */
function ioPost(string $url, string $path, array $state, array $body = []): TestResponse
{
    return test()->postJson($url, ['path' => $path, 'search' => 'q', ...$body, Page::REACTIVE_KEY => ['state' => $state]]);
}

/** @return array<string, mixed> */
function ioState(): array
{
    return [
        'region' => 'north',
        'lines' => [['category' => 'first', 'product' => 'p1'], ['category' => 'second', 'product' => 'p2']],
    ];
}

const IO_URL = '/io/_oriel/options/lines.%2A.product';

/** @return list<string> */
function ioLabels(TestResponse $response): array
{
    return array_column($response->assertOk()->json(), 'label');
}

it('points an item select at the options route and marks it to post, in the item and in the template', function (): void {
    $find = function (mixed $tree, string $name) use (&$find): ?array {
        if (! is_array($tree)) {
            return null;
        }

        if (($tree['props']['name'] ?? null) === $name) {
            return $tree;
        }

        foreach ($tree as $child) {
            if (($found = $find($child, $name)) !== null) {
                return $found;
            }
        }

        return null;
    };
    $envelope = $this->get('/io', ['X-Inertia' => 'true'])->assertOk()->json('props.envelope');

    $template = $find($envelope, 'lines.*.product')['props'];

    expect($template['optionsPost'])->toBeTrue()
        ->and($template['optionsUrl'])->toBe(IO_URL)
        ->and($template['name'])->toBe('lines.*.product');

    $simple = $find($envelope, 'tags.*')['props'];

    expect($simple['optionsPost'])->toBeTrue()->and($simple['name'])->toBe('tags.*');
});

it('searches with the state of the item the path names', function (): void {
    // category | ../../region | ../region (the list itself) | $state | operation | record | search. A builder field sits one level deeper, under data.
    expect(ioLabels(ioPost(IO_URL, 'lines.0.product', ioState())))->toBe(['first|north||p1||-|q'])
        ->and(ioLabels(ioPost(IO_URL, 'lines.1.product', ioState())))->toBe(['second|north||p2||-|q']);
});

it('answers a row added in the browser that no page has drawn', function (): void {
    $state = ioState();
    $state['lines'][] = ['category' => 'third'];

    expect(ioLabels(ioPost(IO_URL, 'lines.2.product', $state)))->toBe(['third|north||-||-|q']);
});

it('answers for the position in the posted order, so a reorder or a delete is read as sent', function (): void {
    $state = ioState();
    $state['lines'] = array_reverse($state['lines']);

    expect(ioLabels(ioPost(IO_URL, 'lines.0.product', $state)))->toBe(['second|north||p2||-|q']);

    $state['lines'] = [['category' => 'second', 'product' => 'p2']];

    ioPost(IO_URL, 'lines.1.product', $state)->assertNotFound();
});

it('answers in a builder block, the table mode and the simple mode', function (): void {
    $state = [
        'region' => 'north',
        'content' => [['type' => 'row', 'data' => ['category' => 'blocked']]],
        'grid' => [['category' => 'tabled']],
        'tags' => ['one', 'two'],
    ];

    expect(ioLabels(ioPost('/io/_oriel/options/content.%2A.data.product', 'content.0.data.product', $state)))->toBe(['blocked|||-||-|q'])
        ->and(ioLabels(ioPost('/io/_oriel/options/grid.%2A.product', 'grid.0.product', $state)))->toBe(['tabled|north||-||-|q']);

    // A simple row is the value itself: `../` leaves the list, so the form is one level up.
    expect(ioLabels(ioPost('/io/_oriel/options/tags.%2A', 'tags.1', $state)))->toBe(['|north|north|two||-|q']);
});

it('gives the labels of the values an item holds', function (): void {
    ioPost(IO_URL, 'lines.1.product', ioState(), ['labels' => true])
        ->assertOk()
        ->assertExactJson([['value' => 'p2', 'label' => 'second:p2']]);
});

it('asks no label for a value that is not one', function (mixed $value): void {
    $state = ['lines' => [['category' => 'a', 'product' => $value]]];

    ioPost(IO_URL, 'lines.0.product', $state, ['labels' => true])->assertOk()->assertExactJson([]);
})->with([
    'a list on a single select' => [['x', 'y']],
    'a nested array' => [[['deep' => true]]],
    'nothing' => [null],
]);

it('answers a modal action schema of the page', function (): void {
    $state = ['picks' => [['category' => 'modal']]];

    expect(ioLabels(ioPost('/io/_oriel/options/picks.%2A.product', 'picks.0.product', $state)))->toBe(['modal|||-||-|q']);
});

it('refuses a path that names no field the reader may use', function (string $path, array $state): void {
    // The positive control: the same request at a real path answers.
    ioPost(IO_URL, 'lines.0.product', ioState())->assertOk();

    ioPost(IO_URL, $path, $state)->assertNotFound();
})->with([
    'a row past the posted list' => ['lines.9.product', ['lines' => [['category' => 'a']]]],
    'no rows posted' => ['lines.0.product', []],
    'a list that is not a list' => ['lines.0.product', ['lines' => 'forged']],
    'a row that is not an array is read as empty' => ['lines.5.product', ['lines' => 'x']],
    'a hidden field' => ['lines.0.hidden_one', ['lines' => [['category' => 'a']]]],
    'a disabled field' => ['lines.0.disabled_one', ['lines' => [['category' => 'a']]]],
    'a field gated on a record the item has not' => ['lines.0.record_gated', ['lines' => [['category' => 'a']]]],
    'a disabled repeater' => ['locked.0.product', ['locked' => [['category' => 'a']]]],
    'a hidden repeater' => ['gone.0.product', ['gone' => [['category' => 'a']]]],
    'a row past maxItems' => ['capped.1.product', ['capped' => [['category' => 'a'], ['category' => 'b']]]],
    'a repeater the form has not' => ['nothing.0.product', ['nothing' => [['category' => 'a']]]],
    'a field the item has not' => ['lines.0.region', ['lines' => [['category' => 'a']]]],
    'a field outside the form' => ['region.0.product', ['region' => ['x']]],
    'a negative position' => ['lines.-1.product', ['lines' => [['category' => 'a']]]],
    'a path into a field of the item' => ['lines.0.product.0', ['lines' => [['category' => 'a']]]],
    'a builder block of another type' => ['content.0.data.product', ['content' => [['type' => 'other', 'data' => []]]]],
    'a builder block the builder has not' => ['content.0.data.product', ['content' => [['type' => 'forged', 'data' => []]]]],
    'a star' => ['lines.*.product', ['lines' => [['category' => 'a']]]],
]);

it('does not answer an item path on the GET route', function (): void {
    $this->getJson('/io/_oriel/options/lines.0.product?search=q')->assertNotFound();
});

it('keeps a field outside a list on GET alone', function (): void {
    $this->getJson('/io/_oriel/options/outer?search=q')->assertOk();
    ioPost('/io/_oriel/options/outer', 'outer', ioState())->assertNotFound();
});

it('refuses a post with no path or no state', function (): void {
    $this->postJson(IO_URL, ['search' => 'q'])->assertNotFound();
    $this->postJson(IO_URL, ['path' => 'lines.0.product', 'search' => 'q'])->assertNotFound();
});

it('refuses a post 419 without a csrf token and takes it with one', function (): void {
    enforceCsrf();
    $this->app['router']->getRoutes()->refreshNameLookups();

    Page::route('io-web', IoPage::class)->middleware('web');

    $body = ['path' => 'lines.0.product', 'search' => 'q', Page::REACTIVE_KEY => ['state' => ioState()]];
    $url = '/io-web/_oriel/options/lines.%2A.product';

    $this->post($url, $body, ['Accept' => 'application/json'])->assertStatus(419);
    $this->withSession(['_token' => 'tok'])->post($url, [...$body, '_token' => 'tok'], ['Accept' => 'application/json'])->assertOk();
});

describe('a resource', function (): void {
    it('answers the create page and the edit page with the item\'s own record', function (): void {
        $state = ['region' => 'eu', 'lines' => [['category' => 'own', '__key' => 11], ['category' => 'new']]];

        expect(ioLabels(ioPost('/io-orders/options/lines.%2A.product', 'lines.0.product', $state)))->toBe(['own|eu||-|create|-|q'])
            ->and(ioLabels(ioPost('/io-orders/options/lines.%2A.product/1', 'lines.0.product', $state)))->toBe(['own|eu||-|edit|11|q'])
            ->and(ioLabels(ioPost('/io-orders/options/lines.%2A.product/1', 'lines.1.product', $state)))->toBe(['new|eu||-|edit|-|q']);
    });

    it('gives no record for a key another parent owns', function (): void {
        $state = ['lines' => [['category' => 'x', '__key' => 12]]];

        expect(ioLabels(ioPost('/io-orders/options/lines.%2A.product/1', 'lines.0.product', $state)))->toBe(['x|||-|edit|-|q']);
    });

    it('asks the policy the page asks', function (): void {
        Gate::policy(IoOrder::class, IoPolicy::class);
        $state = ['lines' => [['category' => 'a']]];
        $user = new AuthUser;
        $user->forceFill(['id' => 1, 'writer' => false]);
        $this->actingAs($user);

        ioPost('/io-orders/options/lines.%2A.product', 'lines.0.product', $state)->assertForbidden();
        ioPost('/io-orders/options/lines.%2A.product/1', 'lines.0.product', $state)->assertForbidden();

        $user->forceFill(['writer' => true]);
        ioPost('/io-orders/options/lines.%2A.product', 'lines.0.product', $state)->assertOk();
    });

    it('still creates an option at the same url', function (): void {
        $this->postJson('/io-orders/options/lines.%2A.product', ['path' => 'x'])->assertNotFound();
    });

    it('answers a row action\'s modal', function (): void {
        $state = ['rows' => [['category' => 'row']]];

        expect(ioLabels(ioPost('/io-orders/options/rows.%2A.product?action=assign&row=1', 'rows.0.product', $state)))->toBe(['row|||-||1|q']);
    });

    it('answers a relation manager form', function (): void {
        $state = ['parts' => [['category' => 'part']]];

        expect(ioLabels(ioPost('/io-orders/1/lines/options/parts.%2A.product', 'parts.0.product', $state)))->toBe(['part|||-|create|-|q'])
            ->and(ioLabels(ioPost('/io-orders/1/lines/options/parts.%2A.product?row=11', 'parts.0.product', $state)))->toBe(['part|||-|edit|11|q']);
    });
});

it('scopes a relationship picker in a relationship repeater by its row, in the table and in validation alike', function (): void {
    $state = ['lines' => [['category' => 'us', '__key' => 11], ['category' => 'eu']]];
    $ask = fn (string $row): array => array_column(test()->postJson('/io-picks/options/lines.%2A.product/1', ['path' => $row, 'table' => true, Page::REACTIVE_KEY => ['state' => $state]])->assertOk()->json('table.props.rows'), '_key');

    // The first row edits line 11, whose own pick (1) its modifyQueryUsing leaves out.
    IoLine::whereKey(11)->update(['product' => '1']);
    expect($ask('lines.0.product'))->toBe(['2'])
        ->and($ask('lines.1.product'))->toBe(['1']);

    $validates = fn (int $first, int $second): bool => Validator::make(
        $data = ['lines' => [['category' => 'us', 'product' => $first, '__key' => 11], ['category' => 'eu', 'product' => $second]]],
        IoPickResource::prepareForm(IoPickResource::form(Form::make()))->record(IoOrder::find(1))->getValidationRules(Request::create('/io-picks/1', 'PUT', $data)),
    )->passes();

    expect($validates(2, 1))->toBeTrue()
        ->and($validates(1, 1))->toBeFalse()
        ->and($validates(2, 2))->toBeFalse();
});

it('keeps an item select searchable through a reactive round trip, with the row\'s chosen value', function (): void {
    $state = [...ioState(), 'lines' => [['category' => 'first', 'product' => 'p1'], ['category' => 'second', 'product' => 'p2']]];

    $envelope = $this->post('/io/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => 'io', 'state' => $state, 'updated' => 'region']], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => 'envelope',
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.envelope');

    $selects = [];
    $walk = function (array $node) use (&$walk, &$selects): void {
        if (in_array($node['props']['name'] ?? null, ['lines.0.product', 'lines.*.product'], true)) {
            $selects[$node['props']['name']] = $node['props'];
        }

        foreach (array_filter($node, is_array(...)) as $child) {
            $walk($child);
        }
    };
    $walk($envelope);

    // The browser keeps its own rows, so the redraw carries the first row and the template that
    // every other row is drawn from: both still post.
    expect(array_keys($selects))->toEqualCanonicalizing(['lines.0.product', 'lines.*.product']);

    foreach ($selects as $props) {
        expect($props['optionsPost'])->toBeTrue()->and($props['optionsUrl'])->toBe(IO_URL);
    }
});
