<?php

declare(strict_types=1);

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Fields\Slider;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Envelope;
use Oriel\Oriel\Testing\SchemaAssertions;
use PHPUnit\Framework\AssertionFailedError;

function keyedSchemaNode(): array
{
    return Form::make()->schema([
        Section::make('Contact')->key('contact')->schema([
            TextInput::make('email')->default('a@example.test'),
        ]),
    ])->toNode();
}

it('finds a nameless component by its key and still finds a field by its name', function (): void {
    $node = keyedSchemaNode();

    SchemaAssertions::assertSchemaComponentExists($node, 'contact');
    SchemaAssertions::assertSchemaComponentExists($node, 'email');
    SchemaAssertions::assertSchemaComponentDoesNotExist($node, 'no-such-key');
});

it('lists a keyed component among the addressable names', function (): void {
    expect(SchemaAssertions::schemaComponentNames(keyedSchemaNode()))->toContain('contact', 'email');
});

it('asserts a state is not set, failing on the state that is', function (): void {
    $node = keyedSchemaNode();

    SchemaAssertions::assertSchemaComponentStateNotSet($node, 'email', 'other@example.test');

    expect(fn () => SchemaAssertions::assertSchemaComponentStateNotSet($node, 'email', 'a@example.test'))
        ->toThrow(AssertionFailedError::class)
        ->and(fn () => SchemaAssertions::assertSchemaComponentStateNotSet($node, 'missing', 'x'))
        ->toThrow(AssertionFailedError::class);
});

function assertionsPage(): Page
{
    return new class extends Page
    {
        protected function content(): array
        {
            return [Form::make()->schema([TextInput::make('email')->default('a@example.test')])];
        }
    };
}

it('takes a component, an envelope or a page where it took a node', function (): void {
    $form = Form::make()->schema([TextInput::make('email')->default('a@example.test')]);
    $subjects = [$form, Envelope::make($form), assertionsPage()];

    foreach ($subjects as $subject) {
        SchemaAssertions::assertSchemaComponentExists($subject, 'email');
        SchemaAssertions::assertSchemaComponentDoesNotExist($subject, 'phone');
        SchemaAssertions::assertSchemaStateSet($subject, ['email' => 'a@example.test']);
        SchemaAssertions::assertSchemaComponentStateSet($subject, 'email', 'a@example.test');
        SchemaAssertions::assertSchemaComponentStateNotSet($subject, 'email', 'other@example.test');

        expect(SchemaAssertions::schemaComponentNames($subject))->toContain('email')
            ->and(SchemaAssertions::schemaComponent($subject, 'email')['type'])->toBe('text-input')
            ->and(SchemaAssertions::schemaComponentsOfType($subject, 'text-input'))->toHaveCount(1);
    }
});

it('fails on a page the same way it fails on a node', function (): void {
    expect(fn () => SchemaAssertions::assertSchemaComponentExists(assertionsPage(), 'phone'))
        ->toThrow(AssertionFailedError::class, 'Present names: email')
        ->and(fn () => SchemaAssertions::assertSchemaComponentDoesNotExist(assertionsPage(), 'email'))
        ->toThrow(AssertionFailedError::class);
});

it('asserts a state is set, failing on a state that is not and on a missing component', function (): void {
    $node = keyedSchemaNode();

    SchemaAssertions::assertSchemaComponentStateSet($node, 'email', 'a@example.test');

    expect(fn () => SchemaAssertions::assertSchemaComponentStateSet($node, 'email', 'other@example.test'))
        ->toThrow(AssertionFailedError::class, 'Failed asserting that [email] carries the expected state.')
        ->and(fn () => SchemaAssertions::assertSchemaComponentStateSet($node, 'missing', 'x'))
        ->toThrow(AssertionFailedError::class, 'no schema component of that name exists');
});

it('compares state loosely in both directions, as v5 does', function (): void {
    $node = Form::make()->schema([Slider::make('quantity')->default(3)])->toNode();

    SchemaAssertions::assertSchemaStateSet($node, ['quantity' => '3']);

    expect(fn () => SchemaAssertions::assertSchemaComponentStateNotSet($node, 'quantity', '3'))
        ->toThrow(AssertionFailedError::class)
        ->and(fn () => SchemaAssertions::assertSchemaStateSet($node, ['quantity' => '4']))
        ->toThrow(AssertionFailedError::class);
});

it('hands a state closure every serialized default keyed by name, and asserts what it returns', function (): void {
    $seen = [];
    $node = Form::make()->schema([
        TextInput::make('email')->default('a@example.test'),
        TextInput::make('phone'),
    ])->toNode();

    SchemaAssertions::assertSchemaStateSet($node, function (array $state) use (&$seen): array {
        $seen = $state;

        return ['email' => $state['email']];
    });

    expect($seen)->toBe(['email' => 'a@example.test'])
        ->and(fn () => SchemaAssertions::assertSchemaStateSet($node, fn (array $state): array => ['email' => strtoupper((string) $state['email'])]))
        ->toThrow(AssertionFailedError::class, 'Failed asserting that [email] carries the expected state.');
});
