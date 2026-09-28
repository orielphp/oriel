<?php

declare(strict_types=1);

use Faker\Generator;
use Oriel\Oriel\FakerProvider;
use Oriel\Oriel\Markdown\MarkdownFaker;
use Oriel\Oriel\OrielServiceProvider;
use Oriel\Oriel\RichContent\RichContentFaker;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;

// The provider reaches the generator Laravel's fake() hands out, once, as v5's does.
it('adds the fakers to the generator fake() returns', function (): void {
    $field = RichEditor::make('body');

    expect(fake()->orielRichContent($field))->toBeInstanceOf(RichContentFaker::class)
        ->and(fake()->orielRichContent($field)->getField())->toBe($field)
        ->and(fake()->orielMarkdown())->toBeInstanceOf(MarkdownFaker::class);
});

it('registers the provider once however often the generator resolves or the package registers', function (): void {
    app(Generator::class);
    fake();

    // A second registration pass sweeps generators that already carry the provider.
    new OrielServiceProvider(app())->packageRegistered();
    new OrielServiceProvider(app())->packageRegistered();
    app(Generator::class);

    $providers = array_filter(fake()->getProviders(), static fn (object $provider): bool => $provider instanceof FakerProvider);

    expect($providers)->toHaveCount(1);
});
