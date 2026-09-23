<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeCloned;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanLimitItemsLength;
use Oriel\Oriel\Schema\Components\Fields\Concerns\ParsesCompoundFilterState;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Concerns\CanBeCollapsed;
use Oriel\Oriel\Schema\Concerns\ExpandsItemSchemas;
use Oriel\Oriel\Schema\Concerns\HasItemChrome;
use Oriel\Oriel\Schema\Contracts\OwnsSubtreeState;
use Oriel\Oriel\Schema\Contracts\ParsesFilterState;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * A field holding an ordered list of TYPED blocks, each type a schema of its own
 * (ADR-0043 B1).
 *
 * A Builder is a Repeater whose items are typed, and it is built on exactly that
 * reading: everything the two have in common lives in ExpandsItemSchemas, and
 * what remains here is the typing. Three things follow from it.
 *
 * THE DISCRIMINATOR. Each stored block is `['type' => <block name>, 'data' =>
 * [...]]`, which is v5's own stored shape (`Builder.php:182`), and a block's
 * fields therefore sit one segment deeper than a repeater's: `content.0.data.text`
 * where a repeater has `items.0.title`, matching v5's `"{$itemIndex}.data"` child
 * path (`:953`). That extra segment is the only thing the routing had to absorb,
 * and it absorbed it without changing: the client's path parser was written as
 * index-plus-remainder rather than index-plus-one-segment.
 *
 * N TEMPLATES, ONE SLOT. The client can add a block of any declared type with no
 * round trip, so it needs a blank description of every type rather than of one.
 * They ride the same single `template` slot the repeater uses, as N `builder-item`
 * nodes each naming its own type, because the protocol's slot names are strict
 * kebab-case and `template:heading` is not a legal region. The protocol schema
 * diff for this field is zero lines, exactly as it was for N1.
 *
 * THE PICKER COMES FREE. A Block IS the `builder-item` node (see that class), so
 * every template already carries its type's label, icon and cap. The picker is
 * built from the templates the client must have anyway, and there is no `blocks`
 * prop.
 *
 * No `defaultItems()`, deliberately, where the Repeater has one: there is no
 * answer to which type a default block would be. A Builder starts empty and the
 * reader picks the first type.
 */
final class Builder extends Field implements OwnsSubtreeState, ParsesFilterState
{
    use CanBeCloned;
    use CanBeCollapsed;
    use CanLimitItemsLength;
    use ExpandsItemSchemas;
    use HasItemChrome;
    use ParsesCompoundFilterState;

    /**
     * The wildcard segment a template field's name carries in place of an index.
     * Laravel's own, so the template's names are already the rule keys.
     */
    public const string INDEX_WILDCARD = '*';

    /**
     * The segment a block's fields sit under, beside the `type` discriminator.
     * v5's, so a rule an author writes against Filament reads the same here.
     */
    public const string DATA_SEGMENT = 'data';

    /**
     * The declared block types, keyed by discriminator. Keyed rather than a list
     * because resolving a stored `type` back to its schema is the lookup this
     * field does most, and because the key is what makes a duplicate declaration
     * detectable at all.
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
     * @var int|non-empty-array<string, int>|null
     */
    private array|int|null $blockPickerColumns = null;

    /** The picker menu's declared width, or null to derive it (see below). */
    private ?Width $blockPickerWidth = null;

    /**
     * The block types this field accepts, Filament's own name and position.
     *
     * Two things are refused here rather than at serialization, so the stack
     * trace names the offending call: a duplicate discriminator, because two
     * blocks answering to one stored `type` makes the stored value ambiguous in
     * a way nothing downstream can resolve; and a nested subtree-owning field,
     * for the reasons ExpandsItemSchemas records.
     *
     * Typed as the wider Component rather than Block, because PHP does not
     * enforce an array's element type at runtime and the guard below is what
     * actually holds the contract. A Block-only docblock would make that guard
     * unreachable to the analyser while leaving it just as reachable to a caller.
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

        // Attributes and messages for block fields are keyed by their WILDCARD
        // path (`content.*.data.text`), which no block type can be read off, so two
        // blocks declaring one field name with two labels would label one block's
        // failure with the other's name (ADR-0073). Refused here rather than
        // resolved silently; two blocks may share a name when they share a label.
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

    /** Opts into drag-and-keyboard block reordering (Filament's name). */
    public function reorderable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('reorderable', $condition, false);
    }

    /**
     * Whether each block draws its header row (Filament's name for the Builder's
     * half of this; a Repeater calls the same behaviour itemHeaders()).
     */
    public function blockHeaders(bool|Closure $condition = true): static
    {
        return $this->showItemHeaders($condition);
    }

    /**
     * Whether each block draws its heading at all (Filament's name, and true by
     * default as v5's is: `Builder.php:59` initialises `$hasBlockLabels` true).
     * Where `blockHeaders(false)` removes the whole row, this keeps the row and
     * its controls and removes only the words, which is v5's own split.
     *
     * NOT SHARED with the Repeater, and the asymmetry is v5's. A Builder block
     * always carries a label, so the flag means something on every builder; a
     * Repeater's item label is opt-in (`Repeater.php:1288`, `hasItemLabels()`
     * tests `$this->itemLabel !== null`), so v5's own equivalent there is inert
     * until an unrelated setter is called.
     */
    public function blockLabels(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('blockLabels', $condition, true);
    }

    /**
     * Whether a block's heading carries its position (Filament's name, true by
     * default as v5's is). v5 nests the number INSIDE the label element
     * (`Builder.php:1598-1607`), so `blockLabels(false)` takes the number with
     * it; the renderer reproduces that nesting rather than treating the two as
     * independent.
     *
     * This REPLACES a refusal, and the ground it rested on does not survive.
     * The renderer numbered unconditionally because "several blocks of one type
     * with identical headings and no way to refer to one of them is not a state
     * worth offering" — but the position is in the accessible name of every
     * per-block control already (`OrielBuilder.vue`'s reorder, collapse, clone
     * and remove labels each take one), so turning the number off leaves a
     * reader a way to name a block. Where those controls are absent, so is the
     * need.
     */
    public function blockNumbers(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('blockNumbers', $condition, true);
    }

    /**
     * A picker between each pair of blocks, so a block can be inserted where it
     * belongs rather than appended and dragged (Filament v5's
     * `addBetweenAction()`, `forms/src/Components/Builder.php:320-336`).
     *
     * OPT-IN here where v5 draws it whenever the builder is addable, which is a
     * deliberate narrowing rather than an oversight: the control adds one trigger
     * per gap, and a two-block builder that will never be reordered pays for a
     * row of affordances nobody uses. An author who wants them asks.
     *
     * ONE DIVERGENCE, and it goes past v5 on the accessibility line. v5 names
     * every between-slot with a single shared translation key and leaves DOM
     * order to disambiguate them, so a reader hears "Add between" N times with
     * nothing to tell the slots apart. Oriel's trigger names the block it sits
     * under, which is the same vocabulary the reorder, collapse, clone and remove
     * controls already use on the row above it.
     */
    public function addBetweenAction(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('addBetween', $condition, false);
    }

    /** Whether a block's heading truncates to one line (Filament's name). */
    public function truncateBlockLabel(bool|Closure $condition = true): static
    {
        return $this->truncateLabel($condition);
    }

    /**
     * The block picker menu's own grid (Filament's name, default and bare-int
     * semantics: v5 stores a bare integer as its lg entry, which is exactly the
     * lg-up shorthand the layout vocabulary already speaks). The width the menu
     * needs to hold those columns derives from the count unless
     * blockPickerWidth() declares one, which is v5's own coupling — a
     * multi-column grid inside a menu still sized for one column is broken by
     * construction, the first thing ADR-0063's shed build demonstrated.
     *
     * @param  int|array<string, int|null>  $columns
     */
    public function blockPickerColumns(int|array $columns = 2): static
    {
        $this->blockPickerColumns = GridVocabulary::normalizeColumns($columns);

        return $this;
    }

    /**
     * The block picker menu's width, over the same bounded Width vocabulary a
     * modal's width and a table's filtersFormWidth() speak (Filament's name).
     */
    public function blockPickerWidth(Width $width): static
    {
        $this->blockPickerWidth = $width;

        return $this;
    }

    /**
     * v5's own derivation, verified at v5.7.6 (Builder.php:1192-1214): an
     * undeclared width follows the largest declared column count. Counts
     * outside 2-6 derive nothing there and derive nothing here, so a
     * one-column picker keeps the menu's own default width.
     */
    private function resolvedBlockPickerWidth(): ?string
    {
        if ($this->blockPickerWidth !== null) {
            return $this->blockPickerWidth->value;
        }

        if ($this->blockPickerColumns === null) {
            return null;
        }

        $count = is_int($this->blockPickerColumns) ? $this->blockPickerColumns : max($this->blockPickerColumns);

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
     * ADR-0029 fill. A Builder's record value is a list of `{type, data}` rows.
     *
     * Anything that is not a list is ignored under the fill tolerance contract
     * rather than guessed at, but a row inside a well-formed list is KEPT even
     * when its type is one this schema no longer declares: that is the whole of
     * BD5's tolerance, and dropping it here would lose the reader's content
     * before anything downstream got the chance to name it.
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
     * ADR-0048: the item template is where a repeated field's own conditions live,
     * and it sits outside children/slots, so the reactive walk is told about it.
     *
     * @return list<Component>
     */
    protected function itemTemplateComponents(): array
    {
        // A Builder's templates are its declared Blocks, one schema per type,
        // rather than the Repeater's single item schema. A Block IS a component,
        // so the reactive walk recurses into each one's own fields from here.
        return array_values($this->blocks);
    }

    /**
     * The blocks this builder is holding, at the paths a condition inside one of
     * them reads (ADR-0065 D4).
     *
     * A block's row carries its `type` discriminator beside a `data` bag, and its
     * fields live inside that bag, so the seed is one segment deeper than a
     * repeater's: `content.0.type` names the block and `content.0.data.text` names
     * a field in it. That is the same prefix difference boundClone() applies, read
     * off the row's own shape rather than restated.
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
     * ADR-0048 D4: a $set on an item path lands in this field's own row state.
     * Rows short of the index are created so a hook may populate a row the reader
     * has just added, which is the ordinary case for a repeater.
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
     * A filter slice: the field's own wire shape, a list of typed blocks
     * (ADR-0094). A block is `{type, data}` and both are required, because a
     * block with no type names no template and a block with no data carries no
     * value — neither is a state a filter could apply.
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
     * The expansion happens here for the reason ADR-0036's RepeatableEntry
     * records: a nested node is serialized through Component's private
     * toNodeGuarded(), which calls resolveProps() polymorphically BEFORE it reads
     * slots and children. It is rebuilt from the declared blocks every call,
     * never from the last call's items, which is what keeps a second
     * serialization byte-identical to the first.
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
        $this->guardItemHeaders($props);

        $props['addActionLabel'] ??= $this->chrome('forms.builder_add');

        if ($this->blockPickerColumns !== null) {
            $props['blockPickerColumns'] = $this->blockPickerColumns;
        }

        $pickerWidth = $this->resolvedBlockPickerWidth();

        if ($pickerWidth !== null) {
            $props['blockPickerWidth'] = $pickerWidth;
        }

        $props['translations'] = $this->blockChrome($props);

        return $props;
    }

    /**
     * One stored block: its type resolved to a declared Block, that Block cloned,
     * and every field inside the clone renamed to this block's path and handed its
     * own slice of the stored `data`.
     *
     * A type this schema does not declare becomes a placeholder rather than an
     * exception or a silence (BD5).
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
     * One block bound to a submitted row, for the validation walk (ADR-0073). The
     * wildcard index yields EVERY declared block's template under wildcard names
     * in one container, because the row-independent attribute and message maps
     * need every block's field paths and no single row has them all.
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
     * The discriminator's rules (ADR-0073): required, and one of the declared
     * block names. Stricter than v5's bare `required` on purpose, since a block
     * of an undeclared type would otherwise pass with its data unvalidated.
     *
     * @return array<string, list<mixed>>
     */
    public function itemRules(): array
    {
        return ['type' => ['required', Rule::in(array_keys($this->blocks))]];
    }

    /**
     * One type's blank template, named with the wildcard so its field names ARE
     * the rule keys an author writes and the Precognition patterns a container
     * has to send.
     */
    private function templateFor(Block $block): Component
    {
        return $this->boundClone($block, self::INDEX_WILDCARD, []);
    }

    /**
     * A Block clone whose fields sit under this field's path at $index.
     *
     * The prefix is where a Builder differs from a Repeater and the only place it
     * does: `content.0.data.` rather than `items.0.`, because v5 nests a block's
     * fields under `data` beside the type.
     *
     * @param  array<string, mixed>  $data
     */
    private function boundClone(Block $block, string $index, array $data): Component
    {
        // Component::__clone is deep through children and slots (ADR-0043), so
        // the fields renamed below belong to this clone alone and the declared
        // Block every other item and every template is derived from is untouched.
        $clone = clone $block;

        $prefix = ($this->fieldName() ?? '').'.'.$index.'.'.self::DATA_SEGMENT.'.';

        $this->bindItemFields($clone->componentChildren(), $prefix, $data);

        return $clone;
    }

    /**
     * The block chrome, the shared item bag plus the two keys only a picker
     * needs. Both are unconditional: a builder always has a picker, and a stored
     * type can always turn out to be one this schema no longer declares.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, string>
     */
    private function blockChrome(array $props): array
    {
        return [
            ...$this->itemChrome('builder', $props),
            'picker_label' => $this->chrome('forms.builder_picker_label'),
            'unknown_block' => $this->chrome('forms.builder_unknown_block'),
            // Gated on the affordance, so a builder that never asked for the
            // between pickers carries no word for them and stays byte identical.
            ...(($props['addBetween'] ?? false) === true
                ? ['add_between' => $this->chrome('forms.builder_add_between')]
                : []),
        ];
    }
}
