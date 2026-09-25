<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\MorphToSelect;

use Closure;
use InvalidArgumentException;

/**
 * One candidate type of a polymorphic relation, v5's MorphToSelect\Type. The candidates are
 * author-supplied in both frameworks. The alias is what the `_type` column stores; it defaults to
 * the model's getMorphClass(), so a morph map's short alias applies automatically.
 */
final class Type
{
    /** @var array<array-key, mixed>|Closure|null */
    private array|Closure|null $options = null;

    private ?string $alias = null;

    private ?string $label = null;

    /**
     * @param  class-string  $model
     */
    private function __construct(private readonly string $model) {}

    /**
     * @param  class-string  $model
     */
    public static function make(string $model): self
    {
        return new self($model);
    }

    /** Defaults to the model's morph class. */
    public function alias(string $alias): self
    {
        $this->alias = $alias;

        return $this;
    }

    /** Defaults to the model's short name. */
    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * In the shared options vocabulary, embedded on the wire.
     *
     * @param  array<array-key, mixed>|Closure  $options
     */
    public function options(array|Closure $options): self
    {
        $this->options = $options;

        return $this;
    }

    public function model(): string
    {
        return $this->model;
    }

    public function resolvedAlias(): string
    {
        if ($this->alias !== null) {
            return $this->alias;
        }

        // Checked here rather than in make(), so a docs or test fragment may name a model this
        // package does not have.
        if (! class_exists($this->model)) {
            throw new InvalidArgumentException(sprintf('MorphToSelect\Type names the model "%s", which does not exist.', $this->model));
        }

        $instance = new $this->model;

        return method_exists($instance, 'getMorphClass') ? (string) $instance->getMorphClass() : $this->model;
    }

    public function resolvedLabel(): string
    {
        return $this->label ?? class_basename($this->model);
    }

    /**
     * @return array<array-key, mixed>|Closure
     */
    public function resolvedOptions(): array|Closure
    {
        return $this->options ?? [];
    }
}
