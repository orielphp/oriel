<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Throwable;

/** Posts the selected row keys to action() in the request body; url() is refused. */
class BulkAction extends Action
{
    /**
     * A bulk preset's own work, as v5's delete, force delete and restore bulk actions do it: each
     * selected record written in turn through `process()`, a record the write refuses or throws on
     * reported as a failure (the first exception reported), and v5's titles: the success one, else
     * ":count of :total" when part succeeded, else the failure one.
     *
     * @param  Closure(Model): mixed  $write
     */
    protected function eachSelectedRecord(Closure $write, string $title, string $partialTitle, string $noneTitle, string $missingAuthorization, string $missingProcessing): static
    {
        return $this->successNotificationTitle(self::chrome($title))
            ->missingBulkAuthorizationFailureNotificationMessage(static fn (int $failureCount): string => self::chrome($missingAuthorization, ['count' => (string) $failureCount]))
            ->missingBulkProcessingFailureNotificationMessage(static fn (int $failureCount): string => self::chrome($missingProcessing, ['count' => (string) $failureCount]))
            ->failureNotificationTitle(static fn (int $successCount, int $totalCount): string => $successCount > 0
                ? self::chrome($partialTitle, ['count' => (string) $successCount, 'total' => (string) $totalCount])
                : self::chrome($noneTitle))
            ->defaultAction(static function (BulkAction $action, Collection $records) use ($write): void {
                $action->process(static function (BulkAction $action, Collection $records) use ($write): void {
                    $reported = false;

                    foreach ($records as $record) {
                        // A records() table's row is no model these presets can write.
                        if (! $record instanceof Model) {
                            $action->reportBulkProcessingFailure();

                            continue;
                        }

                        try {
                            $write($record) || $action->reportBulkProcessingFailure();
                        } catch (Throwable $exception) {
                            $action->reportBulkProcessingFailure();

                            if (! $reported) {
                                report($exception);
                                $reported = true;
                            }
                        }
                    }
                }, ['action' => $action, 'records' => $records]);
            });
    }

    /** Rejected rather than left to render a link that silently ignores the selection. */
    #[\Override]
    protected function resolveProps(): array
    {
        if ($this->hasProp('url')) {
            throw new InvalidArgumentException('A bulk action operates on a selection and cannot navigate with url(); post the selected keys with url()->postToUrl() or through action().');
        }

        return parent::resolveProps();
    }

    /**
     * A field named like a selection key (records, mode, deselected) would collide in the merged
     * request body.
     *
     * @param  array<Component>|Closure  $components
     */
    #[\Override]
    public function schema(array|Closure $components): static
    {
        if (is_array($components)) {
            $this->assertNoReservedFieldName($components);
        }

        return parent::schema($components);
    }

    /** A schema closure's fields meet the same guard once it is asked. */
    #[\Override]
    protected function componentChildren(): array
    {
        $children = parent::componentChildren();
        $this->assertNoReservedFieldName($children);

        return $children;
    }

    /**
     * Modal content submits with the form, so the same guard applies.
     *
     * @param  array<Component>  $components
     */
    #[\Override]
    public function modalContent(array $components): static
    {
        $this->assertNoReservedFieldName($components);

        return parent::modalContent($components);
    }

    /** Refused: a bulk action IS the selection's dispatch site, so the flag would be redundant. */
    #[\Override]
    public function accessSelectedRecords(bool $condition = true): static
    {
        throw new InvalidArgumentException('A bulk action already carries the selection, so accessSelectedRecords() is redundant on it; the flag exists to give a PLAIN action the same payload.');
    }

    /**
     * Walks names rather than serializing: serializing would run every closure before any context
     * exists, and a closure asking for `$get` refuses there, so a reactive bulk form could not be
     * declared at all.
     *
     * @param  array<Component>  $components
     */
    private function assertNoReservedFieldName(array $components): void
    {
        foreach ($components as $root) {
            foreach ($root->reactiveComponents() as $component) {
                $name = $component->propValue('name');

                if (is_string($name) && in_array($name, ['records', 'mode', 'deselected'], true)) {
                    throw new InvalidArgumentException(sprintf(
                        'A bulk action form field cannot be named "%s": it collides with the selection payload (records, mode, deselected) merged into the submit body.',
                        $name,
                    ));
                }
            }
        }
    }

    #[\Override]
    protected function type(): string
    {
        return 'bulk-action';
    }
}
