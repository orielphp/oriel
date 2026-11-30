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
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * A row action's fillForm() closure that reads the record, as v5's does: the table describes the
 * action once for every row, so the data is filled in on the round trip that names the row.
 */

final class FfrProduct extends Model
{
    protected $table = 'ffr_products';

    public $timestamps = false;

    protected $guarded = [];
}

class FfrPage extends Page
{
    protected function content(): array
    {
        return [Table::make('products')->query(FfrProduct::query())->columns([TextColumn::make('name')])->recordActions([
            ActionGroup::make([
                Action::make('Adjust price')
                    ->key('adjust-price')
                    ->action('/ffr/{key}/price')
                    ->method('patch')
                    ->fillForm(fn (FfrProduct $record): array => ['price' => $record->getAttribute('price'), 'qty' => $record->getAttribute('qty')])
                    ->schema([TextInput::make('price'), TextInput::make('qty')->numeric()]),
                // The positive control: data that reads no record still rides the node.
                Action::make('Note')->key('note')->action('/ffr/{key}/note')->fillForm(['note' => 'Hello'])->schema([TextInput::make('note')]),
            ])->key('row-actions'),
        ])];
    }
}

/**
 * @param  array<mixed>  $tree
 * @return array<string, mixed>|null
 */
function ffrFind(array $tree, string $key): ?array
{
    if (($tree['key'] ?? null) === $key) {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = ffrFind($value, $key)) !== null) {
            return $found;
        }
    }

    return null;
}

beforeEach(function (): void {
    Schema::create('ffr_products', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('price');
        $table->integer('qty');
    });
    Page::route('ffr', FfrPage::class);
});

it('withholds a row modal whose fillForm() reads the record, and answers its row with the record\'s values', function (): void {
    FfrProduct::create(['name' => 'Alpha', 'price' => '12.00', 'qty' => 3]);
    $beta = FfrProduct::create(['name' => 'Beta', 'price' => '299.00', 'qty' => '41']);

    $envelope = $this->get('/ffr', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');
    $adjust = ffrFind($envelope, 'adjust-price');

    // Drawn once for every row, so no row's data rides it.
    expect($adjust['props']['record'] ?? null)->toBe('{key}')
        ->and($adjust['props']['modal']['prefill'] ?? null)->toBeNull()
        ->and(ffrFind($envelope, 'note')['props']['modal']['prefill'] ?? null)->toBe(['note' => 'Hello']);

    $answer = $this->post('/ffr/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => 'adjust-price', Page::REACTIVE_RECORD_KEY => (string) $beta->getKey()]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect(array_column(array_column($answer['children'], 'props'), 'default', 'name'))->toBe(['price' => '299.00', 'qty' => '41']);
});

enum FfrStatus: string
{
    case Active = 'active';
    case OnHold = 'on_hold';
}

class FfrEnumPage extends Page
{
    protected function content(): array
    {
        return [Table::make('products')->query(FfrProduct::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Change status')
                ->key('change-status')
                ->action('/ffr/{key}/status')
                ->fillForm(fn (FfrProduct $record): array => ['status' => FfrStatus::OnHold, 'tags' => [FfrStatus::Active, FfrStatus::OnHold], 'name' => $record->getAttribute('name')])
                ->schema([ToggleButtons::make('status')->options(FfrStatus::class), ToggleButtons::make('tags')->options(FfrStatus::class)->multiple(), TextInput::make('name')]),
        ])];
    }
}

it('fills a field from an enum the fillForm() closure hands it, as v5 fills its state', function (): void {
    Page::route('ffr-enum', FfrEnumPage::class);
    $alpha = FfrProduct::create(['name' => 'Alpha', 'price' => '12.00', 'qty' => 3]);

    $answer = $this->post('/ffr-enum/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => 'change-status', Page::REACTIVE_RECORD_KEY => (string) $alpha->getKey()]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect(array_column(array_column($answer['children'], 'props'), 'default', 'name'))->toBe(['status' => 'on_hold', 'tags' => ['active', 'on_hold'], 'name' => 'Alpha']);
});

it('fills a form from an enum, as a record\'s cast attribute fills it', function (): void {
    $node = Form::make()->schema([ToggleButtons::make('status')->options(FfrStatus::class)])->fill(['status' => FfrStatus::Active])->toNode();

    expect($node['children'][0]['props']['default'] ?? null)->toBe('active');
});
