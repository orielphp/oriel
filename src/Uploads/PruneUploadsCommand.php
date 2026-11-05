<?php

declare(strict_types=1);

namespace Oriel\Oriel\Uploads;

use Illuminate\Console\Command;

/**
 * Sweeps unclaimed temporary uploads. Oriel owns no upload route, but it defines the token format
 * and the temporary location, which makes it the only party that can tell an expired temporary
 * from a file an application meant to keep.
 *
 * Cleanup that runs only inside the next successful upload leaves garbage behind once uploads go
 * quiet, so the host schedules this instead:
 *
 *     Schedule::command('oriel:prune-uploads')->hourly();
 */
final class PruneUploadsCommand extends Command
{
    #[\Override]
    protected $signature = 'oriel:prune-uploads';

    #[\Override]
    protected $description = 'Delete unclaimed Oriel temporary uploads that have outlived their TTL';

    public function handle(): int
    {
        $deleted = Upload::prune();

        $this->components->info($deleted === 1
            ? 'Deleted 1 unclaimed upload.'
            : 'Deleted '.$deleted.' unclaimed uploads.');

        return self::SUCCESS;
    }
}
