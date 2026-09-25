<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Support\LikeTerm;

/**
 * A text column and v5's four comparisons in its order: contains, starts with, ends with, equals.
 *
 * v5's `equals` compiles to `like $text` with no wildcards rather than `=`, reproduced: on MySQL's
 * default collation the two agree, and `=` would make the operator case-sensitive where v5's is
 * not.
 *
 * The LIKE wildcards in a submitted value are escaped through `LikeTerm`, which v5 does not do: a
 * value of `%` reaches v5's `where(..., 'like', "%%%")` and matches every row, turning a substring
 * search into match-anything.
 */
final class TextConstraint extends Constraint
{
    protected function defaultOperators(): array
    {
        return [
            self::like('contains', 'text.contains.label', 'text.contains.inverse_label', static fn (string $t): string => "%{$t}%"),
            self::like('startsWith', 'text.starts_with.label', 'text.starts_with.inverse_label', static fn (string $t): string => "{$t}%"),
            self::like('endsWith', 'text.ends_with.label', 'text.ends_with.inverse_label', static fn (string $t): string => "%{$t}"),
            self::like('equals', 'text.equals.label', 'text.equals.inverse_label', static fn (string $t): string => $t),
        ];
    }

    protected function isFilledOperator(): Operator
    {
        return SharedOperators::isFilled(emptyStringIsBlank: true);
    }

    /**
     * @param  callable(string): string  $pattern
     */
    private static function like(string $name, string $labelKey, string $inverseLabelKey, callable $pattern): Operator
    {
        return Operator::make(
            $name,
            $labelKey,
            $inverseLabelKey,
            [Setting::make('text', SettingKind::Text, static fn (Constraint $constraint): TextInput => TextInput::make('text')->required())],
            static function (Builder $query, string $column, array $settings, bool $inverse) use ($pattern): Builder {
                $text = $settings['text'];
                assert(is_string($text));

                // The pattern's own wildcards are added after the escape, so a startsWith of `50%`
                // escapes the reader's percent and keeps the one this operator appends.
                $value = $pattern(LikeTerm::escape($text, $query));

                // `and not` is whereNot()'s own boolean, so the negation composes without putting
                // NOT into the raw SQL.
                LikeTerm::where($query, $column, $value, $inverse ? 'and not' : 'and');

                return $query;
            },
        );
    }
}
