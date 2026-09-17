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

// The `rejected` status, added to the vocabulary on 2026-07-26 so the inventory
// stops conflating "not built yet" with "decided against". The counts are what
// the roadmap is elected from, so the split has to be countable, not prose.

it('parses a rejected row and counts it separately from missing', function (): void {
    $markdown = <<<'MD'
        # Title

        ## Scorecard

        | Domain | Parity | Headline |
        | --- | --- | --- |
        | Things | Partial | h |

        ## Things

        | Feature | Filament v5 | Oriel | Status |
        | --- | --- | --- | --- |
        | a | b | not built yet | missing |
        | c | d | rejected: a bell needs a shell Oriel does not have | rejected |

        ## Achievable x

        | API | Domain | Achievability | Note |
        | --- | --- | --- | --- |
        | a | d | yes | n |

        ## Technically constrained by SDUI

        | API | Domain | Achievability | Constraint |
        | --- | --- | --- | --- |
        | a | d | no | c |
        MD;

    $doc = (new ParityParser)->parse($markdown);
    $statuses = array_column($doc['domains'][0]['rows'], 'status');

    expect($statuses)->toBe(['missing', 'rejected']);

    // And the rendered scorecard reports the two separately rather than summing
    // them, which is the whole point of the vocabulary extension.
    $html = (new ParityDashboardRenderer)->render($doc, generatedAt: 'test', sourceSha: 'test');

    expect($html)->toContain('<td class="count count-missing">1</td>')
        ->and($html)->toContain('<td class="count count-rejected">1</td>')
        ->and($html)->toContain('data-status="rejected"');
});

// The `settled` status, added to the vocabulary on 2026-09-17 by the twelfth
// election's refusal slate. `rejected` split "not built yet" from "decided
// against"; this splits the OTHER end, a row built out to its refused edge from
// one still owing work. Before it existed, four rows had to spell that as
// `partial` and so kept counting toward a 1.0 gap they were no longer part of.
//
// The distinction the guard has to hold is that `settled` is NOT `full`: a v5
// member really is absent, so it must not be countable as coverage, and it must
// not wear the completion colour on the dashboard either.

it('parses a settled row and counts it as neither full nor partial', function (): void {
    $markdown = <<<'MD'
        # Title

        ## Scorecard

        | Domain | Parity | Headline |
        | --- | --- | --- |
        | Things | Partial | h |

        ## Things

        | Feature | Filament v5 | Oriel | Status |
        | --- | --- | --- | --- |
        | a | b | everything shipped | full |
        | c | d | half built, rest still owed | partial |
        | e | f | shipped bar one setter, refused on a stated ground | settled |

        ## Achievable x

        | API | Domain | Achievability | Note |
        | --- | --- | --- | --- |
        | a | d | yes | n |

        ## Technically constrained by SDUI

        | API | Domain | Achievability | Constraint |
        | --- | --- | --- | --- |
        | a | d | no | c |
        MD;

    $doc = (new ParityParser)->parse($markdown);

    expect(array_column($doc['domains'][0]['rows'], 'status'))->toBe(['full', 'partial', 'settled']);

    $html = (new ParityDashboardRenderer)->render($doc, generatedAt: 'test', sourceSha: 'test');

    // Counted in its own column, and NOT folded into either neighbour.
    expect($html)->toContain('<td class="count count-full">1</td>')
        ->and($html)->toContain('data-status="settled"')
        ->and($html)->toContain('>settled</')
        // The colour carries the meaning: settled shares the neutral decision
        // treatment with rejected and must never take the green one, or the
        // dashboard reads a decided row as a complete one.
        ->and($html)->toContain('.status-rejected, .achievability-rejected, .status-settled');
});

it('names the whole extended vocabulary when it fails on an unknown status', function (): void {
    // The guard's message is the thing that makes the vocabulary conscious: a
    // session that meant to add a status learns the legal set from the failure.
    $markdown = <<<'MD'
        # Title

        ## Things

        | Feature | Filament v5 | Oriel | Status |
        | --- | --- | --- | --- |
        | a | b | c | declined |
        MD;

    expect(fn (): array => (new ParityParser)->parse($markdown))
        ->toThrow(ParityParseException::class, 'the vocabulary is [full, partial, missing, rejected, settled, oriel-only]');
});

// The achievability vocabulary carried the same conflation the row statuses
// just shed (2026-07-26): a roadmap row whose real answer is "decided against"
// had to borrow `partial` or `no`, which read as a gap waiting for bandwidth.
// The roadmap is elected from these tables, so a decision has to be countable
// there too, exactly as `rejected` is countable in the inventory.

it('parses a rejected achievability in both roadmap tables', function (): void {
    $markdown = <<<'MD'
        # Title

        ## Scorecard

        | Domain | Parity | Headline |
        | --- | --- | --- |
        | Things | Partial | h |

        ## Things

        | Feature | Filament v5 | Oriel | Status |
        | --- | --- | --- | --- |
        | a | b | rejected: stated inline | rejected |

        ## Achievable x

        | API | Domain | Achievability | Note |
        | --- | --- | --- | --- |
        | a | d | rejected | a decision, not a gap |

        ## Technically constrained by SDUI

        | API | Domain | Achievability | Constraint |
        | --- | --- | --- | --- |
        | b | d | rejected | also a decision |
        MD;

    $doc = (new ParityParser)->parse($markdown);

    expect($doc['achievable']['rows'][0]['achievability'])->toBe('rejected')
        ->and($doc['constrained']['rows'][0]['achievability'])->toBe('rejected');

    // The badge has to be drawn, not just parsed: an unstyled value inherits
    // whatever the previous class left behind and reads as the wrong colour.
    $html = (new ParityDashboardRenderer)->render($doc, generatedAt: 'test', sourceSha: 'test');

    expect($html)->toContain('<span class="badge achievability-rejected">rejected</span>')
        ->and($html)->toContain('.achievability-rejected');
});

it('names the whole extended achievability vocabulary when it fails on an unknown value', function (): void {
    // The injected bad value is the guard's proof: extending the vocabulary
    // consciously (rule 5) means the failure still names the legal set.
    $markdown = <<<'MD'
        # Title

        ## Achievable x

        | API | Domain | Achievability | Note |
        | --- | --- | --- | --- |
        | a | d | declined | n |
        MD;

    expect(fn (): array => (new ParityParser)->parse($markdown))
        ->toThrow(ParityParseException::class, 'the vocabulary is [yes, partial, no, rejected]');
});

it('renders a status filter button for every status in the vocabulary', function (): void {
    $html = (new ParityDashboardRenderer)->render(parityDoc(), generatedAt: 'test', sourceSha: 'test');

    foreach (ParityParser::ROW_STATUSES as $status) {
        expect($html)->toContain(sprintf('data-status="%s"', $status));
    }
});
