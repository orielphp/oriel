<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Entries\CodeEntry;
use Phiki\Grammar\Grammar;
use Phiki\Theme\Theme;

/**
 * ADR-0053 D1: CodeEntry, and the one design decision the bundle carried.
 *
 * The highlighting happens on the SERVER, which is where v5 does it and through the
 * same library, so these tests read the markup that reaches the wire. What they pin
 * is the shape and the properties that markup must have, never phiki's exact token
 * output, which belongs to phiki: the fixture is where the literal bytes live.
 */
function codeCell(CodeEntry $entry, mixed $state = 'echo 1;'): mixed
{
    $node = Infolist::make()->record(['snippet' => $state])->schema([$entry])->toNode();

    return $node['children'][0]['props']['value'];
}

it('carries the raw code beside the markup that renders it', function () {
    $cell = codeCell(CodeEntry::make('snippet')->grammar(Grammar::Php));

    expect($cell)->toHaveKeys(['code', 'html'])
        ->and($cell['code'])->toBe('echo 1;')
        ->and($cell['html'])->toStartWith('<pre class="phiki');
});

it('ESCAPES the code inside the markup, so a snippet is never markup', function () {
    // The trust statement, asserted rather than argued: the one prop this project
    // renders as markup carries the author's code as escaped TEXT.
    $cell = codeCell(CodeEntry::make('snippet'), '<script>alert(1)</script>');

    // The angle brackets are escaped wherever they land. They are asserted
    // separately rather than as one string because the highlighter tokenizes them
    // into their own spans, which is the point: every piece of the code is text.
    expect($cell['html'])->not->toContain('<script>')
        ->and($cell['html'])->not->toContain('</script>')
        ->and($cell['html'])->toContain('&lt;')
        ->and($cell['html'])->toContain('&gt;')
        // ...and the copyable half is the code itself, unescaped, because it goes to
        // a clipboard rather than into a document.
        ->and($cell['code'])->toBe('<script>alert(1)</script>');
});

it('ships BOTH themes in one payload, the dark one as custom properties', function () {
    // The reason there is no second render, no second request, and no client-side
    // theme logic: phiki emits the light theme as inline styles and the dark theme
    // beside it as variables the stylesheet swaps under the dark variant.
    $cell = codeCell(CodeEntry::make('snippet')->grammar(Grammar::Php));

    expect($cell['html'])->toContain('--phiki-dark-color')
        ->and($cell['html'])->toContain('color:')
        ->and($cell['html'])->toContain('github-light')
        ->and($cell['html'])->toContain('github-dark-high-contrast');
});

it('takes both themes by enum case and by the string each backs', function () {
    $byCase = codeCell(CodeEntry::make('snippet')->lightTheme(Theme::GithubLightDefault)->darkTheme(Theme::GithubDark));
    $byString = codeCell(CodeEntry::make('snippet')->lightTheme('github-light-default')->darkTheme('github-dark'));

    expect($byCase['html'])->toBe($byString['html'])
        ->and($byCase['html'])->toContain('github-light-default');
});

it('defaults the grammar to HTML and the themes to v5 own two', function () {
    $cell = codeCell(CodeEntry::make('snippet'));

    expect($cell['html'])->toContain('language-html')
        ->and($cell['html'])->toContain('github-light')
        ->and($cell['html'])->toContain('github-dark-high-contrast');
});

it('encodes an ARRAY state as JSON and highlights it as JSON, as v5 does', function () {
    $cell = codeCell(CodeEntry::make('snippet'), ['name' => 'Ada', 'roles' => ['admin']]);

    expect($cell['html'])->toContain('language-json')
        // Pretty printed by default, which is v5's own jsonFlags default.
        ->and($cell['code'])->toContain("\n")
        ->and($cell['code'])->toContain('"name": "Ada"');
});

it('takes the json flags Filament names, so a compact payload is one call', function () {
    $cell = codeCell(CodeEntry::make('snippet')->jsonFlags(0), ['name' => 'Ada']);

    expect($cell['code'])->toBe('{"name":"Ada"}');
});

it('resolves the grammar and the themes from closures at serialization', function () {
    $cell = codeCell(
        CodeEntry::make('snippet')
            ->grammar(fn (): Grammar => Grammar::Php)
            ->lightTheme(fn (): Theme => Theme::GithubLightDefault),
    );

    expect($cell['html'])->toContain('language-php')
        ->and($cell['html'])->toContain('github-light-default');
});

it('returns null for a blank state, so the shared placeholder path applies', function () {
    $node = Infolist::make()->record(['snippet' => null])->schema([
        CodeEntry::make('snippet')->placeholder('No snippet'),
    ])->toNode();

    expect($node['children'][0]['props']['value'])->toBeNull()
        ->and($node['children'][0]['props']['placeholder'])->toBe('No snippet');
});

it('refuses an unrecognised grammar by name, where v5 lets the library throw', function () {
    expect(fn (): mixed => codeCell(CodeEntry::make('snippet')->grammar('klingon')))
        ->toThrow(InvalidArgumentException::class, 'klingon');
});

it('refuses a theme that resolves to neither a case nor a non-empty string', function () {
    expect(fn (): mixed => codeCell(CodeEntry::make('snippet')->lightTheme(fn (): int => 7)))
        ->toThrow(InvalidArgumentException::class, 'lightTheme()');
});

it('emits copyable through the ONE shared copy concern', function () {
    $node = Infolist::make()->record(['snippet' => 'echo 1;'])->schema([
        CodeEntry::make('snippet')->copyable()->copyMessage('Snippet copied'),
    ])->toNode();

    expect($node['children'][0]['props']['copyable'])->toBeTrue()
        ->and($node['children'][0]['props']['copyMessage'])->toBe('Snippet copied');
});

it('omits copyable when it is off, per canonical form', function () {
    $node = Infolist::make()->record(['snippet' => 'echo 1;'])->schema([
        CodeEntry::make('snippet'),
    ])->toNode();

    expect($node['children'][0]['props'])->not->toHaveKey('copyable');
});

it('refuses a copyable code block that also carries a url, the shared interaction rule', function () {
    expect(fn (): CodeEntry => CodeEntry::make('snippet')->copyable()->url('/somewhere'))
        ->toThrow(InvalidArgumentException::class);
});

it('emits no line-number surface, because v5 exposes none', function () {
    // phiki can render a gutter and v5 never calls it. Recorded as a test so the
    // omission is a decision with a place to change rather than a gap nobody named.
    expect(method_exists(CodeEntry::class, 'lineNumbers'))->toBeFalse();
});
