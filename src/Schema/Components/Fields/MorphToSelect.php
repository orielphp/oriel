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
 * A type selector plus a key selector for a polymorphic relation (ADR-0092),
 * following Filament's name.
 *
 * IT ADDS NO NODE TYPE, which is the whole of why it is S rather than M. v5's
 * `MorphToSelect` is a FIELDSET wrapping two ordinary Selects — its `$view` is
 * `filament-schemas::components.fieldset` (`forms/src/Components/MorphToSelect.php:32`
 * at v5.8.4) and its schema closure returns `[$typeSelect, $keySelect]`
 * (`:164`). Oriel ships both node types already, so this serializes to a
 * `fieldset` with two `select` children and the renderer is not touched at all.
 * `Country` is the precedent for a builder that emits an existing node type;
 * this is the second, one level up.
 *
 * THE RE-SCOPING IS FREE, and that is measured rather than assumed. When the
 * type changes, the key select's options have to change with it. ADR-0048's
 * round trip already does exactly that: every prop CLOSURE is evaluated against
 * the reactive state bag at serialization, and a form opts itself into
 * reactivity when it sees a closure declaring `$get`. So `options(fn (Get $get))`
 * on the key select re-resolves on the server every time the type select moves,
 * with no client-side sibling dependency to build and none built.
 *
 * THE COLUMNS COME FROM LARAVEL'S OWN CONVENTION, and that is a deliberate
 * divergence from v5 with a stated ground. v5 reads them off a live relation
 * (`$relationship->getMorphType()`, `:76`), which needs a model instance it has
 * and Oriel does not on an ordinary page form; requiring `Form::model()` would
 * have scoped this field to resource pages. `morphTo('assignable')` names its
 * columns `assignable_type` and `assignable_id` by Eloquent's own default, so
 * the convention is the framework's rather than this record's, and the two
 * overrides below cover an application that renamed them.
 *
 * REFUSED for this slice, each on a stated ground: `preload()` (Oriel's Select
 * throws without `relationship()`, and this slice embeds its options rather
 * than fetching them, so the flag would throw from inside a guard about
 * relationships), `native()` (Oriel derives native-versus-combobox on the
 * client from `multiple`/`searchable`/`optionsUrl` rather than from a flag),
 * `allowHtml()` (the standing markup-line refusal), and `searchingMessage()`
 * (no Oriel equivalent; `loadingMessage()` is a different message v5 also has
 * separately). The async-search widening is a FILED follow-on rather than a
 * refusal. `typeSelectToggleButtons()` SHIPPED at ADR-0094, once ADR-0091 had
 * put the field it needs on the board.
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
     * The candidate types, following v5's name. Author-supplied in both
     * frameworks, because a `MorphTo` has no list Eloquent could be asked for.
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

    /**
     * Overrides the derived column names, for an application whose `morphTo()`
     * does not follow Eloquent's default naming.
     */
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

    /** Client-side filtering on both selectors, which is what the embedded options support. */
    public function searchable(bool|Closure $condition = true): static
    {
        $this->searchable = $condition;

        return $this;
    }

    /**
     * Draws the TYPE half as a segmented control instead of a select, following
     * v5's name and v5's flag (`forms/src/Components/MorphToSelect.php:197-202`
     * at v5.8.4, read by the ternary at `:85`). The key half is untouched: v5
     * swaps only the type selector, because the candidate records behind a type
     * are unbounded where the types themselves are a short author-written list.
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
     * The two children are materialised as soon as there is enough to build
     * them, which is EARLIER than it looks like it needs to be and for a reason
     * worth stating: `Form::reactive()` pushes the reactive context down the
     * tree by WALKING it (`Component::applyReactiveContext()`), so a child that
     * does not exist until serialization never receives one, and the first
     * `$get` inside it throws the reactive-form error while sitting inside a
     * perfectly reactive form. Everything the author can still change after
     * this point reaches the children as a Closure over `$this` rather than as
     * a captured value.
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
                // v5 inlines this one too (`MorphToSelect.php:94`), which is what
                // makes a short type list read as a row of choices rather than a
                // stacked list. searchable() is deliberately NOT forwarded: a
                // segmented control has no search affordance in either framework,
                // and the flag still reaches the key select below.
                ->inline()
                ->required(fn (): bool => $this->evaluate($this->required) === true)
                ->live()
                ->afterStateUpdated(function (Set $set) use ($keyColumn): void {
                    $set($keyColumn, null);
                })
            : Select::make($typeColumn)
                ->label(fn (): string => $this->ownLabel())
                // Both child labels are hidden rather than dropped, which is v5's
                // own treatment (`MorphToSelect.php:88,102,117`). The fieldset's
                // legend already names the pair, so a visible child label repeats
                // it — the first visual pass read "Assigned to" twice, once as the
                // legend and once under it. Hidden keeps each word on the wire as
                // its control's accessible name, which is the half that matters to
                // a reader who cannot see the legend's grouping.
                ->hiddenLabel()
                ->options(array_map(static fn (Type $type): string => $type->resolvedLabel(), $byAlias))
                ->required(fn (): bool => $this->evaluate($this->required) === true)
                ->searchable(fn (): bool => $this->evaluate($this->searchable) === true)
                ->live()
            // v5 does the same at MorphToSelect.php:111. Changing the type
            // leaves the old key pointing at a record of the wrong class, so it
            // is cleared rather than left to fail validation later.
                ->afterStateUpdated(function (Set $set) use ($keyColumn): void {
                    $set($keyColumn, null);
                });

        $keySelect = Select::make($keyColumn)
            ->label(fn (Get $get): string => ($byAlias[$chosen($get($typeColumn))] ?? null)?->resolvedLabel() ?? $this->chrome('forms.morph_to_select_key'))
            ->hiddenLabel()
            ->options(fn (Get $get): array|Closure => ($byAlias[$chosen($get($typeColumn))] ?? null)?->resolvedOptions() ?? [])
            ->required(fn (Get $get): bool => $this->evaluate($this->required) === true && ($byAlias[$chosen($get($typeColumn))] ?? null) !== null)
            ->searchable(fn (): bool => $this->evaluate($this->searchable) === true)
            // DISABLED RATHER THAN HIDDEN, and the divergence is forced rather
            // than chosen. v5 hides this select until a type is chosen and then
            // has to add `dehydratedWhenHidden()` (`:124-125`) to keep the
            // column in the payload anyway. Oriel has no such pairing: ADR-0048
            // made a hidden field ABSENT from the tree, and an absent field is
            // filtered out of the submitted body, so hiding it would let an
            // edit form clear the type while the stale foreign key survived in
            // the database. A disabled control posts its key and says plainly
            // that it is waiting on the one above it.
            ->disabled(fn (Get $get): bool => ($byAlias[$chosen($get($typeColumn))] ?? null) === null);

        return [$typeSelect, $keySelect];
    }
}
