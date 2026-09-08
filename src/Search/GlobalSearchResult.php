<?php

declare(strict_types=1);

namespace Oriel\Oriel\Search;

/**
 * One global search hit (ADR-0052 D3), mirroring v5's own value object
 * (`packages/panels/src/GlobalSearch/GlobalSearchResult.php`, re-read at
 * v5.8.1) including its `actions` member since ADR-0078.
 *
 * The fourth member was omitted at ADR-0052 on a stated reason that has since
 * been falsified and is worth recording here rather than quietly dropping: the
 * record said v5's callback "receives a live component instance", the seam
 * refused for `createOptionAction()` and `manageOptionActions()`. It does not.
 * `getGlobalSearchResultActions(Model $record)` is an ordinary
 * `public static function` (`Resources/Resource/Concerns/HasGlobalSearch.php`
 * :67-70 at v5.8.1) receiving only the record, and v5's host is declared
 * `class GlobalSearch extends Component` with no `HasActions` at all, so
 * nothing here was ever component-bound. What actually blocked the port was
 * Oriel's OWN structure, measured with axe: results drawn as `role="option"`
 * cannot carry a focusable descendant. ADR-0078 moves the popup to a grid,
 * which is the one popup role that permits them.
 *
 * The actions are descriptors rather than `Action` nodes; see
 * GlobalSearchResultAction for why, and for the prop-by-prop v5 mapping.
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

        // Canonical minimisation (ADR-0002): a result with no details omits the
        // key rather than serializing an empty object, so the renderer's
        // details-absent branch is the one an ordinary resource exercises. The
        // same holds for actions, and it matters more here than usual: the key
        // repeats once per result row, so a search over resources that declare
        // none must not pay for the member at all.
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
