<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Support\PlaceholderScope;

/**
 * v5's extraItemActions() (`packages/forms/src/Components/Concerns/HasExtraItemActions.php`):
 * actions drawn in every item, told the item they were clicked in. The actions are declared once
 * and ride the field's `item-actions` slot, where the renderer draws them in each item and posts
 * the field's rows with the click, since an item added in the browser has no identity the server
 * could seal. The handler reads its item through MountedItem.
 */
trait HasExtraItemActions
{
    /** @var list<Action|Closure> */
    private array $extraItemActions = [];

    /**
     * Each entry is an action, or a closure answering one or a list, as v5 takes them.
     *
     * @param  array<Action|Closure>  $actions
     */
    public function extraItemActions(array $actions): static
    {
        $this->extraItemActions = [...$this->extraItemActions, ...array_values($actions)];

        return $this;
    }

    protected function hasExtraItemActions(): bool
    {
        return $this->extraItemActions !== [];
    }

    /**
     * The item actions this field draws, checked as an item action must be: v5 runs each in a
     * Livewire component holding the whole form, where here it is a post from the item's header.
     *
     * @return list<Action>
     */
    protected function itemActionsDrawn(): array
    {
        $drawn = [];

        foreach ($this->extraItemActions as $declared) {
            foreach (Arr::wrap($this->evaluate($declared)) as $action) {
                if (! $action instanceof Action) {
                    throw new InvalidArgumentException(sprintf('extraItemActions() takes actions, and closures answering one or a list of them; got %s.', get_debug_type($action)));
                }

                $this->guardItemAction($action);
                Action::refuseRecordConditionsAt([$action], 'as an item action');
                $action->placeholderScope(PlaceholderScope::Item);

                if ($action->isVisible()) {
                    $drawn[] = $action;
                }
            }
        }

        return $drawn;
    }

    private function guardItemAction(Action $action): void
    {
        $label = is_string($action->propValue('label')) ? $action->propValue('label') : 'an action';
        $node = $action->toNode();
        /** @var array<string, mixed> $props */
        $props = $node['props'] ?? [];

        $refusal = match (true) {
            isset($props['url']) => 'visits a url, which would leave the form the item is in',
            isset($props['savesForm']) => 'saves the form, which its handler cannot do from an item',
            ! isset($props['action']) => 'names no handler: give it action(), the route its click posts to',
            in_array($props['method'] ?? 'post', ['get', 'delete'], true) => 'uses a verb the browser\'s non-navigating write does not send, since it posts as post, put or patch',
            isset($node['children']) || isset($node['slots']) => 'opens a modal of its own, which would sit outside the form its handler writes back to',
            $action->carriesKeyBindings() => 'carries keyBindings(), which every item would bind to the one shared key',
            $action->visibilityReadsRecord() => 'reads $record in its visibility, and an item has none',
            default => null,
        };

        if ($refusal !== null) {
            throw new InvalidArgumentException(sprintf('The item action "%s" %s. An item action posts from the item header to its handler and reads its item through MountedItem.', $label, $refusal));
        }
    }
}
