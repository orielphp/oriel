<?php

declare(strict_types=1);

namespace Oriel\Oriel\Testing\Concerns;

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Envelope;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Response;

/**
 * What a reader would read in the drawn tree, decided from the props the renderer prints. It is
 * a closed list of text-carrying props, so a key, a url, a class name or an icon name is never
 * text, and a component that is hidden or draws no text of its own contributes none.
 *
 * Counted: `content`, `heading`, `description`, `helperText` and `hint` of any component, a
 * `label` that is drawn, a stat's, entry's and code entry's `value`, a key value entry's
 * labels and pairs, a badge's text, a tab's label and badge, a sub navigation's item labels, a
 * wizard's `submitLabel` and `cancelLabel`, an action's label and badge, and the text of a table
 * (its tab and group titles, its column labels, its text cells, its action labels, and its empty
 * state while it draws no row).
 *
 * Not counted: a field's value or placeholder, a select's options, a tooltip, an alt text, an
 * icon, color or image cell, a select, input, toggle or checkbox column's cell, a summary row, a
 * pagination or filter control, a modal's content, a bulk action (drawn only once rows are
 * selected), a label the renderer keeps for assistive technology (`hiddenLabel`, an icon button
 * action, a wizard's `hiddenHeader` steps, and the `label` of tabs, a sub navigation, an icon and
 * a wizard), and a
 * toggleable column the table starts hidden. A collapsed section and an inactive tab are
 * counted: the renderer draws their content.
 */
trait AssertsSeeText
{
    private const array TEXT_PROPS = ['label', 'heading', 'content', 'description', 'value', 'helperText', 'hint', 'submitLabel', 'cancelLabel'];

    /** The `label` of these is an accessible name the renderer does not print. */
    private const array UNPRINTED_LABEL_TYPES = ['tabs', 'sub-navigation', 'icon', 'wizard', 'account-widget'];

    /** The types whose `value` is text a reader reads. */
    private const array VALUE_TYPES = ['stat', 'text-entry', 'code-entry', 'key-value-entry'];

    /**
     * Every piece of text the tree draws, in document order.
     *
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     * @return list<string>
     */
    public static function schemaText(array|Component|Envelope|Page|TestResponse $schema): array
    {
        $text = [];

        // The node keeps an object where JSON has one (a tab's badge), which a walk reads as an array.
        self::collectText(self::asSchemaNode(json_decode(json_encode(self::serialized($schema), JSON_THROW_ON_ERROR), true)) ?? [], $text);

        return $text;
    }

    /**
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     * @param  string|list<string>  $text
     */
    public static function assertSchemaSeeText(array|Component|Envelope|Page|TestResponse $schema, string|array $text): void
    {
        $seen = self::schemaText($schema);

        foreach ((array) $text as $needle) {
            Assert::assertStringContainsString($needle, implode("\n", $seen), self::seenMessage('shows the text', $needle, $seen));
        }
    }

    /**
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     * @param  string|list<string>  $text
     */
    public static function assertSchemaDontSeeText(array|Component|Envelope|Page|TestResponse $schema, string|array $text): void
    {
        $seen = self::schemaText($schema);

        foreach ((array) $text as $needle) {
            Assert::assertStringNotContainsString($needle, implode("\n", $seen), self::seenMessage('does not show the text', $needle, $seen));
        }
    }

    /**
     * @param  array<string, mixed>|Component|Envelope|Page|TestResponse<Response>  $schema
     * @param  list<string>  $texts
     */
    public static function assertSchemaSeeTextInOrder(array|Component|Envelope|Page|TestResponse $schema, array $texts): void
    {
        $seen = self::schemaText($schema);
        $drawn = implode("\n", $seen);
        $offset = 0;

        foreach ($texts as $needle) {
            $found = strpos($drawn, $needle, $offset);

            Assert::assertNotFalse($found, self::seenMessage('shows the text in this order, which stops at', $needle, $seen));

            $offset = $found + strlen($needle);
        }
    }

    /** @param  list<string>  $seen */
    private static function seenMessage(string $what, string $needle, array $seen): string
    {
        return sprintf('Failed asserting that the schema %s [%s]. It shows: %s', $what, $needle, Str::limit(implode(' | ', $seen), 1000));
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  list<string>  $text
     */
    private static function collectText(array $node, array &$text, bool $headerless = false): void
    {
        $type = is_string($node['type'] ?? null) ? $node['type'] : '';

        if ($type === 'bulk-action') {
            return;
        }

        $props = self::asSchemaNode($node['props'] ?? null) ?? [];

        if (! ($headerless && $type === 'step')) {
            foreach (self::TEXT_PROPS as $prop) {
                if (self::isDrawnTextProp($prop, $type, $props)) {
                    array_push($text, ...self::textOf($props[$prop] ?? null, $prop === 'value' && $type === 'key-value-entry'));
                }
            }
        }

        array_push($text, ...self::chromeText($type, $props));

        if ($type === 'table') {
            self::collectTableText($props, $text);
        }

        foreach (self::schemaSubtrees($node) as $child) {
            self::collectText($child, $text, $type === 'wizard' && ($props['hiddenHeader'] ?? false) === true);
        }
    }

    /** @param  array<string, mixed>  $props */
    private static function isDrawnTextProp(string $prop, string $type, array $props): bool
    {
        return match ($prop) {
            'label' => ($props['hiddenLabel'] ?? false) !== true && ($props['variant'] ?? null) !== 'iconButton' && ! in_array($type, self::UNPRINTED_LABEL_TYPES, true),
            'value' => in_array($type, self::VALUE_TYPES, true),
            default => true,
        };
    }

    /**
     * A badge and the lists a node carries beside its own text props.
     *
     * @param  array<string, mixed>  $props
     * @return list<string>
     */
    private static function chromeText(string $type, array $props): array
    {
        $badge = $props['badge'] ?? null;
        $text = self::textOf(is_array($badge) ? ($badge['label'] ?? null) : $badge);

        if ($type === 'key-value-entry') {
            array_push($text, ...self::textOf($props['keyLabel'] ?? null), ...self::textOf($props['valueLabel'] ?? null));
        }

        if ($type === 'sub-navigation') {
            foreach ((array) ($props['items'] ?? []) as $item) {
                array_push($text, ...self::textOf(is_array($item) ? ($item['label'] ?? null) : null));
            }
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  list<string>  $text
     */
    private static function collectTableText(array $props, array &$text): void
    {
        $rows = self::tableRows($props);

        foreach ((array) ($props['tabs'] ?? []) as $tab) {
            if (is_array($tab)) {
                array_push($text, ...self::textOf($tab['label'] ?? null), ...self::textOf(is_array($tab['badge'] ?? null) ? ($tab['badge']['label'] ?? null) : null));
            }
        }

        foreach ((array) ($props['groups'] ?? []) as $group) {
            if (is_array($group)) {
                array_push($text, ...self::textOf($group['title'] ?? null), ...self::textOf($group['description'] ?? null));
            }
        }

        $columns = array_filter(
            self::tableColumns($props),
            static fn (array $column): bool => ! isset($column['type']) && ($column['toggledHiddenByDefault'] ?? false) !== true,
        );

        // A columns layout draws no header row.
        if (($props['columnsLayout'] ?? false) !== true) {
            foreach ($columns as $column) {
                array_push($text, ...self::textOf($column['label'] ?? null));
            }
        }

        foreach ($rows as $row) {
            foreach ($columns as $column) {
                $cell = self::textOf($row[is_string($column['key'] ?? null) ? $column['key'] : ''] ?? null);

                array_push($text, ...($cell === [] ? self::textOf($column['placeholder'] ?? null) : $cell));
            }
        }

        if ($rows === []) {
            array_push($text, ...self::textOf($props['emptyStateHeading'] ?? null), ...self::textOf($props['emptyStateDescription'] ?? null));
        }

        foreach (['headerActions', 'toolbarActions', $rows === [] ? 'emptyStateActions' : 'recordActions'] as $actions) {
            foreach ((array) ($props[$actions] ?? []) as $action) {
                if (is_array($action)) {
                    self::collectText(self::asSchemaNode($action) ?? [], $text);
                }
            }
        }
    }

    /**
     * The text a prop value reads as: a string or number, each member of a list, a decorated
     * `{ value }` cell, and the tags stripped from an `{ html }` cell. A key value entry's pairs
     * read as their keys and values.
     *
     * @return list<string>
     */
    private static function textOf(mixed $value, bool $pairs = false): array
    {
        if (is_string($value) || is_int($value) || is_float($value)) {
            return trim((string) $value) === '' ? [] : [trim((string) $value)];
        }

        if (! is_array($value)) {
            return [];
        }

        if (is_string($value['html'] ?? null)) {
            return self::textOf(html_entity_decode(strip_tags($value['html'])));
        }

        if (array_key_exists('value', $value)) {
            return self::textOf($value['value']);
        }

        $text = [];

        foreach ($value as $member) {
            array_push($text, ...($pairs && is_array($member) ? [...self::textOf($member['key'] ?? null), ...self::textOf($member['value'] ?? null)] : self::textOf($member)));
        }

        return $text;
    }
}
