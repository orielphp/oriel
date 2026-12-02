<?php

declare(strict_types=1);

use Illuminate\Auth\Access\Response as AuthResponse;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;

/** A modal action refused under authorizationNotification() answers its mount pass with the toast wherever the page draws it. */
class RmpPage extends Page
{
    public static bool $allowed = false;

    private static function refused(string $key): Action
    {
        return Action::make($key)->key($key)->action('/rmp/'.$key)
            ->authorize(static fn (): AuthResponse => self::$allowed ? AuthResponse::allow() : AuthResponse::deny('Not for you'))->authorizationNotification()
            ->schema([TextInput::make('note')]);
    }

    protected function content(): array
    {
        return [
            self::refused('top'),
            Form::make('/rmp/save')->key('main')->schema([
                Section::make('S')->headerActions([self::refused('section')])->schema([
                    TextInput::make('title')->hintAction(self::refused('hint'))->suffixAction(self::refused('suffix')),
                ]),
                self::refused('inline'),
            ]),
        ];
    }
}

beforeEach(function (): void {
    RmpPage::$allowed = false;
    Page::route('rmp', RmpPage::class);
});

/** @return array<string, mixed> */
function rmpNode(mixed $test, string $key): array
{
    $find = static function (mixed $node) use (&$find, $key): ?array {
        if (! is_array($node)) {
            return null;
        }

        if (($node['type'] ?? null) === 'action' && ($node['key'] ?? null) === $key) {
            return $node;
        }

        foreach ($node as $child) {
            if (($found = $find($child)) !== null) {
                return $found;
            }
        }

        return null;
    };

    return $find($test->get('/rmp', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope')) ?? [];
}

it('draws every refused modal action wired for its mount pass, and answers that pass with the toast', function (string $key): void {
    $node = rmpNode($this, $key);

    expect($node['props']['opensAfterMount'] ?? null)->toBeTrue()
        ->and($node['props']['reactive'] ?? null)->toBeString();

    $answer = $this->post('/rmp/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => $key, Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk();

    expect(array_column($answer->json('props.oriel.notifications'), 'title'))->toBe(['Not for you']);
})->with(['top', 'section', 'hint', 'suffix', 'inline']);

it('opens a modal action in a form at once for the reader it allows', function (string $key): void {
    RmpPage::$allowed = true;

    $node = rmpNode($this, $key);

    expect($node['props'])->not->toHaveKey('opensAfterMount')
        ->and($node)->toHaveKey('children');
})->with(['top', 'section', 'hint', 'suffix', 'inline']);
