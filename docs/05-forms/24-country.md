# Country

A country field collects one country as an ISO 3166-1 alpha-2 code, such as `NZ` or `GB`.

```php
use Oriel\Oriel\Schema\Components\Fields\Country;

Country::make('country')
    ->label('Country')
    ->searchable()
```

`Country::make()` is a factory, not a component: it returns a `Select` preloaded with every assigned ISO 3166-1 country, labelled in the reader's own language. That is the whole of what it does, and it is deliberate. A country field's only distinctive part is its option list; everything else a reader touches, from the combobox to the search filter to the chips under `multiple()`, already belongs to `Select`. So the wire carries `type: "select"` and the renderer needs to know nothing about countries at all.

Because it *is* a `Select`, every `Select` method works on the result, including `required()`, `disabled()`, `multiple()`, `placeholder()` and the affixes.

## Reach for searchable()

The factory does not set `searchable()` for you, and a 249-option listbox with no filter is hard to use, so almost every country field wants it:

```php
use Oriel\Oriel\Schema\Components\Fields\Country;

Country::make('country')
    ->label('Country')
    ->placeholder('Where are you based?')
    ->searchable()
```

The options are static, so the filtering happens in the browser. No options route is involved and no request is made while the reader types.

## Curating the list

Pass `Countries::only()` or `Countries::except()` to `options()`. Labels stay localized either way, and the list is ordered by the resolved label rather than by code.

```php
use Oriel\Oriel\Schema\Components\Fields\Country;
use Oriel\Oriel\Schema\Support\Countries;

Country::make('country')
    ->label('Country')
    ->options(Countries::only(['NZ', 'AU', 'GB']))
```

An unknown code is refused rather than dropped, because a curated list that quietly loses a member is one its author cannot check.

## Localizing the labels

Labels resolve through PHP's `Locale::getDisplayRegion()`, so a French page reads `Nouvelle-Zélande` without Oriel shipping a translation table. Pass a locale explicitly when you need one that is not the application's:

```php
use Oriel\Oriel\Schema\Components\Fields\Country;

Country::make('country')->label('Pays')
```

`ext-intl` is not required. Without it the labels fall back to English names bundled with the package, and the codes, which are what the value contract rests on, never touch the extension.

## The value contract

The submitted value is an **uppercase ISO 3166-1 alpha-2 code**. It is never a country name and never lowercase.

Validation is your `FormRequest`'s, as always. Oriel ships the same list the picker was built from, so the whitelist is derived rather than restated:

```php
use Illuminate\Validation\Rule;
use Oriel\Oriel\Schema\Support\Countries;

public function rules(): array
{
    return [
        'country' => ['required', 'string', Rule::in(Countries::codes())],
    ];
}
```

## The list itself

`Countries` holds exactly the 249 officially assigned ISO 3166-1 alpha-2 codes, and it ships that list as data rather than deriving it, because neither platform can produce it. The browser cannot enumerate territories at all: `Intl.supportedValuesOf('region')` throws a `RangeError`, where `currency`, `timeZone` and four others return arrays. PHP's ICU data does enumerate, but it yields CLDR's *territory* set, which mixes in UN M49 numeric macro-regions and exceptionally reserved codes such as `EU`, `UN` and `XK`. Neither is a country list, so the filtered result is what ships.

| Method | Returns |
| --- | --- |
| `Countries::codes()` | Every code, ascending |
| `Countries::has(string $code)` | Whether a code is assigned |
| `Countries::name(string $code, ?string $locale = null)` | The localized name, or `null` |
| `Countries::options(?string $locale = null)` | `code => name`, ordered by name |
| `Countries::only(array $codes, ?string $locale = null)` | Just those, ordered by name |
| `Countries::except(array $codes, ?string $locale = null)` | Everything else |

## Filament parity

Filament v5 has no country component. Its own documentation shows a plain `Select::make('country')` whose options you fill in yourself, which is exactly what this factory does for you.
