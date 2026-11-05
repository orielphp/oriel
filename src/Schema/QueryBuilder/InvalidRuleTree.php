<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * A client's rule tree was refused. Not author error: an `InvalidArgumentException` from a
 * constraint means the application is misconfigured; this means a request made a claim the server
 * declined, ordinary traffic that answers 422 rather than 500.
 *
 * The reason is specific because the tree is refused whole, so a caller learns which rule was
 * wrong rather than silently receiving a wider result set. It names the constraint, operator or
 * setting at fault and nothing about the underlying schema.
 */
final class InvalidRuleTree extends RuntimeException implements HttpExceptionInterface
{
    #[\Override]
    public function getStatusCode(): int
    {
        return 422;
    }

    /**
     * @return array<string, string>
     */
    #[\Override]
    public function getHeaders(): array
    {
        return [];
    }
}
