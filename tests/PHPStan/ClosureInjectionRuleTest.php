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
            [self::unknown('Component::visible', 'gett', TextInput::class, throws: true), 21],
            [self::unknown('Field::label', 'operaton', TextInput::class, throws: false), 22],
            [self::unknown('Field::label', 'stat', TextInput::class, throws: false), 23],
            [self::unknown('Component::visible', 'gett', TextInput::class, throws: true), 24],
            [self::unknown('Component::visible', 'recrod', Action::class, throws: true), 25],
            [self::unknown('Column::label', 'recrod', TextColumn::class, throws: true), 26],
            [self::unknown('BaseFilter::label', 'foo', Filter::class, throws: true), 27],
            [self::unknown('Summarizer::label', 'record', Count::class, throws: true), 28],
            [self::unknown('ColumnGroup::make', 'typo', ColumnGroup::class, throws: true), 29],
            [self::unknown('Select::options', 'serach', Select::class, throws: false), 30],
            ['The closure passed to Component::visible() takes $record as string, but the evaluator injects array|Illuminate\Database\Eloquent\Model|null there.', 31],
            ['The closure passed to Component::visible() takes $set as Oriel\Oriel\Schema\Components\Utilities\Get, but the evaluator injects Oriel\Oriel\Schema\Components\Utilities\Set there.', 32],
            ['The closure passed to Component::visible() takes $operation as int, but the evaluator injects string|null there.', 33],
            ['The closure passed to Section::secondary() returns string, but the setter takes bool.', 34],
            ['The closure passed to Field::disabled() returns string, but the setter takes bool.', 35],
            ['The closure passed to Field::label() returns int, but the setter takes string.', 36],
            ['The closure passed to Select::searchDebounce() returns string, but the setter takes int.', 37],
            [self::unknown('Component::visible', 'typo', TextInput::class, throws: true), 38],
            [self::unknown('Component::visible', 'typo', TextInput::class, throws: true), 39],
            ['The closure passed to Section::disabled() returns string, but the setter takes bool.', 40],
            ['The closure passed to TextInput::integer() returns string, but the setter takes bool.', 41],
            [self::unknown('Field::afterStateUpdated', 'stat', TextInput::class, throws: true), 44],
            [self::unknown('Field::afterStateUpdated', 'olde', TextInput::class, throws: false), 45],
            ['The closure passed to Field::afterStateUpdated() takes $get as Oriel\Oriel\Schema\Components\Utilities\Set, but the evaluator injects Oriel\Oriel\Schema\Components\Utilities\Get there.', 46],
            [self::unknown('Action::after', 'recrod', Action::class, throws: true), 47],
            [self::unknown('Action::before', 'dat', Action::class, throws: false), 48],
            ['The closure passed to Action::after() takes $record as string, but the evaluator injects array|Illuminate\Database\Eloquent\Model|null there.', 49],
            [self::unknown('Table::modifyQueryUsing', 'qeury', Table::class, throws: true), 50],
            [self::unknown('Table::searchUsing', 'serach', Table::class, throws: false), 51],
            [self::unknown('Column::formatStateUsing', 'stat', TextColumn::class, throws: true), 52],
            [self::unknown('TextInputColumn::afterStateUpdated', 'recrod', TextInputColumn::class, throws: false), 53],
            [self::unknown('Filter::query', 'qeury', Filter::class, throws: true), 54],
            [self::unknown('Group::getTitleFromRecordUsing', 'rec', Group::class, throws: true), 55],
            [self::unknown('Table::modifyQueryUsing', 'qeury', Table::class, throws: true), 56],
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
