<?php

declare(strict_types=1);

/*
 * Refuse to run the toolchain under a PHP older than the package's own floor.
 *
 * A tool that cannot parse a file is not checking it. Pint reports a per-file
 * parse error and moves on, so running it under PHP 8.3 leaves every file that
 * uses an 8.4 construct (property hooks, asymmetric visibility, new without
 * parentheses) unformatted and unchecked while the run still looks like a
 * routine failure rather than a coverage hole. This guard turns that silent
 * hole into a refusal with the fix in it.
 */

const REQUIRED_PHP_VERSION_ID = 80500;

if (PHP_VERSION_ID >= REQUIRED_PHP_VERSION_ID) {
    exit(0);
}

$message = <<<'TXT'

  Oriel requires PHP 8.5, but this toolchain is running under PHP %s.

  A tool that cannot parse a file is not checking it: Pint records a parse
  error for each file using an 8.4+ construct and continues, so those files
  are silently skipped rather than formatted.

  Run the tools under PHP 8.5 instead, for example:

      php8.5 vendor/bin/pint
      php8.5 vendor/bin/phpstan analyse --memory-limit=1G
      php8.5 vendor/bin/pest -p

  or point this shell's `php` at 8.5 before invoking composer.


TXT;

fwrite(STDERR, sprintf($message, PHP_VERSION));

exit(1);
