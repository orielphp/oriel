# Notifications and widgets

## Notifications

```php
use Oriel\Oriel\Notifications\Notification;

Notification::make()
    ->title('Saved')
    ->success()
    ->send();
```

`send()` flashes a toast for the next response, so follow it with a redirect such as `back()`. The app mounts `OrielToaster` once. `sendToDatabase()` stores it for a user, and needs Laravel's notifications table. Real time delivery needs the application's own Laravel Echo.

## Widgets

A dashboard is a page. There is no widget class to register: put `Stat` and `Chart` nodes in a `Grid`.

```php
use Oriel\Oriel\Schema\Components\Chart;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Stat;

Grid::make(2)->schema([
    Stat::make('Open projects', 42)->description('Across the workspace'),
    Chart::make('Projects created')
        ->chartType('bar')
        ->labels(['March', 'April'])
        ->dataset('Created', [4, 9]),
]);
```

A chart needs the `chart.js` npm package. Defer a slow region instead of blocking the page.

Docs: https://oriel.mintlify.site/notifications/overview, https://oriel.mintlify.site/widgets/dashboards and https://oriel.mintlify.site/advanced/deferred-regions
