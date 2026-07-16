# Localization

Most of the text a table or a form shows is content you supply: a column label, a field label, an action label. That text is already yours to localize, because you pass it in and can wrap it in your own translation call. The rest is chrome Oriel owns, such as the word Search in the search box, the Rows per page label, or the confirm dialog's buttons. Oriel resolves that chrome through Laravel's translator on the server, so a page rendered under another locale localizes its whole surface, not only the parts you wrote.

The strings are resolved when the page is serialized and travel to the renderer as plain values, because the Vue renderer has no locale of its own. Working English defaults ship with the package, so a host that does nothing still renders in English, and you override only the strings you choose.

## Publishing the translations

The defaults live inside the package. To translate them, publish them into your application and edit the copies.

```bash
php artisan vendor:publish --tag=oriel-translations
```

The files land under your application's vendor language path, grouped as `tables.php`, `forms.php`, and `actions.php`, each returning a map of key to string.

## Overriding a string

A published group is an ordinary Laravel translation file. Translate the keys you want, in a locale directory named for the locale, and leave the rest to fall back to the shipped English.

```php
return [
    'per_page' => 'Zeilen pro Seite',
    'search' => 'Suchen',
    'filters' => 'Filter',
];
```

A key you do not translate keeps its English default, so a partial translation is fine: each string resolves on its own.

## The translation keys

These are the keys Oriel owns, grouped by file, with their English defaults.

| Key | Default |
| --- | --- |
| `oriel::forms.submit` | Submit |
| `oriel::actions.confirm_heading` | Are you sure? |
| `oriel::actions.confirm_submit` | Confirm |
| `oriel::actions.confirm_cancel` | Cancel |
| `oriel::tables.empty_heading` | No records |
| `oriel::tables.per_page` | Rows per page |
| `oriel::tables.search` | Search |
| `oriel::tables.filters` | Filters |
| `oriel::tables.filter_any` | Any |
| `oriel::tables.filters_reset` | Reset filters |
| `oriel::tables.clear_filters` | Clear filters |
| `oriel::tables.remove_filter` | Remove :label filter |
| `oriel::tables.actions` | Actions |
| `oriel::tables.filtered_empty_heading` | No records match |
| `oriel::tables.filtered_empty_description` | No records match your search or filters. Reset them to see every record. |
| `oriel::tables.filtered_empty_reset` | Reset |

The `remove_filter` string carries a `:label` placeholder that the renderer fills with the chip's text, so its translation keeps the placeholder where the word order needs it.

## How the locale is chosen

Strings resolve at serialization, using the locale in effect for the request. Set the locale the way you set it anywhere else in Laravel, with `App::setLocale` in middleware or a route, and the serialized strings follow. There is no locale switching on the client in this version: the renderer shows the text it was given, and moving to another locale means a new request under that locale, which reserializes the strings. This keeps the server the single authority for what a request renders.

## A known limitation

Five strings are not yet localizable: the First, Previous, Next, and Last labels and the More pages announcement of the pagination control. They live inside vendored files the renderer keeps byte identical, so this version leaves them in English rather than editing those files, and a later version can reach them. Every other string Oriel owns is covered by the keys above.

Design rationale: [ADR-0014 Localization](adr/0014-localization.md).

Related pages: [Global configuration](11-global-configuration.md), [Searching and filtering](10-tables/03-searching-and-filtering.md).
