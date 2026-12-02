<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Oriel\Oriel\Notifications\DatabaseNotifications;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Text;

/*
 * v5's database notifications slide over for the shell: the signed in reader's stored rows as one
 * shared prop, and mark all as read, clear and close one, each scoped to that reader's rows.
 */

class DnpUser extends User
{
    use Notifiable;

    protected $table = 'dnp_users';

    protected $guarded = [];

    public $timestamps = false;
}

class DnpPage extends Page
{
    protected function content(): array
    {
        return [Text::make('Home')];
    }
}

beforeEach(function (): void {
    Schema::create('dnp_users', function (Blueprint $table): void {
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

    $this->ada = DnpUser::create(['name' => 'Ada']);
    $this->grace = DnpUser::create(['name' => 'Grace']);

    Notification::make()->title('Order created')->body('OR-1')->success()->actions([Action::make('View')->url('/shop/orders/1')->markAsRead()])->sendToDatabase($this->ada);
    Notification::make()->title('Backup done')->sendToDatabase($this->ada);
    Notification::make()->title('For Grace')->sendToDatabase($this->grace);
    $this->ada->notifications()->create(['id' => (string) str()->uuid(), 'type' => 'App\\Mail', 'data' => ['title' => 'Receipt']]);

    Inertia::share(DatabaseNotifications::share());
    DatabaseNotifications::routes();
    Page::route('dnp', DnpPage::class);
});

afterEach(fn () => Schema::dropIfExists('notifications'));

const DNP_INERTIA = ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'];

it('shares the reader\'s own Oriel notifications, newest first, with the unread count, v5\'s polling and the panel\'s urls', function (): void {
    $shared = $this->actingAs($this->ada)->get('/dnp', DNP_INERTIA)->assertOk()->json('props.'.DatabaseNotifications::PROP);

    expect($shared['unread'])->toBe(2)
        ->and(array_column($shared['notifications'], 'title'))->toEqualCanonicalizing(['Order created', 'Backup done'])
        ->and($shared['notifications'][0])->toHaveKeys(['id', 'title', 'unread', 'date'])
        ->and($shared['polling'])->toBe('30s')
        ->and(collect($shared['notifications'])->firstWhere('title', 'Order created')['actions'])->toBe([['type' => 'action', 'props' => ['label' => 'View', 'url' => '/shop/orders/1', 'markAsRead' => true, 'variant' => 'link']]])
        ->and(collect($shared['notifications'])->firstWhere('title', 'Backup done'))->not->toHaveKey('actions')
        ->and($shared['urls'])->toBe([
            'markAllAsRead' => '/oriel/notifications/mark-all-as-read',
            'clear' => '/oriel/notifications',
            'close' => '/oriel/notifications/{id}',
            'markAsRead' => '/oriel/notifications/{id}/mark-as-read',
            'markAsUnread' => '/oriel/notifications/{id}/mark-as-unread',
            'post' => '/oriel/notifications/{id}/actions/{action}',
        ]);
});

it('shares nothing to a guest', function (): void {
    expect($this->get('/dnp', DNP_INERTIA)->assertOk()->json('props.'.DatabaseNotifications::PROP))->toBeNull();
});

it('marks all the reader\'s own as read, and no one else\'s', function (): void {
    $this->actingAs($this->ada)->post('/oriel/notifications/mark-all-as-read')->assertRedirect();

    expect(Notification::storedFor($this->ada)->whereNull('read_at')->count())->toBe(0)
        ->and(Notification::storedFor($this->grace)->whereNull('read_at')->count())->toBe(1)
        ->and($this->ada->notifications()->where('type', 'App\\Mail')->whereNull('read_at')->count())->toBe(1);
});

it('clears the reader\'s own Oriel rows, and closes one, never another reader\'s', function (): void {
    $theirs = Notification::storedFor($this->grace)->firstOrFail()->getKey();

    $this->actingAs($this->ada)->delete('/oriel/notifications/'.$theirs)->assertNotFound();

    $mine = Notification::storedFor($this->ada)->firstOrFail()->getKey();
    $this->actingAs($this->ada)->delete('/oriel/notifications/'.$mine)->assertRedirect();

    expect(Notification::storedFor($this->ada)->count())->toBe(1);

    $this->actingAs($this->ada)->delete('/oriel/notifications')->assertRedirect();

    expect(Notification::storedFor($this->ada)->count())->toBe(0)
        ->and(Notification::storedFor($this->grace)->count())->toBe(1)
        ->and($this->ada->notifications()->count())->toBe(1);
});

it('marks one of the reader\'s own as read and as unread again, never another reader\'s', function (): void {
    $theirs = Notification::storedFor($this->grace)->firstOrFail()->getKey();
    $this->actingAs($this->ada)->post('/oriel/notifications/'.$theirs.'/mark-as-read')->assertNotFound();
    $this->actingAs($this->ada)->post('/oriel/notifications/'.$theirs.'/mark-as-unread')->assertNotFound();
    expect(Notification::storedFor($this->grace)->whereNull('read_at')->count())->toBe(1);

    $mail = $this->ada->notifications()->where('type', 'App\\Mail')->firstOrFail()->getKey();
    $this->actingAs($this->ada)->post('/oriel/notifications/'.$mail.'/mark-as-read')->assertNotFound();

    $mine = Notification::storedFor($this->ada)->firstOrFail()->getKey();
    $this->actingAs($this->ada)->post('/oriel/notifications/'.$mine.'/mark-as-read')->assertRedirect();
    expect(Notification::storedFor($this->ada)->whereKey($mine)->value('read_at'))->not->toBeNull()
        ->and(Notification::storedFor($this->ada)->whereNull('read_at')->count())->toBe(1);

    $this->actingAs($this->ada)->post('/oriel/notifications/'.$mine.'/mark-as-unread')->assertRedirect();
    expect(Notification::storedFor($this->ada)->whereNull('read_at')->count())->toBe(2);
});

it('marks one as read or unread again when it already is, as v5\'s update does', function (): void {
    $mine = Notification::storedFor($this->ada)->firstOrFail()->getKey();

    $this->actingAs($this->ada)->post('/oriel/notifications/'.$mine.'/mark-as-unread')->assertRedirect();
    $this->actingAs($this->ada)->post('/oriel/notifications/'.$mine.'/mark-as-read')->assertRedirect();
    $this->actingAs($this->ada)->post('/oriel/notifications/'.$mine.'/mark-as-read')->assertRedirect();

    expect(Notification::storedFor($this->ada)->whereKey($mine)->value('read_at'))->not->toBeNull();
});

it('marks one as read under an application that makes dates immutable', function (): void {
    Date::use(CarbonImmutable::class);
    $mine = Notification::storedFor($this->ada)->firstOrFail()->getKey();

    try {
        $this->actingAs($this->ada)->post('/oriel/notifications/'.$mine.'/mark-as-read')->assertRedirect();
    } finally {
        Date::useDefault();
    }

    expect(Notification::storedFor($this->ada)->whereKey($mine)->value('read_at'))->not->toBeNull();
});

it('refuses every write to a guest', function (): void {
    $this->post('/oriel/notifications/mark-all-as-read')->assertForbidden();
    $this->delete('/oriel/notifications')->assertForbidden();
    $mine = Notification::storedFor($this->ada)->firstOrFail()->getKey();
    $this->post('/oriel/notifications/'.$mine.'/mark-as-read')->assertForbidden();
    $this->post('/oriel/notifications/'.$mine.'/mark-as-unread')->assertForbidden();

    expect(Notification::storedFor($this->ada)->count())->toBe(2);
});

it('refuses a write without a CSRF token once the middleware really runs, and accepts the token', function (): void {
    Route::middleware('web')->group(fn () => DatabaseNotifications::routes('web/oriel/notifications'));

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

    $this->actingAs($this->ada)->delete('/web/oriel/notifications')->assertStatus(419);
    expect(Notification::storedFor($this->ada)->count())->toBe(2);

    $mine = Notification::storedFor($this->ada)->firstOrFail()->getKey();
    $this->actingAs($this->ada)->post('/web/oriel/notifications/'.$mine.'/mark-as-read')->assertStatus(419);
    $this->actingAs($this->ada)->post('/web/oriel/notifications/'.$mine.'/mark-as-unread')->assertStatus(419);
    $this->actingAs($this->ada)->post('/web/oriel/notifications/'.$mine.'/actions/0')->assertStatus(419);
    expect(Notification::storedFor($this->ada)->whereNull('read_at')->count())->toBe(2);

    $this->startSession();
    $encrypter = app('encrypter');
    $this->withHeader('X-XSRF-TOKEN', $encrypter->encrypt(CookieValuePrefix::create('XSRF-TOKEN', $encrypter->getKey()).session()->token(), false));
    $this->post('/web/oriel/notifications/'.$mine.'/mark-as-read')->assertRedirect();
    $retry = dnpStoreRetry($this->ada);
    $this->post('/web/oriel/notifications/'.$retry.'/actions/1')->assertStatus(307);
    Notification::storedFor($this->ada)->whereKey($retry)->delete();
    expect(Notification::storedFor($this->ada)->whereNull('read_at')->count())->toBe(1);
    $this->delete('/web/oriel/notifications')->assertRedirect();

    expect(Notification::storedFor($this->ada)->count())->toBe(0);
});

function dnpStoreRetry(DnpUser $user, array $extra = []): string
{
    Notification::make()->title('Export failed')->actions([
        Action::make('View')->url('/exports/7'),
        Action::make('Retry')->url('/exports/7/retry')->postToUrl()->markAsRead(),
    ])->sendToDatabase($user);

    return (string) Notification::storedFor($user)->where('data->title', 'Export failed')->firstOrFail()->getKey();
}

it('shares a stored event and a stored post as they were sent', function (): void {
    dnpStoreRetry($this->ada);
    Notification::make()->title('Export shown')->actions([Action::make('Show')->dispatch('export-shown', ['id' => 7])])->sendToDatabase($this->ada);

    $items = collect($this->actingAs($this->ada)->get('/dnp', DNP_INERTIA)->json('props.'.DatabaseNotifications::PROP.'.notifications'));

    expect(array_column($items->firstWhere('title', 'Export failed')['actions'], 'props'))->toBe([
        ['label' => 'View', 'url' => '/exports/7', 'variant' => 'link'],
        ['label' => 'Retry', 'url' => '/exports/7/retry', 'postToUrl' => true, 'markAsRead' => true, 'variant' => 'link'],
    ])->and(array_column($items->firstWhere('title', 'Export shown')['actions'], 'props'))->toBe([
        ['label' => 'Show', 'event' => 'export-shown', 'eventData' => ['id' => 7], 'variant' => 'link'],
    ]);
});

it('forwards the reader\'s post to the url stored on their own row, keeping the method, after its markAsRead', function (): void {
    $mine = dnpStoreRetry($this->ada);

    $this->actingAs($this->ada)->post('/oriel/notifications/'.$mine.'/actions/1', ['url' => 'https://evil.example'])
        ->assertStatus(307)
        ->assertHeader('Location', url('/exports/7/retry'));

    expect(Notification::storedFor($this->ada)->whereKey($mine)->value('read_at'))->not->toBeNull();
});

it('answers 404 for another reader\'s row, an action that does not post, or one past the end, and 403 to a guest', function (): void {
    $theirs = dnpStoreRetry($this->grace);
    $mine = dnpStoreRetry($this->ada);

    $this->actingAs($this->ada)->post('/oriel/notifications/'.$theirs.'/actions/1')->assertNotFound();
    $this->actingAs($this->ada)->post('/oriel/notifications/'.$mine.'/actions/0')->assertNotFound();
    $this->actingAs($this->ada)->post('/oriel/notifications/'.$mine.'/actions/9')->assertNotFound();
    auth()->logout();
    $this->post('/oriel/notifications/'.$mine.'/actions/1')->assertForbidden();

    expect(Notification::storedFor($this->grace)->whereNotNull('read_at')->count())->toBe(0);
});

it('follows no stored post tampered to another origin or a script scheme, and shares a stored link only on http(s) or a path', function (string $url, bool $linkKept): void {
    $mine = dnpStoreRetry($this->ada);
    $row = Notification::storedFor($this->ada)->whereKey($mine)->firstOrFail();
    $data = $row->data;
    $data['actions'][0]['props']['url'] = $url;
    $data['actions'][1]['props']['url'] = $url;
    $row->forceFill(['data' => $data])->save();

    $this->actingAs($this->ada)->post('/oriel/notifications/'.$mine.'/actions/1')->assertNotFound();

    $item = collect($this->actingAs($this->ada)->get('/dnp', DNP_INERTIA)->json('props.'.DatabaseNotifications::PROP.'.notifications'))->firstWhere('title', 'Export failed');
    expect(array_column(array_column($item['actions'] ?? [], 'props'), 'label'))->toBe($linkKept ? ['View'] : [])
        ->and(Notification::storedFor($this->ada)->whereKey($mine)->value('read_at'))->toBeNull();
})->with([
    'another origin' => ['https://evil.example/exports', true],
    'javascript' => ['javascript:alert(document.cookie)', false],
    'javascript with a tab' => ["java\tscript:alert(1)", false],
    'data' => ['data:text/html,<script>alert(1)</script>', false],
    'bent path' => ['/\\evil.example', false],
]);

// The panel names an action by its place among the actions it was shown, so the route counts the same list.
it('posts the action the panel showed at that place, when a stored link before it is not shared', function (): void {
    $mine = dnpStoreRetry($this->ada);
    $row = Notification::storedFor($this->ada)->whereKey($mine)->firstOrFail();
    $data = $row->data;
    $data['actions'][0]['props']['url'] = 'mailto:ops@example.com';
    $data['actions'][2] = $data['actions'][1];
    $data['actions'][2]['props']['url'] = '/exports/8/cancel';
    $row->forceFill(['data' => $data])->save();

    $item = collect($this->actingAs($this->ada)->get('/dnp', DNP_INERTIA)->json('props.'.DatabaseNotifications::PROP.'.notifications'))->firstWhere('title', 'Export failed');

    expect(array_column(array_column($item['actions'] ?? [], 'props'), 'url'))->toBe(['/exports/7/retry', '/exports/8/cancel']);

    $this->actingAs($this->ada)->post('/oriel/notifications/'.$mine.'/actions/0')->assertStatus(307)->assertHeader('Location', url('/exports/7/retry'));
    $this->actingAs($this->ada)->post('/oriel/notifications/'.$mine.'/actions/1')->assertStatus(307)->assertHeader('Location', url('/exports/8/cancel'));
});

it('draws a stored notification\'s downloads as link actions after its own, as a toast does', function (): void {
    Notification::make()->title('Report ready')->actions([Action::make('Open')->url('/reports/1')])
        ->downloads([['label' => 'CSV', 'url' => '/reports/1.csv']])->sendToDatabase($this->ada);
    Notification::make()->title('Archive ready')->downloads([['label' => 'ZIP', 'url' => 'https://files.example.test/a.zip']])->sendToDatabase($this->ada);

    $items = collect($this->actingAs($this->ada)->get('/dnp', DNP_INERTIA)->json('props.'.DatabaseNotifications::PROP.'.notifications'));

    expect(array_column($items->firstWhere('title', 'Report ready')['actions'], 'props'))->toBe([
        ['label' => 'Open', 'url' => '/reports/1', 'variant' => 'link'],
        ['label' => 'CSV', 'url' => '/reports/1.csv', 'urlInNewTab' => true, 'variant' => 'link'],
    ])->and(array_column($items->firstWhere('title', 'Archive ready')['actions'], 'props'))->toBe([
        ['label' => 'ZIP', 'url' => 'https://files.example.test/a.zip', 'urlInNewTab' => true, 'variant' => 'link'],
    ]);
});

it('shares at most the two actions a toast carries, the downloads giving way to the author\'s own, and the row keeps every download', function (): void {
    Notification::make()->title('Too many')->actions([Action::make('A')->url('/a')])
        ->downloads([['label' => 'CSV', 'url' => '/c.csv'], ['label' => 'XLSX', 'url' => '/c.xlsx']])->sendToDatabase($this->ada);

    $items = collect($this->actingAs($this->ada)->get('/dnp', DNP_INERTIA)->json('props.'.DatabaseNotifications::PROP.'.notifications'));

    expect(array_column($items->firstWhere('title', 'Too many')['actions'], 'props'))->toBe([
        ['label' => 'A', 'url' => '/a', 'variant' => 'link'],
        ['label' => 'CSV', 'url' => '/c.csv', 'urlInNewTab' => true, 'variant' => 'link'],
    ])->and(Notification::storedFor($this->ada)->where('data->title', 'Too many')->firstOrFail()->data['downloads'])->toHaveCount(2);
});

it('follows no stored download tampered to a script scheme', function (): void {
    Notification::make()->title('Tampered')->downloads([['label' => 'CSV', 'url' => '/c.csv']])->sendToDatabase($this->ada);
    $row = Notification::storedFor($this->ada)->where('data->title', 'Tampered')->firstOrFail();
    $row->update(['data' => [...$row->data, 'downloads' => [['label' => 'Run', 'url' => 'javascript:alert(1)']]]]);

    $items = collect($this->actingAs($this->ada)->get('/dnp', DNP_INERTIA)->json('props.'.DatabaseNotifications::PROP.'.notifications'));

    expect($items->firstWhere('title', 'Tampered'))->not->toHaveKey('actions');
});
