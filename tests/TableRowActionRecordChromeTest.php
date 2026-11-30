<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;

/**
 * A row action's label(), icon(), tooltip(), color() and disabled() closures reading the record,
 * as v5 asks each against the row's record: resolved per row onto the row's `_actionProps`.
 */
class RecordChromeOrder extends Model
{
    protected $table = 'record_chrome_orders';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['shipped' => 'bool'];
}

class RecordChromeOrdersPage extends Page
{
    protected function content(): array
    {
        return [recordChromeTable([
            Action::make('Cancel')
                ->key('cancel')
                ->disabled(fn (RecordChromeOrder $record): bool => $record->shipped)
                ->action('/orders/{key}/cancel')
                ->schema([TextInput::make('reason')]),
        ])];
    }
}

beforeEach(function () {
    Page::route('record-chrome-orders', RecordChromeOrdersPage::class);

    Schema::create('record_chrome_orders', function (Blueprint $table): void {
        $table->id();
        $table->string('number');
        $table->boolean('shipped');
    });

    RecordChromeOrder::insert([
        ['number' => 'OR-1', 'shipped' => false],
        ['number' => 'OR-2', 'shipped' => true],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('record_chrome_orders');
});

/** @param  list<Action|ActionGroup>  $actions */
function recordChromeTable(array $actions): Table
{
    return Table::make('orders')
        ->query(RecordChromeOrder::query()->orderBy('id'))
        ->columns([TextColumn::make('number')])
        ->recordActions($actions);
}

it('resolves label, icon, tooltip, color and disabled closures per row, sending only what is not a default', function () {
    $node = recordChromeTable([
        Action::make('Toggle')
            ->key('toggle')
            ->label(fn (RecordChromeOrder $record): string => $record->shipped ? 'Hide' : 'Show')
            ->icon(fn (RecordChromeOrder $record): ?string => $record->shipped ? 'eye-off' : null)
            ->tooltip(fn (RecordChromeOrder $record): string => "Toggle {$record->number}")
            ->color(fn (RecordChromeOrder $record): string => $record->shipped ? 'danger' : 'primary')
            ->disabled(fn (RecordChromeOrder $record): bool => $record->shipped)
            ->action('/orders/{key}/toggle'),
    ])->toNode();

    $props = $node['props']['recordActions'][0]['props'];
    $rows = $node['props']['rows'];

    expect($props)->not->toHaveKeys(['label', 'icon', 'tooltip', 'color', 'disabled'])
        ->and($props['action'])->toBe('/orders/{key}/toggle')
        ->and($rows[0]['_actionProps'])->toBe(['toggle' => ['label' => 'Show', 'tooltip' => 'Toggle OR-1']])
        ->and($rows[1]['_actionProps'])->toBe(['toggle' => ['label' => 'Hide', 'color' => 'danger', 'disabled' => true, 'icon' => 'eye-off', 'tooltip' => 'Toggle OR-2']]);
});

it('keeps a closure that does not read the record on the node, with no per-row props', function () {
    $node = recordChromeTable([
        Action::make('Cancel')->key('cancel')->disabled(fn (): bool => true)->tooltip(fn (): string => 'Cancel it')->action('/orders/{key}/cancel'),
    ])->toNode();

    expect($node['props']['recordActions'][0]['props'])->toMatchArray(['label' => 'Cancel', 'disabled' => true, 'tooltip' => 'Cancel it'])
        ->and($node['props']['rows'][0])->not->toHaveKey('_actionProps');
});

it('reaches a grouped action and leaves out an action the row hides', function () {
    $node = recordChromeTable([
        ActionGroup::make([
            Action::make('Cancel')
                ->key('cancel')
                ->disabled(fn (RecordChromeOrder $record): bool => $record->shipped)
                ->action('/orders/{key}/cancel'),
            Action::make('Ship')
                ->key('ship')
                ->hidden(fn (RecordChromeOrder $record): bool => $record->shipped)
                ->color(fn ($record): string => 'success')
                ->action('/orders/{key}/ship'),
        ])->key('more'),
    ])->toNode();

    $rows = $node['props']['rows'];

    expect($rows[0]['_actionProps'])->toBe(['ship' => ['color' => 'success']])
        ->and($rows[1]['_actionProps'])->toBe(['cancel' => ['disabled' => true]])
        ->and($rows[1]['_hiddenActions'])->toBe(['ship']);
});

it('refuses a per-row label on an action with no key to name it by', function () {
    recordChromeTable([
        Action::make()->label(fn (RecordChromeOrder $record): string => $record->number)->action('/orders/{key}'),
    ]);
})->throws(InvalidArgumentException::class, 'must carry key()');

it('resolves the closures against a lent record once, as a record page header does', function () {
    $order = RecordChromeOrder::query()->findOrFail(2);

    $node = Action::make('Cancel')
        ->record($order)
        ->disabled(fn (RecordChromeOrder $record): bool => $record->shipped)
        ->tooltip(fn (RecordChromeOrder $record): string => "Cancel {$record->number}")
        ->action('/orders/2/cancel')
        ->toNode();

    expect($node['props'])->toMatchArray(['disabled' => true, 'tooltip' => 'Cancel OR-2']);
});

it('reads a row action disabled for its record as disabled once the record is lent, and enabled with none', function () {
    $action = Action::make('Cancel')->key('cancel')->disabled(fn (RecordChromeOrder $record): bool => $record->shipped)->action('/orders/{key}/cancel');

    recordChromeTable([$action]);

    expect($action->isDisabled())->toBeFalse()
        ->and($action->isDisabledForRecord(RecordChromeOrder::query()->findOrFail(2)))->toBeTrue()
        ->and($action->isDisabledForRecord(RecordChromeOrder::query()->findOrFail(1)))->toBeFalse();
});

it('refuses to open the modal of a row action disabled for that record, as v5 refuses to mount it', function () {
    $scope = fn (int $row): mixed => $this->post('/record-chrome-orders/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => ['reason' => ''], 'updated' => null, 'action' => 'cancel', Page::REACTIVE_RECORD_KEY => (string) $row]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect($scope(1))->not->toBeNull()
        ->and($scope(2))->toBeNull();
});

it('resolves modal heading, description and submit label closures per row, under the row\'s modal key (ADR-0162)', function () {
    $node = recordChromeTable([
        Action::make('Cancel')
            ->key('cancel')
            ->requiresConfirmation()
            ->modalHeading(fn (RecordChromeOrder $record): string => "Cancel {$record->number}")
            ->modalDescription(fn (RecordChromeOrder $record): ?string => $record->shipped ? 'It has shipped.' : null)
            ->modalSubmitActionLabel('Cancel order')
            ->action('/orders/{key}/cancel'),
    ])->toNode();

    expect((array) $node['props']['recordActions'][0]['props']['modal'])->toEqual(['heading' => 'Cancel', 'description' => 'Are you sure you would like to do this?', 'submitLabel' => 'Cancel order', 'cancelLabel' => 'Cancel', 'icon' => 'triangle-alert'])
        ->and($node['props']['rows'][0]['_actionProps'])->toBe(['cancel' => ['modal' => ['heading' => 'Cancel OR-1']]])
        ->and($node['props']['rows'][1]['_actionProps'])->toBe(['cancel' => ['modal' => ['heading' => 'Cancel OR-2', 'description' => 'It has shipped.']]]);
});

it('resolves a grouped row action\'s record-typed color() closure per row only, a resolved primary tinting that row', function () {
    $node = recordChromeTable([
        ActionGroup::make([
            Action::make('Toggle')
                ->key('toggle')
                ->color(fn (RecordChromeOrder $record): string => $record->shipped ? 'primary' : 'danger')
                ->action('/orders/{key}/toggle'),
        ])->key('more'),
    ])->toNode();

    $rows = $node['props']['rows'];

    expect($node['props']['recordActions'][0]['children'][0]['props'])->not->toHaveKey('color')
        ->and($rows[0]['_actionProps'])->toBe(['toggle' => ['color' => 'danger']])
        ->and($rows[1]['_actionProps'])->toBe(['toggle' => ['color' => 'primary']]);
});
