<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\ViewAction;

/*
 * v5's EditAction (actions/src/EditAction.php): "Edit", primary, the pencil icon, a modal form
 * filled from the record whose submit updates it and says "Saved"; on a resource list it opens
 * the edit page when the resource has one, as v5's Resources\Pages\Page::getDefaultActionUrl()
 * does, and a ViewAction the view page.
 */

class EaProject extends Model
{
    protected $table = 'ea_projects';

    protected $guarded = [];

    public $timestamps = false;
}

final class EaRequest extends FormRequest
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

class EaProjectResource extends Resource
{
    protected static ?string $model = EaProject::class;

    protected static ?string $storeRequest = EaRequest::class;

    protected static ?string $updateRequest = EaRequest::class;

    protected static ?string $slug = 'ea-projects';

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(EaProject::query())->columns([TextColumn::make('name')])->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'edit' => EditRecord::class, 'view' => ViewRecord::class];
    }
}

class EaPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('projects')->query(EaProject::query())->columns([TextColumn::make('name')])->recordActions([
                EditAction::make()->schema([TextInput::make('name')->required()]),
            ]),
        ];
    }
}

const EA_INERTIA = ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'];

beforeEach(function (): void {
    Schema::create('ea_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    $this->apollo = EaProject::create(['name' => 'Apollo']);
});

afterEach(fn () => Schema::dropIfExists('ea_projects'));

/** @return list<array<string, mixed>> */
function eaActions(array $tree): array
{
    $found = ($tree['type'] ?? null) === 'action' ? [$tree] : [];

    foreach ($tree as $value) {
        if (is_array($value)) {
            $found = [...$found, ...eaActions($value)];
        }
    }

    return $found;
}

it('carries v5\'s label and key, primary being the default colour', function (): void {
    $props = EditAction::make()->toNode()['props'];

    expect($props)->toMatchArray(['label' => 'Edit'])->not->toHaveKey('color')
        ->and(EditAction::make()->toNode()['key'] ?? null)->toBe('edit');
});

it('opens the edit and view pages from a resource list that has them', function (): void {
    EaProjectResource::routes();

    $envelope = $this->get(EaProjectResource::getUrl('index'), EA_INERTIA)->assertOk()->json('props.envelope');
    $row = collect(data_get(collect(eaTables($envelope))->first(), 'props.rows'))->first();

    expect(collect(eaActions($envelope))->firstWhere('props.label', 'Edit')['props']['icon'] ?? null)->toBe('square-pen')
        ->and($row['_actionUrls'] ?? [])->toBe([
            'view' => EaProjectResource::getUrl('view', ['record' => $this->apollo]),
            'edit' => EaProjectResource::getUrl('edit', ['record' => $this->apollo]),
        ]);
});

/** @return list<array<string, mixed>> */
function eaTables(array $tree): array
{
    $found = ($tree['type'] ?? null) === 'table' ? [$tree] : [];

    foreach ($tree as $value) {
        if (is_array($value)) {
            $found = [...$found, ...eaTables($value)];
        }
    }

    return $found;
}

it('edits the row in its modal, filled from the record, and says Saved', function (): void {
    Page::route('ea', EaPage::class);

    $envelope = $this->get('/ea', EA_INERTIA)->assertOk()->json('props.envelope');
    $edit = collect(eaActions($envelope))->firstWhere('props.label', 'Edit');

    expect($edit['props'])->not->toHaveKey('url')
        ->and($edit['props']['modal']['submitLabel'] ?? null)->toBe('Save changes');

    $this->from('/ea')->post('/ea/'.Page::CALL_SEGMENT.'/edit/'.$this->apollo->getKey(), ['name' => 'Gemini'])->assertRedirect('/ea');

    expect($this->apollo->fresh()?->getAttribute('name'))->toBe('Gemini')
        ->and(session(Notification::FLASH_KEY)[0]['title'] ?? null)->toBe('Saved');
});

// v5 fills a modal's schema, which keeps only its own fields' state, so no other attribute reaches the page.
it('draws only its fields\' values from the record, never the record\'s other attributes', function (): void {
    $record = new EaProject(['name' => 'Apollo', 'secret' => 'kept back']);
    $node = EditAction::make()->record($record)->schema([TextInput::make('name')])->routeCallTo('/ea/edit')->toNode();

    expect(json_encode($node))->not->toContain('kept back')
        ->and(data_get($node, 'props.modal.prefill'))->toBe(['name' => 'Apollo']);
});
