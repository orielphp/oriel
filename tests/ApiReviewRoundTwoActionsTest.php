<?php

declare(strict_types=1);

use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Table;

/*
 * The actions and notifications slice of the 2026-10-20 API review round 2: D11, D15, D16.
 */

/**
 * @param  list<Action|ActionGroup>  $recordActions
 * @return array<string, mixed>
 */
function r2aRows(array $recordActions): array
{
    /** @var array<string, mixed> $props */
    $props = Table::make('tickets')
        ->columns([TextColumn::make('title')])
        ->recordActions($recordActions)
        ->records([
            ['_key' => '1', 'title' => 'Open one', 'status' => 'open'],
            ['_key' => '2', 'title' => 'Closed one', 'status' => 'closed'],
        ])
        ->toNode()['props'];

    return $props;
}

function r2aClose(string|Closure $label = 'Close ticket'): Action
{
    return Action::make()->label($label)->url('/tickets/{key}/close')->visible(fn (array $record): bool => $record['status'] === 'open');
}

it('derives a row action\'s key from its literal label and hides it by that key', function (): void {
    $props = r2aRows([r2aClose()]);

    expect($props['recordActions'][0]['key'])->toBe('close-ticket')
        ->and($props['rows'][0])->not->toHaveKey('_hiddenActions')
        ->and($props['rows'][1]['_hiddenActions'])->toBe(['close-ticket']);
});

it('derives a group\'s key from its label when a member varies by record', function (): void {
    $props = r2aRows([ActionGroup::make([r2aClose()])->label('More')]);

    expect($props['recordActions'][0]['key'])->toBe('more')
        ->and($props['rows'][1]['_hiddenActions'])->toBe(['more']);
});

it('keeps an explicit key over the derived one', function (): void {
    expect(r2aRows([r2aClose()->key('shut')])['rows'][1]['_hiddenActions'])->toBe(['shut']);
});

it('derives no key from a Closure label, so the row action is still refused', function (): void {
    expect(fn () => r2aRows([r2aClose(fn (): string => 'Close ticket')]))->toThrow(
        InvalidArgumentException::class,
        'A row action that varies by record must carry key(), because a row names the actions it hides rather than changing the action itself. Give the action a key() or a literal label to derive one from.',
    );
});

it('refuses two derived keys that collide, and a derived key that collides with an explicit one', function (): void {
    expect(fn () => r2aRows([r2aClose(), r2aClose()]))->toThrow(InvalidArgumentException::class, 'Two row actions share the key "close-ticket"')
        ->and(fn () => r2aRows([Action::make('Other')->key('close-ticket')->url('/x/{key}'), r2aClose()]))->toThrow(InvalidArgumentException::class, 'Two row actions share the key "close-ticket"');
});

it('derives the key a re-evaluation or a nested action names a modal by, and stamps it on the node', function (): void {
    $action = Action::make('Estimate delivery')->action('/estimate');

    expect($action->requireReactiveScopeKey())->toBe('estimate-delivery')
        ->and($action->requireParentScopeKey())->toBe('estimate-delivery')
        ->and($action->toNode()['key'])->toBe('estimate-delivery')
        ->and(Action::make('Estimate delivery')->key('estimate')->requireReactiveScopeKey())->toBe('estimate')
        ->and(fn () => Action::make()->label(fn (): string => 'Estimate')->action('/estimate')->requireReactiveScopeKey())
        ->toThrow(LogicException::class, 'The action "action" opens a modal whose schema reads state (a live() field, a hook, or a closure asking for $get or $set), and it has no key().');
});

it('sends a toast with a body and no title, and stores it so, beside a titled one', function (): void {
    $untitled = Notification::make()->body('Only the body')->info();

    expect($untitled->toArray())->not->toHaveKey('title')
        ->and($untitled->toArray()['body'])->toBe('Only the body')
        ->and($untitled->getDatabaseMessage())->not->toHaveKey('title')
        ->and(Notification::make()->title('Saved')->toArray()['title'])->toBe('Saved')
        ->and(Notification::make()->title('Saved')->title(null)->toArray())->not->toHaveKey('title');
});

it('draws a toast\'s downloads as link actions opening in a new tab, after its own actions, and stores them as data', function (): void {
    $notification = Notification::make()->title('Export ready')
        ->actions([Action::make('View exports')->url('/exports')])
        ->downloads([['label' => 'Download .csv', 'url' => '/exports/1.csv']]);

    $toast = $notification->toArray();

    expect($toast)->not->toHaveKey('downloads')
        ->and(array_column(array_column($toast['actions'], 'props'), 'label'))->toBe(['View exports', 'Download .csv'])
        ->and($toast['actions'][1]['props'])->toMatchArray(['url' => '/exports/1.csv', 'urlInNewTab' => true, 'variant' => 'link']);

    $stored = Notification::make()->title('Export ready')->downloads([['label' => 'Download .csv', 'url' => '/exports/1.csv']])->getDatabaseMessage();

    expect($stored['downloads'])->toBe([['label' => 'Download .csv', 'url' => '/exports/1.csv']])
        ->and($stored)->not->toHaveKey('actions');
});

it('refuses a toast whose actions and downloads together pass the action limit, and stores the same downloads', function (): void {
    $downloads = [['label' => 'CSV', 'url' => '/e.csv'], ['label' => 'XLSX', 'url' => '/e.xlsx']];

    expect(fn () => Notification::make()->title('Export ready')->actions([Action::make('View')->url('/v')])->downloads($downloads)->send())
        ->toThrow(InvalidArgumentException::class, 'A toast carries at most 2 actions, and its downloads count as actions: 1 actions and 2 downloads given.')
        ->and(count(Notification::make()->title('Export ready')->downloads($downloads)->toArray()['actions']))->toBe(2)
        ->and(Notification::make()->title('Export ready')->downloads([...$downloads, ['label' => 'JSON', 'url' => '/e.json']])->getDatabaseMessage()['downloads'])->toHaveCount(3);
});
