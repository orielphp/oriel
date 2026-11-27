<?php

declare(strict_types=1);

use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Components\Text;

/** Calls $call and answers the deprecation notices it raised. */
function deprecationsRaisedBy(Closure $call): array
{
    $raised = [];
    set_error_handler(function (int $level, string $message) use (&$raised): bool {
        $raised[] = $message;

        return true;
    }, E_USER_DEPRECATED);

    try {
        $call();
    } finally {
        restore_error_handler();
    }

    return $raised;
}

it('tells an application at run time that it called a deprecated alias', function (Closure $call, string $named): void {
    expect(deprecationsRaisedBy($call))->toHaveCount(1)
        ->and(deprecationsRaisedBy($call)[0])->toContain($named.'() is deprecated');
})->with([
    'ImageColumn::size()' => [fn () => ImageColumn::make('photo')->size(40), 'size'],
    'Flex::align()' => [fn () => Flex::make([Text::make('a')])->align('center'), 'align'],
    'Action::visibleForRecord()' => [fn () => Action::make('archive')->visibleForRecord(fn (): bool => true), 'visibleForRecord'],
    'Action::hiddenForRecord()' => [fn () => Action::make('archive')->hiddenForRecord(fn (): bool => false), 'hiddenForRecord'],
    'Tab::deferBadge()' => [fn () => Tab::make('All')->deferBadge(), 'deferBadge'],
]);

it('marks RelationManager::getRecordLabel() deprecated', function (): void {
    expect(new ReflectionMethod(RelationManager::class, 'getRecordLabel')->getAttributes(Deprecated::class))->toHaveCount(1);
});

it('raises nothing for the names they point to', function (): void {
    expect(deprecationsRaisedBy(fn () => ImageColumn::make('photo')->imageSize(40)))->toBe([])
        ->and(deprecationsRaisedBy(fn () => Flex::make([Text::make('a')])->alignment('center')))->toBe([])
        ->and(deprecationsRaisedBy(fn () => Tab::make('All')->lazyLoadedBadge()))->toBe([]);
});
