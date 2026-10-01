<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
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
