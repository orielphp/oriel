<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Actions;
use Oriel\Oriel\Schema\Components\Callout;
use Oriel\Oriel\Schema\Components\EmptyState;
use Oriel\Oriel\Schema\Components\Fieldset;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\FusedGroup;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Icon;
use Oriel\Oriel\Schema\Components\Image;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\UnorderedList;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;
use Oriel\Oriel\Schema\Concerns\CanReceiveExtraAttributes;

// v5's base extraAttributes() on the layout containers, the form root and the display primes. One shape for the family: the bag
// rides the node as `extraAttributes`, only when set, behind the shared belt.

function containerMakers(): array
{
    return [
        'section' => fn () => Section::make('S'),
        'grid' => fn () => Grid::make(),
        'flex' => fn () => Flex::make([Text::make('t')]),
        'actions' => fn () => Actions::make([Action::make('a')]),
        'fieldset' => fn () => Fieldset::make('F'),
        'tabs' => fn () => Tabs::make()->schema([Tab::make('A')]),
        'tab' => fn () => Tab::make('A'),
        'wizard' => fn () => Wizard::make()->schema([Step::make('One')]),
        'step' => fn () => Step::make('One'),
        'callout' => fn () => Callout::make('C'),
        'empty state' => fn () => EmptyState::make('E'),
        'fused group' => fn () => FusedGroup::make(),
        'infolist' => fn () => Infolist::make(),
        'form' => fn () => Form::make(),
        'text' => fn () => Text::make('t'),
        'badge' => fn () => Text::make('t')->badge(),
        'icon' => fn () => Icon::make('check'),
        'image' => fn () => Image::make('/a.png', 'A'),
        'unordered list' => fn () => UnorderedList::make([Text::make('a')]),
        'stat' => fn () => Stat::make('Label', 'Value'),
    ];
}

function containerProps(Component $component): array
{
    return json_decode((string) json_encode(($component->toNode()['props'] ?? [])), true);
}

dataset('containers', array_map(static fn (Closure $make): array => [$make], containerMakers()));

it('covers every container that uses the concern, so a new one without a test fails here', function (): void {
    $users = [];

    // The fields have their own table in FieldExtraAttributesTest.
    foreach (glob(__DIR__.'/../src/Schema/Components/{,*/}*.php', GLOB_BRACE) as $file) {
        $class = 'Oriel\\Oriel\\Schema\\Components\\'.str_replace('/', '\\', substr($file, strlen(__DIR__.'/../src/Schema/Components/'), -4));

        if (str_starts_with($class, 'Oriel\\Oriel\\Schema\\Components\\Fields\\')) {
            continue;
        }

        if (class_exists($class) && in_array(CanReceiveExtraAttributes::class, class_uses_recursive($class), true)) {
            $users[] = $class;
        }
    }

    $covered = array_map(static fn (Closure $make): string => $make()::class, array_values(containerMakers()));

    expect(array_values(array_diff($users, $covered)))->toBe([])
        ->and(array_unique($covered))->toHaveCount(19);
});

it('sends a bag only when the author set one', function (Closure $make): void {
    expect(containerProps($make()))->not->toHaveKey('extraAttributes')
        ->and(containerProps($make()->extraAttributes(['data-testid' => 'x']))['extraAttributes'])->toBe(['data-testid' => 'x']);
})->with('containers');

it('runs the belt and passes hostile values raw', function (Closure $make): void {
    $hostile = ['onclick' => 'alert(1)', 'style' => 'position:fixed;inset:0', 'srcdoc' => '<b>'];

    expect(containerProps($make()->extraAttributes($hostile))['extraAttributes'])->toBe($hostile);

    foreach (['a b', 'a>b', 'innerHTML', 'onVnodeMounted', '__proto__', 'key'] as $name) {
        expect(fn () => $make()->extraAttributes([$name => 'x']), $name)->toThrow(InvalidArgumentException::class);
    }
})->with('containers');
