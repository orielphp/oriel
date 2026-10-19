<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Support\LikeTerm;
use Oriel\Oriel\Search\GlobalSearchResult;
use Oriel\Oriel\Search\GlobalSearchResultAction;

/**
 * The per-Resource global search surface, under Filament v5's names from
 * `Resources/Resource/Concerns/HasGlobalSearch.php`. A resource participates when
 * `getGloballySearchableAttributes()` returns something. That defaults to the resource's record
 * title attribute, as v5's does, so a resource with neither declares nothing and stays out;
 * `$isGloballySearchable` is the explicit off switch, as in v5.
 *
 * @phpstan-require-extends \Oriel\Oriel\Resources\Resource
 */
trait HasGlobalSearch
{
    protected static bool $isGloballySearchable = true;

    protected static int $globalSearchResultsLimit = 50;

    protected static ?int $globalSearchSort = null;

    /**
     * Whether the search folds case, v5's name. Null follows v5's default: on for PostgreSQL, whose
     * LIKE is case sensitive, off elsewhere.
     */
    protected static ?bool $isGlobalSearchForcedCaseInsensitive = null;

    public static function isGlobalSearchForcedCaseInsensitive(): ?bool
    {
        return static::$isGlobalSearchForcedCaseInsensitive;
    }

    /**
     * The attributes `?search=` runs against. Dot notation crosses one
     * relationship, matching v5 (`author.name`), and is resolved through the
     * same whereHas form.
     *
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        $titleAttribute = static::getRecordTitleAttribute();

        return $titleAttribute === null ? [] : [$titleAttribute];
    }

    /**
     * v5's gate under its own name. v5's third clause is `canAccess()` (the `viewAny` policy);
     * Oriel Resources have no authorization surface, so it is an override point defaulting to
     * true. That is safe only because a resource must also declare searchable attributes and be
     * discovered or listed; override it to fail closed.
     */
    public static function canGloballySearch(): bool
    {
        return static::$isGloballySearchable && ! static::isNested() && static::getGloballySearchableAttributes() !== [];
    }

    /**
     * The query global search runs: the model's own, limited to the keys the resource's list table
     * selects, as v5 shares getEloquentQuery() between its list and its search, so a record the
     * list scopes out does not appear here to 404 on open. Override to widen or narrow it; the
     * search endpoint reaches across every registered resource at once.
     *
     * @return Builder<covariant Model>
     */
    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return static::listedRecordsQuery([], isResolvingRecord: false, override: 'getGlobalSearchEloquentQuery');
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
        if (static::hasRecordTitle()) {
            return static::getRecordTitle($record);
        }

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
     * v5 walks view then edit, gating each on a policy; Oriel has no policy layer, so it walks the
     * pages the resource declares, view over edit, and returns null when it declares neither. A
     * null URL drops the result, as v5 drops an unroutable record.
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
     * The actions drawn beside one result, under v5's name and signature. Declaring any turns the
     * popup's result rows into a grid a reader can walk; a resource declaring none serializes
     * without the key.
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
     * The limit is applied server side, where a client cannot raise it, and before the
     * unroutable-record filter, as v5 orders it: a resource whose records mostly have no URL
     * returns fewer than its limit.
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
     * One AND-ed group per word, every searchable attribute OR-ed within it: v5's shape and the
     * table search's, so the splitting reuses the table's rule.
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
     * The comparison is LikeTerm's, so a reader's `%` matches a literal percent sign and case folds
     * under the same rule, as in a table's own search.
     *
     * @param  Builder<covariant Model>  $query
     */
    protected static function applyGlobalSearchAttributeConstraint(Builder $query, string $attribute, string $word, bool $isFirst): void
    {
        $folds = static fn (Builder $on): bool => LikeTerm::foldsCaseInsensitively(static::isGlobalSearchForcedCaseInsensitive(), $on->getModel()->getConnection()->getDriverName());

        if (! str_contains($attribute, '.')) {
            LikeTerm::contains($query, $query->qualifyColumn($attribute), $word, $isFirst ? 'and' : 'or', $folds($query));

            return;
        }

        $relationship = str($attribute)->beforeLast('.')->toString();
        $column = str($attribute)->afterLast('.')->toString();

        $query->{$isFirst ? 'whereHas' : 'orWhereHas'}(
            $relationship,
            static function (Builder $related) use ($column, $word, $folds): void {
                LikeTerm::contains($related, $related->qualifyColumn($column), $word, caseInsensitive: $folds($related));
            },
        );
    }

    /**
     * v5 splits global search terms too (`shouldSplitGlobalSearchTerms()`, default true). Reused
     * from the table's search so a table and the palette cannot disagree about what two words
     * mean. v5 also supports a quoted phrase here; Oriel does not.
     *
     * @return list<string>
     */
    protected static function splitGlobalSearchTerms(string $search): array
    {
        $words = array_values(array_filter(preg_split('/\s+/', $search) ?: [], static fn (string $word): bool => $word !== ''));

        abort_if(count($words) > Table::MAX_SEARCH_WORDS, 413);

        return $words;
    }
}
