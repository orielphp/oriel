<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Support\LikeTerm;
use Oriel\Oriel\Search\GlobalSearchResult;
use Oriel\Oriel\Search\GlobalSearchResultAction;

/**
 * The per-Resource global search surface (ADR-0052 D4), ported under Filament
 * v5.7.5's own names from `packages/panels/src/Resources/Resource/Concerns/
 * HasGlobalSearch.php`, which is where v5 keeps this too.
 *
 * The opt-in is v5's own and needs no invention: a resource participates when
 * `getGloballySearchableAttributes()` returns something. v5 derives that default
 * from `$recordTitleAttribute`; Oriel has no such property, so the default here
 * is the empty list and declaring the attributes IS the opt-in. `$isGloballySearchable`
 * is the explicit off switch beside it, exactly as in v5.
 *
 * @phpstan-require-extends \Oriel\Oriel\Resources\Resource
 */
trait HasGlobalSearch
{
    protected static bool $isGloballySearchable = true;

    protected static int $globalSearchResultsLimit = 50;

    protected static ?int $globalSearchSort = null;

    /**
     * The attributes `?search=` runs against. Dot notation crosses one
     * relationship, matching v5 (`author.name`), and is resolved through the
     * same whereHas form.
     *
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return [];
    }

    /**
     * v5's gate, ported under its own name (ADR-0052 D3). v5's third clause is
     * `canAccess()`, which resolves to the `viewAny` policy; Oriel Resources
     * carry no authorization surface at all, so there is nothing to inherit and
     * the clause is left as an override point defaulting to true. That default
     * is safe only because it sits behind two deliberate acts: the resource must
     * declare searchable attributes, and it must be discovered or listed. It is
     * still the coarse control an application overrides to fail closed, and the
     * docs say so.
     */
    public static function canGloballySearch(): bool
    {
        return static::$isGloballySearchable && static::getGloballySearchableAttributes() !== [];
    }

    /**
     * The query global search runs, which is NOT necessarily the query the
     * resource's table runs. Override to scope; the docs name this as the seam
     * an application forgets at its peril, because the search endpoint reaches
     * across every registered resource at once.
     *
     * @return Builder<covariant Model>
     */
    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return static::getModel()::query();
    }

    /**
     * v5's late hook, run after the term constraints are applied and before the
     * limit. Ported for the eager-loading case its docs are written around.
     *
     * @param  Builder<covariant Model>  $query
     */
    public static function modifyGlobalSearchQuery(Builder $query, string $search): void {}

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        $attributes = static::getGloballySearchableAttributes();

        $title = $attributes === [] ? null : data_get($record, $attributes[0]);

        if (is_scalar($title)) {
            return (string) $title;
        }

        $key = $record->getKey();

        return static::getModelLabel().(is_scalar($key) ? ' #'.$key : '');
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [];
    }

    /**
     * v5 walks view then edit and gates each on a policy; Oriel has no policy
     * layer, so it walks the pages the resource actually DECLARES, honouring
     * ADR-0036's view-over-edit precedence, and returns null when it declares
     * neither. A null URL drops the result (see getGlobalSearchResults), which
     * is v5's behaviour for an unroutable record as well.
     */
    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        foreach (['view', 'edit'] as $page) {
            if (static::hasPage($page)) {
                return static::getUrl($page, ['record' => $record->getKey()]);
            }
        }

        return null;
    }

    /**
     * The actions drawn beside one result (ADR-0078), under v5's own name and
     * signature: an ordinary static receiving only the record.
     *
     * Declaring any is what turns the popup's result rows into a grid whose
     * cells a reader can walk; a resource that declares none is serialized
     * without the key and renders exactly as it did before.
     *
     * @return list<GlobalSearchResultAction>
     */
    public static function getGlobalSearchResultActions(Model $record): array
    {
        return [];
    }

    public static function getGlobalSearchResultsLimit(): int
    {
        return static::$globalSearchResultsLimit;
    }

    public static function getGlobalSearchSort(): ?int
    {
        return static::$globalSearchSort;
    }

    /**
     * This resource's contribution to one search.
     *
     * The limit is applied server side and is not readable from the request:
     * a client cannot ask for the table. It is also applied BEFORE the
     * unroutable-record filter, which is v5's order and is worth naming rather
     * than silently copying: a resource whose records mostly have no URL
     * returns fewer than its limit, because the budget is spent on rows that
     * are then discarded.
     *
     * @return list<GlobalSearchResult>
     */
    public static function getGlobalSearchResults(string $search): array
    {
        $query = static::getGlobalSearchEloquentQuery();

        static::applyGlobalSearchAttributeConstraints($query, $search);

        static::modifyGlobalSearchQuery($query, $search);

        /** @var Collection<int, Model> $records */
        $records = $query->limit(static::getGlobalSearchResultsLimit())->get();

        $results = [];

        foreach ($records as $record) {
            $url = static::getGlobalSearchResultUrl($record);

            if ($url === null || $url === '') {
                continue;
            }

            $results[] = new GlobalSearchResult(
                title: static::getGlobalSearchResultTitle($record),
                url: $url,
                details: static::getGlobalSearchResultDetails($record),
                actions: static::getGlobalSearchResultActions($record),
            );
        }

        return $results;
    }

    /**
     * One AND-ed group per word, every searchable attribute OR-ed within it.
     * That is v5's shape and also ADR-0051's, which is why the splitting reuses
     * the table's rule rather than forking a second one.
     *
     * @param  Builder<covariant Model>  $query
     */
    protected static function applyGlobalSearchAttributeConstraints(Builder $query, string $search): void
    {
        foreach (static::splitGlobalSearchTerms($search) as $word) {
            $query->where(static function (Builder $group) use ($word): void {
                $isFirst = true;

                foreach (static::getGloballySearchableAttributes() as $attribute) {
                    static::applyGlobalSearchAttributeConstraint($group, $attribute, $word, $isFirst);
                    $isFirst = false;
                }
            });
        }
    }

    /**
     * @param  Builder<covariant Model>  $query
     */
    /**
     * ADR-0063: the comparison is LikeTerm's, so a reader's `%` matches a literal
     * percent sign here as it does in a table's own search. This was the fourth
     * LIKE surface and the second unescaped one, and nothing in the ADR-0062
     * filing named it — the filing was written from the three surfaces the select
     * and the table between them own.
     *
     * @param  Builder<covariant Model>  $query
     */
    protected static function applyGlobalSearchAttributeConstraint(Builder $query, string $attribute, string $word, bool $isFirst): void
    {
        if (! str_contains($attribute, '.')) {
            LikeTerm::contains($query, $query->qualifyColumn($attribute), $word, $isFirst ? 'and' : 'or');

            return;
        }

        $relationship = str($attribute)->beforeLast('.')->toString();
        $column = str($attribute)->afterLast('.')->toString();

        $query->{$isFirst ? 'whereHas' : 'orWhereHas'}(
            $relationship,
            static function (Builder $related) use ($column, $word): void {
                LikeTerm::contains($related, $related->qualifyColumn($column), $word);
            },
        );
    }

    /**
     * ADR-0051 shipped term splitting for the table's search and made
     * whitespace the rule; v5 splits global search terms too
     * (`shouldSplitGlobalSearchTerms()`, default true). Reused rather than
     * forked, so a table and the palette cannot disagree about what two words
     * mean. The CSV-tokenizer divergence ADR-0051 recorded is inherited with
     * it: v5 supports a quoted phrase here and Oriel does not.
     *
     * @return list<string>
     */
    protected static function splitGlobalSearchTerms(string $search): array
    {
        $words = preg_split('/\s+/', $search) ?: [];

        return array_values(array_filter($words, static fn (string $word): bool => $word !== ''));
    }
}
