<?php

declare(strict_types=1);

namespace Oriel\Oriel\Actions;

/**
 * The three outcomes of a bulk action, v5's reading of `Action::getStatus()` with its
 * `restored_none` and `restored_partial` wording. An enum rather than a boolean because a partial
 * success is the case the count exists to catch.
 */
enum BulkProcessingStatus: string
{
    case Success = 'success';

    case Partial = 'partial';

    case Failure = 'failure';
}
