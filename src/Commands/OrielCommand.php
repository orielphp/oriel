<?php

namespace Oriel\Oriel\Commands;

use Illuminate\Console\Command;

class OrielCommand extends Command
{
    public $signature = 'oriel';

    public $description = 'My command';

    public function handle(): int
    {
        $this->comment('All done');

        return self::SUCCESS;
    }
}
