<?php

declare(strict_types=1);

use Illuminate\Auth\Access\Response as AuthResponse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;

/*
 * v5 asks the page's getDefaultActionAuthorizationResponse() of every action with no authorize()
 * of its own (actions/src/Concerns/CanBeAuthorized.php:105-108 and :131-134), not only of the
 * presets: a custom action is refused by a page default that refuses it, on every route kind.
 */
class DaaThing extends Model
{
    protected $table = 'daa_things';

    protected $guarded = [];

    public $timestamps = false;
}

final class DaaLog
{
    /** @var list<string> */
    public static array $ran = [];

    /** @var list<string> */
    public static array $asked = [];
}

function daaAction(string $key, string $class = Action::class): Action
{
    return $class::make(ucfirst($key))->key($key)->action(static function () use ($key): void {
        DaaLog::$ran[] = $key;
    });
}

function daaSelect(string $name): Select
{
    return Select::make($name)->searchable()->getSearchResultsUsing(static function () use ($name): array {
        DaaLog::$ran[] = $name;

        return ['o' => 'Owner'];
    });
}

class DaaPage extends Page
{
    protected function content(): array
    {
        return [
            Section::make('Head')->headerActions([
                daaAction('head'),
                daaAction('own')->authorize(true),
                daaAction('pick')->schema([daaSelect('picked')]),
                daaAction('allowedpick')->schema([daaSelect('allowedpicked')]),
            ]),
            Table::make('things')->query(DaaThing::query())
                ->columns([TextColumn::make('name')->action(daaAction('cell'))])
                ->recordActions([
                    daaAction('row'),
                    Action::make('Open')->key('open')->modalContent([
                        Table::make('inner')->query(DaaThing::query())->columns([TextColumn::make('name')])->recordActions([daaAction('innerrow')]),
                    ]),
                ])
                ->toolbarActions([daaAction('bulk', BulkAction::class)]),
            Form::make('/daa/save')->key('daa')->schema([
                Section::make('Form')->headerActions([daaAction('formact')])->schema([
                    Repeater::make('members')->schema([TextInput::make('email')])->extraItemActions([daaAction('item')]),
                ]),
            ]),
        ];
    }

    public function getDefaultActionAuthorizationResponse(Action $action): ?AuthResponse
    {
        DaaLog::$asked[] = (string) $action->deriveKey();

        return in_array($action->deriveKey(), ['open', 'allowedpick'], true) ? null : AuthResponse::deny('The page says no');
    }
}

beforeEach(function (): void {
    DaaLog::$ran = [];
    DaaLog::$asked = [];

    Schema::create('daa_things', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    DaaThing::insert([['id' => 1, 'name' => 'Apollo']]);

    Page::route('daa', DaaPage::class);
});

afterEach(fn () => Schema::dropIfExists('daa_things'));

function daaFormCall(string $key, string $query = '', array $call = []): int
{
    return test()->post('/daa/'.Page::CALL_SEGMENT.'/'.$key.$query, [Page::REACTIVE_KEY => [
        Page::REACTIVE_FORM_KEY => 'daa',
        'state' => ['members' => [['email' => 'ada@example.com']]],
        ...($call === [] ? [] : [Page::REACTIVE_CALL_KEY => $call]),
    ]])->status();
}

it('refuses with 403 the call of a custom action the page\'s default refuses, on every route kind, running nothing', function (Closure $call): void {
    expect($call())->toBe(403)
        ->and(DaaLog::$ran)->toBe([]);
})->with([
    'header' => [fn (): int => test()->post('/daa/'.Page::CALL_SEGMENT.'/head')->status()],
    'row' => [fn (): int => test()->post('/daa/'.Page::CALL_SEGMENT.'/row/1')->status()],
    'cell' => [fn (): int => test()->post('/daa/'.Page::CALL_SEGMENT.'/cell/1')->status()],
    'bulk' => [fn (): int => test()->post('/daa/'.Page::CALL_SEGMENT.'/bulk?bulk=1', ['mode' => 'explicit', 'records' => ['1']])->status()],
    'table inside a row modal' => [fn (): int => test()->post('/daa/'.Page::CALL_SEGMENT.'/innerrow/1?'.Page::CALL_OUTER.'='.rawurlencode('["1"]'))->status()],
    'page form component action' => [fn (): int => daaFormCall('formact')],
    'item action' => [fn (): int => daaFormCall('item', '?item=1', ['field' => 'members', 'item' => 0])],
]);

it('runs an action whose own authorize() allows it without asking the page\'s default', function (): void {
    $this->post('/daa/'.Page::CALL_SEGMENT.'/own')->assertRedirect();

    expect(DaaLog::$ran)->toBe(['own'])
        ->and(DaaLog::$asked)->not->toContain('own');
});

it('hides every custom action the page\'s default refuses, and draws the one it allows', function (): void {
    $json = (string) json_encode($this->get('/daa', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope'));

    expect($json)->not->toContain('"key":"head"')
        ->not->toContain('"key":"formact"')
        // An item action is refused on each item, as v5 asks each item's action.
        ->toContain('"itemActions":{"item":{"hidden":true}}')
        ->not->toContain('"key":"bulk"')
        ->toContain('"key":"own"')
        ->toContain('"key":"open"');
});

it('answers 404 for a select in the modal of an action the page\'s default refuses, running no search', function (): void {
    $this->getJson('/daa/'.Page::OPTIONS_SEGMENT.'/allowedpicked?search=a')->assertOk()->assertExactJson([['value' => 'o', 'label' => 'Owner']]);
    $this->getJson('/daa/'.Page::OPTIONS_SEGMENT.'/picked?search=a')->assertNotFound();

    expect(DaaLog::$ran)->toBe(['allowedpicked']);
});
