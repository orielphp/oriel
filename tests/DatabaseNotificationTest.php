<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Notifications\DatabaseNotification as StoredNotification;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Oriel\Oriel\Notifications\DatabaseNotification;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Components\Action;

/**
 * A notification is not a node and never appears inside an Envelope, so the protocol schema
 * cannot validate it and the wire contract is held by these payload tests.
 *
 * The round trip runs against a real `notifications` table on in-memory sqlite, because the
 * claim is that the array survives Laravel's own channel and its `data` cast unchanged.
 */
class NotifiableRecipient extends Model
{
    use Notifiable;

    protected $table = 'notifiable_recipients';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('notifiable_recipients', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    // Laravel's own stub, verbatim: uuid id primary, string type, morphs
    // notifiable, text data, nullable read_at, timestamps. Oriel ships no
    // migration for it (see the assertion at the foot of this file); this is the
    // table `php artisan make:notifications-table` writes, reproduced here only
    // so the round trip has somewhere to land.
    Schema::create('notifications', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('type');
        $table->morphs('notifiable');
        $table->text('data');
        $table->timestamp('read_at')->nullable();
        $table->timestamps();
    });
});

afterEach(function () {
    Schema::dropIfExists('notifications');
    Schema::dropIfExists('notifiable_recipients');
});

it('stores the toast payload with the id dropped, the duration forced, and the format stamped', function () {
    $payload = Notification::make('chosen-id')
        ->title('Backup finished')
        ->body('42 files archived.')
        ->success()
        ->duration(3000)
        ->icon('circle-check')
        ->iconColor('info')
        ->getDatabaseMessage();

    expect($payload)->toBe([
        'title' => 'Backup finished',
        'body' => '42 files archived.',
        'status' => 'success',
        'icon' => 'circle-check',
        'iconColor' => 'info',
        // Forced over the author's 3000: a stored notification has no auto-dismissal, as in v5's
        // getDatabaseMessage.
        'duration' => Notification::PERSISTENT,
        'format' => 'oriel',
    ]);
});

it('omits every unset field, exactly as the toast payload does', function () {
    expect(Notification::make()->title('Saved')->getDatabaseMessage())
        ->toBe(['title' => 'Saved', 'duration' => 'persistent', 'format' => 'oriel']);
});

it('keeps the stored key order stable whether or not the author set a duration', function () {
    // duration is removed and re-appended rather than overwritten in place, so
    // a reader diffing two payloads is not reading a difference that is only
    // about which setters were called.
    $withDuration = Notification::make()->title('Saved')->duration(3000)->getDatabaseMessage();
    $withPersistent = Notification::make()->title('Saved')->persistent()->getDatabaseMessage();
    $without = Notification::make()->title('Saved')->getDatabaseMessage();

    expect(array_keys($withDuration))->toBe(array_keys($without))
        ->and(array_keys($withPersistent))->toBe(array_keys($without));
});

it('never stores an id, however the author supplied one', function () {
    // The row's uuid is the id (Laravel generates it on the notification object
    // at send time), so a second one inside data would be two answers to one
    // question.
    expect(Notification::make('chosen-id')->title('Saved')->getDatabaseMessage())->not->toHaveKey('id')
        ->and(Notification::make()->title('Saved')->getDatabaseMessage())->not->toHaveKey('id');
});

it('leaves the toast payload alone, so the same notification can still be flashed', function () {
    $notification = Notification::make('chosen-id')->title('Saved')->duration(3000);

    $notification->getDatabaseMessage();

    expect($notification->toArray())
        ->toBe(['id' => 'chosen-id', 'title' => 'Saved', 'duration' => 3000]);
});

it('stores a url action and v5\'s close, markAsRead and markAsUnread flags as the panel draws them', function () {
    $message = Notification::make()
        ->title('New order')
        ->actions([
            Action::make('View')->url('/shop/orders/1')->markAsRead(),
            Action::make('Hide')->close(),
        ])
        ->getDatabaseMessage();

    expect($message['actions'])->toBe([
        ['type' => 'action', 'props' => ['label' => 'View', 'url' => '/shop/orders/1', 'markAsRead' => true, 'variant' => 'link']],
        ['type' => 'action', 'props' => ['label' => 'Hide', 'close' => true, 'variant' => 'link']],
    ])->and(Action::make('Unread')->markAsUnread()->toNotificationNode()['props'])->toMatchArray(['markAsUnread' => true]);
});

it('refuses a stored action that posts, confirms or opens a modal, since the panel draws it on any page', function (Action $action) {
    $notification = Notification::make()->title('Deleted')->actions([$action]);

    expect(fn () => $notification->getDatabaseMessage())
        ->toThrow(InvalidArgumentException::class, 'A stored notification action')
        ->and(fn () => $notification->sendToDatabase(NotifiableRecipient::create(['name' => 'Ada'])))
        ->toThrow(InvalidArgumentException::class, 'A stored notification action');
})->with([
    'posts' => fn () => Action::make('Undo')->action('/undo'),
    'confirms' => fn () => Action::make('View')->url('/x')->requiresConfirmation(),
]);

it('stores v5\'s dispatch() as a browser event and postToUrl() as a post to its same origin url', function () {
    $message = Notification::make()
        ->title('Export ready')
        ->actions([
            Action::make('Show')->dispatch('export-ready', ['id' => 7])->markAsRead(),
            Action::make('Retry')->url('/exports/7/retry')->postToUrl(),
        ])
        ->getDatabaseMessage();

    expect($message['actions'])->toBe([
        ['type' => 'action', 'props' => ['label' => 'Show', 'event' => 'export-ready', 'eventData' => ['id' => 7], 'markAsRead' => true, 'variant' => 'link']],
        ['type' => 'action', 'props' => ['label' => 'Retry', 'url' => '/exports/7/retry', 'postToUrl' => true, 'variant' => 'link']],
    ])->and(Action::make('Ping')->dispatch('ping')->toNotificationNode()['props'])->toBe(['label' => 'Ping', 'event' => 'ping', 'variant' => 'link'])
        ->and(Notification::make()->title('x')->actions([Action::make('Retry')->url(url('/exports/7'))->postToUrl()])->getDatabaseMessage()['actions'][0]['props']['url'])->toBe(url('/exports/7'));
});

it('refuses a stored post to another origin, a scheme, a bent path, a new tab or no url', function (Action $action) {
    expect(fn () => Notification::make()->title('x')->actions([$action])->getDatabaseMessage())
        ->toThrow(InvalidArgumentException::class, 'needs a url() on this application\'s own origin');
})->with([
    'another origin' => fn () => Action::make('Go')->url('https://evil.example/x')->postToUrl(),
    'protocol relative' => fn () => Action::make('Go')->url('//evil.example/x')->postToUrl(),
    'backslash' => fn () => Action::make('Go')->url('/\\evil.example/x')->postToUrl(),
    'tab' => fn () => Action::make('Go')->url("/\t/evil.example/x")->postToUrl(),
    'javascript' => fn () => Action::make('Go')->url('javascript:alert(1)')->postToUrl(),
    'new tab' => fn () => Action::make('Go')->url('/x')->openUrlInNewTab()->postToUrl(),
    'no url' => fn () => Action::make('Go')->postToUrl(),
]);

it('refuses an event name that could shadow a native one, as Effect::event() does', function () {
    expect(fn () => Action::make('Go')->dispatch('1 click'))->toThrow(InvalidArgumentException::class, 'must start with a letter');
});

it('draws v5\'s dispatch() and postToUrl() on a toast, as v5\'s toast renders the action, and refuses both on a page, where nothing runs them', function () {
    expect(Notification::make()->title('Saved')->actions([
        Action::make('Show')->dispatch('shown', ['id' => 7]),
        Action::make('Retry')->url('/exports/7/retry')->postToUrl(),
    ])->toArray()['actions'])->toBe([
        ['type' => 'action', 'props' => ['label' => 'Show', 'event' => 'shown', 'eventData' => ['id' => 7], 'variant' => 'link']],
        ['type' => 'action', 'props' => ['label' => 'Retry', 'url' => '/exports/7/retry', 'postToUrl' => true, 'variant' => 'link']],
    ])
        ->and(fn () => Action::make('Show')->dispatch('shown')->toNode())->toThrow(InvalidArgumentException::class, 'which only a notification runs')
        ->and(fn () => Action::make('Go')->url('/x')->postToUrl()->toNode())->toThrow(InvalidArgumentException::class, 'which only a notification runs');
});

it('refuses a toast\'s post to another origin, a scheme, a bent path, a new tab or no url, as a stored one\'s', function (Action $action) {
    expect(fn () => Notification::make()->title('x')->actions([$action])->toArray())
        ->toThrow(InvalidArgumentException::class, 'needs a url() on this application\'s own origin');
})->with([
    'another origin' => fn () => Action::make('Go')->url('https://evil.example/x')->postToUrl(),
    'protocol relative' => fn () => Action::make('Go')->url('//evil.example/x')->postToUrl(),
    'backslash' => fn () => Action::make('Go')->url('/\\evil.example/x')->postToUrl(),
    'javascript' => fn () => Action::make('Go')->url('javascript:alert(1)')->postToUrl(),
    'new tab' => fn () => Action::make('Go')->url('/x')->openUrlInNewTab()->postToUrl(),
    'no url' => fn () => Action::make('Go')->postToUrl(),
]);

it('refuses markAsRead() and markAsUnread() on a toast, which has no read state', function () {
    expect(fn () => Notification::make()->title('Saved')->actions([Action::make('Read')->markAsRead()])->toArray())
        ->toThrow(InvalidArgumentException::class, 'only a stored notification');
});

it('wraps the payload in a Laravel notification bound to the database channel', function () {
    $notification = Notification::make()->title('Saved')->toDatabase();

    expect($notification)->toBeInstanceOf(DatabaseNotification::class)
        ->and($notification->via(null))->toBe(['database'])
        ->and($notification->toDatabase(null))->toBe($notification->payload);
});

it('sends to a single notifiable and round-trips the payload through the data cast', function () {
    $recipient = NotifiableRecipient::create(['name' => 'Ada']);

    Notification::make()->title('Backup finished')->success()->sendToDatabase($recipient);

    $row = StoredNotification::query()->sole();

    expect($row->notifiable_type)->toBe(NotifiableRecipient::class)
        ->and((int) $row->notifiable_id)->toBe($recipient->id)
        // DatabaseChannel::buildPayload() falls back to get_class($notification)
        // for the type column, since Oriel declares no databaseType().
        ->and($row->type)->toBe(DatabaseNotification::class)
        ->and($row->read_at)->toBeNull()
        // data is cast to array by Laravel's own model, so the payload comes
        // back as the array that went in, not as a JSON string.
        ->and($row->data)->toBe([
            'title' => 'Backup finished',
            'status' => 'success',
            'duration' => 'persistent',
            'format' => 'oriel',
        ]);
});

it('takes the uuid Laravel stamped on the notification as the row key', function () {
    $recipient = NotifiableRecipient::create(['name' => 'Ada']);

    Notification::make()->title('Saved')->sendToDatabase($recipient);

    $row = StoredNotification::query()->sole();

    expect($row->getKey())->toBeString()
        ->and(Str::isUuid($row->getKey()))->toBeTrue();
});

it('sends to an array and to a collection of notifiables alike', function () {
    $ada = NotifiableRecipient::create(['name' => 'Ada']);
    $grace = NotifiableRecipient::create(['name' => 'Grace']);

    Notification::make()->title('Array')->sendToDatabase([$ada, $grace]);
    Notification::make()->title('Collection')->sendToDatabase(NotifiableRecipient::query()->get());

    expect(StoredNotification::query()->count())->toBe(4)
        ->and($ada->notifications()->count())->toBe(2)
        ->and($grace->notifications()->count())->toBe(2);
});

it('returns itself, so a send can be chained the way a flashed one can', function () {
    $notification = Notification::make()->title('Saved');

    expect($notification->sendToDatabase(NotifiableRecipient::create(['name' => 'Ada'])))->toBe($notification);
});

it('leaves the notifications table entirely to Laravel', function () {
    // No migration ships from Oriel: duplicating a table Oriel does not own would be a second
    // source of truth. Asserted, since a helpful migration added later would stay silent until two
    // apps disagreed about the schema.
    $migrations = glob(__DIR__.'/../database/migrations/*.php') ?: [];

    expect($migrations)->toBe([]);

    // glob() does not recurse, so the source sweep walks the tree properly:
    // a migration smuggled in as a plain class would pass a shallow check.
    $sources = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../src'));

    foreach ($sources as $source) {
        if ($source->isFile() && $source->getExtension() === 'php') {
            expect(file_get_contents($source->getPathname()))->not->toContain("Schema::create('notifications'");
        }
    }
});
