<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Utilities\Set;

/*
 * A reactive body names a modal's action by a non empty string, or names none. A body whose
 * action name is empty or not a string is forged (the renderer never sends one), and neither the
 * page form's scope nor the form scope answers it with a form's state.
 */

class RfaPage extends Page
{
    protected function content(): array
    {
        return [
            Form::make('/rfa/save')->key('order')->schema([
                Repeater::make('items')->schema([TextInput::make('sku')->live()]),
                Action::make('Reset')->action(fn (Set $set) => $set('items', [])),
            ]),
        ];
    }
}

beforeEach(function (): void {
    Page::route('rfa', RfaPage::class);
    // The default stack turns an empty string into null before the page reads it, so the empty
    // name reaches the page only on an app that removed the middleware.
    $this->withoutMiddleware(ConvertEmptyStringsToNull::class);
});

/** Posts one reactive body and returns the props of the partial answer asked for. */
function rfaAnswer(mixed $test, array $body, string $prop): mixed
{
    return $test->post('/rfa/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => $body], [
        'X-Inertia' => 'true', 'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Component' => 'OrielPage',
        'X-Inertia-Partial-Data' => $prop,
    ])->assertOk()->json('props.'.$prop);
}

/** @param  array<mixed>  $tree */
function rfaItems(array $tree): int
{
    $count = ($tree['type'] ?? null) === 'repeater-item' ? 1 : 0;

    foreach ($tree as $value) {
        if (is_array($value)) {
            $count += rfaItems($value);
        }
    }

    return $count;
}

$state = ['items' => [['sku' => 'a'], ['sku' => 'b']]];

it('hands the form it names its state when the body names no action', function () use ($state): void {
    $form = rfaAnswer($this, ['state' => $state, 'updated' => null, Page::REACTIVE_FORM_KEY => 'order'], Page::FORM_SCOPE_PROP);

    expect(rfaItems($form))->toBe(3);
});

it('hands no state to a page form when the action name is empty or not a string', function (mixed $action) use ($state): void {
    $envelope = rfaAnswer($this, ['state' => $state, 'updated' => null, Page::REACTIVE_FORM_KEY => 'order', Page::REACTIVE_ACTION_KEY => $action], 'envelope');

    // The page's own two items (the template and its default), not the template and the two rows the body held.
    expect(rfaItems($envelope))->toBe(2);
})->with(['empty' => '', 'array' => [['x']], 'number' => 7, 'false' => false]);

it('answers the form scope with no form when the action name is empty or not a string', function (mixed $action) use ($state): void {
    expect(rfaAnswer($this, ['state' => $state, 'updated' => null, Page::REACTIVE_FORM_KEY => 'order', Page::REACTIVE_ACTION_KEY => $action], Page::FORM_SCOPE_PROP))->toBeNull();
})->with(['empty' => '', 'array' => [['x']], 'number' => 7, 'false' => false]);
