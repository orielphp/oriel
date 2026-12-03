<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\ForceDeleteBulkAction;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\RestoreBulkAction;
use Oriel\Oriel\Schema\Components\Table;

/*
 * v5's confirmation defaults (ADR-0163 member 1): a confirmation is headed by its action's label,
 * described "Are you sure you would like to do this?", submitted "Confirm" and marked with the
 * warning triangle; the delete, force delete and restore presets head it "{verb} :label" with the
 * record's name, submit with their verb and draw their own glyph.
 */

class ConfirmationDefaultsInvoice extends Model
{
    use SoftDeletes;
}

/** @return array<string, mixed> */
function confirmationModal(Component $component): array
{
    $node = json_decode(json_encode($component->toNode(), JSON_THROW_ON_ERROR), associative: true, flags: JSON_THROW_ON_ERROR);

    return $node['props']['modal'];
}

it('heads a bare confirmation with its label and describes it as v5 does', function (Action $action): void {
    expect(confirmationModal($action))->toBe([
        'heading' => 'Archive',
        'description' => 'Are you sure you would like to do this?',
        'submitLabel' => 'Confirm',
        'cancelLabel' => 'Cancel',
        'icon' => 'triangle-alert',
    ]);
})->with([
    'action' => [fn () => Action::make('Archive')->action('/x')->requiresConfirmation()],
    'bulk action' => [fn () => BulkAction::make('Archive')->action('/x')->requiresConfirmation()],
]);

it('keeps what the author set over every default', function (): void {
    $action = Action::make('Archive')->action('/x')->requiresConfirmation()
        ->modalHeading('Archive it?')->modalDescription('It can come back.')->modalSubmitActionLabel('Archive')->modalIcon('inbox');

    expect(confirmationModal($action))->toMatchArray(['heading' => 'Archive it?', 'description' => 'It can come back.', 'submitLabel' => 'Archive', 'icon' => 'inbox']);
});

it('draws no confirmation chrome on an action that confirms nothing (positive control)', function (): void {
    expect(Action::make('Open')->url('/x')->toNode()['props'])->not->toHaveKey('modal');
});

it('heads the record presets with the verb and the record, submits with the verb and draws the glyph', function (Action $action, string $heading, string $submit, string $icon): void {
    $action->record(new ConfirmationDefaultsInvoice);

    expect(confirmationModal($action))->toMatchArray([
        'heading' => $heading,
        'description' => 'Are you sure you would like to do this?',
        'submitLabel' => $submit,
        'icon' => $icon,
    ]);
})->with([
    'delete' => [fn () => DeleteAction::make()->action('/invoices/{key}'), 'Delete confirmation defaults invoice', 'Delete', 'trash-2'],
    'force delete' => [fn () => ForceDeleteAction::make()->action('/invoices/{key}'), 'Force delete confirmation defaults invoice', 'Delete', 'trash-2'],
    'restore' => [fn () => RestoreAction::make()->action('/invoices/{key}'), 'Restore confirmation defaults invoice', 'Restore', 'undo-2'],
]);

it('heads the bulk presets with their label, submits with the verb and draws the glyph', function (BulkAction $action, string $heading, string $submit, string $icon): void {
    expect(confirmationModal($action))->toMatchArray(['heading' => $heading, 'submitLabel' => $submit, 'icon' => $icon]);
})->with([
    'delete' => [fn () => DeleteBulkAction::make()->action('/invoices'), 'Delete selected', 'Delete', 'trash-2'],
    'force delete' => [fn () => ForceDeleteBulkAction::make()->action('/invoices'), 'Force delete selected', 'Delete', 'trash-2'],
    'restore' => [fn () => RestoreBulkAction::make()->action('/invoices'), 'Restore selected', 'Restore', 'undo-2'],
]);

class ConfirmationDefaultsRequest extends FormRequest {}

class ConfirmationDefaultsInvoiceResource extends Resource
{
    protected static ?string $updateRequest = ConfirmationDefaultsRequest::class;

    protected static ?string $model = ConfirmationDefaultsInvoice::class;

    protected static ?string $slug = 'cd-invoices';

    protected static ?string $recordTitleAttribute = 'number';

    public static function table(Table $table): Table
    {
        return $table;
    }

    public static function getPages(): array
    {
        return ['index' => ConfirmationDefaultsListInvoices::class, 'edit' => ConfirmationDefaultsEditInvoice::class];
    }
}

class ConfirmationDefaultsListInvoices extends ListRecords {}

class ConfirmationDefaultsEditInvoice extends EditRecord {}

it('heads a resource preset with the record title, asked per row', function (string $factory, string $heading): void {
    ConfirmationDefaultsInvoiceResource::routes();

    $action = ConfirmationDefaultsInvoiceResource::$factory()->record((new ConfirmationDefaultsInvoice)->forceFill(['number' => 'INV-7']));

    expect(confirmationModal($action)['heading'])->toBe($heading);
})->with([
    'delete' => ['deleteAction', 'Delete INV-7'],
    'restore' => ['restoreAction', 'Restore INV-7'],
    'force delete' => ['forceDeleteAction', 'Force delete INV-7'],
]);

it('heads a bare DeleteBulkAction with its table\'s plural model label, as v5\'s getTitleCasePluralModelLabel() does', function (): void {
    Schema::create((new ConfirmationDefaultsInvoice)->getTable(), fn (Blueprint $table) => [$table->id(), $table->string('number'), $table->softDeletes()]);
    $table = fn (DeleteBulkAction $action): Table => Table::make('invoices')->query(ConfirmationDefaultsInvoice::query())->columns([TextColumn::make('number')])->toolbarActions([$action]);
    $heading = fn (DeleteBulkAction $action): ?string => collect(json_decode(json_encode($table($action)->toNode(), JSON_THROW_ON_ERROR), true)['props']['toolbarActions'] ?? [])->first()['props']['modal']['heading'] ?? null;

    expect($heading(DeleteBulkAction::make()->action('/invoices')))->toBe('Delete selected Confirmation Defaults Invoices')
        // An author's heading wins.
        ->and($heading(DeleteBulkAction::make()->action('/invoices')->modalHeading('Purge')))->toBe('Purge');
});

it('heads a bare DeleteBulkAction on a records() table with v5\'s default "records", and with the table\'s own model label when it names one', function (): void {
    $heading = fn (Table $table): ?string => collect(json_decode(json_encode($table->toNode(), JSON_THROW_ON_ERROR), true)['props']['toolbarActions'] ?? [])->first()['props']['modal']['heading'] ?? null;
    $records = fn (): Table => Table::make('rows')->records([['id' => 1, 'name' => 'One']])->columns([TextColumn::make('name')])->toolbarActions([DeleteBulkAction::make()->action('/rows')]);

    expect($heading($records()))->toBe('Delete selected Records')
        ->and($heading($records()->modelLabel('order item')))->toBe('Delete selected Order Items');
});
