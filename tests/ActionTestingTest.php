<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Actions\SealedArguments;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Get;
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

class AtItem extends Model
{
    protected $table = 'at_items';

    protected $guarded = [];

    public $timestamps = false;
}

/** The shapes the plain page has no room for: a shared key, form state, arguments, an item action and a table in a row's modal. */
class AtDeepPage extends Page
{
    protected function content(): array
    {
        return [
            Action::make('Sync')->key('sync')->action(static function (): void {
                AtLog::$log[] = 'page sync';
            }),
            Action::make('Tag')->key('tag')->action(static function (array $arguments): void {
                AtLog::$log[] = ['tag', $arguments];
            }),
            Form::make('/at-deep/save')->schema([
                TextInput::make('title'),
                Section::make('Team')->headerActions([
                    Action::make('Echo')->key('echo')->action(static function (Get $get): void {
                        AtLog::$log[] = ['echo', $get('title')];
                    }),
                ])->schema([
                    Repeater::make('members')->schema([TextInput::make('email')])->extraItemActions([
                        Action::make('Send')->key('send')->action(static function (array $arguments, Get $get): void {
                            AtLog::$log[] = ['send', $arguments['item'], $get('title')];
                        }),
                    ]),
                ]),
            ]),
            Table::make('items')
                ->query(AtItem::query()->where('level', 0))
                ->columns([TextColumn::make('name')])
                ->headerActions([Action::make('Sync table')->key('sync')->action(static function (): void {
                    AtLog::$log[] = 'table sync';
                })])
                ->recordActions([
                    Action::make('Mark')->key('mark')->action(static function (AtItem $record, array $arguments): void {
                        AtLog::$log[] = ['mark', $record->getAttribute('name'), $arguments];
                    }),
                    Action::make('Open')->key('open')->action(static fn (): null => null)->modalContent([
                        Table::make('inner')
                            ->query(AtItem::query()->where('level', 1))
                            ->columns([TextColumn::make('name')])
                            ->recordActions([Action::make('Pick')->key('pick')->action(static function (AtItem $record): void {
                                AtLog::$log[] = ['pick', $record->getAttribute('name')];
                            })]),
                    ]),
                ])
                ->toolbarActions([BulkAction::make('Mark all')->key('mark-all')->action(static function ($records, array $arguments): void {
                    AtLog::$log[] = ['mark-all', $records->pluck('name')->all(), $arguments];
                })]),
        ];
    }
}

beforeEach(function (): void {
    Schema::create('at_items', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->unsignedTinyInteger('level');
    });
    AtItem::insert([['id' => 1, 'name' => 'a', 'level' => 0], ['id' => 2, 'name' => 'b', 'level' => 0], ['id' => 3, 'name' => 'a1', 'level' => 1]]);
    Route::middleware('web')->group(fn () => Page::route('at-deep', AtDeepPage::class));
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

it('reaches a table action that shares its key with a page action only when it says so', function (): void {
    $this->callAction('/at-deep', 'sync');
    $this->callAction('/at-deep', TestAction::make('sync')->table());
    $this->callAction('/at-deep', TestAction::make('sync')->table(sharesKey: true))->assertRedirect();

    expect(AtLog::$log)->toBe(['page sync', 'page sync', 'table sync']);
});

it('posts the page form\'s state, so a closure reading $get sees it', function (): void {
    $this->callAction('/at-deep', 'echo');
    $this->callAction('/at-deep', TestAction::make('echo')->fillForm(['title' => 'Launch'], '/at-deep/save'))->assertRedirect();

    expect(AtLog::$log)->toBe([['echo', null], ['echo', 'Launch']]);
});

it('calls a repeater item action with the item and the form\'s state', function (): void {
    $this->callAction('/at-deep', TestAction::make('send')->schemaComponent('members', 1)->fillForm(['title' => 'Launch', 'members' => [['email' => 'a@example.test'], ['email' => 'b@example.test']]], '/at-deep/save'))->assertRedirect();

    expect(AtLog::$log)->toBe([['send', '1', 'Launch']]);
});

it('calls an action inside a row modal\'s table with the outer rows on the way to it', function (): void {
    $this->callAction('/at-deep', TestAction::make('pick')->table(3)->outer([1]))->assertRedirect();
    $this->callAction('/at-deep', TestAction::make('pick')->table(3))->assertNotFound();

    expect(AtLog::$log)->toBe([['pick', 'a1']]);
});

it('hands the arguments a test passes to a page, a row and a bulk action, sealed as the page seals them', function (): void {
    $this->callAction('/at-deep?search=x', TestAction::make('tag')->arguments(['post' => 7]))->assertRedirect();
    $this->callAction('/at-deep', TestAction::make('mark')->table(2)->arguments(['post' => 8]))->assertRedirect();
    $this->callAction('/at-deep', TestAction::make('mark-all')->bulk([1, 2])->arguments(['post' => 9]))->assertRedirect();

    expect(AtLog::$log)->toBe([['tag', ['post' => 7]], ['mark', 'b', ['post' => 8]], ['mark-all', ['a', 'b'], ['post' => 9]]]);
});

it('refuses arguments that were not sealed for the call', function (): void {
    $this->post('/at-deep/'.Page::CALL_SEGMENT.'/tag', [SealedArguments::REQUEST_KEY => SealedArguments::seal('post /elsewhere', ['post' => 7], 'tag')])->assertSessionHasErrors(SealedArguments::REQUEST_KEY);

    expect(AtLog::$log)->toBe([]);
});
