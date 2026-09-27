<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;

/*
 * ADR-0112 D5 carried to the count levers: a contradiction between plain counts can never be
 * right and is refused at build, while a count a closure decides is followed. Validation is where
 * a closure's count holds, so it has to be compiled there: a closure count used to derive no rule
 * at all, and the reader's limit was a client affordance only.
 */

function countedRepeater(): Repeater
{
    return Repeater::make('items')->schema([TextInput::make('title')->required()]);
}

function countedBuilder(): Builder
{
    return Builder::make('content')->blocks([Block::make('text')->schema([TextInput::make('body')])]);
}

/** @param array<string, mixed> $body */
function countErrors(Form $form, array $body): array
{
    $request = Request::create('/x', 'POST', $body);

    return Validator::make($body, $form->getValidationRules($request))->errors()->toArray();
}

it('refuses a contradiction between plain counts, as before', function (): void {
    expect(fn (): array => countedRepeater()->minItems(3)->maxItems(2)->toNode())
        ->toThrow(InvalidArgumentException::class, 'is below minItems')
        ->and(fn (): array => countedRepeater()->defaultItems(4)->maxItems(2)->toNode())
        ->toThrow(InvalidArgumentException::class, 'above maxItems')
        ->and(fn (): array => countedRepeater()->defaultItems(0)->minItems(1)->toNode())
        ->toThrow(InvalidArgumentException::class, 'below minItems')
        ->and(fn (): array => countedBuilder()->minItems(3)->maxItems(2)->toNode())
        ->toThrow(InvalidArgumentException::class, 'is below minItems');
});

it('defers a contradiction a closure decides to validation rather than refusing the build', function (): void {
    expect(countedRepeater()->defaultItems(2)->minItems(fn (): int => 3)->maxItems(2)->toNode()['props'])
        ->toMatchArray(['minItems' => 3, 'maxItems' => 2])
        ->and(countedRepeater()->defaultItems(3)->minItems(3)->maxItems(fn (): int => 2)->toNode()['props'])
        ->toMatchArray(['minItems' => 3, 'maxItems' => 2])
        ->and(countedRepeater()->defaultItems(4)->maxItems(fn (): int => 2)->toNode()['props'])
        ->toMatchArray(['maxItems' => 2])
        ->and(countedRepeater()->defaultItems(0)->minItems(fn (): int => 1)->toNode()['props'])
        ->toMatchArray(['minItems' => 1])
        ->and(countedBuilder()->minItems(fn (): int => 3)->maxItems(2)->toNode()['props'])
        ->toMatchArray(['minItems' => 3, 'maxItems' => 2]);
});

it('compiles a closure count into the rules, so validation holds it', function (): void {
    $repeater = Form::make('/x')->schema([countedRepeater()->minItems(fn (): int => 2)->maxItems(fn (): int => 3)]);
    $builder = Form::make('/x')->schema([countedBuilder()->minItems(fn (): int => 1)->maxItems(fn (): int => 2)]);

    expect($repeater->getValidationRules(Request::create('/x', 'POST', ['items' => []]))['items'])
        ->toBe(['nullable', 'array', 'min:2', 'max:3'])
        ->and($builder->getValidationRules(Request::create('/x', 'POST', ['content' => []]))['content'])
        ->toBe(['nullable', 'array', 'min:1', 'max:2']);
});

it('reports the deferred contradiction on every submission, never a silent pass', function (): void {
    $form = Form::make('/x')->schema([countedRepeater()->minItems(fn (): int => 3)->maxItems(2)]);

    expect(countErrors($form, ['items' => [['title' => 'a'], ['title' => 'b']]]))->toHaveKey('items')
        ->and(countErrors($form, ['items' => [['title' => 'a'], ['title' => 'b'], ['title' => 'c']]]))->toHaveKey('items');
});

it('compiles no rules for a row past a closure maxItems, as for a plain one', function (): void {
    $rows = [['title' => 'a'], ['title' => 'b'], ['title' => '']];

    $plain = countErrors(Form::make('/x')->schema([countedRepeater()->maxItems(2)]), ['items' => $rows]);
    $closure = countErrors(Form::make('/x')->schema([countedRepeater()->maxItems(fn (): int => 2)]), ['items' => $rows]);

    expect($plain)->toHaveKey('items')->not->toHaveKey('items.2.title')
        ->and($closure)->toHaveKey('items')->not->toHaveKey('items.2.title');
});

it('walks no row past maxItems when judging undehydrated values, so forged rows buy no work', function (Closure|int $max): void {
    $walks = function (int $rows) use ($max): int {
        $counter = new stdClass;
        $counter->n = 0;
        $form = Form::make('/x')->schema([
            Repeater::make('items')->schema([
                TextInput::make('title'),
                TextInput::make('note')->dehydrated(function () use ($counter): bool {
                    $counter->n++;

                    return false;
                }),
            ])->maxItems($max),
        ]);
        $body = ['items' => array_fill(0, $rows, ['title' => 't', 'note' => 'n'])];

        $form->getValidationRules(Request::create('/x', 'POST', $body));

        return $counter->n;
    };

    expect($walks(3))->toBeGreaterThan(0)
        ->and($walks(50))->toBe($walks(3));
})->with(['a plain cap' => [2], 'a closure cap' => [fn (): int => 2]]);
