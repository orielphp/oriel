<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\Concerns\CanBeHiddenResponsively;
use Oriel\Oriel\Schema\Concerns\Configurable;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;
use Oriel\Oriel\Schema\Concerns\HasExtraAttributes;
use Oriel\Oriel\Schema\Enums\Alignment;

/**
 * v5's `ColumnGroup`: a heading spanning a run of columns, drawn in a header row above theirs. Not a
 * column and not a layout container: the table still serializes its members as ordinary leaf
 * columns, and the group travels beside them in the table's `columnGroups` prop, naming its members
 * by key. Which members are drawn, and so how wide the heading is, is the renderer's one derivation
 * of what is on screen, and the group's own hiddenFrom()/visibleFrom() is one more input to it.
 *
 * Its label is plain text: v5 also takes an Htmlable, which would be an unbelted markup channel.
 */
final class ColumnGroup
{
    use CanBeHiddenResponsively;
    use Configurable;
    use EvaluatesClosures;
    use HasExtraAttributes;

    private string|Closure $label;

    private bool|Closure $shouldTranslateLabel = false;

    /** @var array<Column>|Closure */
    private array|Closure $columns;

    /** @var list<Column>|null */
    private ?array $resolvedColumns = null;

    private Alignment|Closure|null $alignment = null;

    private bool|Closure $wrapsHeader = false;

    /**
     * @param  array<Column>|Closure  $columns
     */
    private function __construct(string|Closure $label, array|Closure $columns)
    {
        $this->label = $label;
        $this->columns = $columns;
    }

    /**
     * @param  array<Column>|Closure  $columns
     */
    public static function make(string|Closure $label, array|Closure $columns = []): self
    {
        $group = new self($label, $columns);
        $group->configure();

        return $group;
    }

    public function label(string|Closure $label): self
    {
        $this->label = $label;

        return $this;
    }

    public function translateLabel(bool|Closure $shouldTranslateLabel = true): self
    {
        $this->shouldTranslateLabel = $shouldTranslateLabel;

        return $this;
    }

    public function getLabel(): string
    {
        $label = $this->evaluate($this->label, $this->evaluationBag());

        if (! is_string($label)) {
            throw new InvalidArgumentException(sprintf('A column group label resolves to a string, and this one resolved to %s.', get_debug_type($label)));
        }

        if (! (bool) $this->evaluate($this->shouldTranslateLabel, $this->evaluationBag())) {
            return $label;
        }

        $translated = __($label);

        return is_string($translated) ? $translated : $label;
    }

    /**
     * @param  array<Column>|Closure  $columns
     */
    public function columns(array|Closure $columns): self
    {
        $this->columns = $columns;
        $this->resolvedColumns = null;

        return $this;
    }

    /**
     * The members, resolved once: the table reads them when the group is pushed, since every
     * whitelist and guard is decided from the declared column set at construction.
     *
     * @return list<Column>
     */
    public function getColumns(): array
    {
        if ($this->resolvedColumns !== null) {
            return $this->resolvedColumns;
        }

        $columns = $this->evaluate($this->columns, $this->evaluationBag());

        if (! is_array($columns)) {
            throw new InvalidArgumentException(sprintf('A column group\'s columns resolve to a list of columns, and this one resolved to %s.', get_debug_type($columns)));
        }

        $members = [];

        foreach ($columns as $column) {
            if (! $column instanceof Column) {
                throw new InvalidArgumentException(sprintf(
                    'A column group holds table columns, and "%s" was given %s. A layout container cannot sit in a group: a group heads columns in a header row, and a layout table has no header row.',
                    $this->label instanceof Closure ? 'this group' : $this->label,
                    get_debug_type($column),
                ));
            }

            $owner = $column->getGroup();

            if ($owner !== null && $owner !== $this) {
                throw new InvalidArgumentException(sprintf(
                    'The column "%s" already belongs to the group "%s", so it cannot also sit in "%s". A column has one heading above it.',
                    $column->key,
                    $owner->getLabel(),
                    $this->getLabel(),
                ));
            }

            $members[] = $column->group($this);
        }

        return $this->resolvedColumns = $members;
    }

    public function alignment(Alignment|string|Closure|null $alignment): self
    {
        if (is_string($alignment)) {
            $alignment = Alignment::tryFrom($alignment) ?? throw new InvalidArgumentException(sprintf(
                'The alignment must be one of %s, got "%s".',
                implode(', ', array_map(static fn (Alignment $case): string => $case->value, Alignment::cases())),
                $alignment,
            ));
        }

        $this->alignment = $alignment;

        return $this;
    }

    public function alignStart(): self
    {
        return $this->alignment(Alignment::Start);
    }

    public function alignCenter(): self
    {
        return $this->alignment(Alignment::Center);
    }

    public function alignEnd(): self
    {
        return $this->alignment(Alignment::End);
    }

    /** v5's `CanWrapHeader`: the heading is nowrap by default and this is the opt-out. */
    public function wrapHeader(bool|Closure $condition = true): self
    {
        $this->wrapsHeader = $condition;

        return $this;
    }

    /**
     * v5's `extraHeaderAttributes()`, on the group's header cell. The RAW bag of ADR-0085: names
     * and values reach the cell verbatim.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraHeaderAttributes(array|Closure $attributes, bool $merge = false): self
    {
        return $this->pushExtraAttributes('header', $attributes, $merge);
    }

    /** @return array<string, mixed> */
    protected function evaluationBag(): array
    {
        return ['group' => $this];
    }

    /**
     * The group's wire object, naming the members this request serializes, or null when the author
     * took every member away. Each key is omitted at its default.
     *
     * @return array<string, mixed>|null
     */
    public function toArray(): ?array
    {
        $keys = [];

        foreach ($this->getColumns() as $column) {
            if (! $column->isHidden()) {
                $keys[] = $column->key;
            }
        }

        if ($keys === []) {
            return null;
        }

        $group = ['label' => $this->getLabel(), 'columns' => $keys];

        $alignment = $this->evaluate($this->alignment, $this->evaluationBag());

        if ($alignment instanceof Alignment) {
            $alignment = $alignment->value;
        }

        if (is_string($alignment) && $alignment !== Alignment::Start->value) {
            $group['align'] = $alignment;
        }

        if ((bool) $this->evaluate($this->wrapsHeader, $this->evaluationBag())) {
            $group['wrapHeader'] = true;
        }

        $group += $this->responsiveProps();

        $attributes = $this->resolvedExtraAttributes('header');

        if ($attributes !== []) {
            $group['extraHeaderAttributes'] = (object) $attributes;
        }

        return $group;
    }
}
