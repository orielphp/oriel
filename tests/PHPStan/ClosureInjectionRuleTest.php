<?php

declare(strict_types=1);

namespace Oriel\Oriel\Tests\PHPStan;

use Oriel\Oriel\PHPStan\ClosureBags;
use Oriel\Oriel\PHPStan\ClosureInjectionRule;
use Oriel\Oriel\Schema\Columns\ColumnGroup;
use Oriel\Oriel\Schema\Columns\Summarizers\Count;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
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
            [self::unknown('Component::visible', 'gett', TextInput::class, throws: true), 17],
            [self::unknown('Field::label', 'operaton', TextInput::class, throws: false), 18],
            [self::unknown('Field::label', 'stat', TextInput::class, throws: false), 19],
            [self::unknown('Component::visible', 'gett', TextInput::class, throws: true), 20],
            [self::unknown('Component::visible', 'recrod', Action::class, throws: true), 21],
            [self::unknown('Column::label', 'recrod', TextColumn::class, throws: true), 22],
            [self::unknown('BaseFilter::label', 'foo', Filter::class, throws: true), 23],
            [self::unknown('Summarizer::label', 'record', Count::class, throws: true), 24],
            [self::unknown('ColumnGroup::make', 'typo', ColumnGroup::class, throws: true), 25],
            [self::unknown('Select::options', 'serach', Select::class, throws: false), 26],
            ['The closure passed to Component::visible() takes $record as string, but the evaluator injects array|Illuminate\Database\Eloquent\Model|null there.', 27],
            ['The closure passed to Component::visible() takes $set as Oriel\Oriel\Schema\Components\Utilities\Get, but the evaluator injects Oriel\Oriel\Schema\Components\Utilities\Set there.', 28],
            ['The closure passed to Component::visible() takes $operation as int, but the evaluator injects string|null there.', 29],
            ['The closure passed to Section::secondary() returns string, but the setter takes bool.', 30],
            ['The closure passed to Field::disabled() returns string, but the setter takes bool.', 31],
            ['The closure passed to Field::label() returns int, but the setter takes string.', 32],
            ['The closure passed to Select::searchDebounce() returns string, but the setter takes int.', 33],
            [self::unknown('Component::visible', 'typo', TextInput::class, throws: true), 34],
            [self::unknown('Component::visible', 'typo', TextInput::class, throws: true), 35],
            ['The closure passed to Section::disabled() returns string, but the setter takes bool.', 36],
            ['The closure passed to TextInput::integer() returns string, but the setter takes bool.', 37],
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
