<?php

declare(strict_types=1);

namespace Oriel\Oriel\Actions;

/**
 * The three outcomes a bulk action can have (ADR-0080 D3), which is v5's own
 * reading of `Action::getStatus()` rather than a new vocabulary: v5 reports
 * success only when every selected record was processed, and distinguishes
 * "none of them" from "some of them" in its own notification wording
 * (`restored_none` and `restored_partial` at v5.8.1).
 *
 * PARTIAL IS THE CASE THAT MATTERS and the reason this is an enum rather than a
 * boolean. A bulk action that silently succeeds on half a selection is the
 * defect the count exists to catch, and a two-state answer cannot express it.
 */
enum BulkProcessingStatus: string
{
    case Success = 'success';

    case Partial = 'partial';

    case Failure = 'failure';
}
