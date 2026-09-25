<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Closure;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;
use Oriel\Oriel\Schema\Enums\Operation;

/**
 * What a schema closure can see beyond its own component: the named bag, pushed down a form's
 * subtree by {@see Form::reactive()} (and by the Resource pages, for `$operation` alone) before
 * serialization, as `fill()`, `model()` and `prepareAsyncOptionUrls()` walk an assembled tree.
 *
 * Pushed rather than ambient. v5 uses a static enabled around one render pass, which works because
 * a Livewire component owns one schema. An Oriel page can serialize a page form and a modal form
 * in one request, so an ambient holder would let one form's state answer the other's `$get`.
 */
final readonly class ReactiveContext
{
    /**
     * @param  Closure(string): ?Field  $fieldAt
     */
    private function __construct(
        public FormState $state,
        public ?Operation $operation,
        private Closure $fieldAt,
    ) {}

    /**
     * @param  Closure(string): ?Field  $fieldAt
     */
    public static function make(FormState $state, ?Operation $operation, Closure $fieldAt): self
    {
        return new self($state, $operation, $fieldAt);
    }

    /**
     * The context of a component no form has claimed. Its state refuses reads, so a closure asking
     * for `$get` outside a reactive form is told what is missing rather than handed null. See
     * Component::evaluationBag().
     */
    public static function unavailable(): self
    {
        return new self(FormState::unavailable(), null, static fn (string $path): ?Field => null);
    }

    /**
     * The named bag {@see EvaluatesClosures::evaluate()} resolves against. `get` and `set` also
     * resolve by type, so `fn (Get $get)` and `fn ($get)` both work, as in v5.
     *
     * `operation` injects the string, not the enum, as v5 does (it maps `operation` to the
     * container's `getOperation()`, a string, and takes the enum only as an argument to
     * `visibleOn()` and friends). The key is always present, so `?string $operation` on a form
     * with no operation resolves to null, where an enum-typed parameter falling through to the
     * container would try to instantiate an enum.
     *
     * @return array<string, mixed>
     */
    public function namedBag(string $prefix = ''): array
    {
        return [
            'get' => new Get($this->state, $prefix),
            'set' => new Set($this->state, $this->fieldAt, $prefix),
            'operation' => $this->operation?->value,
        ];
    }
}
