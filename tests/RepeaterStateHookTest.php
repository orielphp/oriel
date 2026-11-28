<?php

declare(strict_types=1);

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;

/*
 * v5 runs a repeater's afterStateUpdated() from its add, add between, clone, delete, move and
 * reorder actions (`Repeater.php` getAddAction() to getReorderAction()), so a live repeater can
 * set another field when a row comes or goes, as the demo's expense total does. Oriel's
 * renderer sends that change as the repeater's own reactive pass.
 */

class RshPage extends Page
{
    public static int $calls = 0;

    protected function content(): array
    {
        return [
            Form::make('/rsh/orders')->key('order')->schema([
                Repeater::make('items')
                    ->schema([TextInput::make('amount')->live()])
                    ->afterStateUpdated(function (Get $get, Set $set): void {
                        self::$calls++;
                        $set('total', (string) array_sum(array_map(static fn (array $item): float => (float) ($item['amount'] ?? 0), $get('items') ?? [])));
                    }),
                TextInput::make('total'),
            ]),
        ];
    }
}

beforeEach(function (): void {
    RshPage::$calls = 0;
    Page::route('rsh', RshPage::class);
});

/** @return array<string, mixed> */
function rshPass(mixed $test, array $items, ?string $updated): array
{
    return $test->post('/rsh/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => 'order', 'state' => ['items' => $items, 'total' => ''], 'updated' => $updated]], [
        'X-Inertia' => 'true', 'X-Inertia-Version' => '1', 'X-Inertia-Partial-Component' => 'OrielPage', 'X-Inertia-Partial-Data' => Page::FORM_SCOPE_PROP,
    ])->assertOk()->json('props.'.Page::FORM_SCOPE_PROP);
}

/** @param  array<mixed>  $tree */
function rshTotal(array $tree): mixed
{
    $walk = static function (array $nodes) use (&$walk): mixed {
        foreach ($nodes as $node) {
            if (($node['props']['name'] ?? null) === 'total') {
                return $node['props']['value'] ?? $node['props']['default'] ?? null;
            }

            if (($found = $walk($node['children'] ?? [])) !== null) {
                return $found;
            }
        }

        return null;
    };

    return $walk($tree['children'] ?? []);
}

it('runs a repeater\'s afterStateUpdated on its own pass, a row added or deleted, and writes the other field', function (): void {
    $form = rshPass($this, [['amount' => '10'], ['amount' => '5']], 'items');

    expect(RshPage::$calls)->toBe(1)
        ->and($form['props']['reactiveWrites'] ?? [])->toContain('total');

    $form = rshPass($this, [['amount' => '10']], 'items');

    expect(RshPage::$calls)->toBe(2)
        ->and(json_encode($form))->toContain('"10"');
});

it('runs no repeater hook on a pass that names no field', function (): void {
    rshPass($this, [['amount' => '10']], null);

    expect(RshPage::$calls)->toBe(0);
});

it('marks a repeater with afterStateUpdated so the browser sends its pass on add, delete, clone and reorder, and a live one or one without the hook not', function (): void {
    $repeater = fn (): Repeater => Repeater::make('items')->schema([TextInput::make('amount')]);
    $props = fn (Repeater $field): array => Form::make('/x')->reactive('/x/r')->schema([$field])->toNode()['children'][0]['props'];

    expect($props($repeater()->afterStateUpdated(fn () => null))['liveItems'] ?? null)->toBeTrue()
        ->and($props($repeater()))->not->toHaveKey('liveItems')
        ->and($props($repeater()->live()->afterStateUpdated(fn () => null)))->not->toHaveKey('liveItems');
});
