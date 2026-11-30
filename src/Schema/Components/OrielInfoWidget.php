<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Composer\InstalledVersions;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;

/**
 * Oriel's counterpart of v5's `FilamentInfoWidget`: the framework's name, the installed core's
 * version and links to its documentation and source. A composition of existing nodes, so it is a
 * Section an author can span or key like any other. The `book-open` and `github` icons resolve
 * through the host's icon registry, as every icon name does.
 */
final class OrielInfoWidget
{
    use ResolvesChrome;

    private const string SOURCE = 'https://github.com/orielphp/oriel';

    public static function make(): Section
    {
        return Section::make()->key('oriel-info')->schema([
            Flex::make([
                Stack::make()->gap(1)->schema([
                    Heading::make('Oriel')->level(2),
                    Text::make(InstalledVersions::getPrettyVersion('oriel/oriel') ?? 'dev')->color('gray')->size('sm'),
                ]),
                Stack::make()->gap(1)->schema([
                    Action::make(self::chrome('widgets.info_documentation'))->key('oriel-documentation')->url(self::SOURCE.'/tree/main/docs')->openUrlInNewTab()->icon('book-open')->color('gray')->link(),
                    Action::make(self::chrome('widgets.info_github'))->key('oriel-github')->url(self::SOURCE)->openUrlInNewTab()->icon('github')->color('gray')->link(),
                ])->grow(false),
            ])->verticalAlignment('center'),
        ]);
    }
}
