<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Actions\BulkProcessingReport;
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\Width;

class ArwRecipient extends Model
{
    use Notifiable;

    protected $table = 'arw_recipients';

    protected $guarded = [];

    public $timestamps = false;
}

/** @return array<string, mixed> */
function arwProps(Action|ActionGroup $component): array
{
    return $component->toNode()['props'] ?? [];
}

it('refuses a url() closure that resolves to anything but a url', function (): void {
    expect(fn () => Action::make('Delete')->url(fn (): bool => true)->toNode())
        ->toThrow(InvalidArgumentException::class, 'The url() closure of the action "Delete" resolved to bool')
        ->and(arwProps(Action::make('Delete')->url(fn (): string => '/posts/1'))['url'])->toBe('/posts/1');
});

// ADR-0170: an action() closure declaring no string return is v5's handler, run on the page's call route.
it('takes an action() closure declaring a string return as the url, and any other as the handler', function (): void {
    expect(arwProps(Action::make('Delete')->url(fn (): string => '/posts/1')->postToUrl())['action'])->toBe('/posts/1')
        ->and(Action::make('Delete')->action(fn (): bool => true)->hasCallback())->toBeTrue();
});

it('lets a preset\'s own confirmation give way to a schema(), and keeps an author\'s', function (): void {
    $form = arwProps(DeleteAction::make()->action('/posts/{key}')->schema([TextInput::make('reason')]));

    expect($form)->not->toHaveKey('confirm')
        ->and(arwProps(DeleteAction::make()->action('/posts/{key}')))->toHaveKey('confirm', true)
        ->and(fn () => DeleteAction::make()->requiresConfirmation()->schema([TextInput::make('reason')]))
        ->toThrow(InvalidArgumentException::class, 'either a confirmation or a form modal');
});

it('normalises method() and refuses a verb an action does not send', function (): void {
    expect(arwProps(Action::make('Save')->action('/posts/1')->method('PUT'))['method'])->toBe('put')
        ->and(arwProps(Action::make('Save')->action('/posts/1')->method('Post')))->not->toHaveKey('method')
        ->and(fn () => Action::make('Save')->method('head'))->toThrow(InvalidArgumentException::class, 'The method "head" is not one an action sends');
});

it('refuses method() beside url() in either order', function (): void {
    expect(fn () => Action::make('Open')->url('/posts')->method('get'))->toThrow(InvalidArgumentException::class, 'navigates with GET, so method() would reach nothing')
        ->and(fn () => Action::make('Open')->method('delete')->url('/posts'))->toThrow(InvalidArgumentException::class, 'navigates with GET, so method() would reach nothing')
        ->and(arwProps(Action::make('Open')->url('/posts'))['url'])->toBe('/posts');
});

it('takes v5\'s actions() on a group as its schema()', function (): void {
    $children = ActionGroup::make([Action::make('A')])->actions([Action::make('B'), Action::make('C')])->toNode()['children'];

    expect(array_column(array_column($children, 'props'), 'label'))->toBe(['B', 'C']);
});

it('resolves action chrome closures at serialization and omits their defaults', function (): void {
    $on = arwProps(Action::make('Pay')->action('/pay')
        ->disabled(fn (): bool => true)
        ->color(fn (): string => 'danger')
        ->outlined(fn (): bool => true)
        ->badge(fn (): int => 3)
        ->badgeColor(fn (): string => 'warning'));

    $off = arwProps(Action::make('Pay')->url('/pay')
        ->disabled(fn (): bool => false)
        ->color(fn (): string => 'primary')
        ->outlined(fn (): bool => false)
        ->openUrlInNewTab(fn (): bool => false)
        ->badge(fn (): ?int => null)
        ->badgeColor(fn (): string => 'warning'));

    expect($on)->toMatchArray(['disabled' => true, 'color' => 'danger', 'outlined' => true, 'badge' => 3, 'badgeColor' => 'warning'])
        ->and(array_keys($off))->toBe(['label', 'url'])
        ->and(arwProps(Action::make('Go')->url('/go')->openUrlInNewTab(fn (): bool => true))['urlInNewTab'])->toBeTrue()
        ->and(Action::make('Pay')->disabled(fn (): bool => true)->isDisabled())->toBeTrue();
});

it('resolves a chrome closure that asks a row action for its record per row, and one that does not once (ADR-0160)', function (): void {
    $table = static fn (Closure $color): Table => Table::make('t')
        ->records([['_key' => '1', 'name' => 'Apollo']])
        ->columns([TextColumn::make('name')])
        ->recordActions([Action::make('Pay')->key('pay')->action('/pay/{key}')->color($color)]);

    expect($table(fn (array $record): string => 'danger')->toNode()['props']['rows'][0]['_actionProps'])->toBe(['pay' => ['color' => 'danger']])
        ->and(json_encode($table(fn (): string => 'danger')->toNode()))->toContain('"color":"danger"');
});

it('resolves modal text, width and flag closures', function (): void {
    $modal = (array) arwProps(Action::make('Archive')->action('/archive')->requiresConfirmation()
        ->modalHeading(fn (): string => 'Archive it?')
        ->modalDescription(fn (): ?string => null)
        ->modalWidth(fn (): Width => Width::Large)
        ->modalSubmitActionLabel(fn (): string => 'Archive')
        ->slideOver(fn (): bool => true)
        ->closeModalByEscaping(fn (): bool => false)
        ->stickyModalHeader(fn (): bool => false)
        ->modalAutofocus(fn (): bool => false))['modal'];

    expect($modal)->toMatchArray(['heading' => 'Archive it?', 'width' => 'lg', 'submitLabel' => 'Archive', 'slideOver' => true, 'closeByEscaping' => false, 'autofocus' => false])
        // A description closure answering null falls back to v5's stock question (ADR-0163).
        ->and($modal['description'])->toBe('Are you sure you would like to do this?')
        ->and($modal)->not->toHaveKey('stickyHeader');
});

it('keeps a form modal open when a keepOpen() closure says so', function (): void {
    $form = static fn (bool $keep): array => (array) (arwProps(Action::make('Add')->action('/add')->schema([TextInput::make('name')])->keepOpen(fn (): bool => $keep))['modal'] ?? []);

    expect($form(true))->toHaveKey('keepOpen', true)
        ->and($form(false))->not->toHaveKey('keepOpen');
});

it('resolves group chrome closures and checks what they resolve to', function (): void {
    $props = arwProps(ActionGroup::make([Action::make('A')])
        ->dropdownPlacement(fn (): string => 'top-end')
        ->dropdownWidth(fn (): Width => Width::Small)
        ->dropdownMaxHeight(fn (): string => '12rem')
        ->dropdownOffset(fn (): int => 4));

    expect($props)->toMatchArray(['dropdownSide' => 'top', 'dropdownAlign' => 'end', 'dropdownWidth' => 'sm', 'dropdownMaxHeight' => '12rem', 'dropdownOffset' => 4])
        ->and(arwProps(ActionGroup::make([Action::make('A')])->buttonGroup(fn (): bool => true)))->toHaveKey('buttonGroup', true)
        ->and(arwProps(ActionGroup::make([Action::make('A')])->buttonGroup(fn (): bool => false)->dropdownAutoPlacement(fn (): bool => true)))->not->toHaveKey('buttonGroup')
        ->and(fn () => ActionGroup::make([Action::make('A')])->dropdownOffset(fn (): int => -1)->toNode())->toThrow(InvalidArgumentException::class, 'cannot be negative')
        ->and(fn () => ActionGroup::make([Action::make('A')])->dropdownPlacement(fn (): string => 'sideways')->toNode())->toThrow(InvalidArgumentException::class, 'Unknown dropdown placement "sideways"');
});

it('refuses modal chrome on an action that opens no modal, and takes it on one that does', function (Closure $chrome, string $named): void {
    expect(fn () => $chrome(Action::make('Go')->action('/go'))->toNode())->toThrow(InvalidArgumentException::class, "{$named} applies to an action that opens a modal")
        ->and($chrome(Action::make('Go')->action('/go')->requiresConfirmation())->toNode()['props'])->toHaveKey('modal');
})->with([
    'a heading' => [fn (Action $action): Action => $action->modalHeading('Sure?'), 'modalHeading()'],
    'a description' => [fn (Action $action): Action => $action->modalDescription('It cannot be undone.'), 'modalDescription()'],
    'a width' => [fn (Action $action): Action => $action->modalWidth(Width::Large), 'modalWidth()'],
    'a submit label' => [fn (Action $action): Action => $action->modalSubmitActionLabel('Yes'), 'modalSubmitActionLabel()'],
    'a cancel label' => [fn (Action $action): Action => $action->modalCancelActionLabel('No'), 'modalCancelActionLabel()'],
    'a sticky header' => [fn (Action $action): Action => $action->stickyModalHeader(), 'stickyModalHeader()'],
    'a sticky footer' => [fn (Action $action): Action => $action->stickyModalFooter(), 'stickyModalFooter()'],
    'no close button' => [fn (Action $action): Action => $action->modalCloseButton(false), 'modalCloseButton()'],
    'no autofocus' => [fn (Action $action): Action => $action->modalAutofocus(false), 'modalAutofocus()'],
    'a hidden modal' => [fn (Action $action): Action => $action->modalHidden(), 'modalHidden()'],
    'no submit control' => [fn (Action $action): Action => $action->modalSubmitAction(false), 'modalSubmitAction()'],
    'no cancel control' => [fn (Action $action): Action => $action->modalCancelAction(false), 'modalCancelAction()'],
]);

it('refuses outlined() on a link, a toast\'s default included, and takes it on a button', function (): void {
    expect(fn () => Action::make('Undo')->url('/undo')->link()->outlined()->toNode())->toThrow(InvalidArgumentException::class, 'is both link() and outlined()')
        ->and(fn () => Notification::make()->title('Saved')->actions([Action::make('Undo')->url('/undo')->outlined()])->toArray())->toThrow(InvalidArgumentException::class, 'a toast draws it as a link')
        ->and(Notification::make()->title('Saved')->actions([Action::make('Undo')->url('/undo')->button()->outlined()])->toArray()['actions'][0]['props'])->toMatchArray(['variant' => 'button', 'outlined' => true])
        ->and(arwProps(Action::make('Undo')->url('/undo')->link()->outlined(false)))->toMatchArray(['variant' => 'link']);
});

it('refuses a mountUsing() closure that declares a return, and takes one that declares none or void', function (): void {
    expect(fn () => Action::make('Check')->mountUsing(fn (): array => []))->toThrow(LogicException::class, 'declares a array return, and a mount\'s return value is ignored')
        ->and(fn () => Action::make('Check')->mountUsing(fn (): ?bool => null))->toThrow(LogicException::class, 'declares a ?bool return')
        ->and(Action::make('Check')->mountUsing(function (): void {})->hasMountUsing())->toBeTrue()
        ->and(Action::make('Check')->mountUsing(fn () => null)->hasMountUsing())->toBeTrue();
});

it('takes fillForm() as prefill() with data only', function (): void {
    $form = static fn (Closure|array|null $data): Action => Action::make('Edit')->action('/edit')->schema([TextInput::make('name')])->fillForm($data);

    expect(((array) arwProps($form(['name' => 'Ada']))['modal'])['prefill'])->toBe(['name' => 'Ada'])
        ->and(((array) arwProps($form(fn (): array => ['name' => 'Grace']))['modal'])['prefill'])->toBe(['name' => 'Grace'])
        ->and(arwProps($form(['name' => 'Ada'])->fillForm(null)))->not->toHaveKey('modal')
        ->and(fn () => $form(fn (): string => '/edit/1')->toNode())->toThrow(InvalidArgumentException::class, 'fillForm() takes the data itself')
        ->and(fn () => Action::make('Edit')->action('/edit')->fillForm(['name' => 'Ada'])->toNode())->toThrow(InvalidArgumentException::class, 'apply only to a form modal');
});

it('sets a notification status by name, refuses one the toaster cannot draw, and clears it with null', function (): void {
    expect(Notification::make()->title('Hi')->status('warning')->toArray()['status'])->toBe('warning')
        ->and(Notification::make()->title('Hi')->success()->status(null)->toArray())->not->toHaveKey('status')
        ->and(fn () => Notification::make()->status('error'))->toThrow(InvalidArgumentException::class, 'The notification status "error" is not one the toaster draws');
});

it('returns the notification and the effect from send()', function (): void {
    $notification = Notification::make()->title('Saved');
    $effect = Effect::closeModal();

    expect($notification->send())->toBe($notification)
        ->and($effect->send())->toBe($effect)
        ->and(Notification::flashed())->toHaveCount(1)
        ->and(Effect::flashed())->toHaveCount(1);
});

it('hands back the bulk report\'s notification unsent, and still sends it from notify()', function (): void {
    $report = BulkProcessingReport::for(3)->reportFailure();

    $notification = $report->notification();

    expect(Notification::flashed())->toBe([])
        ->and($notification->toArray())->toMatchArray(['status' => 'warning'])
        ->and($notification->body('One was locked.')->send()->toArray()['body'])->toBe('One was locked.');

    $report->notify();

    expect(Notification::flashed())->toHaveCount(2);
});

it('scopes storedFor() to the notifiable\'s own Oriel rows', function (): void {
    Schema::create('arw_recipients', function (Blueprint $table): void {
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

    try {
        $ada = ArwRecipient::create(['name' => 'Ada']);
        $grace = ArwRecipient::create(['name' => 'Grace']);

        Notification::make()->title('For Ada')->sendToDatabase($ada);
        Notification::make()->title('For Grace')->sendToDatabase($grace);
        $ada->notifications()->create(['id' => (string) str()->uuid(), 'type' => 'App\\Mail', 'data' => ['title' => 'Receipt']]);

        expect(Notification::storedFor($ada)->get()->pluck('data.title')->all())->toBe(['For Ada'])
            ->and(fn () => Notification::storedFor(new class extends Model {}))->toThrow(InvalidArgumentException::class, 'has no notifications() relation');
    } finally {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('arw_recipients');
    }
});

it('sends no color member for a color() closure resolving to null, as v5 falls back to its default', function () {
    expect(Action::make('Tint')->action('/t')->color(static fn (): ?string => null)->toNode()['props'])->not->toHaveKey('color')
        ->and(Action::make('Tint')->action('/t')->color(static fn (): ?string => 'danger')->toNode()['props']['color'])->toBe('danger');
});
