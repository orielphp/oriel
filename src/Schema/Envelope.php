<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema;

/**
 * The ADR-0002 page payload: a protocol version and the root node of the
 * component tree.
 */
final readonly class Envelope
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

    public function toJson(int $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE): string
    {
        return json_encode($this->toArray(), JSON_THROW_ON_ERROR | $flags);
    }
}
