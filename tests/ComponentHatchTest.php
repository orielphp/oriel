<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Custom;
use Oriel\Oriel\Schema\Components\Fields\CustomField;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\CustomComponent;
use Oriel\Oriel\Schema\Envelope;

/**
 * The holder is for a one-off, the base for a type that earns typed setters, and both ride the
 * ordinary {type, props, children, slots} node, because the wire carries data and nothing else.
 */
enum HatchTone: string
{
    case Up = 'up';
}

final class HatchStatCard extends CustomComponent
{
    public function label(string $label): static
    {
        return $this->prop('label', $label);
    }

    public function value(string $value): static
    {
        return $this->prop('value', $value);
    }

    /**
     * A deliberately loosely typed setter, so the base's own prop guard is
     * asserted on the base rather than only through Custom's widening.
     */
    public function meta(mixed $meta): static
    {
        return $this->prop('meta', $meta);
    }

    protected function nodeType(): string
    {
        return 'acme:stat-card';
    }
}

final class HatchCollidingCard extends CustomComponent
{
    protected function nodeType(): string
    {
        return 'text';
    }
}

final class HatchCollidingField extends CustomField
{
    protected function nodeType(): string
    {
        return 'text-input';
    }
}

final class HatchRatingField extends CustomField
{
    protected function nodeType(): string
    {
        return 'acme:rating';
    }

    public function extra(mixed $extra): static
    {
        return $this->prop('extra', $extra);
    }
}

final class HatchMissingTypeCard extends CustomComponent
{
    protected function nodeType(): string
    {
        return '';
    }
}

it('serializes a holder as its own node type with the props it was given', function () {
    $node = Custom::make('acme:stat-card')
        ->prop('label', 'Revenue')
        ->prop('value', '$1,240')
        ->toNode();

    expect($node)->toBe([
        'type' => 'acme:stat-card',
        'props' => ['label' => 'Revenue', 'value' => '$1,240'],
    ]);
});

it('serializes a base subclass to the same node shape as the holder', function () {
    expect(HatchStatCard::make()->label('Revenue')->value('$1,240')->toNode())
        ->toBe(Custom::make('acme:stat-card')->prop('label', 'Revenue')->prop('value', '$1,240')->toNode());
});

it('carries children and named slots through an application-owned type', function () {
    $node = Custom::make('acme:stat-card')
        ->schema([Text::make('Compared with last month')])
        ->slot('footer', [Text::make('Updated hourly')])
        ->toNode();

    expect($node['children'])->toBe([['type' => 'text', 'props' => ['content' => 'Compared with last month']]])
        ->and($node['slots']['footer'])->toBe([['type' => 'text', 'props' => ['content' => 'Updated hourly']]]);
});

it('omits the props key entirely when an application sets none', function () {
    expect(Custom::make('acme:divider')->toNode())->toBe(['type' => 'acme:divider']);
});

it('delivers an application prop verbatim, keeping a null and a false the app set deliberately', function () {
    $node = Custom::make('acme:stat-card')
        ->prop('trend', null)
        ->prop('compact', false)
        ->prop('label', '')
        ->toNode();

    expect($node['props'])->toBe(['trend' => null, 'compact' => false, 'label' => '']);
});

it('resolves a Closure prop at serialization, as every other component does', function () {
    expect(Custom::make('acme:stat-card')->prop('value', fn (): string => '$1,240')->toNode()['props'])
        ->toBe(['value' => '$1,240']);
});

it('refuses a Closure prop that resolves to a value that cannot cross the wire, naming the prop', function () {
    $node = Custom::make('acme:stat-card')->prop('when', fn (): DateTimeImmutable => new DateTimeImmutable('2026-01-01'));

    expect(fn () => $node->toNode())
        ->toThrow(InvalidArgumentException::class, 'The prop "when" carries a value at "when" that cannot cross the wire: an instance of DateTimeImmutable');
});

it('refuses the same on a field, and still serializes a Closure resolving to an allowed value', function () {
    $field = fn (Closure $closure) => HatchRatingField::make('score')->extra($closure);

    expect(fn () => $field(fn (): array => ['at' => new DateTimeImmutable('2026-01-01')])->toNode())
        ->toThrow(InvalidArgumentException::class, 'The prop "extra" carries a value at "extra.at"')
        ->and($field(fn (): array => ['tone' => HatchTone::Up])->toNode()['props']['extra'])->toBe(['tone' => HatchTone::Up]);
});

it('refuses a type that would replace a core component', function () {
    expect(fn () => Custom::make('text'))
        ->toThrow(InvalidArgumentException::class, 'must be a kebab-case name behind a vendor namespace');
});

it('refuses a colliding type declared by a base subclass when it is made, not when it serializes', function () {
    expect(fn () => HatchCollidingCard::make())
        ->toThrow(InvalidArgumentException::class, 'must be a kebab-case name behind a vendor namespace')
        ->and(HatchStatCard::make()->toNode())->toBe(['type' => 'acme:stat-card']);
});

it('refuses a colliding type declared by a field subclass when it is made, not when it serializes', function () {
    expect(fn () => HatchCollidingField::make('body'))
        ->toThrow(InvalidArgumentException::class, 'must be a kebab-case name behind a vendor namespace')
        ->and(HatchRatingField::make('score')->toNode()['type'])->toBe('acme:rating');
});

it('refuses a base subclass whose type is missing when it is made', function () {
    expect(fn () => HatchMissingTypeCard::make())
        ->toThrow(InvalidArgumentException::class, 'needs the wire type its node serialises as');
});

it('refuses every core type a component in this package declares', function () {
    $coreTypes = [];

    foreach (hatchCoreComponentClasses() as $class) {
        try {
            $coreTypes[] = (new ReflectionMethod($class, 'type'))
                ->invoke((new ReflectionClass($class))->newInstanceWithoutConstructor());
        } catch (Throwable) {
            // A type computed from state this bare instance does not have is
            // not a literal name an application could collide with by hand.
        }
    }

    // The positive control: the guard is refusing these because they are
    // unnamespaced, not because it refuses everything.
    expect($coreTypes)->not->toBeEmpty()
        ->and(fn () => Custom::make('acme:text'))->not->toThrow(InvalidArgumentException::class);

    foreach (array_unique($coreTypes) as $coreType) {
        expect(fn () => Custom::make($coreType))->toThrow(InvalidArgumentException::class);
    }
});

it('names the class a scanned file declares, readonly or not', function () {
    expect(hatchDeclaredClass("<?php\nfinal class Card extends Component\n{\n}\n"))->toBe('Card')
        ->and(hatchDeclaredClass("<?php\nfinal readonly class Badge extends Component\n{\n}\n"))->toBe('Badge')
        ->and(hatchDeclaredClass("<?php\nfinal class Helper\n{\n}\n"))->toBeNull();
});

it('refuses a missing type, and says what to pass instead', function () {
    expect(fn () => Custom::make())
        ->toThrow(InvalidArgumentException::class, 'needs the wire type its node serialises as');
});

it('refuses a malformed type', function (string $type) {
    expect(fn () => Custom::make($type))->toThrow(InvalidArgumentException::class);
})->with(['Acme:StatCard', 'acme:stat_card', 'acme:', ':stat-card', 'acme:x:y', 'acme:stat-card ', '1acme:x', '']);

it('accepts a well-formed namespaced type', function (string $type) {
    expect(Custom::make($type)->toNode()['type'])->toBe($type);
})->with(['acme:stat-card', 'acme-co:stat-card', 'a:b', 'playground:deliberately-unregistered']);

it('refuses a prop value that cannot cross the wire intact', function () {
    // Measured rather than assumed: DateTimeImmutable is NOT JsonSerializable,
    // so without this guard it ships {"date":...,"timezone_type":...} to a
    // component expecting a formatted string, silently.
    expect(new DateTimeImmutable)->not->toBeInstanceOf(JsonSerializable::class);

    expect(fn () => Custom::make('acme:stat-card')->prop('measured', new DateTimeImmutable))
        ->toThrow(InvalidArgumentException::class, 'cannot cross the wire');
});

it('refuses an unwireable value nested inside an array, naming its path', function () {
    expect(fn () => Custom::make('acme:stat-card')->prop('series', ['points' => [new DateTimeImmutable]]))
        ->toThrow(InvalidArgumentException::class, 'series.points.0');
});

it('accepts every value shape that does cross the wire intact', function () {
    $node = Custom::make('acme:stat-card')
        ->prop('scalars', ['a', 1, 1.5, true, null])
        ->prop('enum', HatchTone::Up)
        ->prop('object', new stdClass)
        ->prop('serializable', new class implements JsonSerializable
        {
            public function jsonSerialize(): array
            {
                return ['ok' => true];
            }
        })
        ->toNode();

    expect(json_decode(json_encode($node, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR)['props'])
        ->toBe([
            'scalars' => ['a', 1, 1.5, true, null],
            'enum' => 'up',
            'object' => [],
            'serializable' => ['ok' => true],
        ]);
});

it('refuses an empty prop name', function () {
    expect(fn () => Custom::make('acme:stat-card')->prop('', 'Revenue'))
        ->toThrow(InvalidArgumentException::class, 'non-empty name');
});

it('guards a base subclass prop through the same path the holder uses', function () {
    expect(fn () => HatchStatCard::make()->meta(new DateTimeImmutable))
        ->toThrow(InvalidArgumentException::class, 'cannot cross the wire');
});

it('places an application node anywhere a core node goes', function () {
    $envelope = Envelope::make(Custom::make('acme:stat-card')->prop('label', 'Revenue'))->toArray();

    expect($envelope['schema']['type'])->toBe('acme:stat-card');
});

it('lets an application configure its own type globally, as every core type can be', function () {
    Custom::configureUsing(fn (Custom $custom) => $custom->prop('theme', 'compact'));

    try {
        expect(Custom::make('acme:stat-card')->toNode()['props'])->toBe(['theme' => 'compact']);
    } finally {
        Custom::flushConfiguration();
    }
});

/**
 * Every concrete Component in this package, so the collision guard is asserted
 * against the real core vocabulary rather than a list copied into a test.
 *
 * @return list<class-string<Component>>
 */
function hatchCoreComponentClasses(): array
{
    $classes = [];
    $directory = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../src/Schema'));

    foreach ($directory as $file) {
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
            continue;
        }

        $contents = (string) file_get_contents($file->getPathname());

        if (preg_match('/^namespace ([^;]+);/m', $contents, $namespace) !== 1 || hatchDeclaredClass($contents) === null) {
            continue;
        }

        $class = $namespace[1].'\\'.hatchDeclaredClass($contents);

        if (class_exists($class) && is_subclass_of($class, Component::class) && ! is_subclass_of($class, CustomComponent::class)) {
            $classes[] = $class;
        }
    }

    return $classes;
}

function hatchDeclaredClass(string $contents): ?string
{
    return preg_match('/^final (?:readonly )?class (\w+) extends/m', $contents, $name) === 1 ? $name[1] : null;
}
