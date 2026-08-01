<?php

declare(strict_types=1);

namespace Oriel\Oriel\Tests\Fixtures\SearchResources;

/**
 * Discovery must SKIP this too: an unrelated helper beside the resources. The
 * EXPLICIT list is the surface that throws on one of these, because there the
 * author typed it on purpose.
 */
class NotAResourceHelper {}
