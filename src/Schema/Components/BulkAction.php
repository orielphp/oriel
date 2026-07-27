<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;

/**
 * A toolbar action that operates on the set of selected rows (ADR-0019),
 * extending the ADR-0008 Action exactly as Filament v5's BulkAction extends its
 * Action. It carries the same chrome (label, color, an optional confirmation,
 * and the unified ADR-0018 modal chrome) and posts to its action() route, which
 * receives the selected row keys in the request body rather than in the url.
 *
 * url() navigation is meaningless for a selection and fails fast at
 * construction: it cannot carry a selection (Filament's own url() is inert on a
 * bulk action for the same reason), so it is rejected. A modal form (schema())
 * is supported (ADR-0026) and follows the ADR-0018 Action modal rules, with a
 * reserved-key guard so a form field cannot shadow a selection payload key. The
 * {key} placeholder is likewise meaningless, but it is rejected by the toolbar
 * that owns the action (HasToolbarActions), since a plain toolbar action has no
 * single row either.
 */
class BulkAction extends Action
{
    /**
     * A bulk action operates on a selection, so it cannot navigate: it posts the
     * selected keys through action(). Rejected here rather than left to render a
     * link that silently ignores the selection.
     */
    public function url(string|Closure $url): static
    {
        throw new InvalidArgumentException('A bulk action operates on a selection and cannot navigate with url(); post the selected keys through action().');
    }

    /**
     * A bulk action form modal follows the ADR-0018 D2 modal rules like any
     * Action (a schema requires an action() and forbids a url()), inheriting
     * them from Action::schema(); ADR-0026 D1 removes the ADR-0019 guard that
     * threw here. Before delegating, a construction-time guard (ADR-0026 D2)
     * rejects a form field whose name collides with a selection payload key,
     * since the submitted form data is merged with the ADR-0019/0022 selection
     * envelope (records, mode, deselected) into one request body.
     *
     * @param  array<Component>  $components
     */
    public function schema(array $components): static
    {
        foreach ($components as $component) {
            $this->assertNoReservedFieldName($component->toNode());
        }

        return parent::schema($components);
    }

    /**
     * The modal body is arbitrary schema (ADR-0040 M2), so nothing stops an
     * author putting a field in it, and a field in the body submits with the
     * rest of the form. The ADR-0026 D2 reserved-key guard therefore covers it
     * too, rather than protecting only the schema() slot.
     *
     * @param  array<Component>  $components
     */
    public function modalContent(array $components): static
    {
        foreach ($components as $component) {
            $this->assertNoReservedFieldName($component->toNode());
        }

        return parent::modalContent($components);
    }

    /**
     * Refused: a bulk action IS the selection's dispatch site, so the flag is
     * redundant rather than additive. v5 reaches the same place by having
     * BulkAction::setUp() call accessSelectedRecords() for you; Oriel says so
     * out loud instead, since a redundant flag on the wire would suggest a
     * bulk action without it does not carry the selection.
     */
    public function accessSelectedRecords(bool $condition = true): static
    {
        throw new InvalidArgumentException('A bulk action already carries the selection, so accessSelectedRecords() is redundant on it; the flag exists to give a PLAIN action the same payload.');
    }

    /**
     * Rejects a form field named after a selection payload key, recursing
     * through layout children the way HasToolbarActions checks placeholders, so
     * a field nested in a layout cannot shadow a selection key either
     * (ADR-0026 D2).
     *
     * @param  array<string, mixed>  $node
     */
    private function assertNoReservedFieldName(array $node): void
    {
        /** @var array<string, mixed> $props */
        $props = $node['props'] ?? [];

        $name = $props['name'] ?? null;

        if (is_string($name) && in_array($name, ['records', 'mode', 'deselected'], true)) {
            throw new InvalidArgumentException(sprintf(
                'A bulk action form field cannot be named "%s": it collides with the selection payload (records, mode, deselected) merged into the submit body.',
                $name,
            ));
        }

        /** @var list<array<string, mixed>> $children */
        $children = $node['children'] ?? [];

        foreach ($children as $child) {
            $this->assertNoReservedFieldName($child);
        }
    }

    protected function type(): string
    {
        return 'bulk-action';
    }
}
