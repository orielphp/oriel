<?php

declare(strict_types=1);

namespace Oriel\Oriel\Search;

/**
 * One global search hit, v5's value object including its `actions` member. v5's
 * `getGlobalSearchResultActions(Model $record)` is an ordinary static receiving only the record,
 * so nothing here is component-bound. The actions are descriptors rather than `Action` nodes; see
 * GlobalSearchResultAction for why and for the v5 mapping.
 */
final readonly class GlobalSearchResult
{
    /**
     * @param  array<string, string>  $details
     * @param  list<GlobalSearchResultAction>  $actions
     */
    public function __construct(
        public string $title,
        public string $url,
        public array $details = [],
        public array $actions = [],
    ) {}

    /**
     * @return array{title: string, url: string, details?: array<string, string>, actions?: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        $result = ['title' => $this->title, 'url' => $this->url];

        // A result with no details or actions omits the keys rather than serializing empties. The
        // payload repeats per result row, so a search over resources that declare none must not
        // pay for the members.
        if ($this->details !== []) {
            $result['details'] = $this->details;
        }

        if ($this->actions !== []) {
            $result['actions'] = array_map(
                static fn (GlobalSearchResultAction $action): array => $action->toArray(),
                $this->actions,
            );
        }

        return $result;
    }
}
