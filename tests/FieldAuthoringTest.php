<?php

declare(strict_types=1);

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Request;
use Oriel\Oriel\Schema\Components\Fields\CustomField;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Envelope;

/**
 * Application-owned fields: the hatch's field half. A field carries a name, joins the validation
 * walk, and enters the set a save may write, each a walk gated on `instanceof Field`, so the base
 * sits in the Field branch of the hierarchy while carrying the CustomComponent branch's guards.
 * That is CustomField.
 */
final class AuthoredRating extends CustomField
{
    public function max(int $max): static
    {
        return $this->prop('max', $max);
    }

    /**
     * A deliberately loosely typed setter, so the wire-value guard is asserted
     * on this branch rather than only on the display one.
     */
    public function meta(mixed $meta): static
    {
        return $this->prop('meta', $meta);
    }

    protected function nodeType(): string
    {
        return 'acme:rating';
    }
}

/**
 * The object-valued leaf: one name, a structured value. The trial consumer's address is this shape, not an item
 * collection.
 */
final class AuthoredAddress extends CustomField
{
    public function default(array|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, []);
    }

    protected function nodeType(): string
    {
        return 'acme:address';
    }
}

final class CollidingAuthoredField extends CustomField
{
    protected function nodeType(): string
    {
        return 'text-input';
    }
}

/**
 * Its type is settable so one class can stand in for a whole data set.
 * `Component::__construct()` is final, so the declared type rides a static
 * rather than a constructor argument.
 */
final class DeclaredTypeField extends CustomField
{
    public static string $declared = 'acme:declared';

    protected function nodeType(): string
    {
        return self::$declared;
    }
}

it('is a Field, which is what every walk in the package gates on', function () {
    expect(AuthoredRating::make('score'))->toBeInstanceOf(Field::class);
});

it('takes its name the way every core field does, and refuses an empty one', function () {
    expect(AuthoredRating::make('score')->toNode()['props']['name'])->toBe('score');

    expect(fn () => AuthoredRating::make(''))
        ->toThrow(InvalidArgumentException::class, 'A field requires a non-empty name.');
});

it('serializes as its own namespaced type beside the core field props', function () {
    $node = AuthoredRating::make('score')->label('Score')->max(5)->toNode();

    expect($node)->toBe([
        'type' => 'acme:rating',
        'props' => ['name' => 'score', 'label' => 'Score', 'max' => 5],
    ]);
});

it('refuses a type that would replace a core field', function () {
    expect(fn () => CollidingAuthoredField::make('body')->toNode())
        ->toThrow(InvalidArgumentException::class, 'Core types carry no colon');
});

it('refuses a malformed or missing type on this branch too', function (string $type) {
    DeclaredTypeField::$declared = $type;

    expect(fn () => DeclaredTypeField::make('x')->toNode())->toThrow(InvalidArgumentException::class);
})->with(['', 'rating', 'Acme:rating', 'acme:', 'acme:rating:extra']);

it('accepts a well-formed namespaced type on this branch', function (string $type) {
    DeclaredTypeField::$declared = $type;

    expect(DeclaredTypeField::make('x')->toNode()['type'])->toBe($type);
})->with(['acme:rating', 'acme-co:star-rating', 'a:b']);

it('refuses a prop value that cannot cross the wire intact', function () {
    expect(fn () => AuthoredRating::make('score')->meta(new DateTimeImmutable))
        ->toThrow(InvalidArgumentException::class, 'cannot cross the wire');
});

it('enters the savable set and the declared set, as a core field does', function () {
    $form = Form::make('/save')
        ->schema([
            TextInput::make('title'),
            Section::make()->schema([AuthoredRating::make('score')]),
        ]);

    expect($form->declaredFieldNames())->toBe(['title', 'score'])
        ->and($form->savableFieldNames())->toBe(['title', 'score']);
});

it('leaves the savable set when it is disabled, as a core field does', function () {
    $form = Form::make('/save')->schema([AuthoredRating::make('score')->disabled()]);

    expect($form->declaredFieldNames())->toBe(['score'])
        ->and($form->savableFieldNames())->toBe([]);
});

it('assembles its own rules in the same order a core field does', function () {
    $rule = new class implements ValidationRule
    {
        public function validate(string $attribute, mixed $value, Closure $fail): void {}
    };

    $field = AuthoredAddress::make('address')->required()->rules(['array', $rule]);

    expect($field->getValidationRules())->toBe(['required', 'array', $rule]);
});

it('composes those rules into the FORM walk under its own name, which is the ADR-0073 seam', function () {
    $form = Form::make('/save')->schema([
        TextInput::make('title')->required(),
        Section::make()->schema([AuthoredAddress::make('address')->required()->rules(['array'])]),
    ]);

    $rules = $form->getValidationRules(Request::create('/save', 'POST', []));

    expect($rules)->toHaveKey('address')
        ->and($rules['address'])->toBe(['required', 'array']);
});

it('carries a validation attribute into the walk, so its messages read as the author wrote them', function () {
    $form = Form::make('/save')
        ->schema([AuthoredRating::make('score')->validationAttribute('overall score')]);

    expect($form->getValidationAttributes(Request::create('/save', 'POST', [])))
        ->toBe(['score' => 'overall score']);
});

it('holds a structured value under one name, which is the object-valued leaf', function () {
    $node = AuthoredAddress::make('address')
        ->default(['street' => '1 Main St', 'city' => 'Colombo'])
        ->toNode();

    expect($node['props']['default'])->toBe(['street' => '1 Main St', 'city' => 'Colombo']);
});

it('keeps a structured value a form fill hands it, beside the scalar a fill already kept', function () {
    $form = Form::make('/save')->schema([AuthoredAddress::make('address'), AuthoredRating::make('score')])
        ->fill(['address' => ['street' => '1 Main St', 'city' => 'Colombo'], 'score' => 4]);

    $children = $form->toNode()['children'];

    expect($children[0]['props']['default'])->toBe(['street' => '1 Main St', 'city' => 'Colombo'])
        ->and($children[1]['props']['default'])->toBe(4);
});

it('clears the default when the fill holds an empty structure', function () {
    $node = Form::make('/save')->schema([AuthoredAddress::make('address')->default(['city' => 'Colombo'])])
        ->fill(['address' => []])
        ->toNode();

    expect($node['children'][0]['props'])->not->toHaveKey('default')
        ->and(AuthoredAddress::make('address')->default(['city' => 'Colombo'])->toNode()['props'])->toHaveKey('default');
});

it('is a leaf in the seed walk, so it never declares names beneath itself', function () {
    $field = AuthoredAddress::make('address');

    expect($field->seedComponents())->toBe([$field]);
});

it('rides the ordinary envelope with no protocol change', function () {
    $envelope = Envelope::make(Form::make('/save')->schema([AuthoredRating::make('score')->max(5)]));

    expect($envelope->jsonSerialize()['schema']['children'][0])->toBe([
        'type' => 'acme:rating',
        'props' => ['name' => 'score', 'max' => 5],
    ]);
});
