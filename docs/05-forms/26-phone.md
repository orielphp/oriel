# Phone

A phone field collects a telephone number as one canonical E.164 string, through a country dial-code picker beside a national number input.

```php
use Oriel\Oriel\Schema\Components\Fields\Phone;

Phone::make('phone')
    ->label('Phone')
    ->defaultCountry('NZ')
```

## The value contract

The submitted value is **canonical E.164**: a `+`, then digits, and nothing else.

| | |
| --- | --- |
| The reader picks | New Zealand (+64) |
| The reader types | `21 123-4567` |
| The request body carries | `+64211234567` |

Punctuation the reader types out of habit is dropped as they type rather than at submit, so the value the field holds and the value the body carries are the same string at every moment.

Per-country validity is your `FormRequest`'s, which is where Oriel puts validation generally:

```php
public function rules(): array
{
    return [
        'phone' => ['required', 'string', 'regex:/^\+[0-9]{6,15}$/'],
    ];
}
```

If you need real per-country validation, reach for a server-side package such as `propaganistas/laravel-phone` in that same method. Oriel deliberately ships no phone metadata of its own.

## Choosing the default country

`defaultCountry()` sets the country a field with no value starts on. It also breaks the tie when a stored value's dial code is shared, which matters for every `+1` number.

```php
use Oriel\Oriel\Schema\Components\Fields\Phone;

Phone::make('phone')->defaultCountry('NZ')
```

A code with no country calling code of its own is refused, and the message says which case it is.

## Curating the picker

```php
use Oriel\Oriel\Schema\Components\Fields\Phone;

Phone::make('phone')
    ->label('Phone')
    ->defaultCountry('NZ')
    ->countries(['NZ', 'AU', 'GB', 'US'])
```

The picker offers 242 countries by default, seven fewer than the country field's 249, because seven assigned ISO codes have no country calling code of their own: `AQ`, `BV`, `GS`, `HM`, `PN`, `TF` and `UM`, every one of them uninhabited or near-uninhabited.

## Changing the country keeps the number

Picking a different country re-dials the same national number rather than clearing it, which is what a reader correcting a wrong flag means.

## What the picker cannot do

Eleven calling codes are shared, and `+1` alone covers twenty-five countries. So reading a *stored* value back into a country is a longest-prefix best effort: it decides which country the picker shows and never what is submitted. `defaultCountry()` settles the tie for the country your application actually cares about.

North American numbers share `+1` exactly, with the area code living in the national part, so an Anguilla number is `+1` followed by `264…` and stays correct E.164 without any per-country prefix set.

## No third-party library

The picker is the platform's own `<select>`, which every browser makes keyboard operable with typeahead and every screen reader announces, and which renders as a real native list on a phone. Because the field label already names the number input, the picker carries its own accessible name.

## Filament parity

`TextInput::tel()` is Filament v5's entire phone story, and it is two things: it makes the rendered input `type="tel"`, and it registers one regex that accepts any run of digits and punctuation. Oriel can already say both halves — `inputType('tel')` and a `rules()` entry — so v5 parity on phone does not need this field. What v5 has no word for is the picker.
