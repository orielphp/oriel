<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Wizard;

/*
 * Record conditions outside a table. The soft delete presets ask visible() and hidden() of the
 * record, so a record page's header asks them of the page's record; visibleForRecord() and
 * hiddenForRecord() are visible() and hidden() under their old names, asked wherever the action is
 * drawn.
 */
class RcotItem extends Model
{
    use SoftDeletes;

    protected $table = 'rcot_items';

    protected $guarded = [];

    public $timestamps = false;
}

class RcotRequest extends FormRequest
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

class RcotEditItem extends EditRecord
{
    protected function getHeaderActions(): array
    {
        $record = ['record' => $this->getRecord()];

        return [
            DeleteAction::make()->action(RcotItemResource::routeUrl('destroy', $record)),
            ActionGroup::make([
                RestoreAction::make()->action(RcotItemResource::routeUrl('restore', $record)),
                ForceDeleteAction::make()->action(RcotItemResource::routeUrl('forceDelete', $record)),
            ]),
        ];
    }
}

class RcotItemResource extends Resource
{
    protected static ?string $model = RcotItem::class;

    protected static ?string $updateRequest = RcotRequest::class;

    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'edit' => RcotEditItem::class];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(RcotItem::query())->columns([TextColumn::make('name')]);
    }

    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }
}

class RcotAliasBodyPage extends Page
{
    protected function content(): array
    {
        return [
            Action::make('Shown')->key('shown')->action('/rcot/shown')->hiddenForRecord(fn (?Model $record): bool => $record !== null),
            Action::make('Gone')->key('gone')->action('/rcot/gone')->visibleForRecord(fn (?Model $record): bool => $record !== null),
        ];
    }
}

beforeEach(function (): void {
    Schema::create('rcot_items', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->softDeletes();
    });

    RcotItemResource::routes();
    Page::route('rcot-alias-body', RcotAliasBodyPage::class);
});

afterEach(fn () => Schema::dropIfExists('rcot_items'));

/** @return list<string> The keys of the header's actions, a group's members flattened. */
function rcotHeaderKeys(string $url): array
{
    $header = test()->get($url, ['X-Inertia' => 'true'])->assertOk()->json('props.envelope.schema.children.0');
    $keys = [];

    foreach ($header['children'][1]['children'] ?? [] as $drawn) {
        foreach ($drawn['type'] === 'action-group' ? $drawn['children'] : [$drawn] as $action) {
            $keys[] = $action['key'];
        }
    }

    return $keys;
}

it('asks the soft delete presets in an edit page header against the page record', function (): void {
    $live = RcotItem::create(['name' => 'Live']);
    $trashed = RcotItem::create(['name' => 'Trashed']);
    $trashed->delete();

    expect(rcotHeaderKeys("/rcot-items/{$live->id}/edit"))->toBe(['delete'])
        ->and(rcotHeaderKeys("/rcot-items/{$trashed->id}/edit"))->toBe(['restore', 'forceDelete']);
});

it('asks visibleForRecord() and hiddenForRecord() as visible() and hidden() in a page body', function (): void {
    $children = $this->get('/rcot-alias-body', ['X-Inertia' => 'true'])->assertOk()->json('props.envelope.schema.children');

    expect(array_column($children, 'key'))->toBe(['shown']);
});

it('takes the old names wherever an action is drawn, a record condition no longer being a row only question', function (): void {
    $make = static fn (): Action => Action::make('Send')->key('send')->action('/rcot/send');
    $table = static fn (): Table => Table::make('t')->records([['name' => 'Row']])->columns([TextColumn::make('name')]);

    expect(Repeater::make('members')->schema([TextInput::make('email')])->extraItemActions([$make()->hiddenForRecord(fn (): bool => true), $make()->key('kept')])->toNode()['slots']['item-actions'])->toHaveCount(1)
        ->and(Wizard::make()->nextAction(fn (Action $action): Action => $action->hiddenForRecord(fn (): bool => false)))->toBeInstanceOf(Wizard::class)
        ->and($table()->headerActions([$make()->visibleForRecord(fn (): bool => true)]))->toBeInstanceOf(Table::class)
        ->and($table()->toolbarActions([$make()->hiddenForRecord(fn (): bool => false)]))->toBeInstanceOf(Table::class);
});
