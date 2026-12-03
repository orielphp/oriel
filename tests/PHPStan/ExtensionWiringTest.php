<?php

declare(strict_types=1);

it('registers the rule for apps with the extension installer, and for core itself', function (): void {
    $composer = json_decode((string) file_get_contents(__DIR__.'/../../composer.json'), true, flags: JSON_THROW_ON_ERROR);

    expect($composer['extra']['phpstan'])->toBe(['includes' => ['extension.neon']])
        ->and((string) file_get_contents(__DIR__.'/../../extension.neon'))->toContain('Oriel\\Oriel\\PHPStan\\ClosureInjectionRule', 'phpstan.rules.rule')
        ->and((string) file_get_contents(__DIR__.'/../../phpstan.neon.dist'))->toContain('- extension.neon');
});
