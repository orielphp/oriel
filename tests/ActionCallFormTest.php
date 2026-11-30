<?php

declare(strict_types=1);

use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Actions;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Utilities\Get;

/*
 * A page form's component actions run on the page's call route (ADR-0170 amendment of
 * 2026-11-30): a section's header and footer actions, an Actions component and a field's affix or
 * hint action holding a plain closure. v5 finds such an action again by its schema component's key
 * (InteractsWithActions::resolveAction() through the schema's getAction()); Oriel finds it by key in
 * the page's own definition, asks every component around it visible as the server can ask it (a
 * condition reading `$get` is the reader's UI logic), and lends it the form's record.
 */
class AcfThing extends Model
{
    protected $table = 'acf_things';

    protected $guarded = [];

    public $timestamps = false;
}

final class AcfLog
{
    /** @var list<mixed> */
    public static array $log = [];
}

function acfAction(string $key): Action
{
    return Action::make(ucfirst($key))->key($key)->action(static function (?Model $record) use ($key): void {
        AcfLog::$log[] = [$key, $record?->getKey()];
    });
}

class AcfPage extends Page
{
    protected function content(): array
    {
        return [
            Form::make('/acf/save')->record(AcfThing::query()->find(1))->schema([
                Section::make('Main')
                    ->headerActions([acfAction('wipe')])
                    ->footerActions([acfAction('stamp')])
                    ->schema([
                        TextInput::make('name')->suffixAction(acfAction('copy'))->hintAction(acfAction('explain')),
                        Actions::make([acfAction('inline')]),
                        // Resolved first by the call walk, before the form lends its record, then again under it.
                        TextInput::make('code')->suffixAction(static fn (?Model $record): ?Action => $record === null ? null : acfAction('recorded')),
                    ]),
                Section::make('Gone')->hidden()->headerActions([acfAction('gone')])->schema([TextInput::make('other')]),
                Section::make('Typed')->hidden(static fn (AcfThing $record): bool => $record->name === 'Apollo')->headerActions([acfAction('typed')])->schema([TextInput::make('third')]),
                Section::make('Stateful')->hidden(static fn (Get $get): bool => $get('name') === 'x')->headerActions([acfAction('stateful')])->schema([TextInput::make('fifth')]),
                Section::make('Shut')->headerActions([acfAction('off')->disabled()])->schema([TextInput::make('fourth')]),
            ]),
        ];
    }
}

class AcfDenyingPage extends Page
{
    public function getDefaultActionAuthorizationResponse(Action $action): ?Response
    {
        return Response::deny('No.');
    }

    protected function content(): array
    {
        return [
            Form::make('/acf-deny/save')->record(AcfThing::query()->find(1))->schema([
                Section::make('Main')->headerActions([DeleteAction::make()])->schema([TextInput::make('name')]),
            ]),
        ];
    }
}

beforeEach(function (): void {
    AcfLog::$log = [];

    Schema::create('acf_things', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    AcfThing::insert([['id' => 1, 'name' => 'Apollo']]);

    Page::route('acf', AcfPage::class);
});

afterEach(function (): void {
    Schema::dropIfExists('acf_things');
});

it('draws a page form\'s component actions posting to the page\'s call route', function (): void {
    $this->withoutExceptionHandling();

    $envelope = json_encode($this->get('/acf', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope'));

    foreach (['wipe', 'stamp', 'copy', 'explain', 'inline', 'recorded'] as $key) {
        expect($envelope)->toContain('"action":"\/acf\/_oriel\/call\/'.$key.'"');
    }
});

it('runs a section\'s header and footer action, an Actions component\'s and a field\'s affix and hint action with the form\'s record', function (string $key): void {
    $this->post('/acf/_oriel/call/'.$key)->assertRedirect();

    expect(AcfLog::$log)->toBe([[$key, 1]]);
})->with(['wipe', 'stamp', 'copy', 'explain', 'inline', 'stateful', 'recorded']);

it('answers 404 and runs nothing for an action of a hidden or disabled component, or a record the form refuses', function (string $key): void {
    $this->post('/acf/_oriel/call/'.$key)->assertNotFound();

    expect(AcfLog::$log)->toBe([]);
})->with(['gone', 'typed', 'off', 'missing']);

it('asks the page\'s default authorization of a preset in a page form, refusing its call with 403', function (): void {
    Page::route('acf-deny', AcfDenyingPage::class);

    $this->post('/acf-deny/_oriel/call/delete')->assertForbidden();

    expect(AcfThing::query()->count())->toBe(1);
});
