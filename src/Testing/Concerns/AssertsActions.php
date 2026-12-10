<?php

declare(strict_types=1);

namespace Oriel\Oriel\Testing\Concerns;

use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Envelope;
use Oriel\Oriel\Testing\TestAction;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Response;

/**
 * v5's action assertions, over the drawn tree. An action is addressed by its key, or by a
 * `TestAction`: `table()` limits the search to the actions of a table, and `table($record)` asks
 * that row, since a table draws its row actions once and marks each row's hidden and disabled ones.
 *
 * An action that is not visible is left out of a page's or a table's node, so for those
 * `assertActionVisible()` is `assertActionExists()` and `assertActionHidden()` is
 * `assertActionDoesNotExist()`. A row's action is drawn for the table and hidden per row, so
 * there `Exists` says the table has it and `Visible` says that row shows it.
 */
trait AssertsActions
{
    /**
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     */
    public static function assertActionExists(array|Component|Envelope|Page|TestResponse $schema, string|TestAction $action): void
    {
        Assert::assertNotNull(self::actionLookup($schema, $action)['node'], sprintf('Failed asserting that the action [%s] exists.', self::actionName($action)));
    }

    /**
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     */
    public static function assertActionDoesNotExist(array|Component|Envelope|Page|TestResponse $schema, string|TestAction $action): void
    {
        Assert::assertNull(self::actionLookup($schema, $action)['node'], sprintf('Failed asserting that the action [%s] does not exist.', self::actionName($action)));
    }

    /**
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     */
    public static function assertActionVisible(array|Component|Envelope|Page|TestResponse $schema, string|TestAction $action): void
    {
        Assert::assertTrue(self::actionLookup($schema, $action)['visible'], sprintf('Failed asserting that the action [%s] is visible.', self::actionName($action)));
    }

    /**
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     */
    public static function assertActionHidden(array|Component|Envelope|Page|TestResponse $schema, string|TestAction $action): void
    {
        Assert::assertFalse(self::actionLookup($schema, $action)['visible'], sprintf('Failed asserting that the action [%s] is hidden.', self::actionName($action)));
    }

    /**
     * Visible and not disabled.
     *
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     */
    public static function assertActionEnabled(array|Component|Envelope|Page|TestResponse $schema, string|TestAction $action): void
    {
        $found = self::actionLookup($schema, $action);

        Assert::assertTrue($found['visible'] && ! $found['disabled'], sprintf('Failed asserting that the action [%s] is enabled.', self::actionName($action)));
    }

    /**
     * Visible and disabled: a hidden action is not drawn, so it is not disabled.
     *
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     */
    public static function assertActionDisabled(array|Component|Envelope|Page|TestResponse $schema, string|TestAction $action): void
    {
        $found = self::actionLookup($schema, $action);

        Assert::assertTrue($found['visible'] && $found['disabled'], sprintf('Failed asserting that the action [%s] is disabled.', self::actionName($action)));
    }

    private static function actionName(string|TestAction $action): string
    {
        return is_string($action) ? $action : $action->key.($action->row === null ? '' : ' on row '.$action->row);
    }

    /**
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     * @return array{node: array<string, mixed>|null, visible: bool, disabled: bool}
     */
    private static function actionLookup(array|Component|Envelope|Page|TestResponse $schema, string|TestAction $action): array
    {
        $test = is_string($action) ? null : $action;
        $key = is_string($action) ? $action : $action->key;
        $found = self::findAction(self::serialized($schema), $key, $test !== null && $test->inTable, null);

        if ($found === null) {
            return ['node' => null, 'visible' => false, 'disabled' => false];
        }

        [$node, $table] = $found;
        $props = is_array($node['props'] ?? null) ? $node['props'] : [];
        $disabled = ($props['disabled'] ?? false) === true;

        if ($test === null || $test->row === null) {
            return ['node' => $node, 'visible' => true, 'disabled' => $disabled];
        }

        $rows = data_get($table, 'props.rows');
        $row = array_find(is_array($rows) ? $rows : [], static fn (mixed $row): bool => is_array($row) && is_scalar($row['_key'] ?? null) && (string) $row['_key'] === $test->row);

        Assert::assertIsArray($row, sprintf('Failed asserting on the action [%s]: the table draws no row with key [%s].', $key, $test->row));

        return [
            'node' => $node,
            'visible' => ! in_array($key, (array) ($row['_hiddenActions'] ?? []), true),
            'disabled' => $disabled || data_get($row, '_actionProps.'.$key.'.disabled') === true,
        ];
    }

    /**
     * The first action or bulk action node with this key, and the table node around it.
     *
     * @param  array<mixed>  $node
     * @param  array<string, mixed>|null  $table
     * @return array{0: array<string, mixed>, 1: array<string, mixed>|null}|null
     */
    private static function findAction(array $node, string $key, bool $inTable, ?array $table): ?array
    {
        if (($node['type'] ?? null) === 'table') {
            $table = self::asSchemaNode($node);
        }

        if (in_array($node['type'] ?? null, ['action', 'bulk-action'], true) && ($node['key'] ?? null) === $key && (! $inTable || $table !== null)) {
            return [self::asSchemaNode($node) ?? [], $table];
        }

        foreach ($node as $value) {
            if (is_array($value) && ($found = self::findAction($value, $key, $inTable, $table)) !== null) {
                return $found;
            }
        }

        return null;
    }
}
