<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasErrorMessageContent;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\TimePicker;
use Oriel\Oriel\Schema\Concerns\EntanglesStateWithSingularRelationship;
use Oriel\Oriel\Schema\Concerns\HasColumns;
use Oriel\Oriel\Schema\Concerns\HasExtraContent;
use Oriel\Oriel\Schema\Concerns\HasInlineLabel;
use Oriel\Oriel\Schema\Concerns\HasLabel;
use Oriel\Oriel\Schema\Contracts\CanEntangleWithSingularRelationships;

/**
 * v5's FusedGroup: fields drawn as one bordered control under one label and one error message.
 * The members are ordinary fields. The renderer draws them frameless, aggregates their errors
 * into the group's own and names each member from its label, so the node carries no more than a
 * label, the grid and the chrome positions.
 *
 * v5 accepts any component and documents four fields as fusing best; here the members are
 * limited to the controls that draw one bordered box, so a checkbox or a repeater fails when the
 * group is built instead of rendering broken.
 */
final class FusedGroup extends Component implements CanEntangleWithSingularRelationships
{
    use EntanglesStateWithSingularRelationship {
        schema as private entangledSchema;
    }
    use HasColumns;
    use HasErrorMessageContent;
    use HasExtraContent;
    use HasInlineLabel;
    use HasLabel;

    /** @var list<class-string<Field>> */
    private const array FUSABLE = [
        TextInput::class,
        Select::class,
        DatePicker::class,
        DateTimePicker::class,
        TimePicker::class,
        ColorPicker::class,
    ];

    /** @param  array<Component>  $schema */
    public static function make(array $schema = []): static
    {
        $group = self::instantiate();
        $group->schema($schema);
        $group->configure();

        return $group;
    }

    /** @param  array<Component>  $components */
    public function schema(array $components): static
    {
        foreach ($components as $component) {
            if (! in_array($component::class, self::FUSABLE, true)) {
                throw new InvalidArgumentException(sprintf(
                    'A fused group joins fields that each draw one bordered control: a text input, select, date picker, date time picker, time picker or color picker. The %s cannot be fused.',
                    Str::of(class_basename($component))->headline()->lower(),
                ));
            }
        }

        return $this->entangledSchema($components);
    }

    /**
     * RAW attributes on the group's wrapper, as a field's extraFieldWrapperAttributes().
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraFieldWrapperAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('fieldWrapper', $attributes, $merge);
    }

    /** v5's sugar over belowContent(): one text under the group, nothing when it resolves blank. */
    public function helperText(string|Closure|null $text): static
    {
        if ($text === null) {
            return $this->belowContent([]);
        }

        return $this->belowContent([
            Text::make()->content($text)->visible(fn (): bool => filled($this->evaluate($text))),
        ]);
    }

    /** Refused: no container cascades disabled to its fields here, and the group has no state of its own. */
    public function disabled(bool|Closure $condition = true): never
    {
        throw new InvalidArgumentException('disabled() on a fused group would have to cascade to its members, and no container here does. Disable the members themselves.');
    }

    protected function columnsWireDefault(): int
    {
        return 1;
    }

    protected function drawsInlineLabel(): bool
    {
        return true;
    }

    /** The members are frameless, so a label setting has nothing to reach in them. */
    protected function cascadesInlineLabel(): bool
    {
        return false;
    }

    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        foreach ($this->componentChildren() as $member) {
            if (! $member instanceof Field) {
                continue;
            }

            if (blank(Arr::get($member->toNode(), 'props.label'))) {
                $name = $member->propValue('name');

                throw new InvalidArgumentException(sprintf('The %s "%s" needs a label(): a fused member draws no label of its own, so the renderer keeps it as the member\'s accessible name, visually hidden. v5 leaves such a member to its placeholder, which names nothing to a screen reader.', Str::of(class_basename($member))->headline()->lower(), is_string($name) ? $name : ''));
            }

            if ($member->isRequired()) {
                $props['required'] = true;
            }
        }

        $wrapper = $this->resolvedExtraAttributes('fieldWrapper');

        if ($wrapper !== []) {
            $props['extraFieldWrapperAttributes'] = (object) $wrapper;
        }

        return $props;
    }

    protected function type(): string
    {
        return 'fused-group';
    }
}
