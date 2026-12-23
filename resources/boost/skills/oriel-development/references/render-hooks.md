# Render hooks

A hook places nodes on a page or table you do not own. Register it in a service provider's `boot()`. The closure returns a node, a list of nodes or `null`. A string is refused.

```php
use Oriel\Oriel\Schema\Components\Callout;
use Oriel\Oriel\Support\OrielView;
use Oriel\Oriel\Support\PanelsRenderHook;

OrielView::registerRenderHook(
    PanelsRenderHook::PageStart,
    fn (): Callout => Callout::make('Maintenance starts at 22:00.'),
);
```

- The points are cases of `PanelsRenderHook` and of `Oriel\Oriel\Support\TablesRenderHook`, named after Filament's constants. `OrielView::registerRenderHook()` takes `scopes:` to limit a hook to page or resource classes.
- There are no hooks for the head, styles, scripts, auth forms or the tenant menu.

Docs: https://oriel.mintlify.site/advanced/render-hooks
