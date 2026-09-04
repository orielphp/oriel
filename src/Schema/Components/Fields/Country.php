<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Oriel\Oriel\Schema\Support\Countries;

/**
 * A country picker (ADR-0076), and the one member of that record with no node
 * of its own: `Country::make()` RETURNS a configured `Select`, so the wire
 * carries `type: "select"` and the renderer needs to know nothing about
 * countries at all.
 *
 * WHY A FACTORY RATHER THAN A NODE. A country field's whole content is its
 * option source. Everything else a reader touches — the combobox, the search
 * filter, the placeholder, the chips under `multiple()` — is `Select` already,
 * and the consumer that motivated this record agrees by construction: the consumer
 * renders its country field with the same in-house `SelectField` it renders
 * every other dropdown with, reaching for no library and adding no behaviour
 * (`lib/components/Fields/CountryField.vue:21`, `lib/Form/fields/normal/
 * Country.vue:27`, both at the consumer `consumer-commit`). Filament v5 says the same
 * thing by omission: it has no country component, and its own documentation
 * shows a plain `Select::make('country')` whose options the reader fills in.
 * Oriel's existing `nodes/select.json` fixture had ALREADY hand-rolled this
 * exact field with three countries in it. So the gap was never a control; it
 * was the 249-entry list nobody wants to type, and a factory is the whole fix.
 *
 * It is `Select` rather than a subclass because `Select` is `final` and stays
 * that way: every component in this package is a `final` class, and a factory
 * keeps that invariant while still handing the author the entire `Select`
 * surface — `searchable()`, `multiple()`, `required()`, `disabled()`, affixes,
 * closures — with no forwarding layer to drift.
 *
 * IT SETS THE OPTIONS AND NOTHING ELSE, and that bound is load-bearing rather
 * than minimal for its own sake. An earlier draft also called `->searchable()`,
 * on the fair argument that 249 options behind no filter is a usability defect.
 * It had to come out: `propUnless()` omits a prop that equals its wire default
 * instead of UNSETTING one already stored (`Component.php:653-656`), so a
 * factory that pre-set `searchable` would make the author's own
 * `->searchable(false)` a silent no-op on a lever they can see on the returned
 * type. A default that cannot be turned off is a worse trap than one the docs
 * ask for, so `searchable()` is the author's call and every example here makes
 * it. Any future default on this factory carries the same test.
 *
 * THE VALUE IS AN ISO 3166-1 ALPHA-2 CODE, uppercase — `"NZ"`, never
 * `"New Zealand"` and never `"nz"`. That is the consumer's own contract (its
 * static variant proves it by using the value as the key into a code-to-name
 * map, `lib/Form/fields/static/Country.vue:18`) and it is what the application's
 * FormRequest writes its rule against: `Rule::in(Countries::codes())`.
 */
final class Country
{
    /**
     * A country picker over every assigned ISO 3166-1 alpha-2 code, labelled in
     * the reader's own language.
     *
     * Pass `Countries::only()` or `Countries::except()` to `options()` to
     * curate the list; the labels stay localized either way. Reach for
     * `->searchable()` on the result unless the list has been curated down to
     * a handful — a 249-option listbox with no filter is hard to use.
     */
    public static function make(string $name, ?string $locale = null): Select
    {
        return Select::make($name)->options(Countries::options($locale));
    }
}
