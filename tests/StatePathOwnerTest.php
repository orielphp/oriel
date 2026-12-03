<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Support\StatePath;

it('names the field that owns a state path as its first segment', function (string $path, string $owner): void {
    expect(StatePath::owner($path))->toBe($owner);
})->with([
    'a plain name' => ['name', 'name'],
    'a dotted name' => ['meta.nickname', 'meta'],
    'a row of an item field' => ['items.2.price', 'items'],
    'an empty path' => ['', ''],
    'a leading dot' => ['.a', ''],
]);
