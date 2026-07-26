<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Entries\Entry;

/**
 * The container that provides a record to its entries (ADR-0036 E2).
 *
 * Filament v5 has no equivalent: `Infolist` does not exist in 5.x, the unified
 * `Schema` replaced it, and the record reaches entries through the Livewire
 * page component. Oriel has no Livewire and a Page is a plain invokable
 * controller, so the record needs an explicit home, and an explicit container
 * is the one that keeps infolists working on ANY Page rather than only inside
 * a Resource. The Resource integration then depends on that property instead
 * of the other way round.
 *
 * The alternative, a Page holding the record for entries to reach up for, was
 * rejected for coupling: an entry could no longer be composed or unit tested
 * outside a page, an infolist inside a modal would have no page to reach, and
 * the failure mode would be a null at a distance rather than a throw at the
 * entry that is missing something.
 */
final class Infolist extends Component
{
    protected mixed $record = null;

    protected bool $hasRecord = false;

    /**
     * The record every descendant entry resolves against. May be an Eloquent
     * model or a plain array, the same duality a table's two data sources
     * already have (ADR-0017 D5).
     */
    public function record(mixed $record): static
    {
        $this->record = $record;
        $this->hasRecord = true;

        return $this->provideRecordToEntries();
    }

    /**
     * Refuses a form Field anywhere in the subtree, at construction per the
     * ADR-0016 convention (ADR-0036 E2).
     *
     * An entry is a plain Component and is legal inside a Form, because a
     * read-only value beside editable ones is a real pattern. The reverse is a
     * defect rather than a feature: an infolist owns no submission, so a field
     * here renders an input with no form, no target, and no validation path.
     * Filament v5 permits it structurally, its container type-checking only the
     * shared Component base, and thereby ships the footgun; this is the
     * deliberate divergence.
     *
     * @param  array<Component>  $components
     */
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
     * Hands the record to every descendant Entry, so an entry nested inside a
     * Grid inside a Section still receives it.
     *
     * Called from BOTH record() and schema(), because either may come second
     * and the record has to reach entries whichever order the author wrote.
     * Deliberately at construction rather than at serialization: Component
     * serializes a nested child through the internal guarded path rather than
     * the public toNode(), so an Infolist that is not the tree root would never
     * see a serialization hook fire, and construction is where this codebase
     * resolves invariants anyway (ADR-0016).
     */
    private function provideRecordToEntries(): static
    {
        if (! $this->hasRecord) {
            return $this;
        }

        foreach ($this->subtreeComponents() as $component) {
            if ($component instanceof Entry) {
                $component->record($this->record);
            }
        }

        return $this;
    }

    protected function type(): string
    {
        return 'infolist';
    }
}
