# Testing a schema

Oriel serializes a schema to a node, so a test can ask the node whether a component exists and what state it carries, without walking children and slots by position. The assertions live on `SchemaAssertions` and take the serialized node as their first argument.

## Finding a component

A field is addressed by its name. A component with no name, such as a section, a grid or a text, is addressed by the `key()` its author gave it.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Testing\SchemaAssertions;

$node = Form::make()
    ->schema([
        Section::make('Contact')
            ->key('contact')
            ->schema([
                TextInput::make('email')->default('a@example.test'),
            ]),
    ])
    ->toNode();

SchemaAssertions::assertSchemaComponentExists($node, 'contact');
SchemaAssertions::assertSchemaComponentExists($node, 'email');
SchemaAssertions::assertSchemaComponentDoesNotExist($node, 'phone');
```

The walk covers children and every named slot, so a repeater template, a modal body and a section footer are found too. A failed assertion lists every name it could find.

## Checking state

`assertSchemaStateSet()` takes a map of name to expected state and compares it with the value each field serializes as its default. `assertSchemaComponentStateNotSet()` asserts the opposite for one component.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Testing\SchemaAssertions;

$node = Form::make()
    ->schema([
        TextInput::make('email')->default('a@example.test'),
    ])
    ->toNode();

SchemaAssertions::assertSchemaStateSet($node, ['email' => 'a@example.test']);
SchemaAssertions::assertSchemaComponentStateNotSet($node, 'email', 'other@example.test');
```

## Hidden components

A component that is not visible is left out of the serialized node, so there is no separate visible or hidden assertion. Use `assertSchemaComponentDoesNotExist()` to prove a component was not sent. A field marked `hidden()` is different: it is on the node and carries its value, and is found normally.
