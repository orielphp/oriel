<?php

declare(strict_types=1);

namespace Oriel\Oriel\Commands;

use Illuminate\Console\Command;
use Oriel\Oriel\Support\ComponentCache;

/** v5's `filament:clear-cached-components`, run by `optimize:clear`. */
final class ClearCachedComponentsCommand extends Command
{
    #[\Override]
    protected $signature = 'oriel:clear-cached-components';

    #[\Override]
    protected $description = 'Clear the cached Oriel resources and routed pages';

    public function handle(): int
    {
        ComponentCache::clear();

        $this->components->info('Cached Oriel components cleared.');

        return self::SUCCESS;
    }
}
