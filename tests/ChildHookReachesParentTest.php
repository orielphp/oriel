<?php

declare(strict_types=1);

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Utilities\Set;

/*
 * v5's `callAfterStateUpdated()` (schemas `Components/Concerns/HasState.php`) runs a field's own
 * hooks and then its container's parent component's, up the tree, so a field inside a repeater
 * item also runs its repeater's afterStateUpdated, as the demo's expense total relies on.
 */

class ChrPage extends Page
{
    /** @var list<string> */
    public static array $ran = [];

    /** @var array<string, mixed> */
    public static array $states = [];

    protected function content(): array
    {
        $record = static function (string $name): Closure {
            return static function (mixed $state) use ($name): void {
                ChrPage::$ran[] = $name;
                ChrPage::$states[$name] = $state;
            };
        };

        return [
            Form::make('/chr')->key('chr')->schema([
                Repeater::make('items')
                    ->schema([TextInput::make('amount')->live()->afterStateUpdated($record('amount'))])
                    ->afterStateUpdated(static function (mixed $state, Set $set) use ($record): void {
                        $record('items')($state);
                        $set('total', (string) array_sum(array_map(static fn (array $item): float => (float) ($item['amount'] ?? 0), is_array($state) ? $state : [])));
                    }),
                TextInput::make('total'),
                Builder::make('blocks')
                    ->blocks([Block::make('heading')->schema([TextInput::make('title')->live()])])
                    ->afterStateUpdated($record('blocks')),
            ]),
        ];
    }
}

beforeEach(function (): void {
    ChrPage::$ran = [];
    ChrPage::$states = [];
    Page::route('chr', ChrPage::class);
});

/** @param  array<string, mixed>  $state */
function chrPass(mixed $test, array $state, ?string $updated): array
{
    return $test->post('/chr/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => 'chr', 'state' => [...['items' => [], 'total' => '', 'blocks' => []], ...$state], 'updated' => $updated]], [
        'X-Inertia' => 'true', 'X-Inertia-Version' => '1', 'X-Inertia-Partial-Component' => 'OrielPage', 'X-Inertia-Partial-Data' => Page::FORM_SCOPE_PROP,
    ])->assertOk()->json('props.'.Page::FORM_SCOPE_PROP);
}

it('runs the repeater\'s hook after its item field\'s, with the repeater\'s whole new state, and writes what it sets', function (): void {
    $form = chrPass($this, ['items' => [['amount' => '10'], ['amount' => '5']]], 'items.1.amount');

    expect(ChrPage::$ran)->toBe(['amount', 'items'])
        ->and(ChrPage::$states['items'])->toBe([['amount' => '10'], ['amount' => '5']])
        ->and($form['props']['reactiveWrites'] ?? [])->toContain('total');
});

it('runs a builder\'s hook when a field inside one of its blocks changes', function (): void {
    chrPass($this, ['blocks' => [['type' => 'heading', 'data' => ['title' => 'Hi']]]], 'blocks.0.data.title');

    expect(ChrPage::$ran)->toBe(['blocks']);
});

it('runs only the repeater\'s own hook on its own pass, and nothing on a pass naming no field', function (): void {
    chrPass($this, ['items' => [['amount' => '10']]], 'items');
    expect(ChrPage::$ran)->toBe(['items']);

    ChrPage::$ran = [];
    chrPass($this, ['items' => [['amount' => '10']]], null);
    expect(ChrPage::$ran)->toBe([]);
});
