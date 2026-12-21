<?php

declare(strict_types=1);

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Notifications\Broadcasting;
use Oriel\Oriel\Notifications\BroadcastNotification;
use Oriel\Oriel\Notifications\DatabaseNotifications;
use Oriel\Oriel\Notifications\Events\DatabaseNotificationsSent;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Components\Action;

/*
 * v5's `broadcast()` and `sendToDatabase(..., isEventDispatched: true)` over Laravel's own broadcast
 * channel and one payload free event. Oriel opens no socket and registers no channel: what is
 * proven here is what is broadcast, on which channel, and what the shell is told to listen to.
 */

class BnUser extends User
{
    use Notifiable;

    protected $table = 'bn_users';

    protected $guarded = [];

    public $timestamps = false;
}

class BnCustomChannelUser extends BnUser
{
    public function receivesBroadcastNotificationsOn(): string
    {
        return 'users.'.$this->getKey();
    }
}

beforeEach(function (): void {
    Schema::create('bn_users', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('notifications', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('type');
        $table->morphs('notifiable');
        $table->text('data');
        $table->timestamp('read_at')->nullable();
        $table->timestamps();
    });

    $this->ada = BnUser::create(['name' => 'Ada']);
    $this->grace = BnUser::create(['name' => 'Grace']);
});

afterEach(function (): void {
    Schema::dropIfExists('notifications');
    Schema::dropIfExists('bn_users');
});

/** The events Laravel's broadcast channel built, which is what a broadcaster would receive. */
function bnBroadcasts(): Collection
{
    return Event::dispatched(BroadcastNotificationCreated::class)->map(static fn (array $call): BroadcastNotificationCreated => $call[0]);
}

it('broadcasts the toast array to the recipient\'s private channel and nothing else', function (): void {
    Event::fake([BroadcastNotificationCreated::class]);

    $notification = Notification::make('greeting')->title('Order created')->body('OR-1')->success()->icon('check')->actions([Action::make('View')->url('/shop/orders/1')]);
    $notification->broadcast($this->ada);

    $event = bnBroadcasts()->sole();

    expect($event->broadcastOn())->toEqual([new PrivateChannel('BnUser.'.$this->ada->getKey())])
        ->and($event->broadcastWith())->toBe([...$notification->toArray(), 'format' => 'oriel', 'type' => BroadcastNotification::class])
        ->and(array_keys($event->broadcastWith()))->toBe(['id', 'title', 'body', 'status', 'icon', 'actions', 'format', 'type']);
});

it('keeps the author\'s id on the socket, not Laravel\'s notification uuid, so a repeat updates its toast in place', function (): void {
    Event::fake([BroadcastNotificationCreated::class]);

    Notification::make('greeting')->title('Hello')->broadcast($this->ada);
    $own = Notification::make()->title('Hello')->broadcast($this->ada);

    [$named, $anonymous] = bnBroadcasts()->map(fn (BroadcastNotificationCreated $event): array => $event->broadcastWith())->all();

    expect($named['id'])->toBe('greeting')
        ->and($anonymous['id'])->toBe($own->toArray()['id'])
        ->and($anonymous['id'])->not->toBe(bnBroadcasts()->last()->notification->id);
});

it('broadcasts once per recipient of a collection or an array', function (): void {
    Event::fake([BroadcastNotificationCreated::class]);

    Notification::make()->title('A')->broadcast(collect([$this->ada, $this->grace]));
    Notification::make()->title('B')->broadcast([$this->ada]);

    expect(bnBroadcasts()->map(fn (BroadcastNotificationCreated $event) => $event->broadcastOn()[0]->name)->all())
        ->toBe(['private-BnUser.1', 'private-BnUser.2', 'private-BnUser.1']);
});

it('honors receivesBroadcastNotificationsOn() on the notifiable', function (): void {
    Event::fake([BroadcastNotificationCreated::class]);
    $user = BnCustomChannelUser::query()->findOrFail($this->ada->getKey());

    Notification::make()->title('Hi')->broadcast($user);

    expect(bnBroadcasts()->sole()->broadcastOn())->toEqual([new PrivateChannel('users.'.$user->getKey())]);
});

it('stores nothing and flashes nothing when it broadcasts', function (): void {
    Event::fake([BroadcastNotificationCreated::class]);

    Notification::make()->title('Live only')->broadcast($this->ada);

    expect($this->ada->notifications()->count())->toBe(0)
        ->and(Notification::flashed())->toBe([]);
});

it('refuses on broadcast what it refuses on a toast', function (): void {
    expect(fn () => Notification::make()->title('x')->actions([Action::make('Read')->markAsRead()])->broadcast($this->ada))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Notification::make()->title('x')->actions([Action::make('a')->url('/a'), Action::make('b')->url('/b'), Action::make('c')->url('/c')])->broadcast($this->ada))->toThrow(InvalidArgumentException::class);
});

it('dispatches the database event once per recipient only when asked', function (): void {
    Event::fake([DatabaseNotificationsSent::class]);

    Notification::make()->title('Quiet')->sendToDatabase($this->ada);
    Event::assertNotDispatched(DatabaseNotificationsSent::class);

    Notification::make()->title('Loud')->sendToDatabase([$this->ada, $this->grace], isEventDispatched: true);

    Event::assertDispatchedTimes(DatabaseNotificationsSent::class, 2);
    expect($this->ada->notifications()->count())->toBe(2)
        ->and($this->grace->notifications()->count())->toBe(1);
});

it('shapes the database event as v5 does, with no payload', function (): void {
    $event = new DatabaseNotificationsSent($this->ada);

    expect($event)->toBeInstanceOf(ShouldBroadcast::class)
        ->and($event)->toBeInstanceOf(ShouldDispatchAfterCommit::class)
        ->and($event->broadcastAs())->toBe('database-notifications.sent')
        ->and($event->broadcastOn())->toEqual(new PrivateChannel('BnUser.'.$this->ada->getKey()))
        ->and($event->broadcastWith())->toBe([]);
});

it('puts the database event on the same custom channel the broadcast uses', function (): void {
    $user = BnCustomChannelUser::query()->findOrFail($this->ada->getKey());

    expect((new DatabaseNotificationsSent($user))->broadcastOn())->toEqual(new PrivateChannel('users.'.$user->getKey()));
});

it('shares no prop at all while broadcasting is not configured', function (?string $driver): void {
    config()->set('broadcasting.default', $driver);

    expect(Broadcasting::share())->toBe([])
        ->and(array_keys(DatabaseNotifications::share()))->toBe([DatabaseNotifications::PROP]);
})->with([null, 'null', 'log']);

it('shares the reader\'s channel once broadcasting is configured, and null to a guest', function (): void {
    config()->set('broadcasting.default', 'reverb');

    $share = Broadcasting::share();

    expect(array_keys($share))->toBe([Broadcasting::PROP])
        ->and($share[Broadcasting::PROP]())->toBeNull();

    $this->actingAs($this->ada);

    expect($share[Broadcasting::PROP]())->toBe(['channel' => 'BnUser.'.$this->ada->getKey()]);
});

it('shares the custom channel name, and the bell\'s share carries the prop too', function (): void {
    config()->set('broadcasting.default', 'pusher');
    $this->actingAs(BnCustomChannelUser::query()->findOrFail($this->ada->getKey()));

    $share = DatabaseNotifications::share();

    expect(array_keys($share))->toBe([DatabaseNotifications::PROP, Broadcasting::PROP])
        ->and($share[Broadcasting::PROP]())->toBe(['channel' => 'users.'.$this->ada->getKey()]);
});
