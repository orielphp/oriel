<?php

declare(strict_types=1);

use Illuminate\Auth\Access\Response as AuthResponse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Table;

/*
 * A row click on a row action refused under authorizationNotification(): the row still carries the
 * click (the click is how v5's reader gets the toast), and the mount pass the click starts answers
 * the refusal as a toast and opens nothing. The ?tableAction= twin is TableActionFromUrlTest.
 */
class TrcRow extends Model
{
    protected $table = 'trc_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class TrcPage extends Page
{
    public static bool $allowed = false;

    protected function content(): array
    {
        return [
            Table::make('rows')->query(TrcRow::query())->columns([TextColumn::make('name')])->recordAction('audit')->recordActions([
                Action::make('Audit')->key('audit')->requiresConfirmation()->action(static function (): void {})
                    ->authorize(static fn (): AuthResponse => self::$allowed ? AuthResponse::allow() : AuthResponse::deny('Not for you'))->authorizationNotification(),
            ]),
        ];
    }
}

beforeEach(function (): void {
    TrcPage::$allowed = false;

    Schema::create('trc_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    TrcRow::insert([['id' => 1, 'name' => 'Sales']]);

    Page::route('trc', TrcPage::class);
});

afterEach(fn () => Schema::dropIfExists('trc_rows'));

/** The mount pass a row click starts, as the renderer sends it. */
function trcClick(mixed $test): mixed
{
    return $test->post('/trc/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => 'audit', Page::REACTIVE_RECORD_KEY => '1', Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk();
}

it('keeps the row click on a refused row action, and answers the click with the refusal toast', function (): void {
    $rows = $this->get('/trc', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope.schema.children.0.props.rows');

    $answer = trcClick($this);

    expect($rows[0]['_recordAction'])->toBe('audit')
        ->and(array_column($answer->json('props.oriel.notifications'), 'title'))->toBe(['Not for you'])
        ->and($answer->json('props.'.Page::ACTION_SCOPE_PROP))->toBeNull();
});

it('answers the same click with the opened modal for the reader the policy allows', function (): void {
    TrcPage::$allowed = true;

    $answer = trcClick($this);

    expect($answer->json('props.'.Page::ACTION_SCOPE_PROP))->not->toBeNull()
        ->and($answer->json('props.oriel.notifications') ?? [])->toBe([]);
});
