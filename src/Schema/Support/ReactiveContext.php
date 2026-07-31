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
 * What a schema closure can see beyond its own component (ADR-0048).
 *
 * ADR-0017 D1 built the injection machinery and D2 then handed every curated
 * prop an EMPTY named bag, because at the time there was nothing to put in one.
 * This is that bag, finally filled: it is pushed down a form's subtree by
 * {@see Form::reactive()} (and by the Resource
 * pages, for `$operation` alone) before serialization, exactly as `fill()`,
 * `model()` and `prepareAsyncOptionUrls()` already walk an assembled tree.
 *
 * It is pushed rather than ambient on purpose. v5 reaches its equivalent through
 * a static enabled around one render pass (`Component::withVisibilityCache()`),
 * which works there because a Livewire component owns exactly one schema. An
 * Oriel page can serialize a page form and a modal form in one request, so an
 * ambient holder would let one form's state answer the other form's `$get`.
 * Pushing it makes the owner explicit and makes that mistake unrepresentable.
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
     * The context of a component no form has claimed. Its state refuses reads, so a
     * closure asking for `$get` outside a reactive form is told what is missing
     * rather than handed a silent null. See Component::evaluationBag().
     */
    public static function unavailable(): self
    {
        return new self(FormState::unavailable(), null, static fn (string $path): ?Field => null);
    }

    /**
     * The named bag {@see EvaluatesClosures::evaluate()}
     * resolves against. `get` and `set` also resolve by TYPE through the D1
     * scan, so `fn (Get $get)` and `fn ($get)` both work, matching v5, which
     * maps the same two names and the same two types.
     *
     * `operation` injects the STRING, not the enum, which is v5's shape exactly:
     * its `resolveDefaultClosureDependencyForEvaluationByName()` maps `operation`
     * to `$this->getContainer()->getOperation()`, a `string`, and the `Operation`
     * enum appears only as an accepted ARGUMENT to `visibleOn()` and friends. That
     * is also the safer injection: the key is always present, so a closure reading
     * `?string $operation` on a form with no operation resolves to null, where an
     * enum-typed parameter falling through to the container would try to
     * instantiate an enum and die confusingly.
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
