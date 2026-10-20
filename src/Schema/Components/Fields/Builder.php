<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeCloned;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanLimitItemsLength;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CustomizesItemControls;
use Oriel\Oriel\Schema\Components\Fields\Concerns\ParsesCompoundFilterState;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Concerns\CanBeCollapsed;
use Oriel\Oriel\Schema\Concerns\ExpandsItemSchemas;
use Oriel\Oriel\Schema\Concerns\HasExtraItemActions;
use Oriel\Oriel\Schema\Concerns\HasItemChrome;
use Oriel\Oriel\Schema\Contracts\OwnsSubtreeState;
use Oriel\Oriel\Schema\Contracts\ParsesFilterState;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Support\GridVocabulary;
use ReflectionFunction;
use ReflectionNamedType;

/**
 * Ordered, typed blocks: a Repeater whose items are typed (shared code in ExpandsItemSchemas).
 * Each stored block is v5's `['type' => ..., 'data' => [...]]`, so block fields sit at
 * `content.0.data.text`. Every declared type rides the one `template` slot as a `builder-item`,
 * which the picker is built from, so there is no `blocks` prop. No `defaultItems()`: there is no
 * answer to which type a default block would be.
 */
final class Builder extends Field implements OwnsSubtreeState, ParsesFilterState
{
    use CanBeCloned;
    use CanBeCollapsed;
    use CanLimitItemsLength {
        derivedShapeRules as private itemCountRules;
    }
    use CustomizesItemControls;
    use ExpandsItemSchemas;
    use HasExtraItemActions;
    use HasItemChrome;
    use ParsesCompoundFilterState;

    /** Laravel's wildcard, so template field names are already the rule keys. */
    public const string INDEX_WILDCARD = '*';

    /** v5's segment, so a rule written against Filament reads the same. */
    public const string DATA_SEGMENT = 'data';

    /**
     * Keyed by discriminator: resolving a stored type is the common lookup, and the key makes a
     * duplicate detectable.
     *
     * @var array<string, Block>
     */
    private array $blocks = [];

    /**
     * The stored blocks a fill() supplied, or null when none did.
     *
     * @var list<array<string, mixed>>|null
     */
    private ?array $itemState = null;

    /**
     * The picker menu's own column count, normalized, or null when undeclared.
     *
     * @var int|non-empty-array<string, int>|Closure|null
     */
    private array|int|Closure|null $blockPickerColumns = null;

    /** The picker menu's declared width, or null to derive it (see below). */
    private Width|Closure|null $blockPickerWidth = null;

    private string|Closure|null $searchPrompt = null;

    private string|Closure|null $noSearchResultsMessage = null;

    /**
     * Refuses a duplicate discriminator (an ambiguous stored type) and a nested subtree-owning
     * field here, so the trace names the call. Typed as Component because PHP does not enforce
     * element types; the guard does.
     *
     * @param  array<Component>  $blocks
     */
    public function blocks(array $blocks): static
    {
        $keyed = [];

        foreach ($blocks as $block) {
            if (! $block instanceof Block) {
                throw new InvalidArgumentException('Builder::blocks() takes Block instances; '.get_debug_type($block).' given. A block is what carries the type discriminator, so an ordinary component cannot stand in for one.');
            }

            $type = $block->blockType();

            if (array_key_exists($type, $keyed)) {
                throw new InvalidArgumentException('Builder::blocks() was given two blocks named ['.$type.']. The name is the stored type discriminator, so a duplicate makes a stored block ambiguous: nothing downstream could tell which schema it belongs to.');
            }

            $this->guardNoNestedSubtreeState([$block]);

            $keyed[$type] = $block;
        }

        // Block field attributes and messages are keyed by wildcard path, which names no block
        // type, so one field name with two labels across blocks would mislabel a failure. Allowed
        // when the labels match.
        $labels = [];

        foreach ($keyed as $type => $block) {
            foreach ($block->subtreeComponents() as $descendant) {
                if (! $descendant instanceof Field) {
                    continue;
                }

                $name = $descendant->propValue('name');
                $label = $descendant->propValue('label');

                if (! is_string($name) || $label instanceof Closure) {
                    continue;
                }

                if (array_key_exists($name, $labels) && $labels[$name]['label'] !== $label) {
                    throw new InvalidArgumentException(sprintf('The blocks "%s" and "%s" both declare a field named "%s" with different labels. A block field\'s validation attribute is keyed by its wildcard path, which cannot tell the two blocks apart, so give the fields distinct names or the same label.', $labels[$name]['type'], $type, $name));
                }

                $labels[$name] = ['type' => $type, 'label' => $label];
            }
        }

        $this->blocks = $keyed;

        return $this;
    }

    /** v5's blockIcons(): each block's icon in its header, beside the heading. */
    public function blockIcons(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('blockIcons', $condition, false);
    }

    /** A Repeater calls this itemHeaders(). */
    public function blockHeaders(bool|Closure $condition = true): static
    {
        return $this->showItemHeaders($condition);
    }

    /**
     * Removes only the heading text, keeping the row and its controls (blockHeaders(false) removes
     * the row). Not shared with the Repeater, whose item labels are opt-in in v5.
     */
    public function blockLabels(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('blockLabels', $condition, true);
    }

    /**
     * The number sits inside the label, as in v5, so blockLabels(false) hides it too. Every
     * per-block control's accessible name carries the position, so a block stays nameable without
     * it.
     */
    public function blockNumbers(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('blockNumbers', $condition, true);
    }

    /**
     * v5's addBetweenAction(). Opt-in here, where v5 draws it whenever addable: it adds a trigger
     * per gap. Each trigger names the block above it, where v5 repeats one label for every gap.
     * The closure is a condition: v5's form, which modifies an Action, has no action to receive.
     */
    public function addBetweenAction(bool|Closure $condition = true): static
    {
        if ($condition instanceof Closure && self::asksForAction($condition)) {
            throw new InvalidArgumentException(sprintf('Builder::make(\'%s\')->addBetweenAction() takes a condition, not v5\'s closure that modifies an Action: the renderer draws the insert triggers itself, so there is no action to hand it. Pass true, false or a closure returning a boolean.', $this->fieldName() ?? ''));
        }

        return $this->propUnlessResolved('addBetween', $condition, false);
    }

    private static function asksForAction(Closure $closure): bool
    {
        foreach (new ReflectionFunction($closure)->getParameters() as $parameter) {
            $type = $parameter->getType();

            if ($parameter->getName() === 'action' || ($type instanceof ReflectionNamedType && is_a($type->getName(), Action::class, true))) {
                return true;
            }
        }

        return false;
    }

    public function truncateBlockLabel(bool|Closure $condition = true): static
    {
        return $this->truncateLabel($condition);
    }

    /**
     * v5 stores a bare integer as its lg entry. The menu width derives from the count unless
     * blockPickerWidth() sets one, as in v5.
     *
     * @param  int|array<string, int|null>|Closure  $columns
     */
    public function blockPickerColumns(int|array|Closure $columns = 2): static
    {
        $this->blockPickerColumns = $columns instanceof Closure ? $columns : GridVocabulary::normalizeColumns($columns);

        return $this;
    }

    public function blockPickerWidth(Width|Closure $width): static
    {
        $this->blockPickerWidth = $width;

        return $this;
    }

    /** @return int|non-empty-array<string, int>|null */
    private function resolvedBlockPickerColumns(): int|array|null
    {
        if (! $this->blockPickerColumns instanceof Closure) {
            return $this->blockPickerColumns;
        }

        $columns = $this->evaluate($this->blockPickerColumns, $this->evaluationBag());

        if (! is_int($columns) && ! is_array($columns)) {
            throw new InvalidArgumentException(sprintf('Builder::make(\'%s\')->blockPickerColumns() must resolve to a column count or a breakpoint map; it resolved to %s.', $this->fieldName() ?? '', get_debug_type($columns)));
        }

        /** @var int|array<string, int|null> $columns */
        return GridVocabulary::normalizeColumns($columns);
    }

    /** v5's block picker search: filters the entries by label in the browser, as v5's Alpine does. */
    public function searchable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('searchable', $condition, false);
    }

    public function searchPrompt(string|Closure $message): static
    {
        $this->searchPrompt = $message;

        return $this;
    }

    public function noSearchResultsMessage(string|Closure $message): static
    {
        $this->noSearchResultsMessage = $message;

        return $this;
    }

    /** Milliseconds; v5's default of 0 filters on every keystroke. */
    public function searchDebounce(int|Closure $debounce): static
    {
        return $this->propUnlessResolved('searchDebounce', $debounce, 0);
    }

    /**
     * The three search levers do nothing on a picker with no search box, so one without
     * searchable() is refused rather than ignored. Beside a searchable() closure that turned the
     * box off they are dropped instead.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function guardSearch(array $props): array
    {
        if (($props['searchable'] ?? false) === true) {
            return $props;
        }

        if ($this->propValue('searchable') instanceof Closure) {
            unset($props['searchDebounce']);

            return $props;
        }

        $inert = array_keys(array_filter([
            'searchPrompt()' => $this->searchPrompt !== null,
            'noSearchResultsMessage()' => $this->noSearchResultsMessage !== null,
            'searchDebounce()' => array_key_exists('searchDebounce', $props),
        ]));

        if ($inert !== []) {
            throw new InvalidArgumentException(sprintf('Builder::make(\'%s\') declares %s without searchable(); the block picker has no search box for it to change. Add searchable(), or drop the call.', $this->fieldName() ?? '', implode(' and ', $inert)));
        }

        return $props;
    }

    /**
     * blockIcons() draws each block's own icon in the header. With no icon declared, or no header,
     * a plain `true` is refused and a closure's `true` is dropped, since either would draw nothing.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function resolveBlockIcons(array $props): array
    {
        if (($props['blockIcons'] ?? false) !== true) {
            return $props;
        }

        foreach ($this->blocks as $block) {
            if ($block->propValue('icon') !== null) {
                if (($props['itemHeaders'] ?? true) === false) {
                    unset($props['blockIcons']);
                }

                return $props;
            }
        }

        if ($this->propValue('blockIcons') === true) {
            throw new InvalidArgumentException(sprintf(
                'Builder::make(\'%s\') declares blockIcons(), but no block declares icon(), so there is no icon to draw. Give a block an icon(), or drop blockIcons().',
                $this->fieldName() ?? '',
            ));
        }

        unset($props['blockIcons']);

        return $props;
    }

    /**
     * v5's derivation: an undeclared width follows the largest column count; counts outside 2 to 6
     * derive nothing.
     */
    private function resolvedBlockPickerWidth(): ?string
    {
        $width = $this->evaluate($this->blockPickerWidth, $this->evaluationBag());

        if ($width !== null && ! $width instanceof Width) {
            throw new InvalidArgumentException(sprintf('Builder::make(\'%s\')->blockPickerWidth() must resolve to a Width; it resolved to %s.', $this->fieldName() ?? '', get_debug_type($width)));
        }

        if ($width !== null) {
            return $width->value;
        }

        $columns = $this->resolvedBlockPickerColumns();

        if ($columns === null) {
            return null;
        }

        $count = is_int($columns) ? $columns : max($columns);

        return match ($count) {
            2 => Width::Medium->value,
            3 => Width::TwoExtraLarge->value,
            4 => Width::FourExtraLarge->value,
            5 => Width::SixExtraLarge->value,
            6 => Width::SevenExtraLarge->value,
            default => null,
        };
    }

    protected function itemHeadersSetterName(): string
    {
        return 'blockHeaders(false)';
    }

    /**
     * Fill: a list of `{type, data}` rows; anything else is ignored. A row of an undeclared type
     * is kept, so the reader's content survives to be named.
     */
    protected function fillDefault(mixed $value): void
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return;
        }

        $rows = array_values(array_filter($value, static fn (mixed $row): bool => is_array($row)));

        /** @var list<array<string, mixed>> $rows */
        $this->itemState = $rows;
    }

    /**
     * The item templates sit outside children and slots, so the reactive walk is told about them.
     *
     * @return list<Component>
     */
    protected function itemTemplateComponents(): array
    {
        // A Builder's templates are its declared Blocks, one per type.
        return array_values($this->blocks);
    }

    /**
     * The held blocks at the paths a condition inside one reads: `content.0.type` and
     * `content.0.data.text`.
     *
     * @return array<string, mixed>
     */
    public function subtreeSeed(): array
    {
        $name = $this->fieldName();

        if ($name === null || $name === '') {
            return [];
        }

        $seed = [$name => $this->itemState];

        foreach ($this->itemState ?? [] as $index => $row) {
            $prefix = $name.'.'.$index.'.';

            foreach ($row as $key => $value) {
                if ($key === self::DATA_SEGMENT && is_array($value)) {
                    self::seedRowFields($seed, $prefix.self::DATA_SEGMENT.'.', $value);

                    continue;
                }

                $seed[$prefix.$key] = $value;
            }
        }

        return $seed;
    }

    /**
     * A $set on an item path lands in this row state; missing rows are created so a hook can fill
     * a row just added.
     */
    protected function writeItemState(int $index, string $path, mixed $value): void
    {
        if ($index < 0 || $path === '') {
            return;
        }

        $rows = $this->itemState ?? [];

        for ($i = count($rows); $i <= $index; $i++) {
            $rows[$i] = [];
        }

        $row = $rows[$index];
        Arr::set($row, $path, $value);
        $rows[$index] = $row;

        /** @var list<array<string, mixed>> $rows */
        $this->itemState = $rows;
    }

    /**
     * A filter slice: a list of `{type, data}`, both required.
     *
     * @return list<array{type: string, data: array<string, mixed>}>|null
     */
    public function parseFilterState(mixed $raw): ?array
    {
        if (! is_array($raw) || ! array_is_list($raw)) {
            return null;
        }

        $blocks = [];

        foreach ($raw as $block) {
            if (! is_array($block) || ! is_string($block['type'] ?? null) || ! is_array($block['data'] ?? null)) {
                return null;
            }

            $data = self::parseFilterRow($block['data']);

            if ($data === null) {
                return null;
            }

            $blocks[] = ['type' => $block['type'], 'data' => $data];
        }

        return $blocks === [] ? null : $blocks;
    }

    protected function type(): string
    {
        return 'builder';
    }

    /**
     * Expanded here because toNodeGuarded() calls resolveProps() before it reads slots and
     * children. Rebuilt from the declared blocks every call, so a second serialization is
     * byte-identical.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        if ($this->blocks === []) {
            throw new InvalidArgumentException('Builder::make(\''.($this->fieldName() ?? '').'\') requires blocks(): a builder with no block types is a control the reader cannot add anything to.');
        }

        $rows = $this->itemState ?? [];

        // Reached past Field's own schema handling, so the children
        // toNodeGuarded reads next are these blocks rather than the templates.
        parent::schema(array_map(
            fn (int $index): Component => $this->itemFor((string) $index, $rows[$index]),
            array_keys($rows),
        ));

        $this->slot('template', array_values(array_map(
            fn (Block $block): Component => $this->templateFor($block),
            $this->blocks,
        )));

        $props = parent::resolveProps();

        $this->guardBounds($props);
        $this->guardItemHeaders([
            'blockIcons()' => $this->propValue('blockIcons') === true,
            'extraItemActions()' => $this->hasExtraItemActions(),
        ]);
        $this->slot('item-actions', $this->itemActionsDrawn());
        $props = $this->guardSearch($props);
        $props = $this->resolveBlockIcons($props);

        $props = $this->resolveItemControls(
            $props,
            reorderPossible: ($props['itemHeaders'] ?? true) !== false,
            reorderPlain: ! $this->propValue('itemHeaders') instanceof Closure,
            addLevers: [
                'addActionLabel()' => $this->hasProp('addActionLabel'),
                'addActionAlignment()' => $this->hasProp('addActionAlignment'),
                'addBetweenAction()' => $this->propValue('addBetween') === true,
                'searchable()' => $this->propValue('searchable') === true,
                'blockPickerColumns()' => $this->blockPickerColumns !== null,
                'blockPickerWidth()' => $this->blockPickerWidth !== null,
                'cloneable()' => $this->propValue('cloneable') === true,
            ],
        );

        if (($props['addable'] ?? true) === false) {
            // No picker is drawn, so nothing that describes one rides the wire.
            unset($props['addBetween'], $props['searchable'], $props['searchDebounce']);
        } else {
            $props['addActionLabel'] ??= $this->chrome('forms.builder_add');

            $columns = $this->resolvedBlockPickerColumns();

            if ($columns !== null) {
                $props['blockPickerColumns'] = $columns;
            }

            $pickerWidth = $this->resolvedBlockPickerWidth();

            if ($pickerWidth !== null) {
                $props['blockPickerWidth'] = $pickerWidth;
            }
        }

        $props['translations'] = $this->blockChrome($props);

        return $this->withItemControlActions($props, addCanConfirm: false);
    }

    /**
     * One stored block: its declared Block cloned, fields renamed to this block's path and given
     * their slice of `data`. An undeclared type becomes a placeholder.
     *
     * @param  array<string, mixed>  $row
     */
    private function itemFor(string $index, array $row): Component
    {
        $type = is_string($row['type'] ?? null) ? $row['type'] : '';
        $data = is_array($row['data'] ?? null) ? $row['data'] : [];

        $block = $this->blocks[$type] ?? null;

        if ($block === null) {
            return Block::unknown($type, $data);
        }

        return $this->boundClone($block, $index, $data);
    }

    /**
     * One block bound to a submitted row for validation. The wildcard index yields every declared
     * block's template, because the attribute and message maps need every block's paths.
     */
    public function itemSchemaFor(string $index, mixed $row): Component
    {
        if ($index === self::INDEX_WILDCARD) {
            return Stack::make()->schema(array_values(array_map(
                fn (Block $block): Component => $this->templateFor($block),
                $this->blocks,
            )));
        }

        return $this->itemFor($index, is_array($row) ? $row : []);
    }

    /**
     * The builder's own counts, then each block's maxItems(), which the picker enforces by greying
     * the type out and composition enforces here.
     *
     * @return list<mixed>
     */
    protected function derivedShapeRules(): array
    {
        $limits = [];

        foreach ($this->blocks as $type => $block) {
            $max = $block->getMaxItems();

            if ($max !== null) {
                $limits[$type] = [$max, $block];
            }
        }

        if ($limits === []) {
            return $this->itemCountRules();
        }

        return [...$this->itemCountRules(), static function (string $attribute, mixed $value, Closure $fail) use ($limits): void {
            $counts = array_count_values(array_filter(array_map(
                static fn (mixed $row): mixed => is_array($row) ? ($row['type'] ?? null) : null,
                is_array($value) ? $value : [],
            ), is_string(...)));

            foreach ($limits as $type => [$max, $block]) {
                if (($counts[$type] ?? 0) > $max) {
                    $fail('oriel::validation.builder_block_max')->translate(['max' => (string) $max, 'block' => $block->resolvedLabel()]);
                }
            }
        }];
    }

    /**
     * Required and one of the declared names; stricter than v5's bare `required`, since an
     * undeclared type would pass unvalidated.
     *
     * @return array<string, list<mixed>>
     */
    public function itemRules(): array
    {
        return ['type' => ['required', Rule::in(array_keys($this->blocks))]];
    }

    /** Wildcard-named, so its field names are the rule keys and the Precognition patterns. */
    private function templateFor(Block $block): Component
    {
        return $this->boundClone($block, self::INDEX_WILDCARD, []);
    }

    /**
     * Fields sit under `content.0.data.` (v5 nests them under `data`), where a Repeater's sit
     * under `items.0.`.
     *
     * @param  array<string, mixed>  $data
     */
    private function boundClone(Block $block, string $index, array $data): Component
    {
        // __clone is deep through children and slots, so renaming these fields leaves the declared
        // Block untouched.
        $clone = clone $block;

        $prefix = ($this->fieldName() ?? '').'.'.$index.'.'.self::DATA_SEGMENT.'.';

        $this->bindItemFields($clone->componentChildren(), $prefix, $data);

        return $clone;
    }

    /**
     * The shared item bag plus the picker's two keys, always present.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, string>
     */
    private function blockChrome(array $props): array
    {
        return [
            ...$this->itemChrome('builder', $props),
            ...(($props['addable'] ?? true) !== false ? ['picker_label' => $this->chrome('forms.builder_picker_label')] : []),
            'unknown_block' => $this->chrome('forms.builder_unknown_block'),
            // Gated on the affordance, so a builder that never asked for the
            // between pickers carries no word for them and stays byte identical.
            ...(($props['addBetween'] ?? false) === true
                ? ['add_between' => $this->chrome('forms.builder_add_between')]
                : []),
            ...(($props['searchable'] ?? false) === true
                ? [
                    'search_prompt' => $this->overriddenChrome($this->searchPrompt, 'forms.builder_search_prompt'),
                    'no_search_results' => $this->overriddenChrome($this->noSearchResultsMessage, 'forms.builder_no_search_results'),
                ]
                : []),
        ];
    }

    protected function drawsInlineLabel(): bool
    {
        return false;
    }
}
