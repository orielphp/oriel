<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Entries\TextEntry;

/*
 * v5 prints the count a limitList() cut, "and :count more" with no button, or the expand and
 * collapse labels with one (infolists TextEntry.php, lines 506 to 520, and its lang file). The
 * strings reach the wire translated, with the count in them, so the renderer holds no English.
 */

/** @return array<string, mixed> */
function limitedEntryProps(TextEntry $entry, mixed $tags): array
{
    return $entry->record(['tags' => $tags])->toNode()['props'] ?? [];
}

it('sends the cut count in v5\'s "and :count more" line when the list is not expandable', function (): void {
    $props = limitedEntryProps(TextEntry::make('tags')->bulleted()->limitList(2), ['a', 'b', 'c', 'd', 'e']);

    expect($props['translations'])->toBe(['moreListItems' => 'and 3 more']);
});

it('sends v5\'s expand and collapse labels with the count when the list is expandable', function (): void {
    $props = limitedEntryProps(TextEntry::make('tags')->bulleted()->limitList(2)->expandableLimitedList(), ['a', 'b', 'c', 'd', 'e']);

    expect($props['translations'])->toBe(['expandList' => 'Show 3 more', 'collapseList' => 'Show 3 less']);
});

it('sends no list strings when the limit cuts nothing', function (): void {
    $props = limitedEntryProps(TextEntry::make('tags')->bulleted()->limitList(5)->expandableLimitedList(), ['a', 'b']);

    expect($props)->not->toHaveKey('translations');
});

it('sends no list strings without a limit, and none for a scalar value', function (): void {
    expect(limitedEntryProps(TextEntry::make('tags')->bulleted(), ['a', 'b', 'c']))->not->toHaveKey('translations')
        ->and(limitedEntryProps(TextEntry::make('tags')->limitList(2), 'plain'))->not->toHaveKey('translations');
});
