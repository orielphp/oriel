<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect\Type;
use Oriel\Oriel\Schema\Components\Fields\Rules\InQuery;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Concerns\CanReceiveExtraAttributes;
use Oriel\Oriel\Schema\Concerns\HasColumns;
use Oriel\Oriel\Schema\Concerns\HasLabel;
use Oriel\Oriel\Schema\Support\OptionList;
use Oriel\Oriel\Schema\Support\OptionSearch;

/**
 * A type select plus a key select for a polymorphic relation. Like v5's, it is a fieldset
 * wrapping two ordinary Selects, so it adds no node type. The key select's
 * `options(fn (Get $get))` re-resolves on the server whenever the type changes, through the
 * reactive round trip. The columns follow Laravel's naming convention (`assignable_type`,
 * `assignable_id`) rather than reading a live relation, so the field works outside resource
 * pages; columnNames() overrides them.
 *
 * A type that reads its model is searched through the options route when the picker is
 * searchable. The url carries the type selector's state as `type`, and the search resolves it
 * against the declared aliases alone, so a client never names a class.
 *
 * The key select is one Select for every type, so a type's own modifyKeySelectUsing() is applied
 * to a copy of it each time it is serialized or validated, against the type the state holds
 * (Select::modifyWhenResolvedUsing()). A type's forceSearchCaseInsensitive() reaches its built-in
 * search through OptionSearch.
 *
 * Refused: `preload()`, `native()` (the renderer derives its presentation), `allowHtml()` (markup
 * is never passed through) and `searchingMessage()` (no Oriel equivalent).
 */
final class MorphToSelect extends Component
{
    use CanReceiveExtraAttributes;
    use HasColumns;
    use HasLabel;

    /** @var list<Type> */
    private array $types = [];

    private ?string $typeColumn = null;

    private ?string $keyColumn = null;

    private bool|Closure $required = false;

    private bool|Closure $searchable = false;

    private bool|Closure $typeSelectToggleButtons = false;

    private int|Closure $optionsLimit = 50;

    private ?Closure $modifyTypeSelectUsing = null;

    private ?Closure $modifyKeySelectUsing = null;

    private ?string $relationship = null;

    #[\Override]
    public static function make(?string $relationship = null): static
    {
        if ($relationship === null || $relationship === '') {
            throw new InvalidArgumentException('MorphToSelect::make() needs the name of the polymorphic relation, which is what its two column names are derived from.');
        }

        $field = self::instantiate();
        $field->relationship = $relationship;
        $field->configure();

        return $field;
    }

    /**
     * Author-supplied, as in v5: a MorphTo has no list Eloquent could provide.
     *
     * @param  list<Type>  $types
     */
    public function types(array $types): static
    {
        if ($types === []) {
            throw new InvalidArgumentException(sprintf('The morph-to select "%s" declares types() with no types; a polymorphic picker with no candidates can pick nothing.', $this->relationship));
        }

        $aliases = array_map(static fn (Type $type): string => $type->resolvedAlias(), $types);

        if (count(array_unique($aliases)) !== count($aliases)) {
            throw new InvalidArgumentException(sprintf('The morph-to select "%s" declares two types with the same alias; the stored type column could not tell them apart.', $this->relationship));
        }

        $this->types = $types;

        return $this->rebuild();
    }

    /** For a morphTo() that does not follow Eloquent's default naming. */
    public function columnNames(string $typeColumn, string $keyColumn): static
    {
        if ($typeColumn === '' || $keyColumn === '') {
            throw new InvalidArgumentException('Both morph column names must be non-empty.');
        }

        $this->typeColumn = $typeColumn;
        $this->keyColumn = $keyColumn;

        return $this->rebuild();
    }

    public function required(bool|Closure $condition = true): static
    {
        $this->required = $condition;

        return $this;
    }

    /**
     * Client-side filtering over embedded options; a type that reads its model is searched on the
     * server instead.
     */
    public function searchable(bool|Closure $condition = true): static
    {
        $this->searchable = $condition;

        return $this->rebuild();
    }

    /**
     * Defaults to 50, as in v5: the cap on a type's search, and on its list when not searchable.
     */
    public function optionsLimit(int|Closure $limit): static
    {
        $this->optionsLimit = $limit;

        return $this;
    }

    /**
     * Receives the type half as `select`, or as `toggleButtons` under typeSelectToggleButtons(),
     * and returns it. Evaluated once, when the halves are built, with no form state.
     */
    public function modifyTypeSelectUsing(?Closure $callback): static
    {
        $this->modifyTypeSelectUsing = $callback;

        return $this->rebuild();
    }

    /** Receives the key half as `select` and returns it, evaluated as above. */
    public function modifyKeySelectUsing(?Closure $callback): static
    {
        $this->modifyKeySelectUsing = $callback;

        return $this->rebuild();
    }

    /**
     * Draws the type half as a segmented control. The key half stays a select, since a type's
     * records are unbounded.
     */
    public function typeSelectToggleButtons(bool|Closure $condition = true): static
    {
        $this->typeSelectToggleButtons = $condition;

        return $this->rebuild();
    }

    #[\Override]
    protected function type(): string
    {
        return 'fieldset';
    }

    #[\Override]
    protected function columnsWireDefault(): int
    {
        return 2;
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        if ($this->types === []) {
            throw new InvalidArgumentException(sprintf('The morph-to select "%s" was serialized with no types(); declare the candidate models it can point at.', $this->relationship));
        }

        return parent::resolveProps();
    }

    /**
     * Built as soon as possible: Form::reactive() pushes its context down by walking the tree, so
     * a child created at serialization would miss it and the first `$get` inside would throw.
     * Later author changes reach the children through closures over `$this`.
     */
    private function rebuild(): static
    {
        if ($this->types !== []) {
            $this->schema($this->selects());
        }

        return $this;
    }

    private function ownLabel(): string
    {
        $label = $this->propValue('label');

        return is_string($label) ? $label : (string) $this->relationship;
    }

    private function typeColumn(): string
    {
        return $this->typeColumn ?? "{$this->relationship}_type";
    }

    private function keyColumn(): string
    {
        return $this->keyColumn ?? "{$this->relationship}_id";
    }

    /**
     * @return list<Component>
     */
    private function selects(): array
    {
        $keyColumn = $this->keyColumn();
        $typeColumn = $this->typeColumn();
        $byAlias = [];

        foreach ($this->types as $type) {
            $byAlias[$type->resolvedAlias()] = $type;
        }

        $searchesServer = (bool) $this->evaluate($this->searchable)
            && array_filter($byAlias, static fn (Type $type): bool => $type->readsModel()) !== [];

        $typeSelect = (bool) $this->evaluate($this->typeSelectToggleButtons)
            ? ToggleButtons::make($typeColumn)
                ->label(fn (): string => $this->ownLabel())
                ->hiddenLabel()
                ->options(array_map(static fn (Type $type): string => $type->resolvedLabel(), $byAlias))
                // Inlined, as in v5. searchable() is not forwarded: a segmented control has no
                // search.
                ->inline()
                ->required(fn (): bool => (bool) $this->evaluate($this->required))
                ->live()
                ->afterStateUpdated(function (Set $set) use ($keyColumn): void {
                    $set($keyColumn, null);
                })
            : Select::make($typeColumn)
                ->label(fn (): string => $this->ownLabel())
                // Hidden rather than dropped, as in v5: the legend names the pair visually, and
                // each hidden label stays its control's accessible name.
                ->hiddenLabel()
                ->options(array_map(static fn (Type $type): string => $type->resolvedLabel(), $byAlias))
                ->required(fn (): bool => (bool) $this->evaluate($this->required))
                ->searchable(fn (): bool => (bool) $this->evaluate($this->searchable))
                ->live()
            // As in v5, a changed type leaves the old key pointing at the wrong class, so it is
            // cleared.
                ->afterStateUpdated(function (Set $set) use ($keyColumn): void {
                    $set($keyColumn, null);
                });

        $typeSelect = $this->modified($this->modifyTypeSelectUsing, $typeSelect, ['select' => $typeSelect, 'toggleButtons' => $typeSelect]);

        // A type selector the page disables cannot be written by the reader, so its posted value is
        // not the reader's: with a record, the stored type stands in for it.
        $chosen = function (Get $get) use ($byAlias, $typeColumn, $typeSelect): ?Type {
            $record = $this->reactiveContext()?->record;
            $alias = $record instanceof Model && $typeSelect->isDisabledWithoutState() ? $record->getAttribute($typeColumn) : $get($typeColumn);

            return $byAlias[self::alias($alias)] ?? null;
        };

        $keySelect = Select::make($keyColumn)
            ->label(fn (Get $get): string => $chosen($get)?->resolvedLabel() ?? $this->chrome('forms.morph_to_select_key'))
            ->hiddenLabel()
            ->options(fn (Get $get): array|Closure => $this->embeddedOptions($chosen($get), $searchesServer))
            ->getOptionLabelUsing(fn (Get $get, mixed $value): ?string => $this->labelOf($chosen($get), $value))
            ->required(fn (Get $get): bool => (bool) $this->evaluate($this->required) && $chosen($get) !== null)
            ->searchable(fn (): bool => (bool) $this->evaluate($this->searchable))
            // Disabled rather than hidden, and still written: clearing the type must
            // clear the key, and with no options only null passes.
            ->disabled(fn (Get $get): bool => $chosen($get) === null)
            ->dehydrated();

        if ($searchesServer) {
            $keySelect
                ->getSearchResultsUsing(fn (string $search, Request $request): array => $this->search($typeSelect, $byAlias, $request->query('type'), $search, $typeColumn))
                ->optionsUrlQueryUsing(function (Get $get) use ($chosen): ?array {
                    $type = $chosen($get);

                    return $type?->readsModel() === true ? ['type' => $type->resolvedAlias()] : null;
                });
        }

        // The options are one type's and, for a model type, one capped page of it, so no `in` is
        // derived from them: this rule is scoped to the chosen type and to its whole query.
        $keySelect->validatesOptionsElsewhere()->rule(fn (Get $get): mixed => $this->keyRule($chosen($get)));

        $keySelect = $this->modified($this->modifyKeySelectUsing, $keySelect, ['select' => $keySelect]);

        if ($keySelect instanceof Select) {
            $keySelect->modifyWhenResolvedUsing(static function (Get $get) use ($chosen): ?array {
                $type = $chosen($get);
                $callback = $type?->keySelectModifier();

                return $type === null || $callback === null ? null : [$callback, sprintf('The modifyKeySelectUsing() of the morph-to type "%s"', $type->resolvedAlias())];
            });
        }

        return [$typeSelect, $keySelect];
    }

    private static function alias(mixed $value): string
    {
        return is_string($value) || is_int($value) ? (string) $value : '';
    }

    /**
     * @param  array<string, mixed>  $named
     */
    private function modified(?Closure $callback, Field $field, array $named): Field
    {
        $result = $callback === null ? null : $this->evaluate($callback, $named);

        return $result instanceof Field ? $result : $field;
    }

    /**
     * What rides the node: a type's own options, a model type's records when nothing searches the
     * server, and nothing for a model type the options route searches.
     *
     * @return array<array-key, mixed>|Closure
     */
    private function embeddedOptions(?Type $type, bool $searchesServer): array|Closure
    {
        if ($type === null) {
            return [];
        }

        if (! $type->readsModel()) {
            return $type->resolvedOptions();
        }

        if ($searchesServer) {
            return [];
        }

        if (! $type->listsWithoutSearch()) {
            throw new InvalidArgumentException(sprintf('The morph-to type "%s" declares only getSearchResultsUsing(), which needs a search term, on a picker that is not searchable(). Make the picker searchable(), or give the type a titleAttribute().', $type->model()));
        }

        return $this->pairs($type, $type->ordered($this->query($type))->limit($this->limit()));
    }

    /**
     * The options route's answer for the key select. The type comes from the declared aliases and
     * nothing else; an alias that is missing, undeclared or names an embedded type, or a type
     * selector the page hides, answers 404 as an undeclared field does. A type selector the page
     * disables cannot name a type, so the stored type of the record the route carries is the
     * discriminator, and the request may only repeat it: with no record, or any other type, 404.
     *
     * @param  array<string, Type>  $byAlias
     * @return list<array{value: mixed, label: mixed}>
     */
    private function search(Field $typeSelect, array $byAlias, mixed $alias, string $search, string $typeColumn): array
    {
        abort_if($typeSelect->isHiddenWithoutState(), 404);

        if ($typeSelect->isDisabledWithoutState()) {
            $record = $this->reactiveContext()?->record;
            $stored = $record instanceof Model ? $record->getAttribute($typeColumn) : null;

            abort_unless(is_string($stored) && $stored !== '' && $stored === $alias, 404);
        }

        $type = is_string($alias) && $alias !== '' ? ($byAlias[$alias] ?? null) : null;

        abort_unless($type?->readsModel() === true, 404);

        $closure = $type->searchClosure();

        if ($closure !== null) {
            $results = $this->evaluate($closure, ['search' => $search]);

            return is_array($results) ? OptionList::normalize($results) : [];
        }

        $base = $this->query($type);

        $query = OptionSearch::apply(
            $base,
            $type->resolvedSearchColumns(),
            $search,
            sprintf('search column on the morph-to type "%s"', $type->model()),
            $type->searchesCaseInsensitively($base->getModel()->getConnection()->getDriverName()),
        );

        // An author's own limit stands, as in v5; otherwise optionsLimit() caps the answer.
        if ($query->getQuery()->limit === null) {
            $query->limit($this->limit());
        }

        return $this->pairs($type, $type->ordered($query));
    }

    private function labelOf(?Type $type, mixed $value): ?string
    {
        if ($type === null || ! $type->readsModel()) {
            return null;
        }

        $closure = $type->labelClosure();

        if ($closure !== null) {
            $label = $this->evaluate($closure, ['value' => $value]);

            return is_scalar($label) ? (string) $label : null;
        }

        if (! $type->listsWithoutSearch()) {
            return null;
        }

        $query = $this->query($type);
        $record = $query->whereKey($value)->first();

        return $record instanceof Model ? $type->labelFor($record) : null;
    }

    private function keyRule(?Type $type): mixed
    {
        if ($type === null) {
            return Rule::in([]);
        }

        if (! $type->readsModel()) {
            $options = $type->resolvedOptions();

            return Rule::in(array_column(OptionList::normalize(is_array($options) ? $options : []), 'value'));
        }

        return new InQuery(fn (): Builder => $this->query($type), $this->query($type)->getModel()->getQualifiedKeyName());
    }

    /**
     * The type's model query with modifyOptionsQueryUsing() applied, server side.
     *
     * @return Builder<covariant Model>
     */
    private function query(Type $type): Builder
    {
        $model = $type->model();
        $query = $model::query();

        return $this->evaluateBuilder($type->queryModifier(), ['query' => $query], $query, 'modifyOptionsQueryUsing');
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @return list<array{value: mixed, label: string}>
     */
    private function pairs(Type $type, Builder $query): array
    {
        return array_values($query->get()
            ->map(static fn (Model $record): array => ['value' => $record->getKey(), 'label' => $type->labelFor($record)])
            ->all());
    }

    private function limit(): int
    {
        $limit = $this->evaluate($this->optionsLimit);

        return is_numeric($limit) ? (int) $limit : 50;
    }
}
