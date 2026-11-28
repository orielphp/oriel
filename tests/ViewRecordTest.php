<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Entries\TextEntry;

class ViewTestWidget extends Model
{
    protected $table = 'view_test_widgets';

    protected $guarded = [];

    public $timestamps = false;
}

class ViewTestStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['required']];
    }
}

/** A full resource: index, create, view, and edit, so the precedence has a choice to make. */
class ViewTestWidgetResource extends Resource
{
    protected static ?string $model = ViewTestWidget::class;

    protected static ?string $storeRequest = ViewTestStoreRequest::class;

    protected static ?string $updateRequest = ViewTestStoreRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(ViewTestWidget::query())->columns([TextColumn::make('name')]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            TextEntry::make('name'),
            TextEntry::make('status')->badge()->color('success'),
        ]);
    }
}

/**
 * The positive control for the precedence. Without a resource that has an edit page and no view
 * page, "rows link to view" would pass just as well on an implementation that had simply stopped
 * consulting edit at all.
 */
class ViewTestEditOnlyResource extends Resource
{
    protected static ?string $model = ViewTestWidget::class;

    protected static ?string $slug = 'edit-only-widgets';

    protected static ?string $storeRequest = ViewTestStoreRequest::class;

    protected static ?string $updateRequest = ViewTestStoreRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(ViewTestWidget::query())->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'edit' => EditRecord::class];
    }
}

/** A resource whose table names its own record title, which wins over the resource's. */
class ViewTestTitledResource extends Resource
{
    protected static ?string $model = ViewTestWidget::class;

    protected static ?string $slug = 'titled-widgets';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $storeRequest = ViewTestStoreRequest::class;

    protected static ?string $updateRequest = ViewTestStoreRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(ViewTestWidget::query())->columns([TextColumn::make('name')])->recordTitleAttribute('status');
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'edit' => EditRecord::class];
    }
}

/** An index-only resource stays legal, view page or not. */
class ViewTestIndexOnlyResource extends Resource
{
    protected static ?string $model = ViewTestWidget::class;

    protected static ?string $slug = 'index-only-widgets';

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(ViewTestWidget::query())->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }
}

beforeEach(function () {
    Schema::create('view_test_widgets', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('status')->default('active');
        $table->string('secret')->nullable();
    });

    ViewTestWidgetResource::routes();
    ViewTestEditOnlyResource::routes();
    ViewTestIndexOnlyResource::routes();
    ViewTestTitledResource::routes();
});

afterEach(function () {
    Schema::dropIfExists('view_test_widgets');
});

/**
 * Local helpers under distinct names. ResourceTest.php defines its own pair, and a shared global
 * function declared in two Pest files redeclares when the whole suite loads.
 *
 * @return array<string, mixed> The decoded Inertia page payload.
 */
function viewPage(string $url): array
{
    $response = test()->get($url, ['X-Inertia' => 'true']);
    $response->assertOk();

    return json_decode($response->getContent(), associative: true, flags: JSON_THROW_ON_ERROR);
}

/**
 * @param  array<string, mixed>  $node
 * @return array<string, mixed>|null The first node of $type, depth-first.
 */
function viewFindNode(array $node, string $type): ?array
{
    if (($node['type'] ?? null) === $type) {
        return $node;
    }

    foreach ($node['children'] ?? [] as $child) {
        $found = viewFindNode($child, $type);

        if ($found !== null) {
            return $found;
        }
    }

    return null;
}

it('registers a view route at the bare record path', function () {
    $widget = ViewTestWidget::create(['name' => 'Ada']);

    expect(ViewTestWidgetResource::getUrl('view', ['record' => $widget]))
        ->toBe("/view-test-widgets/{$widget->id}");
});

it('keeps the literal create segment reachable despite the bare {record} view path', function () {
    // The view route is registered LAST for exactly this reason: a bare
    // {record} declared earlier would match "create" as a record key.
    test()->get('/view-test-widgets/create', ['X-Inertia' => 'true'])->assertOk();
});

it('renders the view page with its heading, edit action, and infolist', function () {
    $widget = ViewTestWidget::create(['name' => 'Ada', 'status' => 'active']);

    $page = viewPage("/view-test-widgets/{$widget->id}");
    $schema = $page['props']['envelope']['schema'];

    $infolist = viewFindNode($schema, 'infolist');
    $action = viewFindNode($schema, 'action');

    expect($page['props']['title'])->toBe('View View Test Widget')
        ->and(viewFindNode($schema, 'heading')['props']['content'])->toBe('View View Test Widget')
        ->and($action['props']['url'])->toBe("/view-test-widgets/{$widget->id}/edit")
        ->and($infolist)->not->toBeNull()
        ->and($infolist['children'][0]['props']['value'])->toBe('Ada');
});

it('links list rows to the view page when the resource registers one', function () {
    $widget = ViewTestWidget::create(['name' => 'Ada']);

    $table = viewFindNode(
        viewPage('/view-test-widgets')['props']['envelope']['schema'],
        'table',
    );

    expect($table['props']['rows'][0]['_url'])->toBe("/view-test-widgets/{$widget->id}");
});

it('names each linked list row by its record title, so a row whose cells are all blank still names its link', function () {
    ViewTestWidget::create(['name' => 'Ada']);

    $table = viewFindNode(
        viewPage('/view-test-widgets')['props']['envelope']['schema'],
        'table',
    );

    // v5's getRecordTitle(): the title attribute, else the model label.
    expect($table['props']['rows'][0]['_label'])->toBe(ViewTestWidgetResource::getRecordTitle(ViewTestWidget::query()->first()));
});

it('names a list row by the table\'s own record title over the resource\'s', function () {
    ViewTestWidget::create(['name' => 'Ada']);

    $row = viewFindNode(viewPage('/titled-widgets')['props']['envelope']['schema'], 'table')['props']['rows'][0];

    expect($row)->toHaveKey('_url')
        ->and($row['_label'])->toBe('active');
});

it('still links list rows to the edit page when the resource registers no view page', function () {
    $widget = ViewTestWidget::create(['name' => 'Ada']);

    $table = viewFindNode(
        viewPage('/edit-only-widgets')['props']['envelope']['schema'],
        'table',
    );

    expect($table['props']['rows'][0]['_url'])->toBe("/edit-only-widgets/{$widget->id}/edit");
});

it('leaves an index-only resource with no row link at all', function () {
    ViewTestWidget::create(['name' => 'Ada']);

    $table = viewFindNode(
        viewPage('/index-only-widgets')['props']['envelope']['schema'],
        'table',
    );

    expect($table['props']['rows'][0])->not->toHaveKey('_url');
});

it('404s the view page for a record that does not exist', function () {
    test()->get('/view-test-widgets/9999', ['X-Inertia' => 'true'])->assertNotFound();
});

// The no-leak security pin. An infolist ships exactly what its entries display and nothing else:
// the record never crosses the wire, so an attribute no entry names cannot appear in the envelope.
it('never ships an attribute no entry names', function () {
    $widget = ViewTestWidget::create([
        'name' => 'Ada',
        'status' => 'active',
        'secret' => 'do-not-leak',
    ]);

    $payload = json_encode(viewPage("/view-test-widgets/{$widget->id}"), JSON_THROW_ON_ERROR);

    // The positive control matters as much as the suppression: without it,
    // "secret is absent" would pass on an envelope that failed to render the
    // infolist at all.
    expect($payload)->toContain('Ada')
        ->and($payload)->toContain('active')
        ->and($payload)->not->toContain('do-not-leak')
        ->and($payload)->not->toContain('secret');
});
