<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Concerns\InteractsWithHeader;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\ViewAction;
use Oriel\Oriel\Schema\Entries\TextEntry;

/** Forged requests against what ADR-0160 draws per row and in header modals: each route refuses what the page would not draw. */
class AbfOrder extends Model
{
    protected $table = 'abf_orders';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['shipped' => 'bool'];
}

class AbfPage extends Page
{
    use InteractsWithHeader;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('Off')->key('off')->action('/abf/off')->disabled()->schema([
                Select::make('off_pick')->searchable()->getSearchResultsUsing(fn (string $search): array => ['s' => 'SECRET']),
            ]),
            Action::make('Field')->key('field')->action('/abf/field')->schema([
                Select::make('hidden_pick')->hidden()->searchable()->getSearchResultsUsing(fn (string $search): array => ['s' => 'SECRET']),
            ]),
        ];
    }

    protected function content(): array
    {
        return $this->withHeader([
            Table::make('orders')->query(AbfOrder::query()->orderBy('id'))->columns([TextColumn::make('number')])->recordActions([
                Action::make('Cancel')->key('cancel')->action('/abf/{key}/cancel')
                    ->disabled(fn (AbfOrder $record): bool => $record->shipped)
                    ->schema([
                        TextInput::make('reason'),
                        Select::make('cancel_pick')->searchable()->getSearchResultsUsing(fn (string $search): array => ['s' => 'SECRET']),
                    ]),
                ViewAction::make()->hidden(fn (AbfOrder $record): bool => $record->shipped)->schema([
                    TextEntry::make('number'),
                    TextEntry::make('secret')->hidden(fn (AbfOrder $record): bool => $record->shipped === false),
                ]),
            ]),
            Text::make('Body'),
        ]);
    }
}

beforeEach(function (): void {
    Schema::create('abf_orders', function (Blueprint $table): void {
        $table->id();
        $table->string('number');
        $table->string('secret');
        $table->boolean('shipped');
    });
    AbfOrder::insert([
        ['number' => 'OR-1', 'secret' => 'S-ONE', 'shipped' => false],
        ['number' => 'OR-2', 'secret' => 'S-TWO', 'shipped' => true],
    ]);
    Page::route('abf', AbfPage::class);
});

afterEach(function (): void {
    Schema::dropIfExists('abf_orders');
});

/** @param  array<string, mixed>  $payload */
function abfScope(mixed $test, array $payload): mixed
{
    return $test->post('/abf/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, ...$payload]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);
}

it('refuses a forged mount of a per-row disabled action that names no row', function (): void {
    expect(abfScope($this, ['action' => 'cancel']))->toBeNull();
});

it('refuses the row options route for a row the action is disabled on', function (): void {
    $this->getJson('/abf/_oriel/options/cancel_pick?action=cancel&row=1&search=a')->assertOk();
    $this->getJson('/abf/_oriel/options/cancel_pick?action=cancel&row=2&search=a')->assertNotFound();
});

it('refuses the table options route without a row for a per-row disabled action\'s select', function (): void {
    $this->getJson('/abf/_oriel/options/cancel_pick?search=a')->assertNotFound();
});

it('refuses a disabled page header action\'s select and a hidden field in a header modal', function (): void {
    $this->getJson('/abf/_oriel/options/off_pick?search=a')->assertNotFound();
    $this->getJson('/abf/_oriel/options/hidden_pick?search=a')->assertNotFound();
});

it('refuses a forged ViewAction mount for a row it is hidden on, and hides an entry from a row', function (): void {
    expect(abfScope($this, ['action' => 'view', Page::REACTIVE_RECORD_KEY => '2', Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true]))->toBeNull();

    $json = (string) json_encode(abfScope($this, ['action' => 'view', Page::REACTIVE_RECORD_KEY => '1', Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true]));

    expect($json)->toContain('OR-1')->not->toContain('S-ONE');
});

it('refuses a forged ViewAction mount that names no row', function (): void {
    $json = (string) json_encode(abfScope($this, ['action' => 'view', Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true]));

    expect($json)->not->toContain('OR-')->not->toContain('S-');
});
