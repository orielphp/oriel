<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Fields\Country;
use Oriel\Oriel\Schema\Components\Fields\Currency;
use Oriel\Oriel\Schema\Components\Fields\Phone;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Support\Countries;

/**
 * The three leaf fields the trial consumer asks for and v5 has no word for. Country is a configured `Select`
 * with no node of its own; Currency and Phone are nodes.
 */

// Countries: the vocabulary both Country and Phone read from.

it('ships exactly the assigned ISO 3166-1 alpha-2 set, not CLDR territories', function () {
    $codes = Countries::codes();

    expect($codes)->toHaveCount(249)
        ->and($codes)->toContain('NZ', 'GB', 'US', 'AQ', 'BV', 'SS', 'SX', 'BQ')
        // Exceptionally reserved, user-assigned and macro codes ICU carries and ISO does not.
        ->and($codes)->not->toContain('AC', 'CP', 'CQ', 'DG', 'EA', 'EU', 'EZ', 'IC', 'QO', 'TA', 'UN', 'XA', 'XB', 'XK', 'ZZ')
        // No UN M49 numeric macro-regions.
        ->and(array_filter($codes, static fn (string $code): bool => preg_match('/^[A-Z]{2}$/', $code) !== 1))->toBe([]);
});

it('localizes every label through ext-intl while the codes stay the contract', function () {
    expect(Countries::name('NZ', 'en'))->toBe('New Zealand')
        ->and(Countries::name('NZ', 'fr'))->toBe('Nouvelle-Zélande')
        ->and(Countries::name('DE', 'de'))->toBe('Deutschland')
        ->and(Countries::name('nz', 'en'))->toBe('New Zealand')
        ->and(Countries::name('ZZ'))->toBeNull();
});

it('orders options by the resolved label rather than by code', function () {
    $options = Countries::options('en');

    expect(array_slice(array_values($options), 0, 3))->toBe(['Afghanistan', 'Åland Islands', 'Albania'])
        ->and(array_key_first($options))->toBe('AF');
});

it('curates a list through only() and except(), refusing an unknown code loudly', function () {
    expect(Countries::only(['NZ', 'AU', 'GB'], 'en'))->toBe(['AU' => 'Australia', 'NZ' => 'New Zealand', 'GB' => 'United Kingdom'])
        ->and(Countries::except(['NZ'], 'en'))->toHaveCount(248)
        ->and(Countries::except(['NZ'], 'en'))->not->toHaveKey('NZ');
});

it('refuses an unknown code in only() rather than dropping it silently', function () {
    Countries::only(['ZZ']);
})->throws(InvalidArgumentException::class, 'ZZ');

it('refuses an unknown code in except() too', function () {
    Countries::except(['ZZ']);
})->throws(InvalidArgumentException::class, 'ZZ');

// Dial codes: the second facet, keyed by the same vocabulary.

it('carries a dial code for every country that has one and none for the seven that do not', function () {
    $dialable = Countries::dialableCodes();

    expect($dialable)->toHaveCount(242)
        ->and(Countries::dialCode('NZ'))->toBe('+64')
        ->and(Countries::dialCode('nz'))->toBe('+64')
        ->and(Countries::dialCode('US'))->toBe('+1')
        ->and(Countries::dialCode('PR'))->toBe('+1')
        ->and(Countries::dialCode('JE'))->toBe('+44')
        // The seven with no calling code of their own, every one uninhabited.
        ->and(array_values(array_diff(Countries::codes(), $dialable)))
        ->toBe(['AQ', 'BV', 'GS', 'HM', 'PN', 'TF', 'UM']);
});

it('resolves a shared dial code deterministically, preferring the named country', function () {
    // +1 spans twenty-five countries, so this decides a FLAG and never a value.
    expect(Countries::countryForDialCode('+1'))->toBe('AG')
        ->and(Countries::countryForDialCode('+1', 'US'))->toBe('US')
        ->and(Countries::countryForDialCode('+1', 'ZZ'))->toBe('AG')
        ->and(Countries::countryForDialCode('+64'))->toBe('NZ')
        ->and(Countries::countryForDialCode('+999'))->toBeNull();
});

it('splits a stored E.164 string on the longest matching dial code', function () {
    expect(Countries::longestDialCodeFor('+6421234567'))->toBe('+64')
        ->and(Countries::longestDialCodeFor('+12125550100'))->toBe('+1')
        // The longest match wins where lengths differ: +3 vs +350 vs +351.
        ->and(Countries::longestDialCodeFor('+35012345678'))->toBe('+350')
        ->and(Countries::longestDialCodeFor('6421234567'))->toBeNull();

    // NANP is ONE code, not twenty-five. Every +1 country shares '+1' exactly,
    // with the area code living in the NATIONAL part, so an Anguilla number is
    // '+1' . '264…' and stays correct E.164 with no per-country prefix set at
    // all. This pins that there is nothing longer to find.
    $nanp = array_filter(
        array_map(Countries::dialCode(...), Countries::dialableCodes()),
        static fn (?string $dial): bool => $dial !== null && str_starts_with($dial, '+1'),
    );

    expect(array_values(array_unique($nanp)))->toBe(['+1'])
        ->and($nanp)->toHaveCount(25);
});

// Country: a factory over Select, so the wire type is `select`.

it('builds a select over every country, carrying no node type of its own', function () {
    $node = Country::make('country')->label('Country')->toNode();

    expect($node['type'])->toBe('select')
        ->and($node['props']['name'])->toBe('country')
        ->and($node['props']['options'])->toHaveCount(249);
});

it('is searchable by default, and searchable(false) turns it off, since propUnless() unsets a stored prop', function () {
    // The positive control and the suppression on the same factory: the default carries the flag,
    // and the author's opt out removes it rather than leaving a stored true behind.
    expect(Country::make('country')->toNode()['props'])->toHaveKey('searchable', true)
        ->and(Country::make('country')->searchable(false)->toNode()['props'])->not->toHaveKey('searchable')
        ->and(Country::make('country')->searchable(false)->searchable()->toNode()['props']['searchable'])->toBeTrue();
});

it('emits option values as uppercase ISO codes with localized labels', function () {
    $options = collect(Country::make('country')->toNode()['props']['options'])->keyBy('value');

    expect($options['NZ']['label'])->toBe('New Zealand')
        ->and($options)->toHaveKey('GB')
        ->and($options)->not->toHaveKey('nz');
});

it('hands the author the whole Select surface, since it IS a Select', function () {
    $node = Country::make('country')
        ->options(Countries::only(['NZ', 'AU']))
        ->placeholder('Pick one')
        ->required()
        ->searchable()
        ->toNode();

    expect($node['type'])->toBe('select')
        ->and($node['props']['options'])->toBe([
            ['value' => 'AU', 'label' => 'Australia'],
            ['value' => 'NZ', 'label' => 'New Zealand'],
        ])
        ->and($node['props']['placeholder'])->toBe('Pick one')
        ->and($node['props']['searchable'])->toBeTrue();
});

// Currency: a node, whose value is a decimal string in major units.

it('builds a currency field, omitting the code at v5 money()\'s own USD default', function () {
    expect(Currency::make('amount')->label('Amount')->toNode())->toBe([
        'type' => 'currency',
        'props' => ['name' => 'amount', 'label' => 'Amount'],
    ])
        ->and(Currency::make('amount')->currency('USD')->toNode()['props'])->toBe(['name' => 'amount'])
        ->and(Currency::make('amount')->currency('NZD')->toNode()['props'])->toBe(['name' => 'amount', 'currency' => 'NZD']);
});

it('refuses anything that is not an ISO 4217 alphabetic code', function () {
    Currency::make('amount')->currency('nzd');
})->throws(InvalidArgumentException::class, 'ISO 4217');

it('sends the code and never the format, since the client derives four things from one', function () {
    $props = Currency::make('amount')->currency('JPY')->locale('ja-JP')->toNode()['props'];

    expect($props)->toBe(['name' => 'amount', 'currency' => 'JPY', 'locale' => 'ja-JP'])
        ->and($props)->not->toHaveKey('symbol')
        ->and($props)->not->toHaveKey('decimalPlaces');
});

it('treats decimalPlaces as an override with a bounded range', function () {
    expect(Currency::make('amount')->decimalPlaces(0)->toNode()['props']['decimalPlaces'])->toBe(0)
        ->and(Currency::make('amount')->decimalPlaces(4)->toNode()['props']['decimalPlaces'])->toBe(4);
});

it('refuses a precision no ISO 4217 currency has', function () {
    Currency::make('amount')->decimalPlaces(5);
})->throws(InvalidArgumentException::class, 'between 0 and 4');

it('omits allowNegative at its false default', function () {
    expect(Currency::make('amount')->allowNegative()->toNode()['props'])->toBe(['name' => 'amount', 'allowNegative' => true])
        ->and(Currency::make('amount')->allowNegative(false)->toNode()['props'])->toBe(['name' => 'amount']);
});

it('normalizes a numeric default to a decimal string and passes a string through verbatim', function () {
    expect(Currency::make('a')->default(1234.5)->toNode()['props']['default'])->toBe('1234.5')
        ->and(Currency::make('a')->default(1234)->toNode()['props']['default'])->toBe('1234')
        ->and(Currency::make('a')->default(0.0)->toNode()['props']['default'])->toBe('0')
        // A decimal:2 cast hands PHP a string; it reaches the wire untouched,
        // trailing zero and all, because Oriel converts nothing.
        ->and(Currency::make('a')->default('1234.50')->toNode()['props']['default'])->toBe('1234.50');
});

// Phone: a node, whose value is canonical E.164.

it('builds a phone field carrying every dialable country', function () {
    $node = Phone::make('phone')->label('Phone')->toNode();

    expect($node['type'])->toBe('phone')
        ->and($node['props']['countries'])->toHaveCount(242)
        ->and($node['props'])->not->toHaveKey('defaultCountry');
});

it('carries a dial code beside every country, since no browser API has one', function () {
    $countries = collect(Phone::make('phone')->toNode()['props']['countries'])->keyBy('value');

    expect($countries['NZ'])->toBe(['value' => 'NZ', 'label' => 'New Zealand', 'dial' => '+64'])
        ->and($countries['US']['dial'])->toBe('+1')
        // The seven with no calling code of their own are not offerable.
        ->and($countries)->not->toHaveKey('AQ');
});

it('curates the picker and refuses a country that cannot be dialled', function () {
    expect(Phone::make('p')->countries(['nz', 'AU'])->toNode()['props']['countries'])->toBe([
        ['value' => 'AU', 'label' => 'Australia', 'dial' => '+61'],
        ['value' => 'NZ', 'label' => 'New Zealand', 'dial' => '+64'],
    ]);
});

it('refuses a country with no calling code of its own, naming why', function () {
    Phone::make('p')->countries(['AQ']);
})->throws(InvalidArgumentException::class, 'no country calling code of its own');

it('refuses a code that is not ISO 3166-1 at all', function () {
    Phone::make('p')->defaultCountry('ZZ');
})->throws(InvalidArgumentException::class, 'not an assigned ISO 3166-1');

it('refuses a default country the picker does not offer, and keeps one it does', function () {
    expect(Phone::make('p')->countries(['NZ', 'AU'])->defaultCountry('AU')->toNode()['props']['defaultCountry'])->toBe('AU')
        ->and(fn () => Phone::make('p')->countries(['NZ', 'AU'])->defaultCountry('US')->toNode())->toThrow(InvalidArgumentException::class, '"US" is not one of the countries()');
});

it('refuses an empty picker rather than drawing one', function () {
    Phone::make('p')->countries([]);
})->throws(InvalidArgumentException::class, 'at least one country');

it('refuses a default that is not canonical E.164, at construction', function () {
    Phone::make('p')->default('+64 21 234 567');
})->throws(InvalidArgumentException::class, 'canonical E.164');

it('accepts a canonical default and the empty string', function () {
    expect(Phone::make('p')->default('+6421234567')->toNode()['props']['default'])->toBe('+6421234567')
        ->and(Phone::make('p')->default('')->toNode()['props'])->not->toHaveKey('default');
});

it('is tolerant on FILL where it is strict on default(), per ADR-0066', function () {
    // The authored path refuses a non-E.164 literal at construction; the fill path takes whatever
    // a record column or a failed submit's old input holds, because refusing that would turn a 422
    // redirect into a 500.
    $form = Form::make('/save')
        ->schema([Phone::make('phone'), Currency::make('amount')])
        ->fill(['phone' => '+64 21 234 567', 'amount' => 1234.5]);

    $fields = collect($form->toNode()['children'])->keyBy(fn (array $node): string => $node['props']['name']);

    expect($fields['phone']['props']['default'])->toBe('+64 21 234 567')
        ->and($fields['amount']['props']['default'])->toBe('1234.5');

    // And the authored path still refuses it, which is the positive control for
    // the asymmetry rather than for the tolerance.
    expect(fn () => Phone::make('p')->default('+64 21 234 567'))
        ->toThrow(InvalidArgumentException::class);
});

it('labels countries in the application locale unless a locale is given', function () {
    $label = static fn (string $code): string => collect(Country::make('country')->toNode()['props']['options'])->firstWhere('value', $code)['label'];

    expect($label('NZ'))->toBe('New Zealand');

    app()->setLocale('de');
    expect($label('DE'))->toBe('Deutschland')
        ->and(Countries::name('NZ'))->toBe('Neuseeland')
        ->and(array_slice(array_values(Countries::options()), 0, 2))->toBe(['Afghanistan', 'Ägypten']);

    app()->setLocale('fr');
    expect($label('NZ'))->toBe('Nouvelle-Zélande');

    app()->setLocale('de');
    $explicit = collect(Country::make('country', 'fr')->toNode()['props']['options'])->firstWhere('value', 'NZ');
    expect($explicit['label'])->toBe('Nouvelle-Zélande');

    $phone = collect(Phone::make('phone')->toNode()['props']['countries'])->firstWhere('value', 'NZ');
    expect($phone['label'])->toBe('Neuseeland');
});
