<?php

declare(strict_types=1);

namespace Oriel\Oriel\Commands;

use Closure;
use Illuminate\Console\GeneratorCommand;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/**
 * The shared half of the `make:oriel-*` commands: Laravel's generator, for commands that may write
 * several files, all or none.
 */
abstract class MakeCommand extends GeneratorCommand
{
    /** @var array<string, string> the class each short name in the file being built stands for */
    private array $imports = [];

    #[\Override]
    protected function getStub(): string
    {
        return __DIR__.'/stubs';
    }

    /** @return array<string, array{string, string}> */
    #[\Override]
    protected function promptForMissingArgumentsUsing(): array
    {
        return [
            'model' => ['What is the model?', 'E.g. Post'],
            'name' => ['What is the name?', 'E.g. Settings'],
            'resource' => ['Which resource does it belong to?', 'E.g. PostResource'],
            'relationship' => ['What is the relationship?', 'E.g. comments'],
            'recordTitleAttribute' => ['Which attribute names a related record?', 'E.g. title'],
        ];
    }

    /** `blog/post` and `Blog\Post` both name `Blog\Post`, with the suffix a person may have typed left off. */
    protected function studlyName(string $argument, string $suffix = ''): string
    {
        $value = $this->argument($argument);
        $value = trim(is_string($value) ? $value : '', " \t\n\r\0\x0B/\\");
        $value = implode('\\', array_map(Str::studly(...), preg_split('#[/\\\\]#', $value) ?: []));

        return $suffix !== '' && $value !== $suffix && str_ends_with($value, $suffix) ? substr($value, 0, -strlen($suffix)) : $value;
    }

    /** @return class-string<Model> the class may not exist yet */
    protected function modelClass(string $name): string
    {
        $namespace = $this->hasOption('model-namespace') ? $this->option('model-namespace') : null;

        /** @var class-string<Model> */
        return (is_string($namespace) && $namespace !== '' ? trim($namespace, '\\') : $this->rootNamespace().'Models').'\\'.$name;
    }

    protected function softDeletes(string $model): bool
    {
        return class_exists($model) && in_array(SoftDeletes::class, class_uses_recursive($model), true);
    }

    protected function namespaced(string $namespace, string $name = ''): string
    {
        return rtrim($this->rootNamespace().$namespace.'\\'.$name, '\\');
    }

    /** Imports a class into the file being built and returns what to call it there. */
    protected function import(string $class): string
    {
        $short = class_basename($class);
        $name = $short;

        for ($i = 1; isset($this->imports[$name]) && $this->imports[$name] !== $class; $i++) {
            $name = $short.'Class'.($i > 1 ? $i : '');
        }

        $this->imports[$name] = $class;

        return $name;
    }

    /**
     * @param  array<string, string>  $replace
     */
    protected function build(string $stub, string $class, array $replace = []): string
    {
        $imports = [];

        foreach ($this->imports as $name => $import) {
            $imports[] = 'use '.$import.($name === class_basename($import) ? '' : " as {$name}").';';
        }

        $this->imports = [];
        usort($imports, strcasecmp(...));
        $replace += ['namespace' => Str::beforeLast($class, '\\'), 'class' => class_basename($class), 'imports' => implode("\n", $imports)];
        $pairs = [];

        foreach ($replace as $key => $value) {
            $pairs["{{ {$key} }}"] = $value;
        }

        return strtr($this->files->get($this->getStub()."/{$stub}.stub"), $pairs);
    }

    /** @param  list<string>  $lines */
    protected function lines(array $lines, int $indent = 12): string
    {
        $pad = str_repeat(' ', $indent);

        return $lines === [] ? $pad.'//' : implode("\n", array_map(static fn (string $line): string => $pad.$line.',', $lines));
    }

    /**
     * Writes every file, or none when one of them is there and `--force` was not passed.
     *
     * @param  array<string, string>  $files  contents by class name
     */
    protected function write(array $files): void
    {
        foreach (array_keys($files) as $class) {
            if ($this->isReservedName(class_basename($class))) {
                $this->fail(sprintf('The name "%s" is reserved by PHP.', class_basename($class)));
            }

            if (! $this->option('force') && $this->files->exists($this->getPath($class))) {
                $this->fail(sprintf('%s already exists. Pass --force to overwrite it.', $class));
            }
        }

        foreach ($files as $class => $contents) {
            $path = $this->getPath($class);
            $this->makeDirectory($path);
            $this->files->put($path, $contents);
            $this->components->info(sprintf('%s [%s] created successfully.', class_basename($class), Str::after($path, base_path().DIRECTORY_SEPARATOR)));
        }
    }

    /**
     * The Store and Update requests a write route validates with. One the application already has
     * is left alone, `--force` included, since its rules are the application's.
     *
     * @param  array<string, Closure(): string>  $schemas  what each request's schema() returns, by class
     * @return array<string, string>
     */
    protected function requests(array $schemas): array
    {
        $files = [];

        foreach ($schemas as $class => $schema) {
            if ($this->files->exists($this->getPath($class))) {
                $this->components->warn(sprintf('Kept the existing %s. Make sure it validates the generated form.', $class));

                continue;
            }

            $this->import(SchemaFormRequest::class);
            $this->import(Form::class);

            $files[$class] = $this->build('request', $class, ['schema' => $schema()]);
        }

        return $files;
    }

    /** @param  list<string>  $steps */
    protected function nextSteps(array $steps): void
    {
        $this->line('  Next steps');

        foreach ($steps as $step) {
            $this->line('  '.$step);
        }

        $this->newLine();
    }

    /** The `--cluster` option as a `$cluster` property, or nothing. */
    protected function clusterProperty(): string
    {
        $cluster = $this->option('cluster');

        if (! is_string($cluster) || $cluster === '') {
            return '';
        }

        $class = str_starts_with($cluster, $this->rootNamespace()) ? $cluster : $this->namespaced('Clusters', str_replace('/', '\\', $cluster));

        if (! class_exists($class)) {
            $this->components->warn(sprintf('%s does not exist yet. Create it with make:oriel-cluster %s.', $class, $cluster));
        }

        return "\n    protected static ?string \$cluster = ".$this->import($class)."::class;\n";
    }
}
