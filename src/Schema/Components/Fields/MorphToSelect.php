<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect\Type;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Concerns\HasColumns;
use Oriel\Oriel\Schema\Concerns\HasLabel;

/**
 * A type select plus a key select for a polymorphic relation. Like v5's, it is a fieldset wrapping
 * two ordinary Selects, so it adds no node type. The key select's `options(fn (Get $get))`
 * re-resolves on the server whenever the type changes, through the reactive round trip. The
 * columns follow Laravel's naming convention (`assignable_type`, `assignable_id`) rather than
 * reading a live relation as v5 does, so the field works outside resource pages; columnNames()
 * overrides them.
 *
 * Refused: `preload()` (the options are embedded), `native()` (the renderer derives its
 * presentation), `allowHtml()` (markup is never passed through) and `searchingMessage()` (no Oriel
 * equivalent). Async search for the key select is not built.
 */
final class MorphToSelect extends Component
{
    use HasColumns;
    use HasLabel;

    /** @var list<Type> */
    private array $types = [];

    private ?string $typeColumn = null;

    private ?string $keyColumn = null;

    private bool|Closure $required = false;

    private bool|Closure $searchable = false;

    private bool|Closure $typeSelectToggleButtons = false;

    private ?string $relationship = null;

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

    /** Client-side filtering on both selects, over the embedded options. */
    public function searchable(bool|Closure $condition = true): static
    {
        $this->searchable = $condition;

        return $this;
    }

    /**
     * v5's flag: draws the type half as a segmented control. The key half stays a select, since a
     * type's records are unbounded.
     */
    public function typeSelectToggleButtons(bool|Closure $condition = true): static
    {
        $this->typeSelectToggleButtons = $condition;

        return $this->rebuild();
    }

    protected function type(): string
    {
        return 'fieldset';
    }

    protected function columnsWireDefault(): int
    {
        return 2;
    }

    /**
     * @return array<string, mixed>
     */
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
        $types = $this->types;
        $keyColumn = $this->keyColumn();
        $typeColumn = $this->typeColumn();
        $byAlias = [];

        foreach ($types as $type) {
            $byAlias[$type->resolvedAlias()] = $type;
        }

        $chosen = static fn (mixed $value): string => is_scalar($value) ? (string) $value : '';

        $typeSelect = $this->evaluate($this->typeSelectToggleButtons) === true
            ? ToggleButtons::make($typeColumn)
                ->label(fn (): string => $this->ownLabel())
                ->hiddenLabel()
                ->options(array_map(static fn (Type $type): string => $type->resolvedLabel(), $byAlias))
                // Inlined as in v5. searchable() is not forwarded: a segmented control has no
                // search.
                ->inline()
                ->required(fn (): bool => $this->evaluate($this->required) === true)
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
                ->required(fn (): bool => $this->evaluate($this->required) === true)
                ->searchable(fn (): bool => $this->evaluate($this->searchable) === true)
                ->live()
            // As in v5: a changed type leaves the old key pointing at the wrong class, so it is
            // cleared.
                ->afterStateUpdated(function (Set $set) use ($keyColumn): void {
                    $set($keyColumn, null);
                });

        $keySelect = Select::make($keyColumn)
            ->label(fn (Get $get): string => ($byAlias[$chosen($get($typeColumn))] ?? null)?->resolvedLabel() ?? $this->chrome('forms.morph_to_select_key'))
            ->hiddenLabel()
            ->options(fn (Get $get): array|Closure => ($byAlias[$chosen($get($typeColumn))] ?? null)?->resolvedOptions() ?? [])
            ->required(fn (Get $get): bool => $this->evaluate($this->required) === true && ($byAlias[$chosen($get($typeColumn))] ?? null) !== null)
            ->searchable(fn (): bool => $this->evaluate($this->searchable) === true)
            // Disabled rather than hidden (v5 hides it and adds dehydratedWhenHidden()): a hidden
            // field is absent from the submitted body, so an edit could clear the type while
            // leaving a stale foreign key.
            ->disabled(fn (Get $get): bool => ($byAlias[$chosen($get($typeColumn))] ?? null) === null);

        return [$typeSelect, $keySelect];
    }
}
