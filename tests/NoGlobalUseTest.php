<?php

declare(strict_types=1);

// A single-name use in the global namespace is a compile warning, which failOnWarning turns
// into exit 1 under serial pest while pest -p hides it.
it('keeps single-name use statements out of non-namespaced test files', function (): void {
    $offenders = [];

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__, FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $source = (string) file_get_contents($file->getPathname());

        if (preg_match('/^namespace\s/m', $source) === 1) {
            continue;
        }

        if (preg_match_all('/^use\s+(?:function\s+|const\s+)?[A-Za-z_]\w*\s*;/m', $source, $matches) > 0) {
            $offenders[] = str_replace(__DIR__.'/', '', $file->getPathname()).': '.implode(' ', $matches[0]);
        }
    }

    expect($offenders)->toBe([]);
});
