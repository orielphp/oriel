<?php

declare(strict_types=1);

namespace Oriel\Oriel\Uploads;

use Illuminate\Console\Command;

/**
 * Sweeps unclaimed temporary uploads (ADR-0042 U5a).
 *
 * Oriel routes nothing and still ships this, and the two are consistent rather
 * than in tension: the routing doctrine is about who owns an HTTP surface, and
 * this owns no surface. It reads a format and a location Oriel itself defined,
 * which makes it the only party that can tell an expired temporary from a file
 * an application meant to keep.
 *
 * It is also the one place this record goes past Filament v5 instead of beside
 * it. Livewire's local-disk cleanup runs inside the next successful upload and
 * ships no command, so an application whose uploads go quiet keeps its garbage
 * for as long as the quiet lasts. The host schedules this instead:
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
