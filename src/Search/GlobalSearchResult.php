<?php

declare(strict_types=1);

namespace Oriel\Oriel\Search;

/**
 * One global search hit (ADR-0052 D3), mirroring v5's own value object
 * (`packages/panels/src/GlobalSearch/GlobalSearchResult.php`, v5.7.5) minus
 * its `actions` member.
 *
 * The omission is the rule-10 line: v5's fourth member is a list of live
 * `Action` instances, bound per record and re-defaulted to a link view when
 * the result is constructed. That is the Closure-over-a-live-instance escape
 * hatch this project has already refused twice (`createOptionAction()`,
 * `manageOptionActions()`), and it does not become portable because global
 * search asks for it. The parity row says so rather than this class pretending
 * the member is merely unbuilt.
 */
final readonly class GlobalSearchResult
{
    /**
     * @param  array<string, string>  $details
     */
    public function __construct(
        public string $title,
        public string $url,
        public array $details = [],
    ) {}

    /**
     * @return array{title: string, url: string, details?: array<string, string>}
     */
    public function toArray(): array
    {
        $result = ['title' => $this->title, 'url' => $this->url];

        // Canonical minimisation (ADR-0002): a result with no details omits the
        // key rather than serializing an empty object, so the renderer's
        // details-absent branch is the one an ordinary resource exercises.
        if ($this->details !== []) {
            $result['details'] = $this->details;
        }

        return $result;
    }
}
