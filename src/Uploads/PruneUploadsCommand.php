<?php

declare(strict_types=1);

namespace Oriel\Oriel\Uploads;

use Illuminate\Console\Command;

/**
 * Sweeps unclaimed temporary uploads. Oriel owns no upload route, but it defines the token format
 * and the temporary location, which makes it the only party that can tell an expired temporary
 * from a file an application meant to keep.
 *
 * This goes past v5: Livewire's local-disk cleanup runs inside the next successful upload and
 * ships no command, so an application whose uploads go quiet keeps its garbage. The host schedules
 * this instead:
 *
 *     Schedule::command('oriel:prune-uploads')->hourly();
 */
final class PruneUploadsCommand extends Command
{
    protected $signature = 'oriel:prune-uploads';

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
