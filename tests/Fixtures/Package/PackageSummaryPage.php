<?php

declare(strict_types=1);

namespace Oriel\Oriel\Tests\Fixtures\Package;

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Text;

/** A page a package ships. It declares no navigation static, so only registration lists it. */
class PackageSummaryPage extends Page
{
    protected static ?string $title = 'Invoice summary';

    protected function content(): array
    {
        return [Text::make('summary')];
    }
}
