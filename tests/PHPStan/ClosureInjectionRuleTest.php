<?php

declare(strict_types=1);

namespace Oriel\Oriel\Tests\PHPStan;

use Oriel\Oriel\PHPStan\ClosureBags;
use Oriel\Oriel\PHPStan\ClosureInjectionRule;
use Oriel\Oriel\Schema\Columns\ColumnGroup;
use Oriel\Oriel\Schema\Columns\Summarizers\Count;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Columns\TextInputColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Filters\Filter;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/** @extends RuleTestCase<ClosureInjectionRule> */
final class ClosureInjectionRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new ClosureInjectionRule(self::getContainer()->getByType(ReflectionProvider::class));
    }

    public function test_reports_what_the_evaluator_would_refuse_or_misread(): void
    {
        $this->analyse([__DIR__.'/data/reports.php'], [
            [self::unknown('Component::visible', 'gett', TextInput::class, throws: true), 20],
            [self::unknown('Field::label', 'operaton', TextInput::class, throws: false), 21],
            [self::unknown('Field::label', 'stat', TextInput::class, throws: false), 22],
            [self::unknown('Component::visible', 'gett', TextInput::class, throws: true), 23],
            [self::unknown('Component::visible', 'recrod', Action::class, throws: true), 24],
            [self::unknown('Column::label', 'recrod', TextColumn::class, throws: true), 25],
            [self::unknown('BaseFilter::label', 'foo', Filter::class, throws: true), 26],
            [self::unknown('Summarizer::label', 'record', Count::class, throws: true), 27],
            [self::unknown('ColumnGroup::make', 'typo', ColumnGroup::class, throws: true), 28],
            [self::unknown('Select::options', 'serach', Select::class, throws: false), 29],
            ['The closure passed to Component::visible() takes $record as string, but the evaluator injects array|Illuminate\Database\Eloquent\Model|null there.', 30],
            ['The closure passed to Component::visible() takes $set as Oriel\Oriel\Schema\Components\Utilities\Get, but the evaluator injects Oriel\Oriel\Schema\Components\Utilities\Set there.', 31],
            ['The closure passed to Component::visible() takes $operation as int, but the evaluator injects string|null there.', 32],
            ['The closure passed to Field::label() returns int, but the setter takes string.', 33],
            ['The closure passed to Table::selectable() returns string, but the setter takes bool|null.', 34],
            ['The closure passed to Select::searchDebounce() returns string, but the setter takes int.', 35],
            [self::unknown('Component::visible', 'typo', TextInput::class, throws: true), 36],
            [self::unknown('Component::visible', 'typo', TextInput::class, throws: true), 37],
            [self::unknown('Field::afterStateUpdated', 'stat', TextInput::class, throws: true), 40],
            [self::unknown('Field::afterStateUpdated', 'olde', TextInput::class, throws: false), 41],
            ['The closure passed to Field::afterStateUpdated() takes $get as Oriel\Oriel\Schema\Components\Utilities\Set, but the evaluator injects Oriel\Oriel\Schema\Components\Utilities\Get there.', 42],
            [self::unknown('Action::after', 'recrod', Action::class, throws: true), 43],
            [self::unknown('Action::before', 'dat', Action::class, throws: false), 44],
            ['The closure passed to Action::after() takes $record as string, but the evaluator injects array|Illuminate\Database\Eloquent\Model|null there.', 45],
            [self::unknown('Table::modifyQueryUsing', 'qeury', Table::class, throws: true), 46],
            [self::unknown('Table::searchUsing', 'serach', Table::class, throws: false), 47],
            [self::unknown('Column::formatStateUsing', 'stat', TextColumn::class, throws: true), 48],
            [self::unknown('TextInputColumn::afterStateUpdated', 'recrod', TextInputColumn::class, throws: false), 49],
            [self::unknown('Filter::query', 'qeury', Filter::class, throws: true), 50],
            [self::unknown('Group::getTitleFromRecordUsing', 'rec', Group::class, throws: true), 51],
            [self::unknown('Table::modifyQueryUsing', 'qeury', Table::class, throws: true), 52],
        ]);
    }

    public function test_stays_silent_where_the_evaluator_resolves_or_the_rule_cannot_know(): void
    {
        $this->analyse([__DIR__.'/data/silent.php'], []);
    }

    private static function unknown(string $setter, string $name, string $receiver, bool $throws): string
    {
        $names = ClosureBags::forClass($receiver, static fn (string $class, string $root): bool => is_a($class, $root, true));

        return sprintf(
            'The closure passed to %s() takes $%s, a name the evaluator does not inject there (allowed: %s). It %s.',
            $setter,
            $name,
            implode(', ', array_map(static fn (string $key): string => '$'.$key, array_keys((array) $names))),
            $throws ? 'throws at request time' : 'would be handed null without a word',
        );
    }
}
