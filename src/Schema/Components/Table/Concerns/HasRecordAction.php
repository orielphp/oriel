<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use InvalidArgumentException;

/**
 * recordAction(), v5's name: a row click fires the named row action. Resolved per row onto
 * `_recordAction`, only for a row with no record url (v5 draws the url first) whose action is drawn
 * and enabled there, so the renderer never needs to ask.
 */
trait HasRecordAction
{
    private string|Closure|null $recordAction = null;

    private bool $recordActionWasSet = false;

    /** The key of a row action, or a closure over the record returning one or null. */
    public function recordAction(string|Closure|null $action): static
    {
        $this->recordAction = $action;
        $this->recordActionWasSet = true;

        return $this;
    }

    /**
     * Only when recordAction() was never called, as v5's list page and relation manager default
     * it: the first of the `view` and `edit` row actions drawn for the row with no url.
     */
    public function defaultRecordAction(): static
    {
        if ($this->recordActionWasSet) {
            return $this;
        }

        return $this->recordAction(function (mixed $record): ?string {
            foreach (['view', 'edit'] as $key) {
                $action = $this->findRecordAction($key);

                if ($action !== null && ! $action->hasUrl() && $action->isVisibleForRecord($record) && $action->groupsAllow($record)) {
                    return $key;
                }
            }

            return null;
        });
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function withRecordAction(array $row, mixed $record): array
    {
        if ($this->recordAction === null || array_key_exists('_url', $row)) {
            return $row;
        }

        $key = $this->evaluate($this->recordAction, ['record' => $record]);

        if (! is_string($key) || $key === '') {
            return $row;
        }

        if (! $this->declaresRecordAction($key)) {
            throw new InvalidArgumentException(sprintf('recordAction() names "%s", which no row action of this table carries as its key. Name one of recordActions() by its key().', $key));
        }

        $action = $this->findRecordAction($key);

        if ($action !== null && $action->isVisibleForRecord($record) && $action->groupsAllow($record) && ! $action->isDisabledForRecord($record)) {
            $row['_recordAction'] = $key;
        }

        return $row;
    }
}
