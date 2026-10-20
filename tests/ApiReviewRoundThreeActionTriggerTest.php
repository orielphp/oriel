<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\IconPosition;
use Oriel\Oriel\Schema\Enums\Size;

/*
 * D33 of the 2026-10-20 API review round 3: icon(), iconPosition(), iconButton(), tooltip() and
 * size() on an action and on an action group's trigger.
 */

/** @return array<string, mixed> */
function r3tProps(Action|ActionGroup $component): array
{
    return $component->toNode()['props'] ?? [];
}

function r3tGroup(): ActionGroup
{
    return ActionGroup::make([Action::make('Archive')->action('/archive')]);
}

it('carries an action\'s icon, position, size and tooltip', function (): void {
    expect(r3tProps(Action::make('Send')->action('/send')->icon('mail')->iconPosition(IconPosition::After)->size(Size::Large)->tooltip('Sends the invoice')))
        ->toBe(['label' => 'Send', 'action' => '/send', 'icon' => 'mail', 'iconPosition' => 'after', 'size' => 'lg', 'tooltip' => 'Sends the invoice']);
});

it('omits the trigger chrome at its defaults, and a position with no icon to place', function (): void {
    expect(r3tProps(Action::make('Send')->action('/send')->icon('mail')->iconPosition('before')))->toBe(['label' => 'Send', 'action' => '/send', 'icon' => 'mail'])
        ->and(r3tProps(Action::make('Send')->action('/send')->iconPosition('after')->tooltip('')))->toBe(['label' => 'Send', 'action' => '/send'])
        ->and(r3tProps(Action::make('Send')->action('/send')->icon('mail')->icon(null)))->toBe(['label' => 'Send', 'action' => '/send'])
        ->and(r3tProps(Action::make('Send')->action('/send')->icon('')))->toBe(['label' => 'Send', 'action' => '/send']);
});

it('emits an explicit medium size, since the default is the host\'s', function (): void {
    expect(r3tProps(Action::make('Send')->action('/send')->size('md'))['size'])->toBe('md');
});

it('resolves trigger chrome closures at serialization', function (): void {
    $props = r3tProps(Action::make('Send')->action('/send')
        ->icon(fn (): string => 'mail')
        ->iconPosition(fn (): string => 'after')
        ->size(fn (): Size => Size::ExtraSmall)
        ->tooltip(fn (): string => 'Sends it'));

    expect($props)->toMatchArray(['icon' => 'mail', 'iconPosition' => 'after', 'size' => 'xs', 'tooltip' => 'Sends it'])
        ->and(r3tProps(Action::make('Send')->action('/send')->icon(fn (): ?string => null)->tooltip(fn (): ?string => null)))->toBe(['label' => 'Send', 'action' => '/send']);
});

it('resolves an icon closure against the record a header action is handed', function (): void {
    $record = new class extends Model
    {
        protected $guarded = [];
    };
    $record->setAttribute('status', 'sent');

    expect(r3tProps(Action::make('Status')->url('/status')->record($record)->icon(fn (Model $record): string => $record->getAttribute('status') === 'sent' ? 'circle-check' : 'circle-x'))['icon'])->toBe('circle-check');
});

it('keeps refusing a chrome closure that asks a row action for its record, since the table draws it once', function (): void {
    $table = static fn (Closure $icon): Table => Table::make('t')
        ->records([['_key' => '1', 'name' => 'Apollo']])
        ->columns([TextColumn::make('name')])
        ->recordActions([Action::make('Pay')->key('pay')->action('/pay/{key}')->icon($icon)]);

    expect(fn () => $table(fn (array $record): string => 'check')->toNode())->toThrow(TypeError::class, 'must be of type array, null given')
        ->and(json_encode($table(fn (): string => 'check')->toNode()))->toContain('"icon":"check"');
});

it('refuses a size or position outside the vocabulary, at the call or once a closure resolves', function (): void {
    expect(fn () => Action::make('Send')->size('2xl'))->toThrow(InvalidArgumentException::class, 'An action size is one of xs, sm, md, lg, xl, got \'2xl\'')
        ->and(fn () => Action::make('Send')->iconPosition('left'))->toThrow(InvalidArgumentException::class, 'An icon position is "before" or "after", got \'left\'')
        ->and(fn () => Action::make('Send')->action('/send')->size(fn (): string => 'huge')->toNode())->toThrow(InvalidArgumentException::class, 'got \'huge\'')
        ->and(fn () => Action::make('Send')->action('/send')->icon(fn (): int => 3)->toNode())->toThrow(InvalidArgumentException::class, 'An icon() closure returns a registered icon name, got int')
        ->and(r3tProps(Action::make('Send')->action('/send')->size('xl'))['size'])->toBe('xl');
});

it('draws an icon button with its label kept and no position, since the icon stands alone', function (): void {
    expect(r3tProps(Action::make('Edit')->url('/edit')->icon('check')->iconPosition('after')->iconButton()))
        ->toBe(['label' => 'Edit', 'url' => '/edit', 'variant' => 'iconButton', 'icon' => 'check']);
});

it('lets the last of button(), link() and iconButton() win, as v5\'s view does', function (): void {
    expect(r3tProps(Action::make('Edit')->url('/edit')->icon('check')->iconButton()->button())['variant'])->toBe('button')
        ->and(r3tProps(Action::make('Edit')->url('/edit')->icon('check')->link()->iconButton())['variant'])->toBe('iconButton');
});

it('refuses an icon button with no icon, which would draw an empty button', function (): void {
    expect(fn () => Action::make('Edit')->url('/edit')->iconButton()->toNode())
        ->toThrow(InvalidArgumentException::class, 'The action "Edit" is an iconButton() with no icon(), so it would draw an empty button.')
        ->and(fn () => Action::make('Edit')->url('/edit')->icon(fn (): ?string => null)->iconButton()->toNode())
        ->toThrow(InvalidArgumentException::class, 'is an iconButton() with no icon()')
        ->and(r3tProps(Action::make('Edit')->url('/edit')->icon('check')->iconButton())['icon'])->toBe('check');
});

it('refuses an outlined icon button, which has no fill to take away', function (): void {
    expect(fn () => Action::make('Edit')->url('/edit')->icon('check')->iconButton()->outlined()->toNode())
        ->toThrow(InvalidArgumentException::class, 'The action "Edit" is both iconButton() and outlined(), and an icon button has no fill to take away.')
        ->and(r3tProps(Action::make('Edit')->url('/edit')->icon('check')->outlined())['outlined'])->toBeTrue();
});

it('points hiddenLabel() at iconButton() on an action and on a group', function (): void {
    expect(fn () => Action::make('Edit')->hiddenLabel())->toThrow(InvalidArgumentException::class, 'For an icon-only button call icon() and iconButton()')
        ->and(fn () => r3tGroup()->hiddenLabel())->toThrow(InvalidArgumentException::class, 'For an icon-only trigger call iconButton()');
});

it('carries an icon button into a toast, where the link default does not replace it', function (): void {
    $payload = Notification::make()->title('Saved')->actions([
        Action::make('Undo')->action('/undo')->icon('check')->iconButton(),
        Action::make('View')->url('/view')->icon('mail'),
    ])->toArray();

    expect($payload['actions'][0]['props'])->toMatchArray(['variant' => 'iconButton', 'icon' => 'check'])
        ->and($payload['actions'][1]['props'])->toMatchArray(['variant' => 'link', 'icon' => 'mail']);
});

it('carries a group trigger\'s icon, size and tooltip, the icon replacing the ellipsis', function (): void {
    expect(r3tProps(r3tGroup()->icon('sliders-horizontal')->size('sm')->tooltip('More')))
        ->toBe(['translations' => ['openMenu' => 'Open menu'], 'icon' => 'sliders-horizontal', 'size' => 'sm', 'tooltip' => 'More']);
});

it('draws a labelled group as an icon button only when asked', function (): void {
    expect(r3tProps(r3tGroup()->label('Manage')->icon('sliders-horizontal')->iconPosition('after')))->toMatchArray(['label' => 'Manage', 'icon' => 'sliders-horizontal', 'iconPosition' => 'after'])
        ->and(r3tProps(r3tGroup()->label('Manage')->iconPosition('after')->iconButton()))->toBe(['label' => 'Manage', 'translations' => ['openMenu' => 'Open menu'], 'variant' => 'iconButton']);
});

it('omits iconButton() and a position on an unlabelled group, whose trigger is an icon alone already', function (): void {
    expect(r3tProps(r3tGroup()->icon('funnel')->iconPosition('after')->iconButton()))->toBe(['translations' => ['openMenu' => 'Open menu'], 'icon' => 'funnel']);
});

it('refuses trigger chrome on a flattened group, which draws no trigger', function (string $setter, mixed $value): void {
    $flattened = ActionGroup::make([Action::make('Delete')->action('/delete')]);
    $value === null ? $flattened->{$setter}() : $flattened->{$setter}($value);

    expect(fn () => ActionGroup::make([Action::make('Edit')->action('/edit'), $flattened->dropdown(false)])->toNode())
        ->toThrow(InvalidArgumentException::class, 'A flattened action group draws no trigger, so its icon(), iconPosition(), iconButton(), size() and tooltip() would reach nothing.');
})->with([
    'icon' => ['icon', 'check'],
    'iconPosition' => ['iconPosition', 'after'],
    'iconButton' => ['iconButton', null],
    'size' => ['size', 'sm'],
    'tooltip' => ['tooltip', 'Dangerous'],
]);

it('carries an icon on a submenu trigger, and an icon and tooltip on a grouped action', function (): void {
    $node = ActionGroup::make([
        Action::make('Edit')->action('/edit')->icon('check')->tooltip('Edits it'),
        ActionGroup::make([Action::make('Delete')->action('/delete')])->label('Danger zone')->icon('triangle-alert'),
    ])->toNode();

    expect($node['children'][0]['props'])->toMatchArray(['icon' => 'check', 'tooltip' => 'Edits it'])
        ->and($node['children'][1]['props'])->toMatchArray(['label' => 'Danger zone', 'icon' => 'triangle-alert']);
});
