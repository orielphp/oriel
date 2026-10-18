# Callout

A callout is a tinted block that says something about the content beside it: a warning about a date, a note about a limit, an error that is not a form error. It is page content rather than a notification, so it sits in the schema where you want it read.

```php
use Oriel\Oriel\Schema\Components\Callout;

Callout::make('Check the delivery window')
    ->description('This order ships outside the usual window.')
    ->warning()
```

## Statuses

`danger()`, `info()`, `success()` and `warning()` are shortcuts for `status()`. Each one colours the callout, gives it a default icon, and adds a short announcement that only a screen reader hears, because the colour and the icon tell everybody else what kind of callout this is and tell a screen-reader user nothing at all.

```php
use Oriel\Oriel\Schema\Components\Callout;

Callout::make('Your plan renews tomorrow')->info()
```

`status()` takes any string, not only those four. A status Oriel does not recognise still renders: it colours the surface if the name is a colour, and it carries no default icon and no announcement, because there is nothing to announce a name Oriel cannot translate.

```php
use Oriel\Oriel\Schema\Components\Callout;

Callout::make('Something went wrong')->status('error')
```

### A note for applications coming from another vocabulary

Filament's status names are `danger`, `info`, `success` and `warning`, and Oriel uses exactly those. An application whose own vocabulary calls the same thing `error` should translate at its own boundary rather than expecting Oriel to know both names, because a name in Oriel that Filament has not got is a name every future reader has to look up.

A small factory does it in one place.

```php
use Oriel\Oriel\Schema\Components\Callout;

final class AppCallout
{
    public static function make(string $heading, string $level): Callout
    {
        return Callout::make($heading)->status(match ($level) {
            'error' => 'danger',
            default => $level,
        });
    }
}
```

## Colour and icon

`color()` sets the surface colour from the shared colour vocabulary, and wins over the colour a status implies. `icon()`, `iconColor()` and `iconSize()` work exactly as they do on a [Section](../schemas/section.mdx); an explicit icon wins over the status's default one.

```php
use Oriel\Oriel\Schema\Components\Callout;

Callout::make('Read-only mode')
    ->warning()
    ->color('info')
    ->icon('octagon-x')
```

The announcement still follows the status rather than the colour: recolouring a warning does not make it an information.

## Actions and controls

`actions()` puts components under the callout's text, and `controls()` puts them in its top corner, which is where a dismiss control belongs. `footer()` and `controlActions()` are Filament's other names for the same two regions.

Filament's `footerActionsAlignment()` is a [Flex](../schemas/flex.mdx) around the actions, exactly as it is on a [Section](../schemas/section.mdx), including the `grow(false)` an aligned item needs.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Callout;

Callout::make('Check the delivery window')
    ->warning()
    ->actions([
        Action::make('Reschedule')->action('/orders/1/reschedule'),
    ])
    ->controls([
        Action::make('Dismiss')->action('/notices/1/dismiss'),
    ])
```

Design rationale: [ADR-0086 Container chrome](../adr/0086-the-container-chrome.md).

Related pages: [Section](../schemas/section.mdx), [Text](../schemas/text-heading-badge.mdx), [Badge](../schemas/text-heading-badge.mdx), [Notifications](../notifications/overview.mdx).
