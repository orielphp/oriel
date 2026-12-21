<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Concerns\CanReceiveExtraAttributes;
use Oriel\Oriel\Schema\Concerns\HasInlineLabel;
use Oriel\Oriel\Schema\Entries\Entry;

/**
 * Provides a record to its entries, so infolists work on any Page and in modals, and entries stay
 * testable on their own. An entry placed directly in a Form needs no Infolist: it reads the
 * form's record.
 */
final class Infolist extends Component
{
    use CanReceiveExtraAttributes;
    use HasInlineLabel;

    protected mixed $record = null;

    protected bool $hasRecord = false;

    /** A view action's schema(Closure), asked once its record is known. */
    private ?Closure $schemaUsing = null;

    /** @var array{0: mixed}|null The record the closure was last asked with. */
    private ?array $schemaAskedWith = null;

    /** An Eloquent model or a plain array. */
    public function record(mixed $record): static
    {
        $this->record = $record;
        $this->hasRecord = true;

        return $this->provideRecordToEntries();
    }

    /**
     * Refuses a form Field anywhere in the subtree: an infolist owns no submission, so a field
     * would have no form, target or validation path. An entry inside a Form stays legal.
     *
     * @param  array<Component>|Closure  $components  a closure is handed this infolist as `$schema` and `$infolist`, as v5's getSchema() hands its Schema
     */
    #[\Override]
    public function schema(array|Closure $components): static
    {
        if ($components instanceof Closure) {
            $this->schemaUsing = $components;
            $this->schemaAskedWith = null;

            return $this;
        }

        parent::schema($components);

        foreach ($this->subtreeComponents() as $component) {
            if ($component instanceof Field) {
                $name = $component->propValue('name');
                $name = is_string($name) ? $name : 'unknown';

                throw new InvalidArgumentException(sprintf(
                    'The field "%s" cannot sit inside an Infolist: an infolist owns no submission, so the input would have nowhere to send its value. Use an Entry to display it, or put the field in a Form.',
                    $name,
                ));
            }
        }

        return $this->provideRecordToEntries();
    }

    /**
     * The declared components, as Form's getComponents() returns its own.
     *
     * @return list<Component>
     */
    public function getComponents(): array
    {
        return $this->componentChildren();
    }

    /**
     * v5's name for schema() (schemas/src/Concerns/HasComponents.php:51).
     *
     * @param  array<Component>  $components
     */
    public function components(array $components): static
    {
        return $this->schema($components);
    }

    #[\Override]
    protected function componentChildren(): array
    {
        $using = $this->schemaUsing;
        $record = $this->hasRecord ? $this->record : $this->reactiveContext()?->record;

        // Asked against the record the modal is drawn with, never without one when it reads it.
        if ($using !== null && [$record] !== $this->schemaAskedWith && ! ($record === null && self::asksForRecord($using))) {
            $this->schemaAskedWith = [$record];
            $this->schemaUsing = null;
            $components = $this->evaluate($using, ['record' => $record, 'schema' => $this, 'infolist' => $this]);
            $this->schemaUsing = $using;

            if ($components !== $this) {
                if (! is_array($components) || ! array_all($components, static fn (mixed $component): bool => $component instanceof Component)) {
                    throw new InvalidArgumentException('An infolist\'s schema closure returns a list of components or the Infolist it was handed as $schema.');
                }

                /** @var array<Component> $components */
                $this->schema(array_values($components));
                $this->schemaUsing = $using;
            }

            $context = $this->reactiveContext();

            if ($context !== null) {
                foreach (parent::componentChildren() as $child) {
                    $child->applyReactiveContext($context);
                }
            }
        }

        return parent::componentChildren();
    }

    /**
     * Reaches entries nested in any container. Called from record() and schema(), whichever comes
     * second, at construction: a non-root Infolist sees no serialization hook.
     */
    private function provideRecordToEntries(): static
    {
        if (! $this->hasRecord) {
            return $this;
        }

        foreach ($this->subtreeComponents() as $component) {
            if ($component instanceof Entry) {
                $component->record($this->record);

                // The action a click on the value fires reads the record the entry shows, as a column's reads its row.
                if (($cell = $component->cellAction()) !== null && $cell->getRecord() === null) {
                    match (true) {
                        $this->record instanceof Model => $cell->record($this->record),
                        is_array($this->record) => $cell->record(array_filter($this->record, is_string(...), ARRAY_FILTER_USE_KEY)),
                        default => null,
                    };
                }
            } elseif ($component instanceof Action && $this->record instanceof Model && $component->getRecord() === null) {
                // v5's schema component action reads its schema's record, so its call holds it too.
                $component->record($this->record);
            }
        }

        return $this;
    }

    #[\Override]
    protected function type(): string
    {
        return 'infolist';
    }
}
