<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\ImportAction;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The table's import actions and their three routes: a resource's list table and an application
 * page's own routes call these by the action's key.
 */
trait CanImportRecords
{
    /** @var (Closure(string): string)|null */
    private ?Closure $importUrlUsing = null;

    /**
     * Where each import action posts, by its key; its upload and example routes sit beneath.
     *
     * @param  Closure(string): string  $url
     */
    public function importUrlUsing(Closure $url): static
    {
        $this->importUrlUsing = $url;

        // At once as well as at render: a modal's re-evaluation serializes the action on its own.
        $this->prepareImportActions();

        return $this;
    }

    public function import(string $action, Request $request): SymfonyResponse
    {
        return $this->importAction($action)->startImport($request);
    }

    public function receiveImportUpload(string $action, Request $request): JsonResponse
    {
        return $this->importAction($action)->receiveUpload($request);
    }

    public function importExample(string $action): StreamedResponse
    {
        return $this->importAction($action)->downloadExample();
    }

    private function prepareImportActions(): void
    {
        $url = $this->importUrlUsing;

        if ($url === null) {
            return;
        }

        foreach ($this->importActions() as $key => $import) {
            $import->prepareImport($url($key));
        }
    }

    private function importAction(string $key): ImportAction
    {
        $import = $this->importActions(apart: true)[$key] ?? abort(404);

        // Found apart from its authorization, so a refusal answers 403 where a hidden or disabled action is missing (decision D10).
        abort_unless($import->isAuthorized(), 403);

        return $import;
    }

    /**
     * Every import action the reader can use among the table's header actions and its page's
     * (pageHeaderActions()), groups included, by
     * key. A hidden or disabled one answers none of its routes, as v5 refuses to mount or call it.
     *
     * @param  list<Component>|null  $actions
     * @return array<string, ImportAction>
     */
    private function importActions(?array $actions = null, bool $apart = false): array
    {
        $found = [];

        foreach ($actions ?? [...$this->headerActions, ...$this->pageHeaderActions] as $action) {
            if ($apart) {
                self::askApart($action);
            }

            if (! $action->isVisible()) {
                continue;
            }

            if ($action instanceof ActionGroup) {
                $found = [...$found, ...$this->importActions($action->componentChildren(), $apart)];
            } elseif ($action instanceof ImportAction && ! $action->isDisabled() && ($apart || $action->refusedUnderNotification() === null) && $action->reactiveScopeKey() !== null) {
                $found[$action->reactiveScopeKey()] = $action;
            }
        }

        return $found;
    }
}
