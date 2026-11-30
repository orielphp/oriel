<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Actions\SealedArguments;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;

/*
 * v5's `url(string|Closure)->postToUrl()` (actions/src/Concerns/CanOpenUrl.php): the click posts to
 * the url with the reader's CSRF token instead of navigating. Oriel draws it as its route form
 * (`action`, POST), so a confirmation and a modal form post there as `action('/url')` does, and a
 * url closure reading `$record` resolves per row onto the row's `_actionProps`. Every `action()`
 * closure is v5's handler (ADR-0170 amendment of 2026-11-30, "One meaning, as Filament").
 */
class PostToUrlThing extends Model
{
    protected $table = 'post_to_url_things';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('post_to_url_things', function (Blueprint $table): void {
        $table->id();
        $table->string('slug');
    });

    PostToUrlThing::insert([['slug' => 'alpha'], ['slug' => 'beta']]);
});

afterEach(function (): void {
    Schema::dropIfExists('post_to_url_things');
});

/** @param  list<Action|ActionGroup>  $actions */
function postToUrlTable(array $actions, array $toolbar = []): Table
{
    return Table::make('things')->query(PostToUrlThing::query()->orderBy('id'))->columns([TextColumn::make('slug')])
        ->recordActions($actions)->toolbarActions($toolbar);
}

it('posts a row action to the url its closure resolves for each row', function (): void {
    $node = postToUrlTable([
        Action::make('Archive')->url(fn (PostToUrlThing $record): string => '/things/'.$record->slug.'/archive')->postToUrl(),
    ])->toNode();

    $props = $node['props']['recordActions'][0]['props'];

    expect($props)->not->toHaveKey('url')->not->toHaveKey('action')->not->toHaveKey('method')
        ->and($node['props']['rows'][0])->not->toHaveKey('_actionUrls')
        ->and($node['props']['rows'][0]['_actionProps']['archive']['action'])->toBe('/things/alpha/archive')
        ->and($node['props']['rows'][1]['_actionProps']['archive']['action'])->toBe('/things/beta/archive');
});

it('posts to a {key} template, inside a group, and from a modal footer as action(\'/url\') does', function (): void {
    $node = postToUrlTable([
        Action::make('Ping')->url('/things/{key}/ping')->postToUrl(),
        ActionGroup::make([Action::make('Star')->postToUrl()->url(fn (PostToUrlThing $record): string => '/stars/'.$record->slug)]),
        Action::make('Notes')->url('/things/{key}/notes')->postToUrl()->schema([TextInput::make('note')])
            ->extraModalFooterActions([Action::make('Draft')->url('/things/{key}/draft')->postToUrl()]),
    ])->toNode();

    $actions = $node['props']['recordActions'];

    expect($actions[0]['props']['action'])->toBe('/things/{key}/ping')
        ->and($actions[0]['props'])->not->toHaveKey('url')
        ->and($node['props']['rows'][1]['_actionProps']['star']['action'])->toBe('/stars/beta')
        ->and($actions[2]['props']['action'])->toBe('/things/{key}/notes')
        ->and($actions[2]['children'][0]['type'])->toBe('text-input')
        ->and($actions[2]['slots']['modal-footer-actions'][0]['props']['action'])->toBe('/things/{key}/draft');
});

class PostToUrlFooterPage extends Page
{
    protected function content(): array
    {
        return [postToUrlTable([
            Action::make('Notes')->key('notes')->url('/things/{key}/notes')->postToUrl()->schema([TextInput::make('note')])
                ->extraModalFooterActions([Action::make('Draft')->key('draft')->url(fn (PostToUrlThing $record): string => '/things/'.$record->slug.'/draft')->postToUrl()]),
            Action::make('Erase')->key('erase')->url('/things/{key}/erase')->postToUrl()->requiresConfirmation()
                ->extraModalFooterActions([Action::make('Keep')->key('keep')->url(fn (PostToUrlThing $record): string => '/things/'.$record->slug.'/keep')->postToUrl()]),
        ])];
    }
}

it('posts a row modal\'s footer action to the url its closure resolves for the row the modal opens on', function (string $owner, string $footer): void {
    Page::route('ptu-footer', PostToUrlFooterPage::class);
    $beta = PostToUrlThing::query()->where('slug', 'beta')->firstOrFail();

    $answer = $this->post('/ptu-footer/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => $owner, Page::REACTIVE_RECORD_KEY => (string) $beta->getKey()]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect($answer['slots']['modal-footer-actions'][0]['props']['action'])->toBe('/things/beta/'.$footer);
})->with([['notes', 'draft'], ['erase', 'keep']]);

it('posts a confirmation, a bulk action and a page action to their url', function (): void {
    $node = postToUrlTable(
        [Action::make('Purge')->requiresConfirmation()->url('/things/{key}/purge')->postToUrl()],
        [BulkAction::make('Close')->url('/things/close')->postToUrl()],
    )->toNode();
    $page = Action::make('Rebuild')->url(fn (): string => '/rebuild')->postToUrl()->toNode();

    expect($node['props']['recordActions'][0]['props']['action'])->toBe('/things/{key}/purge')
        ->and($node['props']['recordActions'][0]['props']['confirm'])->toBeTrue()
        ->and($node['props']['toolbarActions'][0]['props']['action'])->toBe('/things/close')
        ->and($page['props'])->toMatchArray(['action' => '/rebuild'])->not->toHaveKey('url');
});

it('refuses a postToUrl() url on another origin, in a new tab or with another verb', function (): void {
    expect(fn () => Action::make('Go')->url('https://elsewhere.example/x')->postToUrl()->toNode())->toThrow(InvalidArgumentException::class, 'own origin')
        ->and(fn () => postToUrlTable([Action::make('Go')->url(fn (PostToUrlThing $record): string => '//elsewhere.example/'.$record->slug)->postToUrl()])->toNode())->toThrow(InvalidArgumentException::class, 'own origin')
        ->and(fn () => Action::make('Go')->url('/x')->openUrlInNewTab()->postToUrl()->toNode())->toThrow(InvalidArgumentException::class, 'same tab')
        ->and(fn () => Action::make('Go')->url('/x')->postToUrl()->method('delete'))->toThrow(InvalidArgumentException::class, 'postToUrl()');
});

it('runs every action() closure as the handler, a string return included', function (): void {
    $action = Action::make('Go')->action(fn (): string => '/go');

    expect($action->hasCallback())->toBeTrue()->and($action->postsToRoute())->toBeFalse();
});

it('seals a per row postToUrl() action\'s arguments to each row\'s own url, opened by the handler holding that row', function (): void {
    $make = fn (): Action => Action::make('Archive')->url(fn (PostToUrlThing $record): string => '/things/'.$record->slug.'/archive')->postToUrl()->arguments(['reason' => 'tidy']);
    $node = postToUrlTable([$make()])->toNode();

    $beta = $node['props']['rows'][1]['_actionProps']['archive'];
    $alpha = $node['props']['rows'][0]['_actionProps']['archive'];
    $request = fn (string $seal): Request => Request::create('/things/beta/archive', 'POST', [SealedArguments::REQUEST_KEY => $seal]);

    expect($beta['arguments'])->toBeString()
        ->and($make()->record(PostToUrlThing::query()->where('slug', 'beta')->firstOrFail())->argumentsFromRequest($request($beta['arguments'])))->toBe(['reason' => 'tidy'])
        // Another row's seal names another url.
        ->and(fn () => $make()->record(PostToUrlThing::query()->where('slug', 'beta')->firstOrFail())->argumentsFromRequest($request($alpha['arguments'])))->toThrow(ValidationException::class)
        // The table's own action, marked per row, opens them once it holds the row.
        ->and(postToUrlTable([$make()])->findRecordAction('archive')?->record(PostToUrlThing::query()->where('slug', 'beta')->firstOrFail())->argumentsFromRequest($request($beta['arguments'])))->toBe(['reason' => 'tidy']);
});
