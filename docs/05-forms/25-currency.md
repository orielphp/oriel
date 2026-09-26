# Currency

A currency field collects a monetary amount, formatted as the reader types and submitted as a plain decimal string.

```php
use Oriel\Oriel\Schema\Components\Fields\Currency;

Currency::make('amount')
    ->label('Amount')
    ->currency('NZD')
```

## The value contract

This is the part to read before anything else. The field **displays** one string and **submits** a different one:

| | |
| --- | --- |
| What the reader sees | `$1,234.50` |
| What the request body carries | `1234.50` |

The submitted value is a **decimal string in major units**. A string rather than a number, because an amount that round-trips through a float is one that can change on the way. Major units rather than minor, because that is what the reader typed and what `money()` already formats on the display side.

Oriel converts nothing on the way in. If a stored value is `1234.50` and the reader never touches the field, `1234.50` is exactly what comes back, trailing zero included.

An application that stores cents converts in its own write, the same way ADR-0066 hands `date_format` to the `FormRequest`:

```php
public function rules(): array
{
    return [
        'amount' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
    ];
}
```

The `decimal:0,2` rule is worth keeping. It is what turns a formatted `1,234.50` into a 422 rather than a silent `1`. The `numeric` rule does not turn the amount into a float: it stays the string that was posted.

## Choosing the currency

The ISO 4217 code is author configuration, never a second submitted value, so a currency field stays a single-value field.

```php
use Oriel\Oriel\Schema\Components\Fields\Currency;

Currency::make('amount')
    ->currency('JPY')
    ->locale('ja-JP')
```

`USD` is the default and is omitted from the wire, matching `money()`'s own default so the capture and display halves agree. A code that is not three uppercase letters is refused at construction.

## What is not sent

The symbol, its position, the group and decimal separators, and the number of fraction digits are all derived from the code by the browser through `Intl.NumberFormat`. Sending them would be sending four things the client can compute from one. So `JPY` gets zero decimals, `USD` two and `BHD` three with no table on either side.

`decimalPlaces()` is an override for the minority of fields that want a precision the currency does not imply:

```php
use Oriel\Oriel\Schema\Components\Fields\Currency;

Currency::make('rate')
    ->currency('USD')
    ->decimalPlaces(4)
```

## Negative amounts

Amounts are positive far more often than not, so negatives are opt-in:

```php
use Oriel\Oriel\Schema\Components\Fields\Currency;

Currency::make('adjustment')
    ->label('Adjustment')
    ->allowNegative()
```

## Defaults

A default may be a string, an int or a float. A string passes through verbatim; a number is normalized to its decimal string, because a model attribute cast to `decimal:2` hands PHP a string while a plain column hands it a float and an author filling a form should not have to know which.

```php
use Oriel\Oriel\Schema\Components\Fields\Currency;

Currency::make('amount')->default('1234.50')
```

## The optional dependency

The caret-aware formatting is `vue-currency-input`, an optional peer dependency of `@oriel/vue3`. Install it in the application that renders a currency field:

```bash
npm install vue-currency-input
```

It is loaded through a dynamic import, so a page with no currency field downloads none of it, and an application that never installs it still gets a working field: the fallback is a plain decimal input with the same value contract, losing the live grouping and nothing else.

## Filament parity

Filament v5 can render money and cannot capture it. `TextColumn::money()`, `TextEntry::money()` and the summarizer all share one implementation over `Number::currency()`, and there is no currency or money method on any form component. Its documented workaround is a hand-rolled `->mask(RawJs::make('$money($input)'))->stripCharacters(',')->numeric()`, and its own docs note that Alpine sends the entire masked value to the server, with `stripCharacters()` a separate call the author has to remember. This field exists so the submitted value is never the displayed one.
