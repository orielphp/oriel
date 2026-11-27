<?php

declare(strict_types=1);

namespace Oriel\Oriel\Commands;

use Illuminate\Console\Command;
use Oriel\Oriel\Support\ComponentCache;

/** v5's `filament:cache-components`, run by `optimize`. */
final class CacheComponentsCommand extends Command
{
    #[\Override]
    protected $signature = 'oriel:cache-components';

    #[\Override]
    protected $description = 'Cache the discovered Oriel resources and routed pages';

    public function handle(): int
    {
        ComponentCache::write();

        $this->components->info('Oriel components cached.');

        return self::SUCCESS;
    }
}
