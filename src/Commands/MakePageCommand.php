<?php

declare(strict_types=1);

namespace Oriel\Oriel\Commands;

use Illuminate\Support\Str;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;

/** v5's `make:filament-page`, for a page of its own. */
final class MakePageCommand extends MakeCommand
{
    #[\Override]
    protected $signature = 'make:oriel-page
        {name : The page class, such as Settings}
        {--C|cluster= : The cluster the page belongs to}
        {--F|force : Overwrite the file if it exists}';

    #[\Override]
    protected $description = 'Create a new Oriel page';

    #[\Override]
    public function handle(): ?bool
    {
        $name = $this->studlyName('name');

        if (in_array(class_basename($name), ['Page', 'Component'], true)) {
            $this->fail(sprintf('A page cannot be named "%s", a class it imports.', class_basename($name)));
        }

        $class = $this->namespaced('Pages', $name);
        $this->import(Page::class);
        $this->import(Component::class);

        $this->write([$class => $this->build('page', $class, ['properties' => $this->clusterProperty()])]);

        $short = class_basename($class);
        $path = Str::of($short)->beforeLast('Page')->kebab()->toString();
        $this->nextSteps([
            'Register the route in routes/web.php, inside the middleware that should own it:',
            "    \\Oriel\\Oriel\\Page::route('/{$path}', \\{$class}::class, '{$path}');",
        ]);

        return null;
    }
}
