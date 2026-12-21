<?php

declare(strict_types=1);

namespace Oriel\Oriel\Translation;

use Illuminate\Contracts\Translation\Loader;
use Oriel\Oriel\Support\Registrations;

/**
 * Oriel's interface strings ship under a language (`en`), and Laravel does not fall back from a
 * region-qualified locale (`en_GB`) to its language. For the `oriel` namespace only, a locale with
 * no lines of its own, published or shipped, loads its language's. A host's own strings are left
 * as Laravel loads them.
 */
final readonly class LanguageFallbackLoader implements Loader
{
    public const string NAMESPACE = 'oriel';

    public function __construct(private Loader $loader) {}

    /** @return array<array-key, mixed> */
    #[\Override]
    public function load($locale, $group, $namespace = null): array
    {
        $lines = $this->loader->load($locale, $group, $namespace);

        if ($lines !== [] || ($namespace !== self::NAMESPACE && ! in_array($namespace, Registrations::translations(), true))) {
            return $lines;
        }

        $language = preg_split('/[_-]/', $locale)[0] ?? $locale;

        return $language === $locale ? $lines : $this->loader->load($language, $group, $namespace);
    }

    #[\Override]
    public function addNamespace($namespace, $hint): void
    {
        $this->loader->addNamespace($namespace, $hint);
    }

    #[\Override]
    public function addJsonPath($path): void
    {
        $this->loader->addJsonPath($path);
    }

    /** @return array<string, string> */
    #[\Override]
    public function namespaces(): array
    {
        return $this->loader->namespaces();
    }

    /**
     * The wrapped loader's own methods beyond the contract, such as FileLoader's addPath(), which
     * the translator calls.
     *
     * @param  array<int, mixed>  $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->loader->{$method}(...$arguments);
    }
}
