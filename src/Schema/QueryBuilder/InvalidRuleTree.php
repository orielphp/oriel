<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * A client's rule tree was refused (ADR-0054 D2).
 *
 * This is NOT the author-error category. An `InvalidArgumentException` from a
 * constraint means the application is misconfigured and the developer must fix
 * it; this means a REQUEST made a claim the server declined, which is ordinary
 * traffic and answers 422 rather than 500.
 *
 * It carries the reason, and the reason is deliberately specific: the tree is
 * refused whole, so a caller that gets one back learns which rule was wrong
 * rather than silently receiving a wider result set than it asked for. The
 * message names the constraint, operator or setting at fault and nothing about
 * the underlying schema, so it stays useful to a client author without
 * describing columns the constraint vocabulary does not already describe.
 */
final class InvalidRuleTree extends RuntimeException implements HttpExceptionInterface
{
    public function getStatusCode(): int
    {
        return 422;
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return [];
    }
}
