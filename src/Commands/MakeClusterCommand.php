<?php

declare(strict_types=1);

namespace Oriel\Oriel\Commands;

/** v5's `make:filament-cluster`. */
final class MakeClusterCommand extends MakeCommand
{
    #[\Override]
    protected $signature = 'make:oriel-cluster
        {name : The cluster class, such as Settings}
        {--F|force : Overwrite the file if it exists}';

    #[\Override]
    protected $description = 'Create a new Oriel cluster';

    #[\Override]
    public function handle(): ?bool
    {
        $name = $this->studlyName('name');

        if (class_basename($name) === 'Cluster') {
            $this->fail('A cluster cannot be named "Cluster", the class it extends.');
        }

        $class = $this->namespaced('Clusters', $name);

        $this->write([$class => $this->build('cluster', $class)]);

        $this->nextSteps([
            'A cluster has no route. Name it on each page or resource that belongs to it:',
            "    protected static ?string \$cluster = \\{$class}::class;",
            "A resource in it registers under /{$class::getSlug()} when you call routes() with no prefix.",
        ]);

        return null;
    }
}
