<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Support\PlaceholderScope;
use ReflectionFunction;
use ReflectionParameter;

/**
 * Actions drawn in every item, told the item they were clicked in. The actions are declared once
 * and ride the field's `item-actions` slot, where the renderer draws them in each item and posts
 * the field's rows with the click, since an item added in the browser has no identity the server
 * could seal. The handler reads its item through MountedItem.
 */
trait HasExtraItemActions
{
    /** @var list<Action|Closure> */
    private array $extraItemActions = [];

    /** @var list<Action>|null evaluated once, as v5 caches them, so the page's call url stays on them */
    private ?array $cachedExtraItemActions = null;

    private ?Closure $itemStateResolver = null;

    /**
     * Each entry is an action, or a closure answering one or a list, as v5 takes them.
     *
     * @param  array<Action|Closure>  $actions
     */
    public function extraItemActions(array $actions): static
    {
        $this->extraItemActions = [...$this->extraItemActions, ...array_values($actions)];
        $this->cachedExtraItemActions = null;

        return $this;
    }

    protected function hasExtraItemActions(): bool
    {
        return $this->extraItemActions !== [];
    }

    /**
     * The item actions this field draws. One whose visibility is a closure, or whose url is, is
     * drawn here and asked per item (itemActionOverrides()), since its answer may read the item; a
     * url closure is left off this one node for that reason.
     *
     * @return list<Action>
     */
    protected function itemActionsDrawn(): array
    {
        $drawn = [];

        foreach ($this->itemActionsDeclared() as $action) {
            if ($this->askedPerItem($action)) {
                // Each item answers its visibility and authorization; the shared node is always drawn.
                $node = (clone $action)->visible()->hidden(false)->authorize(true);

                if ($node->propValue('url') instanceof Closure) {
                    $node->forgetProp('url');
                }

                $drawn[] = $node;

                continue;
            }

            if ($action->isVisible()) {
                $drawn[] = $action;
            }
        }

        return $drawn;
    }

    /**
     * What the item at $index changes about the drawn item actions, by key: hidden, or the url its
     * closure answers for the item. The wildcard is the template a client added row draws, asked
     * against a blank item.
     *
     * @return array<string, array{hidden?: true, url?: string}>
     */
    protected function itemActionOverrides(string $index): array
    {
        $overrides = [];

        foreach ($this->itemActionsDeclared() as $action) {
            if (! $this->askedPerItem($action) || ($key = $action->deriveKey()) === null) {
                continue;
            }

            $named = $this->itemArguments($index);

            // Its authorization reads the item too, as v5 mounts each item's action with it.
            if (! (clone $action)->mergeArguments(['item' => $index])->isVisibleWith($named)) {
                $overrides[$key] = ['hidden' => true];

                continue;
            }

            $url = $action->propValue('url');

            if ($url instanceof Closure) {
                $resolved = $action->evaluate($url, $named);

                $overrides[$key] = is_string($resolved) && $resolved !== '' ? ['url' => $resolved] : ['hidden' => true];
            }
        }

        return $overrides;
    }

    /**
     * The item action writing form state under $key, drawn for the item at $index, as the click's
     * pass finds it.
     */
    #[\Override]
    public function itemActionWritingState(string $key, int $index): ?Action
    {
        foreach ($this->itemActionsDeclared() as $action) {
            if ($action->writesState() && $action->deriveKey() === $key && array_key_exists($index, $this->itemState ?? []) && ! $action->isDisabled() && $action->isVisibleWith($this->itemArguments((string) $index))) {
                return $action;
            }
        }

        return null;
    }

    /**
     * The declared item actions the page routes to its call route (ADR-0172).
     *
     * @internal
     *
     * @return list<Action>
     */
    public function callableItemActions(): array
    {
        return $this->itemActionsDeclared();
    }

    /**
     * The item action running its closure under $key, drawn and enabled for the item at $index
     * of the rows this field holds, or null. A row past maxItems() is never drawn as validated.
     *
     * @internal
     */
    public function itemActionCalled(string $key, int $index): ?Action
    {
        $max = $this->getMaxItems();

        if ($index < 0 || ! array_key_exists($index, $this->itemState ?? []) || ($max !== null && $index >= $max)) {
            return null;
        }

        return array_find($this->itemActionsDeclared(), fn (Action $action): bool => $action->hasCallback() && $action->deriveKey() === $key && ! $action->isDisabled() && $action->isVisibleWith($this->itemArguments((string) $index)));
    }

    /**
     * v5's `getItemState()` (forms/src/Components/Repeater.php:2149-2152, Builder.php:1281-1284): the item's state
     * validated with the rules its form composes and dehydrated, read inside an item action's
     * closure on the page's call route. An invalid item stops the action with its errors.
     *
     * @return array<string, mixed>
     */
    public function getItemState(string $key): array
    {
        $resolver = $this->itemStateResolver ?? throw new LogicException('getItemState() reads the item an item action was called for, so it answers only inside that action\'s closure on the page\'s call route.');

        /** @var array<string, mixed> $state */
        $state = $resolver($key);

        // A block's state is its data, as v5's child schema sits at `{key}.data` (forms/src/Components/Builder.php:961).
        if ($this instanceof Builder) {
            /** @var array<string, mixed> */
            return is_array($state['data'] ?? null) ? $state['data'] : [];
        }

        return $state;
    }

    /** @internal */
    public function resolveItemStateUsing(Closure $resolver): void
    {
        $this->itemStateResolver = $resolver;
    }

    /**
     * v5's item state as its item actions read it, `$component->getItemStateSnapshot($arguments['item'])`:
     * the item's row, every field of the item present, blank ones null.
     *
     * @return array<string, mixed>
     */
    public function getItemStateSnapshot(string $key): array
    {
        $blank = [];

        foreach ($this->itemTemplateComponents() as $component) {
            foreach ($component->subtreeComponents() as $field) {
                $name = $field->propValue('name');

                if ($field instanceof Field && is_string($name) && $name !== '') {
                    $blank[$name] = null;
                }
            }
        }

        $row = ($this->itemState ?? [])[(int) $key] ?? null;

        return ctype_digit($key) && is_array($row) ? [...$blank, ...$row] : $blank;
    }

    /**
     * v5.9.0's name for getItemStateSnapshot() (`forms/src/Components/Repeater.php:2157-2160`), kept
     * on the 5.x branch as a deprecated alias of it.
     *
     * @deprecated Use getItemStateSnapshot().
     *
     * @return array<string, mixed>
     */
    public function getRawItemState(string $key): array
    {
        return $this->getItemStateSnapshot($key);
    }

    /** v5's (`schemas/src/Components/Concerns/HasName.php:16-19`): the name the field was made with. */
    public function getName(): string
    {
        $name = $this->propValue('name');

        return is_string($name) ? $name : '';
    }

    /** @return array<string, mixed> */
    private function itemArguments(string $index): array
    {
        return ['arguments' => ['item' => $index], 'component' => $this];
    }

    /**
     * Whether the item decides this action: a url closure, or a visibility closure asking for more
     * than the operation (hiddenOn() is the same for every item).
     */
    private function askedPerItem(Action $action): bool
    {
        if ($action->propValue('url') instanceof Closure || $action->asksAuthorization()) {
            return true;
        }

        return array_any($action->visibilityDeclaration(), static fn (mixed $value): bool => $value instanceof Closure && array_any(
            new ReflectionFunction($value)->getParameters(),
            static fn (ReflectionParameter $parameter): bool => ! in_array($parameter->getName(), ['operation', 'context'], true),
        ));
    }

    /**
     * Every declared item action, checked, scoped to items, and given this field's context, so an
     * operation condition (hiddenOn()) and `$get` answer as they do for the field.
     *
     * @return list<Action>
     */
    private function itemActionsDeclared(): array
    {
        if ($this->cachedExtraItemActions === null) {
            $this->cachedExtraItemActions = [];

            foreach ($this->extraItemActions as $entry) {
                foreach (Arr::wrap($this->evaluate($entry)) as $action) {
                    if (! $action instanceof Action) {
                        throw new InvalidArgumentException(sprintf('extraItemActions() takes actions, and closures answering one or a list of them; got %s.', get_debug_type($action)));
                    }

                    $this->guardItemAction($action);
                    $action->placeholderScope(PlaceholderScope::Item);
                    $this->cachedExtraItemActions[] = $action;
                }
            }
        }

        if (($context = $this->reactiveContext()) !== null) {
            foreach ($this->cachedExtraItemActions as $action) {
                $action->applyReactiveContext($context);

                // v5's getRecord() falls back to its schema component's (actions/src/Concerns/InteractsWithRecord.php:129-131).
                if ($action->getRecord() === null && $context->record !== null) {
                    $action->record($context->record);
                }
            }
        }

        return $this->cachedExtraItemActions;
    }

    private function guardItemAction(Action $action): void
    {
        $label = is_string($action->propValue('label')) ? $action->propValue('label') : 'an action';

        $refusal = match (true) {
            $action->hasProp('savesForm') => 'saves the form, which its handler cannot do from an item',
            ! $action->hasProp('action') && ! $action->hasProp('url') && ! $action->writesState() && ! $action->hasCallback() => 'names no handler: give it an action() closure or the route its click posts to',
            $action->hasProp('action') && in_array($action->propValue('method') ?? 'post', ['get', 'delete'], true) => 'uses a verb the browser\'s non-navigating write does not send, since it posts as post, put or patch',
            $action->opensFormModal() || $action->componentChildren() !== [] || $action->slotComponents() !== [] => 'opens a modal of its own, which would sit outside the form its handler writes back to',
            $action->carriesKeyBindings() => 'carries keyBindings(), which every item would bind to the one shared key',
            $action->visibilityConditionsReadRecord() => 'reads $record in its visibility, and an item has none',
            default => null,
        };

        if ($refusal !== null) {
            throw new InvalidArgumentException(sprintf('The item action "%s" %s. An item action runs its action() closure on the page\'s call route, posts to a route of its own and reads its item through MountedItem, visits a url, or writes form state with $set.', $label, $refusal));
        }
    }
}
