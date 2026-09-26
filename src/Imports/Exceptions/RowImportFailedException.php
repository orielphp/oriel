<?php

declare(strict_types=1);

namespace Oriel\Oriel\Imports\Exceptions;

use Exception;

/** Thrown from an importer to fail one row with this message in the failure file, as in v5. */
class RowImportFailedException extends Exception {}
