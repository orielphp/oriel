# Changelog

All notable changes to `oriel` will be documented in this file.

## [v0.1.1](https://github.com/orielphp/oriel/compare/v0.1.0...v0.1.1) - 2027-01-02

### Fixed

- A phrase in double quotes is one word in table, column and global search, as in Filament v5.
- A field's `default()` inside a filter form fills the form and narrows the table, and a filter the reader cleared stays cleared.
- A malformed inline edit is refused with a 422 and writes nothing. Before, a list as the column name gave a 500.

### Added

- `rowHeader()` and `sticky()` on table columns. They need `@orielphp/vue3` 0.1.1 to draw.

### Breaking

- An inline edit with a blank checkbox or toggle value, or with no `value` at all, now gets a 422. A blank value was written as false before.

**Full changelog**: https://github.com/orielphp/oriel/compare/v0.1.0...v0.1.1
