<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Testing\CallsActions;
use Oriel\Oriel\Testing\TestAction;
use PHPUnit\Framework\AssertionFailedError;

/*
 * The write side of the test helpers (ADR-0176): callAction() builds the request the renderer
 * sends to a page's call route, so a test proves the real route without naming it, and
 * assertNotified() reads the notification the response or the session carries.
 */

uses(CallsActions::class);

final class AtLog
{
    /** @var list<mixed> */
    public static array $log = [];
}

class AtPage extends Page
{
    protected function content(): array
    {
        return [
            Action::make('Publish')->key('publish')
                ->action(static function (): void {
                    AtLog::$log[] = 'publish';
                    Notification::make()->title('Published')->success()->send();
                }),
            Action::make('Rename')->key('rename')
                ->schema([TextInput::make('title')->required()->maxLength(5)])
                ->action(static function (array $data): void {
                    AtLog::$log[] = $data;
                }),
            Region::make('aside'),
            Table::make('trees')
                ->records([['_key' => 'a', 'name' => 'Alder'], ['_key' => 'b', 'name' => 'Birch']])
                ->columns([TextColumn::make('name')])
                ->recordActions([
                    Action::make('Fell')->key('fell')
                        ->action(static function (array $record): void {
                            AtLog::$log[] = $record['name'];
                        })
                        ->successNotificationTitle('Felled'),
                ])
                ->toolbarActions([
                    BulkAction::make('Fell all')->key('fell-all')
                        ->action(static function ($records): void {
                            AtLog::$log[] = $records->pluck('name')->all();
                        }),
                ]),
        ];
    }

    protected function regions(): array
    {
        return [
            'aside' => static fn (): array => [
                Action::make('Archive')->key('archive')->action(static function (): void {
                    AtLog::$log[] = 'archive';
                }),
            ],
        ];
    }
}

beforeEach(function (): void {
    AtLog::$log = [];
    Route::middleware('web')->group(fn () => Page::route('at', AtPage::class));
});

it('calls a page action by its key', function (): void {
    $this->callAction('/at', 'publish')->assertRedirect();

    expect(AtLog::$log)->toBe(['publish']);
});

it('calls a row action with the record or its key', function (): void {
    $this->callAction('/at', TestAction::make('fell')->table(['_key' => 'b']))->assertRedirect();
    $this->callAction('/at', TestAction::make('fell')->table('a'))->assertRedirect();

    expect(AtLog::$log)->toBe(['Birch', 'Alder']);
});

it('calls a bulk action over the given records', function (): void {
    $this->callAction('/at', TestAction::make('fell-all')->bulk(['a', 'b']))->assertRedirect();

    expect(AtLog::$log)->toBe([['Alder', 'Birch']]);
});

it('calls an action drawn in a region', function (): void {
    $this->callAction('/at', TestAction::make('archive')->region('aside'))->assertRedirect();

    expect(AtLog::$log)->toBe(['archive']);
});

it('posts the modal form data, and the form validates it', function (): void {
    $this->callAction('/at', 'rename', data: ['title' => 'Plane'])->assertRedirect();
    $this->callAction('/at', 'rename', data: ['title' => 'Too long a title'])->assertSessionHasErrors('title');

    expect(AtLog::$log)->toBe([['title' => 'Plane']]);
});

it('carries the page url\'s query string and answers 404 for an action the page does not have', function (): void {
    $this->callAction('/at?search=x', 'nothing')->assertNotFound();
    $this->callAction('/at', TestAction::make('fell')->table('zzz'))->assertNotFound();
});

it('asserts a notification the action sent, by any, title or instance', function (): void {
    $response = $this->callAction('/at', 'publish');

    $response->assertNotified()
        ->assertNotified('Published')
        ->assertNotified(Notification::make()->title('Published')->success())
        ->assertNotNotified('Something else')
        ->assertNotNotified(Notification::make()->title('Published')->danger());
});

it('reads a success notification title the action config sends', function (): void {
    $this->callAction('/at', TestAction::make('fell')->table('a'))->assertNotified('Felled');
});

it('asserts no notification when none was sent', function (): void {
    $this->callAction('/at', TestAction::make('archive')->region('aside'))->assertNotNotified();
});

it('fails assertNotified with no notification, a wrong title or a different instance', function (): void {
    $silent = $this->callAction('/at', TestAction::make('archive')->region('aside'));

    expect(fn () => $silent->assertNotified())->toThrow(AssertionFailedError::class);

    $loud = $this->callAction('/at', 'publish');

    expect(fn () => $loud->assertNotified('Nope'))->toThrow(AssertionFailedError::class)
        ->and(fn () => $loud->assertNotNotified())->toThrow(AssertionFailedError::class)
        ->and(fn () => $loud->assertNotified(Notification::make()->title('Published')->danger()))->toThrow(AssertionFailedError::class);
});

it('reads the notifications of an Inertia page response from its props', function (): void {
    Route::middleware('web')->get('/at-flash', function () {
        Notification::make()->title('Seen')->send();

        return inertia('Anything');
    });

    $this->get('/at-flash', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertNotified('Seen');
});
