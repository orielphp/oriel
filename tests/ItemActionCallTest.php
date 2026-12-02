<?php

declare(strict_types=1);

use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Utilities\Get;

/*
 * A repeater's or builder's item action whose code is a closure, and a page form's component
 * action reading the form's state, run on the page's call route with the state the reactive round
 * trip posts, through the save's cut (ADR-0172). v5 mounts such an action with its schema component
 * and the item's key as `$arguments['item']` (forms/src/Components/Repeater.php:1703, `getItemState()`
 * at :2149-2152), and answers `$get` and `$state` from the reader's Livewire state.
 */
class IacThing extends Model
{
    protected $table = 'iac_things';

    protected $guarded = [];

    protected $casts = ['meta' => 'array'];

    public $timestamps = false;
}

final class IacLog
{
    /** @var list<mixed> */
    public static array $log = [];
}

function iacLogger(string $key): Closure
{
    return static function (array $arguments, Repeater|Builder $component, Get $get, mixed $state, ?Model $record) use ($key): void {
        IacLog::$log[] = [
            'key' => $key,
            'item' => $arguments['item'],
            'component' => $component->stateName(),
            'itemState' => $component->getItemState($arguments['item']),
            'title' => $get('title'),
            'locked' => $get('locked'),
            'state' => $state,
            'record' => $record?->getKey(),
        ];
    };
}

class IacPage extends Page
{
    protected function content(): array
    {
        return [
            Form::make('/iac/save')->record(IacThing::query()->find(1))->schema([
                TextInput::make('title'),
                TextInput::make('locked')->disabled(),
                TextInput::make('meta.owner')->disabled(),
                TextInput::make('internal')->hidden()->default('seed'),
                TextInput::make('confirm')->dehydrated(false)->default('seeded'),
                Section::make('Team')
                    ->headerActions([
                        Action::make('Echo')->key('echo')
                            ->visible(static fn (Get $get): bool => $get('title') !== 'secret')
                            ->action(static function (Get $get, ?Model $record): void {
                                IacLog::$log[] = ['key' => 'echo', 'title' => $get('title'), 'locked' => $get('locked'), 'owner' => $get('meta.owner'), 'internal' => $get('internal'), 'confirm' => $get('confirm'), 'record' => $record?->getKey()];
                            }),
                        Action::make('Shut')->key('shut')
                            ->disabled(static fn (Get $get): bool => $get('title') === 'closed')
                            ->action(static function (): void {
                                IacLog::$log[] = ['key' => 'shut'];
                            }),
                    ])
                    ->schema([
                        Repeater::make('members')->maxItems(3)->schema([
                            TextInput::make('email')->email()->required(),
                            TextInput::make('secret')->dehydrated(false),
                            TextInput::make('role')->disabled(),
                        ])->extraItemActions([
                            Action::make('Send')->key('send')->action(iacLogger('send')),
                            Action::make('Ghost')->key('ghost')->hidden()->action(iacLogger('ghost')),
                            Action::make('Odd')->key('odd')->visible(static fn (array $arguments): bool => $arguments['item'] !== '1')->action(iacLogger('odd')),
                            Action::make('Off')->key('off')->disabled()->action(iacLogger('off')),
                            Action::make('Snap')->key('snap')->action(static function (array $arguments, Repeater $component, mixed $schemaState): void {
                                IacLog::$log[] = ['schemaState' => $schemaState, 'raw' => $component->getRawItemState($arguments['item']), 'name' => $component->getName()];
                            }),
                            Action::make('Once')->key('once')->rateLimit(1)->action(static function (array $arguments): void {
                                IacLog::$log[] = 'once:'.$arguments['item'];
                            }),
                        ]),
                    ]),
                Repeater::make('others')->hidden(static fn (Get $get): bool => $get('title') === 'hide')->schema([TextInput::make('email')])
                    ->extraItemActions([Action::make('Send')->key('send')->action(iacLogger('others-send'))]),
                Repeater::make('gone')->hidden()->schema([TextInput::make('email')])
                    ->extraItemActions([Action::make('Gone')->key('gone')->action(iacLogger('gone'))]),
                Repeater::make('frozen')->disabled()->schema([TextInput::make('email')])
                    ->extraItemActions([Action::make('Freeze')->key('freeze')->action(iacLogger('freeze'))]),
                Section::make('Sealed')->disabled()->schema([
                    Builder::make('sealed')->blocks([Block::make('note')->schema([TextInput::make('text')])])
                        ->extraItemActions([Action::make('Seal')->key('seal')->action(iacLogger('seal'))]),
                ]),
                Builder::make('blocks')->blocks([Block::make('note')->schema([TextInput::make('text')->required()])])
                    ->extraItemActions([Action::make('Pin')->key('pin')->action(iacLogger('pin'))]),
            ]),
        ];
    }
}

/**
 * @param  array<string, mixed>  $state
 * @param  array<string, mixed>|null  $call
 */
function iacCall(string $key, array $state, ?array $call = ['field' => 'members', 'item' => 0], string $form = '/iac/save', string $query = '?item=1'): TestResponse
{
    return test()->post('/iac/'.Page::CALL_SEGMENT.'/'.$key.$query, [Page::REACTIVE_KEY => [
        Page::REACTIVE_FORM_KEY => $form,
        'state' => $state,
        ...($call === null ? [] : [Page::REACTIVE_CALL_KEY => $call]),
    ]]);
}

function iacState(array $overrides = []): array
{
    return [
        'title' => 'Launch',
        'locked' => 'forged',
        'internal' => 'forged',
        'confirm' => 'typed',
        'members' => [
            ['email' => 'ada@example.com', 'secret' => 'forged', 'role' => 'forged'],
            ['email' => 'bob@example.com', 'secret' => '', 'role' => ''],
        ],
        'others' => [['email' => 'cy@example.com']],
        'blocks' => [['type' => 'note', 'data' => ['text' => 'Hello']]],
        ...$overrides,
    ];
}

beforeEach(function (): void {
    IacLog::$log = [];

    Schema::create('iac_things', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
        $table->string('locked')->nullable();
        $table->json('meta')->nullable();
    });

    IacThing::insert([['id' => 1, 'title' => 'Apollo', 'locked' => 'kept', 'meta' => json_encode(['owner' => 'Grace'])]]);

    Page::route('iac', IacPage::class);
});

afterEach(function (): void {
    Schema::dropIfExists('iac_things');
});

it('draws a closure item action posting to the page\'s call route marked as an item, with the form\'s state', function (): void {
    $this->withoutExceptionHandling();

    $envelope = json_encode($this->get('/iac', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope'));

    expect($envelope)
        ->toContain('"action":"\/iac\/_oriel\/call\/send?item=1","postsState":true')
        ->toContain('"action":"\/iac\/_oriel\/call\/pin?item=1","postsState":true')
        ->toContain('"action":"\/iac\/_oriel\/call\/echo","postsState":true');
});

it('runs the closure with the item, the repeater, $get, $state, the validated item and the page form\'s record', function (): void {
    iacCall('send', iacState(), ['field' => 'members', 'item' => 1])->assertRedirect();

    expect(IacLog::$log)->toBe([[
        'key' => 'send',
        'item' => '1',
        'component' => 'members',
        'itemState' => ['email' => 'bob@example.com'],
        'title' => 'Launch',
        'locked' => 'kept',
        'state' => [
            ['email' => 'ada@example.com', 'secret' => 'forged'],
            ['email' => 'bob@example.com', 'secret' => null],
        ],
        'record' => 1,
    ]]);
});

it('keeps a field the reader may not write out of what the closure reads, and a field merely not saved out of the item\'s saved state only', function (): void {
    iacCall('send', iacState())->assertRedirect();

    expect(IacLog::$log[0]['locked'])->toBe('kept')
        // v5's getItemState() dehydrates (schemas/src/Concerns/HasState.php:494-551): the not saved field is left out.
        ->and(IacLog::$log[0]['itemState'])->toBe(['email' => 'ada@example.com'])
        // v5's $state is the reader's Livewire state: the enabled, not saved field as typed, the disabled one cut.
        ->and(IacLog::$log[0]['state'][0])->toBe(['email' => 'ada@example.com', 'secret' => 'forged']);
});

it('cuts a field the reader may not write when its path is posted both flat and nested', function (): void {
    $state = iacState();
    $state['members.0.role'] = 'flat';

    iacCall('send', $state)->assertRedirect();

    expect(IacLog::$log[0]['state'][0])->toBe(['email' => 'ada@example.com', 'secret' => 'forged']);
});

it('stops on an invalid item with the item\'s own error path, as v5\'s getItemState() validates', function (): void {
    iacCall('send', iacState(['members' => [['email' => 'not-an-email']]]))->assertSessionHasErrors('members.0.email');

    expect(IacLog::$log)->toBe([]);
});

it('finds the action by the form, the field and the item: the same key in another repeater runs that one', function (): void {
    iacCall('send', iacState(), ['field' => 'others', 'item' => 0])->assertRedirect();

    expect(IacLog::$log[0]['key'])->toBe('others-send')
        ->and(IacLog::$log[0]['itemState'])->toBe(['email' => 'cy@example.com']);
});

it('runs a builder\'s item action with its block\'s data as the item\'s state, as v5\'s child schema sits at {key}.data', function (): void {
    iacCall('pin', iacState(), ['field' => 'blocks', 'item' => 0])->assertRedirect();

    expect(IacLog::$log[0]['itemState'])->toBe(['text' => 'Hello']);
});

it('answers 404 and runs nothing for an invented, foreign, repeated or out of bounds item, or a payload naming no form', function (array $call, array $state, string $form): void {
    iacCall('send', iacState($state), $call, $form)->assertNotFound();

    expect(IacLog::$log)->toBe([]);
})->with([
    'invented item' => [['field' => 'members', 'item' => 7], [], '/iac/save'],
    'negative item' => [['field' => 'members', 'item' => -1], [], '/iac/save'],
    'repeated item' => [['field' => 'members', 'item' => [0, 0]], [], '/iac/save'],
    'item as text' => [['field' => 'members', 'item' => '0x1'], [], '/iac/save'],
    'foreign field' => [['field' => 'title', 'item' => 0], [], '/iac/save'],
    'field the action is not on' => [['field' => 'blocks', 'item' => 0], [], '/iac/save'],
    'unknown field' => [['field' => 'nobody', 'item' => 0], [], '/iac/save'],
    'no field' => [['item' => 0], [], '/iac/save'],
    'another form' => [['field' => 'members', 'item' => 0], [], '/other/save'],
    'past maxItems' => [['field' => 'members', 'item' => 3], ['members' => array_fill(0, 5, ['email' => 'x@example.com'])], '/iac/save'],
]);

it('answers 404 with no posted state at all, and for an item key on the page\'s own key space', function (): void {
    iacCall('send', iacState(), null)->assertNotFound();
    test()->post('/iac/'.Page::CALL_SEGMENT.'/send?item=1')->assertNotFound();
    iacCall('send', iacState(), query: '')->assertNotFound();

    expect(IacLog::$log)->toBe([]);
});

it('answers 404 for a hidden repeater, one hidden by the posted state, a disabled repeater, a builder disabled by its section, a hidden action, one hidden for its item and a disabled one', function (string $key, array $call, array $state): void {
    iacCall($key, iacState($state), $call)->assertNotFound();

    expect(IacLog::$log)->toBe([]);
})->with([
    'hidden repeater' => ['gone', ['field' => 'gone', 'item' => 0], ['gone' => [['email' => 'x@example.com']]]],
    'disabled repeater' => ['freeze', ['field' => 'frozen', 'item' => 0], ['frozen' => [['email' => 'x@example.com']]]],
    'builder disabled by its section' => ['seal', ['field' => 'sealed', 'item' => 0], ['sealed' => [['type' => 'note', 'data' => ['text' => 'x']]]]],
    'repeater hidden by $get' => ['send', ['field' => 'others', 'item' => 0], ['title' => 'hide']],
    'hidden action' => ['ghost', ['field' => 'members', 'item' => 0], []],
    'hidden for its item' => ['odd', ['field' => 'members', 'item' => 1], []],
    'disabled action' => ['off', ['field' => 'members', 'item' => 0], []],
]);

it('runs the per item action for an item it is drawn on', function (): void {
    iacCall('odd', iacState())->assertRedirect();

    expect(IacLog::$log[0]['key'])->toBe('odd');
});

it('evaluates a page form action\'s closure, visibility and disabled state with the posted state, through the same cut', function (): void {
    iacCall('echo', iacState(['meta.owner' => 'forged']), null, query: '')->assertRedirect();
    iacCall('echo', iacState(['title' => 'secret']), null, query: '')->assertNotFound();
    iacCall('shut', iacState(['title' => 'closed']), null, query: '')->assertNotFound();

    expect(IacLog::$log)->toBe([['key' => 'echo', 'title' => 'Launch', 'locked' => 'kept', 'owner' => 'Grace', 'internal' => 'seed', 'confirm' => 'typed', 'record' => 1]]);
});

it('refuses a call without a CSRF token once the middleware really runs, and runs it with the token', function (): void {
    Route::middleware('web')->group(fn () => Page::route('web/iac', IacPage::class));

    $middleware = class_exists(PreventRequestForgery::class) ? PreventRequestForgery::class : ValidateCsrfToken::class;
    app()->bind($middleware, fn ($app) => $middleware === PreventRequestForgery::class
        ? new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        }
        : new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });

    $body = [Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => '/iac/save', 'state' => iacState(), Page::REACTIVE_CALL_KEY => ['field' => 'members', 'item' => 0]]];

    $this->post('/web/iac/'.Page::CALL_SEGMENT.'/send?item=1', $body)->assertStatus(419);
    expect(IacLog::$log)->toBe([]);

    $this->startSession();
    $encrypter = app('encrypter');
    $this->withHeader('X-XSRF-TOKEN', $encrypter->encrypt(CookieValuePrefix::create('XSRF-TOKEN', $encrypter->getKey()).session()->token(), false));
    $this->post('/web/iac/'.Page::CALL_SEGMENT.'/send?item=1', $body)->assertRedirect();

    expect(IacLog::$log)->toHaveCount(1);
});

it('reads no row past maxItems from a very large posted state, as validation compiles none', function (): void {
    $rows = array_fill(0, 2000, ['email' => 'bad', 'secret' => str_repeat('x', 200)]);
    $rows[0] = ['email' => 'ada@example.com'];

    iacCall('send', iacState(['members' => $rows]))->assertRedirect();

    expect(IacLog::$log[0]['itemState'])->toBe(['email' => 'ada@example.com']);
});

// v5's `$schemaState` (actions/src/Action.php:582, getSchemaState() at :626-653): an item action's is getItemState() of its item; `getRawItemState()` (forms/src/Components/Repeater.php:2157-2160) and `getName()` (schemas/src/Components/Concerns/HasName.php:16-19).
it('hands an item action $schemaState as its validated item, and answers getRawItemState() and getName()', function (): void {
    iacCall('snap', iacState(), ['field' => 'members', 'item' => 1])->assertRedirect();

    expect(IacLog::$log)->toBe([[
        'schemaState' => ['email' => 'bob@example.com'],
        'raw' => ['email' => 'bob@example.com', 'secret' => null, 'role' => null],
        'name' => 'members',
    ]]);
});

it('hands a page form action $schemaState as the form\'s state', function (): void {
    Page::route('iac-schema-state', IacSchemaStatePage::class);

    test()->post('/iac-schema-state/'.Page::CALL_SEGMENT.'/look', [Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => '/iac/save', 'state' => ['title' => 'Typed', 'locked' => 'forged']]])->assertRedirect();

    expect(IacLog::$log)->toBe([['title' => 'Typed', 'locked' => 'kept']]);
});

class IacSchemaStatePage extends Page
{
    protected function content(): array
    {
        return [Form::make('/iac/save')->record(IacThing::query()->find(1))->schema([
            TextInput::make('title'),
            TextInput::make('locked')->disabled(),
            Section::make('Look')->headerActions([Action::make('Look')->key('look')->action(static function (array $schemaState): void {
                IacLog::$log[] = $schemaState;
            })]),
        ])];
    }
}

// v5 keys the limit by the mounted actions, each with its arguments (actions/src/Concerns/InteractsWithActions.php:300-302), so each item is limited apart.
it('rate limits an item action per item, as v5 keys the limit by the mounted action\'s arguments', function (): void {
    iacCall('once', iacState(), ['field' => 'members', 'item' => 0])->assertRedirect();
    iacCall('once', iacState(), ['field' => 'members', 'item' => 1])->assertRedirect();
    iacCall('once', iacState(), ['field' => 'members', 'item' => 0])->assertRedirect();

    expect(IacLog::$log)->toBe(['once:0', 'once:1']);
});

class IacKeylessPage extends Page
{
    protected function content(): array
    {
        return [
            Form::make()->schema([
                TextInput::make('title'),
                Repeater::make('members')->schema([TextInput::make('email')])->extraItemActions([Action::make('Send')->key('send')->action(static function (array $arguments, Repeater $component, Get $get): void {
                    IacLog::$log[] = ['form' => 0, 'item' => $component->getItemState($arguments['item']), 'title' => $get('title')];
                })]),
            ]),
            Form::make()->schema([
                Repeater::make('members')->schema([TextInput::make('email')])->extraItemActions([Action::make('Send')->key('send')->action(static function (array $arguments, Repeater $component): void {
                    IacLog::$log[] = ['form' => 1, 'item' => $component->getItemState($arguments['item'])];
                })]),
            ]),
        ];
    }
}

// A form with no key, action or saveUsing() url is addressed by its position among the scope's keyless forms (`form=N` on the call url), as v5 addresses a schema by where it sits on its component.
it('routes an item action of a form with no key by the form\'s position, telling two such forms apart', function (): void {
    Page::route('iac-keyless', IacKeylessPage::class);

    $json = (string) json_encode($this->get('/iac-keyless', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope'), JSON_UNESCAPED_SLASHES);

    expect($json)->toContain('"action":"/iac-keyless/_oriel/call/send?item=1&form=0","postsState":true')
        ->toContain('"action":"/iac-keyless/_oriel/call/send?item=1&form=1","postsState":true');

    $body = static fn (array $state): array => [Page::REACTIVE_KEY => ['state' => $state, Page::REACTIVE_CALL_KEY => ['field' => 'members', 'item' => 0]]];

    $this->post('/iac-keyless/'.Page::CALL_SEGMENT.'/send?item=1&form=1', $body(['members' => [['email' => 'b@example.com']]]))->assertRedirect();
    $this->post('/iac-keyless/'.Page::CALL_SEGMENT.'/send?item=1&form=0', $body(['title' => 'Typed', 'members' => [['email' => 'a@example.com']]]))->assertRedirect();
    $this->post('/iac-keyless/'.Page::CALL_SEGMENT.'/send?item=1&form=2', $body(['members' => [['email' => 'c@example.com']]]))->assertNotFound();
    $this->post('/iac-keyless/'.Page::CALL_SEGMENT.'/send?item=1', $body(['members' => [['email' => 'c@example.com']]]))->assertNotFound();

    expect(IacLog::$log)->toBe([
        ['form' => 1, 'item' => ['email' => 'b@example.com']],
        ['form' => 0, 'item' => ['email' => 'a@example.com'], 'title' => 'Typed'],
    ]);
});
