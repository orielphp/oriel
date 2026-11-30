<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Concerns\HasInlineLabel;
use Oriel\Oriel\Schema\Entries\Entry;

/**
 * Provides a record to its entries, so infolists work on any Page and in modals, and entries stay
 * testable on their own. An entry placed directly in a Form needs no Infolist: it reads the
 * form's record.
 */
final class Infolist extends Component
{
    use HasInlineLabel;

    protected mixed $record = null;

    protected bool $hasRecord = false;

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
     * @param  array<Component>  $components
     */
    #[\Override]
    public function schema(array $components): static
    {
        parent::schema($components);

        foreach ($this->subtreeComponents() as $component) {
            if ($component instanceof Field) {
                $props = $component->toNode()['props'] ?? [];
                $name = is_array($props) && is_string($props['name'] ?? null) ? $props['name'] : 'unknown';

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
