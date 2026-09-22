<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\MorphToSelect;

use Closure;
use InvalidArgumentException;

/**
 * One candidate type of a polymorphic relation (ADR-0092), following v5's
 * `MorphToSelect\Type` in name and in shape.
 *
 * THE CANDIDATES ARE AUTHOR-SUPPLIED IN BOTH FRAMEWORKS, and that is worth
 * stating because two Oriel records claimed otherwise. The gap map and the
 * parity row both said ADR-0047 "gets the morph-type constraint for free from
 * the relation itself, which is the hard half". Nothing asks Eloquent what a
 * `MorphTo`'s legal types are, because Eloquent does not know: v5 takes the
 * relation for two column NAMES only (`MorphToSelect.php:76-77`) and gets every
 * candidate from `types()` (`:226`), each one's alias from the model
 * (`Type.php:337`). ADR-0047's morph work is on the other side of the morph
 * (`MorphMany`/`MorphToMany`, where Eloquent sets the type itself), and there is
 * no map to inherit.
 *
 * The alias is what the `_type` column stores. It defaults to the model's
 * `getMorphClass()`, which is the class name unless the application registered
 * a morph map, so an app with a morph map gets its short alias without saying
 * so twice.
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

    /**
     * The value the `_type` column stores for this candidate. Defaults to the
     * model's own morph class, so an application with a morph map needs no
     * second spelling of its alias.
     */
    public function alias(string $alias): self
    {
        $this->alias = $alias;

        return $this;
    }

    /** The word the type selector shows. Defaults to the model's short name. */
    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * This type's records, in the shared options vocabulary: an associative
     * value-to-label map, an explicit list of pairs, or a Closure returning
     * either. The whole slice is preload-only, so the list is embedded on the
     * wire rather than fetched; the async widening is filed.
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

        // The class is checked HERE rather than at make(), because this is where
        // it is first needed and because a docs or test fragment may legitimately
        // name a model the reader has and this package does not.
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
