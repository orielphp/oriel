<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * The ADR-0002 page payload: a protocol version and the root node of the
 * component tree.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class Envelope implements Arrayable, JsonSerializable
{
    public const int PROTOCOL = 1;

    private function __construct(private Component $schema) {}

    public static function make(Component $schema): self
    {
        return new self($schema);
    }

    /**
     * @return array{protocol: int, schema: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'protocol' => self::PROTOCOL,
            'schema' => $this->schema->toNode(),
        ];
    }

    /**
     * @return array{protocol: int, schema: array<string, mixed>}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Always throws JsonException on encoding failure. A caller-supplied
     * JSON_PARTIAL_OUTPUT_ON_ERROR is stripped because it takes precedence
     * over JSON_THROW_ON_ERROR and would emit a corrupt payload instead.
     */
    public function toJson(int $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE): string
    {
        return json_encode($this->toArray(), ($flags & ~JSON_PARTIAL_OUTPUT_ON_ERROR) | JSON_THROW_ON_ERROR);
    }
}
