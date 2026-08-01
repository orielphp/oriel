<?php

declare(strict_types=1);

namespace Oriel\Oriel\Tests\Fixtures\SearchResources;

use Oriel\Oriel\Resources\Resource;

/**
 * Discovery must SKIP this: an abstract base in the same directory is an
 * ordinary way to lay resources out, and a scanner that registered it would
 * make that layout unusable.
 */
abstract class AbstractBaseResource extends Resource {}
