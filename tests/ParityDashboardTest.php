<?php

declare(strict_types=1);

use Oriel\Oriel\Dev\ParityDashboardRenderer;
use Oriel\Oriel\Dev\ParityParseException;
use Oriel\Oriel\Dev\ParityParser;

/**
 * Guards docs/filament-parity.md through the dashboard parser: every table is
 * parsed against a recognized header shape, every status and achievability
 * value is in the recorded vocabulary, no domain section is empty, and the
 * scorecard agrees with the domain sections. The parser throws loudly on any
 * violation, so a passing parse IS the guard; extend the status vocabulary in
 * ParityParser consciously, never by letting a row drop.
 */
function parityDoc(): array
{
    static $doc = null;

    return $doc ??= (new ParityParser)->parse(file_get_contents(docsPath('filament-parity.md')));
}

it('parses the parity document with every table, status, and domain recognized', function (): void {
    $doc = parityDoc();

    expect($doc['domains'])->not->toBeEmpty()
        ->and(count($doc['scorecard']))->toBe(count($doc['domains']))
        ->and($doc['achievable']['rows'])->not->toBeEmpty()
        ->and($doc['constrained']['rows'])->not->toBeEmpty()
        ->and($doc['intentional'])->not->toBeEmpty()
        ->and($doc['closing'])->not->toBeEmpty();

    foreach ($doc['domains'] as $domain) {
        expect($domain['rows'])->not->toBeEmpty();
    }
});

it('renders a non-empty dashboard naming every domain', function (): void {
    $doc = parityDoc();

    $html = (new ParityDashboardRenderer)->render($doc, generatedAt: 'test', sourceSha: 'test');

    expect($html)->toContain('<!doctype html>')
        ->and($html)->toContain($doc['title']);

    foreach ($doc['domains'] as $domain) {
        expect($html)->toContain(htmlspecialchars($domain['name'], ENT_QUOTES));
    }
});

it('fails loudly on an unknown status value', function (): void {
    $markdown = <<<'MD'
        # Title

        ## Scorecard

        | Domain | Parity | Headline |
        | --- | --- | --- |
        | Things | Partial | h |

        ## Things

        | Feature | Filament v5 | Oriel | Status |
        | --- | --- | --- | --- |
        | a | b | c | bogus |

        ## Achievable x

        | API | Domain | Achievability | Note |
        | --- | --- | --- | --- |
        | a | d | yes | n |

        ## Technically constrained by SDUI

        | API | Domain | Achievability | Constraint |
        | --- | --- | --- | --- |
        | a | d | no | c |
        MD;

    (new ParityParser)->parse($markdown);
})->throws(ParityParseException::class, 'Unknown status "bogus"');

it('fails loudly on an unrecognized table header', function (): void {
    $markdown = <<<'MD'
        # Title

        ## Things

        | Feature | Filament | Status |
        | --- | --- | --- |
        | a | b | full |
        MD;

    (new ParityParser)->parse($markdown);
})->throws(ParityParseException::class, 'unrecognized table header');

it('fails loudly on a section that is neither named nor a domain table', function (): void {
    $markdown = <<<'MD'
        # Title

        ## Mystery

        Some prose without a table.
        MD;

    (new ParityParser)->parse($markdown);
})->throws(ParityParseException::class, 'Unknown section "Mystery"');

it('fails loudly when the scorecard disagrees with the domain sections', function (): void {
    $markdown = <<<'MD'
        # Title

        ## Scorecard

        | Domain | Parity | Headline |
        | --- | --- | --- |
        | Things | Partial | h |
        | Extra | Strong | h |

        ## Things

        | Feature | Filament v5 | Oriel | Status |
        | --- | --- | --- | --- |
        | a | b | c | full |

        ## Achievable x

        | API | Domain | Achievability | Note |
        | --- | --- | --- | --- |
        | a | d | yes | n |

        ## Technically constrained by SDUI

        | API | Domain | Achievability | Constraint |
        | --- | --- | --- | --- |
        | a | d | no | c |
        MD;

    (new ParityParser)->parse($markdown);
})->throws(ParityParseException::class, 'must agree');
