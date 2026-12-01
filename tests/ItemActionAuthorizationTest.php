<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;

/*
 * v5 evaluates an item action's authorize() as any action's (actions/src/Concerns/CanBeAuthorized.php:103-128),
 * with the record its schema component holds (actions/src/Concerns/InteractsWithRecord.php:125-131, the
 * page form's record) and the item in `$arguments` (forms/src/Components/Repeater.php, the item
 * actions are mounted with `['item' => $key]`).
 */
class IazThing extends Model
{
    protected $table = 'iaz_things';

    protected $guarded = [];

    public $timestamps = false;
}

final class IazLog
{
    /** @var list<string> */
    public static array $ran = [];
}

function iazAction(string $key): Action
{
    return Action::make(ucfirst($key))->key($key)->action(static function (array $arguments) use ($key): void {
        IazLog::$ran[] = $key.':'.$arguments['item'];
    });
}

class IazPage extends Page
{
    protected function content(): array
    {
        return [
            Form::make('/iaz/save')->record(IazThing::query()->find(1))->fill(['members' => [['email' => 'a@example.com'], ['email' => 'b@example.com']]])->schema([
                Repeater::make('members')->schema([TextInput::make('email')])->extraItemActions([
                    iazAction('gated')->authorize(static fn (array $arguments, ?IazThing $record): bool => $arguments['item'] !== '1' && $record?->getKey() === 1),
                    iazAction('ability')->authorize('iaz-send'),
                ]),
            ]),
        ];
    }
}

beforeEach(function (): void {
    IazLog::$ran = [];

    Schema::create('iaz_things', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
    });

    IazThing::insert([['id' => 1, 'title' => 'Apollo']]);

    Gate::define('iaz-send', static fn (?User $user, IazThing $thing): bool => $thing->getAttribute('title') === 'Apollo');

    Page::route('iaz', IazPage::class);
});

afterEach(fn () => Schema::dropIfExists('iaz_things'));

function iazCall(string $key, int $item): int
{
    return test()->post('/iaz/'.Page::CALL_SEGMENT.'/'.$key.'?item=1', [Page::REACTIVE_KEY => [
        Page::REACTIVE_FORM_KEY => '/iaz/save',
        'state' => ['members' => [['email' => 'a@example.com'], ['email' => 'b@example.com']]],
        Page::REACTIVE_CALL_KEY => ['field' => 'members', 'item' => $item],
    ]])->status();
}

it('runs an item action its authorize() allows for the item and the page form\'s record, and refuses the item it denies with 403', function (): void {
    expect(iazCall('gated', 0))->toBe(302)
        ->and(iazCall('gated', 1))->toBe(403)
        ->and(IazLog::$ran)->toBe(['gated:0']);
});

it('asks an item action\'s Gate ability with the page form\'s record', function (): void {
    expect(iazCall('ability', 0))->toBe(302);

    IazThing::query()->whereKey(1)->update(['title' => 'Gemini']);

    expect(iazCall('ability', 0))->toBe(403)
        ->and(IazLog::$ran)->toBe(['ability:0']);
});

it('draws an authorized item action and hides it on the item its authorize() denies', function (): void {
    $json = (string) json_encode($this->get('/iaz', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope'));

    expect($json)->toContain('"key":"gated"')
        ->toContain('"key":"ability"')
        ->toContain('"itemActions":{"gated":{"hidden":true}}');
});
