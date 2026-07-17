# ADR-0014: Localization

Status: accepted

Date: 2026-07-16

## Context

Oriel produces user visible text in two places. Most of it is content the host application supplies: a column label, a field label, an action label, a filter label, an empty state heading the author wrote. That text is already localizable, because the host passes whatever string it wants and can wrap it in the host's own translation call before it reaches a builder. The library never invents it.

The rest is chrome the library owns: the word Search in the table search box, the Filters trigger, the Rows per page label, the built in message shown when a search or filter matches nothing, the confirm and cancel labels of an action's confirmation dialog, the default Submit label of a form. An inventory of the two library repositories confirmed where this chrome lives. The PHP core hardcodes none of it. Every owned default string lives in the Vue renderer as a literal or in a vendored shadcn component, and the renderer supplies it as a fallback when a wire prop is absent. The consequence is that these strings are English and unreachable: a host that runs in another locale can translate everything it passes to a builder and still see an English Search box and an English confirmation dialog, because those words never came from the host and never passed through a translation layer.

The reason the renderer cannot simply translate them itself is structural. The renderer is a separate Vue package with no Laravel runtime, no application locale, and no translation catalog. It cannot call `trans()`, because there is nothing to call. Any string that is to be localized has to be resolved where the locale actually lives, which is the server, and then travel to the renderer as a plain value. This is the same reason the wire carries plain values rather than closures. The renderer is a pure function of its input, and a localized string is just more input.

The core already ships the tools to resolve strings on the server. It is a spatie package tools service provider, so translations are a single `->hasTranslations()` call away, which registers a package translation namespace and a publish path for host overrides. And the core already has one string that is always resolved and always sent rather than defaulted in the renderer: a `SelectFilter` always emits its label, defaulting to a humanized form of its name, so the pattern of computing a string on the server and always placing it on the wire is not new. This record generalizes that pattern to the rest of the owned chrome.

## Decision

### D1: Translation source

The core registers package translations through spatie package tools by adding `->hasTranslations()` to the service provider's package configuration. The package is already named `oriel`, so the translation namespace is `oriel::` and a key reads as `oriel::tables.search`. Translation files live in the package at `resources/lang/{locale}/{group}.php`, so the English defaults live in `resources/lang/en/tables.php`, `forms.php`, and `actions.php`. A host overrides any of them by publishing with the `oriel-translations` tag, which spatie registers, and editing the published copy under the application's vendor language path. The defaults ship with the package and are always present, so a host that publishes nothing still gets English, and a host that publishes and translates a group overrides only the keys it touches.

### D2: Server resolution and the minimisation exception

Every node owned string is resolved on the server through `trans()` at serialization time and placed on the wire as a plain value. The renderer keeps an English literal for each one, but only as a tolerance fallback for a prop that is absent, never as the primary source. In normal operation the renderer displays the value it is given, and the literal only appears if a node reaches the renderer without the prop at all, which is the same tolerance the protocol already grants unknown and missing props.

This is a deliberate exception to canonical minimisation, and it is recorded as one. Canonical minimisation says a builder omits a default valued prop and lets the meaning be carried by its absence, and for a boolean or an enum that is exactly right, because the renderer can reconstruct the default without ambiguity. It is wrong for a translatable string, because the default the renderer would reconstruct is a hardcoded English word, and the whole point is that the word must come from the server's locale rather than the renderer's source. So a translatable default is always emitted, even when it equals the English default, because on another locale it will not equal it. The exception is narrow. It applies only to the owned chrome strings named in this record, not to content strings the host supplies, and not to booleans or enums, which minimise as before. The `SelectFilter` label is the existing instance of this exception, and it is now the rule for owned chrome rather than a lone case.

### D3: Wire shape

The owned chrome strings divide by whether they already have an author facing setter, and the wire shape follows that division.

A string that already has a setter stays an individual prop and is flipped from minimised to always present. A form's `submitLabel`, an action's `confirm` heading and submit and cancel labels, a table's `emptyStateHeading`, and a filter's `label` each keep their own prop and their own Filament named setter, and each is now emitted always, resolved to the author's value when set and to the `trans()` default when not. Keeping these as individual props preserves the author API and the Filament naming, and it means the change for them is only that the default is now server resolved and always sent rather than renderer filled.

A string that has no setter, the pure chrome a table renders around its data, is collected into a single `translations` object on the node. For a table that is `table.props.translations`, holding the keys the table needs: the search placeholder, the filters trigger and reset labels, the any option label, the clear all and per chip remove labels for the active filter chips, the sr only actions header, the filtered empty heading and description and reset, and the rows per page label. The renderer reads `props.translations.search` and falls back to its literal only if the object or the key is absent. The name is `translations` rather than a more generic strings, and the record notes what it holds to prevent a misreading: it is the already resolved strings for the request's active locale, a flat map of key to displayed text, not a map of locale to string. There is no locale nesting on the wire, because the locale was already chosen on the server when the strings were resolved.

The bag is preferred over spreading the chrome across a dozen flat props for three reasons. It keeps the node's data props, its id and columns and rows and pagination, uncrowded by presentation chrome. It gives the minimisation exception one visible home, so a reader of a fixture sees the always present translated chrome in one object rather than scattered among the data. And it generalizes: a future node that owns chrome declares its own `translations` bag with its own keys, so the pattern is one concept reused rather than a fresh set of flat props invented per node. The individual prop alternative was weighed and is recorded below.

### D4: Present per active feature

A table places in its `translations` bag only the keys for the features it actually has, and each such key is always present once its feature is on. A table with a searchable column carries the search key; a table with no searchable column does not. A table with filters carries the filter and chip and reset keys; a table without filters does not. The filtered empty keys ride with the search or filter features that can produce that state, and the actions header key rides with the presence of record actions. The rows per page label and, as an individual prop, the empty state heading are the chrome a plain table always shows, so those are the only owned strings a non interactive table gains.

This threads the exception through the existing additivity story rather than discarding it. ADR-0012 D5 leaned on a non interactive table serializing byte identically to the ADR-0011 fixture as its proof of additivity. That exact byte identity no longer holds, because a plain table now also carries its always present rows per page label and empty heading, and the v1 table fixture is updated in the same change to include them, which is a sanctioned breaking fixture edit rather than a drift. What does still hold, and is what additivity actually needs, is that the change requires no protocol bump: the protocol schema treats props as an open object, so a new `translations` object and a newly always present string validate as ordinary props, verified against the schema rather than assumed. Presenting per active feature keeps the wire proportional to what a table does, so a table that uses none of the interactive features pays only for the two strings it always shows, not for the eleven the full chrome would carry.

### D5: Locale timing

Strings resolve at serialization, using the application locale in effect for the request. A host that sets the locale per request, through the ordinary `App::setLocale` in middleware or a route, gets that locale reflected in the serialized strings, because `trans()` reads the same application locale. There is no client side locale switching in v1: the renderer receives resolved text and displays it, and switching locale means issuing a new request under the new locale, which reserializes the strings. This matches the rest of the table's state model, where the URL and the request drive what the server serializes, and it keeps the renderer a pure function of its input with no locale state of its own. A later record can add client side switching if a need appears, but it would be a renderer capability layered on top rather than a change to how the server resolves these defaults.

### D6: The vendored pagination limitation

Five strings sit beyond this record's reach in v1: the First, Previous, Next, and Last labels and the More pages announcement of the vendored pagination component. They live inside byte identical vendored shadcn files, which the sourcing rule forbids editing. The vendored components do expose a default slot, so an adapter could in principle override the text, but only by re supplying the vendored icon markup inside the slot, which couples the adapter to vendored internals for a secondary label, and the First through Last labels are visible only on wider viewports while More pages is screen reader only. This record documents them as a known v1 localization limitation rather than reaching for that override, consistent with the constraint that vendored files stay byte identical and are not forked. The keys are reserved as `oriel::tables.pagination_*` for a later record that chooses to localize them through the slot, so the decision is recorded as deferred rather than closed.

## Alternatives considered

Individual flat props for all owned chrome, rather than a `translations` bag, was the main alternative for D3. It matches the existing flat prop style, where a label and a submit label are ordinary props, and it introduces no nesting. It was set aside for the table because the table owns roughly eleven chrome strings, and spreading eleven always present presentation props among the data props would crowd the node and scatter the minimisation exception across it, with no gain over grouping them. The strings that already have a setter are kept as flat props precisely because they are few and already named, so the record uses both shapes deliberately: flat where a setter exists, a bag for the setterless chrome.

A full translation catalog on the wire, a map of locale to string so the renderer could switch locale on the client, was weighed against resolving on the server. It was rejected because it inverts the model. It would send every locale's copy of every string to every client, weighting the payload by the number of locales, and it would put translation resolution in the renderer, which has no locale of its own and would need one pushed to it. Resolving on the server sends one locale's strings, the ones for the request, and keeps the renderer a pure function of its input.

Leaving the chrome in the renderer and shipping a translation catalog to the renderer as a static asset was weighed against server resolution. It would keep the strings out of the wire, but it would require the renderer to own a locale and a catalog and a lookup, duplicating on the client the translation machinery the server already has, and it would break the property that the server is the single authority for what a request renders. Server resolution reuses the machinery that already exists and keeps the authority in one place.

## Consequences

A host that runs in another locale can now localize the whole surface. It translates the content it passes to builders as before, and it publishes and translates the `oriel::` groups to reach the chrome, and the two together cover every string except the five vendored pagination labels this record documents as deferred. Publishing is opt in, so a host that does nothing still gets working English defaults.

The owned chrome strings move from the renderer to the wire. The renderer keeps its English literals, but demoted to tolerance fallbacks for an absent prop, so the renderer still renders sensibly if a string is missing, while the normal path shows the server resolved text. The seam between the two repositories gains a rule: an owned default string is the server's to resolve and the renderer's only to fall back on.

The fixtures grow. Every fixture for a component that owns chrome now carries its always present translated defaults, and the builder and the fixture change together, so the parity guard stays the signal it was: a builder that forgets to emit an always present string, or a fixture that omits it, fails parity until they agree. The protocol schema is unchanged and the protocol version does not bump, because the additions are ordinary props under an open props object.

The mechanism composes with global configuration. Because both a translated default and a global default are resolved on the server, an application can register a translated application wide default for a component through a `configureUsing` closure, so ADR-0013 and this record meet where a global default is also a localized one.

## Deferred to later records

Localizing the vendored pagination labels, First, Previous, Next, Last, and More pages, through the vendored slot, under the reserved `oriel::tables.pagination_*` keys.

Client side locale switching, where the renderer changes locale without a new request.

A per table configurable filtered empty message, still deferred from ADR-0012 D6, which when it lands becomes another author facing string that resolves through the same mechanism.

## Amendment (2026-07-17, ADR-0020)

The D6 vendored pagination limitation is resolved by ADR-0020 for the chrome that renders. `pagination_previous`, `pagination_next`, and `pagination_more` ship and are supplied to the vendored pagination component through its own slots, and a `pagination_summary` record template ships, all keeping the vendored files byte identical. `pagination_first` and `pagination_last` stay reserved under the same `oriel::tables.pagination_*` pattern, because the numbered pager no longer renders those controls.
