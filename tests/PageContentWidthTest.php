<?php

declare(strict_types=1);

use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\SimplePage;
use Oriel\Oriel\Schema\Enums\Width;

function contentWidthPage(Width|string|null $width): Page
{
    return new class($width) extends Page
    {
        public function __construct(Width|string|null $declared)
        {
            $this->maxContentWidth = $declared;
        }

        protected function content(): array
        {
            return [];
        }
    };
}

it('sends a declared content width beside the envelope as the Width value', function (Width|string $declared, string $wire): void {
    expect(invokePage(contentWidthPage($declared), inertiaRequest())['props']['maxContentWidth'])->toBe($wire);
})->with([
    'a case' => [Width::FiveExtraLarge, '5xl'],
    'its value' => ['3xl', '3xl'],
    'full' => [Width::Full, 'full'],
]);

it('sends no content width when the page declares none', function (): void {
    expect(invokePage(contentWidthPage(null), inertiaRequest())['props'])->not->toHaveKey('maxContentWidth');
});

it('refuses a content width outside the Width vocabulary, which only a simple page may spell as a class string', function (): void {
    expect(fn (): array => invokePage(contentWidthPage('max-w-[40rem]'), inertiaRequest()))
        ->toThrow(InvalidArgumentException::class, 'declares the content width "max-w-[40rem]"');
});

it('sends a simple page its card width as maxWidth only, never as a content width', function (): void {
    $page = new class extends SimplePage
    {
        protected Width|string|null $maxContentWidth = Width::Full;

        protected function content(): array
        {
            return [];
        }
    };

    $props = invokePage($page, inertiaRequest())['props'];

    expect($props['maxWidth'])->toBe('full')->and($props)->not->toHaveKey('maxContentWidth');
});
