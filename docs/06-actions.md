# Actions

An action renders a button that either navigates somewhere or runs an operation on the server. Use it to link to another page, or to trigger work such as sending an email or resetting data, all without writing a form.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('View invoice')
    ->url(route('invoices.show', $invoice, absolute: false))
```

The first argument to `make()` is the button label. You can also set it with `label()`.

## Navigating to a URL

`url()` turns the action into a link. Clicking it performs an ordinary GET navigation to the URL.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('View the docs')
    ->url('/docs')
```

## Opening a URL in a new tab

`openUrlInNewTab()` opens a `url()` action in a new browser tab instead of navigating the current one.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('View the docs')
    ->url('/docs')
    ->openUrlInNewTab()
```

## Running a server operation

`action()` turns the button into an operation. Clicking it posts to the URL, where your route does the work and redirects back. This is the counterpart to `url()`: an action either navigates with `url()` or operates with `action()`, never both. Setting both on the same action throws an `InvalidArgumentException` as you build it, so the mistake surfaces at build time rather than letting the renderer silently choose one.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Send test notification')
    ->action(route('actions.notify', absolute: false))
```

The route handles the request like any other. It carries out the work, flashes a notification to report the result, and redirects back. See [Notifications](07-notifications.md) for the feedback message. Authorization and validation live in your route, since Oriel adds no server side action layer.

## Setting the request method

`method()` sets the HTTP method used by an `action()`, one of `post`, `put`, `patch`, or `delete`. When you omit it, the action posts.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Archive')
    ->action(route('posts.archive', $post, absolute: false))
    ->method('patch')
```

## Coloring the button

`color()` sets the button color from the shared Oriel palette: `primary`, `gray`, `danger`, `success`, `warning`, or `info`. When you omit it, the button uses `primary`.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Delete account')
    ->action(route('account.destroy', absolute: false))
    ->method('delete')
    ->color('danger')
```

## Disabling the button

`disabled()` prevents the action from being triggered.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Publish')
    ->action(route('posts.publish', $post, absolute: false))
    ->disabled()
```

## Requiring confirmation

`requiresConfirmation()` opens a confirmation dialog before the action runs, which is worth adding to anything destructive. The user must confirm to proceed; cancelling does nothing.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Reset demo data')
    ->action(route('actions.reset', absolute: false))
    ->color('danger')
    ->requiresConfirmation()
```

## Customizing the confirmation dialog

Four methods set the text in the confirmation dialog: `modalHeading()`, `modalDescription()`, `modalSubmitActionLabel()`, and `modalCancelActionLabel()`. Each is optional; the dialog falls back to sensible defaults for any you leave unset.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Reset demo data')
    ->action(route('actions.reset', absolute: false))
    ->color('danger')
    ->requiresConfirmation()
    ->modalHeading('Reset demo data?')
    ->modalDescription('This permanently clears the demo records and cannot be undone.')
    ->modalSubmitActionLabel('Reset')
    ->modalCancelActionLabel('Keep data')
```

Design rationale: [ADR-0008 Actions](adr/0008-actions.md).

Related pages: [Row actions](10-tables/04-row-actions.md), [Notifications](07-notifications.md), [Forms getting started](05-forms/01-getting-started.md).
