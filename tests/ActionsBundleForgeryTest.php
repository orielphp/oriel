<?php

declare(strict_types=1);

use Illuminate\Auth\Access\Response as AuthResponse;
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
use Oriel\Oriel\Schema\Components\Utilities\Get;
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

final class AbfGate
{
    public static bool $admin = false;

    /** @var list<string> */
    public static array $log = [];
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
            Action::make('Told')->key('told')->action('/abf/told')
                ->authorize(static fn (): AuthResponse => AbfGate::$admin ? AuthResponse::allow() : AuthResponse::deny('Admins only'))->authorizationNotification()
                ->fillForm(static function (): array {
                    AbfGate::$log[] = 'told-filled';

                    return ['note' => 'filled'];
                })
                ->schema([TextInput::make('note')->live(), TextInput::make('echo')->visible(fn (Get $get): bool => filled($get('note'))), Select::make('told_pick')->searchable()->getSearchResultsUsing(fn (string $search): array => ['s' => 'SECRET'])]),
            Action::make('Purge')->key('purge')->requiresConfirmation()->modalDescription('Purges S-PURGE')->action('/abf/purge')
                ->authorize(static fn (): AuthResponse => AbfGate::$admin ? AuthResponse::allow() : AuthResponse::deny('Admins only'))->authorizationNotification(),
            Action::make('Shut')->key('shut')->disabled()->requiresConfirmation()->action('/abf/shut')->extraModalFooterActions([
                Action::make('Inner')->key('inner')->action('/abf/inner')->mountUsing(static function (): void {
                    AbfGate::$log[] = 'inner-mounted';
                })->schema([TextInput::make('note')]),
            ]),
            Action::make('Open')->key('open')->requiresConfirmation()->action('/abf/open')->extraModalFooterActions([
                Action::make('Inner open')->key('inner-open')->action('/abf/inner-open')->mountUsing(static function (): void {
                    AbfGate::$log[] = 'inner-open-mounted';
                })->schema([TextInput::make('note')]),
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
                Action::make('Audit')->key('audit')->action('/abf/{key}/audit')
                    ->authorize(static fn (AbfOrder $record): AuthResponse => $record->shipped ? AuthResponse::deny('Shipped') : AuthResponse::allow())->authorizationNotification()
                    ->fillForm(static function (AbfOrder $record): array {
                        AbfGate::$log[] = 'audit-filled:'.$record->getKey();

                        return ['note' => $record->getAttribute('number')];
                    })
                    ->schema([TextInput::make('note'), Select::make('audit_pick')->searchable()->getSearchResultsUsing(fn (string $search): array => ['s' => 'SECRET'])]),
                Action::make('Refund')->key('refund')->requiresConfirmation()->action('/abf/{key}/refund')
                    ->authorize(static fn (AbfOrder $record): AuthResponse => $record->shipped ? AuthResponse::deny('Shipped') : AuthResponse::allow())->authorizationNotification(),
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
    AbfGate::$admin = false;
    AbfGate::$log = [];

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
function abfScope(mixed $test, array $payload, string $prop = Page::ACTION_SCOPE_PROP): mixed
{
    return $test->post('/abf/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, ...$payload]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.$prop);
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

// v5 refuses an action under authorizationNotification() at mount (actions/src/Concerns/InteractsWithActions.php:179-185), so nothing its modal draws is reachable.
it('refuses a header action refused under authorizationNotification() at its mount pass and its select search, with the refusal as a toast', function (): void {
    $mount = ['action' => 'told', Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true];

    $this->getJson('/abf/_oriel/options/told_pick?search=a')->assertNotFound();
    expect(abfScope($this, $mount))->toBeNull()
        ->and(AbfGate::$log)->toBe([])
        ->and(array_column(abfScope($this, $mount, 'oriel.notifications'), 'title'))->toBe(['Admins only']);

    // The positive control: the reader the action allows searches and mounts.
    AbfGate::$admin = true;

    $this->getJson('/abf/_oriel/options/told_pick?search=a')->assertOk()->assertSee('SECRET');
    expect(abfScope($this, $mount))->not->toBeNull()
        ->and(AbfGate::$log)->toBe(['told-filled']);
});

it('refuses a row action refused for its row under authorizationNotification() at its mount pass and its row search', function (): void {
    $mount = static fn (string $row): array => ['action' => 'audit', Page::REACTIVE_RECORD_KEY => $row, Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true];

    $this->getJson('/abf/_oriel/options/audit_pick?action=audit&row=2&search=a')->assertNotFound();
    expect(abfScope($this, $mount('2')))->toBeNull()
        ->and(AbfGate::$log)->toBe([])
        ->and(array_column(abfScope($this, $mount('2'), 'oriel.notifications'), 'title'))->toBe(['Shipped']);

    // The positive control: the row the action allows.
    $this->getJson('/abf/_oriel/options/audit_pick?action=audit&row=1&search=a')->assertOk()->assertSee('SECRET');
    expect(abfScope($this, $mount('1')))->not->toBeNull()
        ->and(AbfGate::$log)->toBe(['audit-filled:1']);
});

// The call route refuses a nested action whose opener is disabled (ADR-0170); its mount pass refuses it too.
it('refuses the mount pass of a nested action whose opener is disabled, running none of its mountUsing()', function (): void {
    $mount = static fn (string $key): array => ['action' => $key, Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true];

    expect(abfScope($this, $mount('inner')))->toBeNull()
        ->and(AbfGate::$log)->toBe([]);

    // The positive control: the same nested action under an enabled opener mounts.
    expect(abfScope($this, $mount('inner-open')))->not->toBeNull()
        ->and(AbfGate::$log)->toBe(['inner-open-mounted']);
});

/** @return array<string, mixed> */
function abfNode(mixed $test, string $key): array
{
    $find = static function (mixed $node) use (&$find, $key): ?array {
        if (! is_array($node)) {
            return null;
        }

        if (($node['type'] ?? null) === 'action' && ($node['key'] ?? null) === $key) {
            return $node;
        }

        foreach ($node as $child) {
            if (($found = $find($child)) !== null) {
                return $found;
            }
        }

        return null;
    };

    return $find($test->get('/abf', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope')) ?? [];
}

// v5 draws nothing of a modal it refuses at mount (InteractsWithActions.php:179-185): the click asks, and the answer is the toast.
it('draws a header action refused under authorizationNotification() with no modal and no fill, opening only on its mount pass', function (): void {
    foreach (['told', 'purge'] as $key) {
        $node = abfNode($this, $key);

        expect($node)->not->toHaveKeys(['children', 'slots'])
            ->and($node['props'])->not->toHaveKey('modal')
            ->and($node['props']['opensAfterMount'] ?? null)->toBeTrue()
            ->and($node['props']['reactive'] ?? null)->toBeString()
            ->and((string) json_encode($node))->not->toContain('filled')->not->toContain('S-PURGE')
            ->and(array_column(abfScope($this, ['action' => $key, Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true], 'oriel.notifications'), 'title'))->toBe(['Admins only']);
    }

    expect(abfNode($this, 'purge')['props']['confirm'])->toBeTrue()
        ->and(AbfGate::$log)->toBe([]);

    // The positive control: the reader the actions allow gets both modals, filled.
    AbfGate::$admin = true;

    expect(abfNode($this, 'told')['props']['modal']['prefill'])->toBe(['note' => 'filled'])
        ->and(abfNode($this, 'told')['children'])->not->toBeEmpty()
        ->and(abfNode($this, 'told')['props'])->not->toHaveKey('opensAfterMount')
        ->and(abfNode($this, 'purge')['props']['modal']['description'])->toBe('Purges S-PURGE')
        ->and(abfNode($this, 'purge')['props'])->not->toHaveKey('opensAfterMount');
});

it('marks a row action refused for its row under authorizationNotification() to open only on its mount pass, on that row alone', function (): void {
    $rows = collect($this->get('/abf', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope.schema.children.1.props.rows'))->keyBy('_key');

    $mount = static fn (string $key, string $row): array => [Page::REACTIVE_ACTION_KEY => $key, Page::REACTIVE_RECORD_KEY => $row, Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true];

    foreach (['audit', 'refund'] as $key) {
        expect($rows['2']['_actionProps'][$key] ?? [])->toBe(['record' => '{key}', 'opensAfterMount' => true])
            ->and(abfScope($this, $mount($key, '2')))->toBeNull()
            ->and(array_column(abfScope($this, $mount($key, '2'), 'oriel.notifications'), 'title'))->toBe(['Shipped'])
            // The positive control: the row the action allows opens as before.
            ->and($rows['1']['_actionProps'] ?? [])->not->toHaveKey($key);
    }
});
