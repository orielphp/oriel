<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Wizard;

/*
 * visibleForRecord() and hiddenForRecord() are asked only where a table draws row actions. An
 * action drawn anywhere else would silently ignore them, so the build refuses them there, as ADR-0122 D13 does
 * inside a modal.
 */
class RcotItem extends Model
{
    protected $table = 'rcot_items';

    protected $guarded = [];

    public $timestamps = false;
}

class RcotConditionedHeaderList extends ListRecords
{
    protected function getHeaderActions(): array
    {
        return [ActionGroup::make([Action::make('Archive')->key('archive')->action('/rcot/archive')->hiddenForRecord(fn (): bool => true)])];
    }
}

class RcotPlainHeaderList extends ListRecords
{
    protected function getHeaderActions(): array
    {
        return [Action::make('Archive')->key('archive')->action('/rcot/archive')->hidden(fn (): bool => false)];
    }
}

class RcotConditionedHeaderResource extends Resource
{
    protected static ?string $model = RcotItem::class;

    public static function getPages(): array
    {
        return ['index' => RcotConditionedHeaderList::class];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(RcotItem::query())->columns([TextColumn::make('name')]);
    }
}

class RcotPlainHeaderResource extends RcotConditionedHeaderResource
{
    public static function getPages(): array
    {
        return ['index' => RcotPlainHeaderList::class];
    }
}

class RcotConditionedBodyPage extends Page
{
    protected function content(): array
    {
        return [Action::make('Archive')->key('archive')->action('/rcot/archive')->visibleForRecord(fn (): bool => true)];
    }
}

class RcotPlainBodyPage extends Page
{
    protected function content(): array
    {
        return [Action::make('Archive')->key('archive')->action('/rcot/archive')->visible(fn (): bool => true)];
    }
}

beforeEach(function (): void {
    Schema::create('rcot_items', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    RcotConditionedHeaderResource::routes();
    RcotPlainHeaderResource::routes();
    Page::route('rcot-conditioned-body', RcotConditionedBodyPage::class);
    Page::route('rcot-plain-body', RcotPlainBodyPage::class);
});

afterEach(fn () => Schema::dropIfExists('rcot_items'));

it('refuses a record condition on a page header action, and draws one with visible() or hidden()', function (): void {
    $this->withoutExceptionHandling();

    expect(fn () => $this->get(RcotConditionedHeaderResource::getUrl('index'), ['X-Inertia' => 'true']))->toThrow(LogicException::class, 'in the page header');

    $this->get(RcotPlainHeaderResource::getUrl('index'), ['X-Inertia' => 'true'])->assertOk();
});

it('refuses a record condition on a page body action, and draws one with visible()', function (): void {
    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/rcot-conditioned-body', ['X-Inertia' => 'true']))->toThrow(LogicException::class, 'in the page body');

    $this->get('/rcot-plain-body', ['X-Inertia' => 'true'])->assertOk();
});

it('still lets a page body opener whose modal draws a table ask the row conditions', function (): void {
    $opener = Action::make('Browse')->key('browse')->hiddenForRecord(fn (): bool => false)->modalContent([Table::make('inner')->records([['name' => 'Row']])->columns([TextColumn::make('name')])]);

    expect(fn () => Action::refuseRecordConditionsAt([$opener], 'in the page body'))->not->toThrow(LogicException::class);
});

it('refuses a record condition on a repeater or builder item action, and draws one without', function (): void {
    $make = static fn (): Action => Action::make('Send')->key('send')->action('/rcot/send');

    expect(fn () => Repeater::make('members')->schema([TextInput::make('email')])->extraItemActions([$make()->hiddenForRecord(fn (): bool => false)])->toNode())->toThrow(LogicException::class, 'as an item action')
        ->and(fn () => Builder::make('content')->blocks([Block::make('note')->schema([TextInput::make('text')])])->extraItemActions([$make()->visibleForRecord(fn (): bool => true)])->toNode())->toThrow(LogicException::class, 'as an item action')
        ->and(Repeater::make('members')->schema([TextInput::make('email')])->extraItemActions([$make()->hidden(fn (): bool => false)])->toNode()['slots']['item-actions'])->toHaveCount(1);
});

it('refuses a record condition on a wizard control, and takes a plain one', function (): void {
    expect(fn () => Wizard::make()->nextAction(fn (Action $action): Action => $action->hiddenForRecord(fn (): bool => false)))->toThrow(LogicException::class, "wizard's nextAction control")
        ->and(fn () => Wizard::make()->previousAction(fn (Action $action): Action => $action->visibleForRecord(fn (): bool => true)))->toThrow(LogicException::class, "wizard's previousAction control")
        ->and(Wizard::make()->nextAction(fn (Action $action): Action => $action->label('Continue')))->toBeInstanceOf(Component::class);
});

it('refuses a record condition on a table header or toolbar action, and takes it on a row action', function (): void {
    $make = static fn (): Action => Action::make('Archive')->key('archive')->action('/rcot/archive');
    $table = static fn (): Table => Table::make('t')->records([['name' => 'Row']])->columns([TextColumn::make('name')]);

    expect(fn () => $table()->headerActions([$make()->visibleForRecord(fn (): bool => true)]))->toThrow(LogicException::class, 'in the table header')
        ->and(fn () => $table()->headerActions([ActionGroup::make([$make()->hiddenForRecord(fn (): bool => false)])]))->toThrow(LogicException::class, 'in the table header')
        ->and(fn () => $table()->toolbarActions([$make()->hiddenForRecord(fn (): bool => false)]))->toThrow(LogicException::class, 'in the table toolbar')
        ->and(fn () => $table()->toolbarActions([BulkAction::make('Purge')->key('purge')->action('/rcot/purge')->visibleForRecord(fn (): bool => true)]))->toThrow(LogicException::class, 'in the table toolbar')
        ->and($table()->headerActions([$make()->hidden(fn (): bool => false)]))->toBeInstanceOf(Table::class)
        ->and($table()->toolbarActions([$make()->visible(fn (): bool => true)]))->toBeInstanceOf(Table::class)
        ->and($table()->recordActions([$make()->visibleForRecord(fn (): bool => true)->hiddenForRecord(fn (): bool => false)]))->toBeInstanceOf(Table::class);
});
