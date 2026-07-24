<?php

declare(strict_types=1);

use Oriel\Oriel\Dev\ParityDashboardRenderer;
use Oriel\Oriel\Dev\ParityParser;

require __DIR__.'/../vendor/autoload.php';

$root = dirname(__DIR__);
$source = $root.'/docs/filament-parity.md';
$target = $root.'/docs/filament-parity.html';

$markdown = file_get_contents($source);

if ($markdown === false) {
    fwrite(STDERR, "Could not read {$source}\n");
    exit(1);
}

$doc = (new ParityParser)->parse($markdown);

$sha = trim((string) shell_exec(sprintf(
    'git -C %s log -1 --format=%%h -- docs/filament-parity.md',
    escapeshellarg($root),
)));

$html = (new ParityDashboardRenderer)->render(
    $doc,
    generatedAt: date('Y-m-d H:i T'),
    sourceSha: $sha === '' ? 'uncommitted' : $sha,
);

file_put_contents($target, $html);

$rows = array_sum(array_map(static fn (array $domain): int => count($domain['rows']), $doc['domains']));

printf(
    "Wrote %s (%.1f KB): %d domains, %d inventory rows, %d achievable, %d constrained.\n",
    $target,
    strlen($html) / 1024,
    count($doc['domains']),
    $rows,
    count($doc['achievable']['rows']),
    count($doc['constrained']['rows']),
);
