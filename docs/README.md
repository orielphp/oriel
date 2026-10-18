# Oriel documentation

Oriel is a server driven user interface framework for Laravel. You describe a page in PHP, and a Vue renderer draws it in the browser. These pages show how to use it.

The documentation site is moving to Mintlify, one batch at a time: its pages are the `.mdx` files listed under "On the documentation site", and the `.md` pages below are the reference material that has not moved yet. New here? Start with the [Overview](introduction/overview.mdx) and [Getting started](introduction/getting-started.mdx).

## On the documentation site

- [Overview](introduction/overview.mdx)
- [Getting started](introduction/getting-started.mdx)
- [Schemas](schemas/overview.mdx)
- [Section](schemas/section.mdx)
- [Grid](schemas/grid.mdx)
- [Flex](schemas/flex.mdx)
- [Fieldset](schemas/fieldset.mdx)
- [Tabs](schemas/tabs.mdx)
- [Wizard](schemas/wizard.mdx)
- [Fused group](schemas/fused-group.mdx)
- [Stack](schemas/stack.mdx)
- [Text, heading and badge](schemas/text-heading-badge.mdx)
- [Forms](forms/overview.mdx)
- [Text input](forms/text-input.mdx)
- [Textarea](forms/textarea.mdx)
- [Select](forms/select.mdx)
- [Checkbox](forms/checkbox.mdx)
- [Toggle](forms/toggle.mdx)
- [Checkbox list](forms/checkbox-list.mdx)
- [Radio](forms/radio.mdx)
- [Toggle buttons](forms/toggle-buttons.mdx)
- [Tags input](forms/tags-input.mdx)
- [Key value](forms/key-value.mdx)
- [Date and time pickers](forms/date-time-pickers.mdx)
- [Color picker](forms/color-picker.mdx)
- [Hidden](forms/hidden.mdx)
- [Validation](forms/validation.mdx)
- [Tables](tables/overview.mdx)
- [Sorting and pagination](tables/sorting-and-pagination.mdx)
- [Columns](tables/columns/overview.mdx)
- [Text column](tables/columns/text.mdx)
- [Icon column](tables/columns/icon.mdx)
- [Image column](tables/columns/image.mdx)
- [Color column](tables/columns/color.mdx)
- [Relationships and aggregates](tables/columns/relationships.mdx)
- [Editable columns](tables/columns/editable.mdx)
- [Column groups](tables/columns/groups.mdx)
- [Search](tables/search.mdx)
- [Filters](tables/filters/overview.mdx)
- [Filter layout](tables/filters/layout.mdx)
- [Query builder](tables/filters/query-builder.mdx)
- [Row actions](tables/actions/row.mdx)
- [Bulk actions](tables/actions/bulk.mdx)
- [Actions](actions/overview.mdx)
- [Modals](actions/modals.mdx)
- [Action groups](actions/groups.mdx)
- [Multi-step and nested actions](actions/multi-step-and-nested.mdx)
- [Effects](actions/effects.mdx)
- [Prebuilt actions](actions/prebuilt.mdx)
- [Notifications](notifications/overview.mdx)
- [Database notifications](notifications/database.mdx)
- [Resources](resources/overview.mdx)
- [Listing records](resources/listing.mdx)
- [Creating and editing records](resources/creating-and-editing.mdx)
- [Viewing records](resources/viewing.mdx)
- [Authorization and tenancy](resources/authorization-and-tenancy.mdx)
- [Nested resources](resources/nested.mdx)
- [Relation managers](resources/relation-managers.mdx)
- [Attaching and associating](resources/relation-managers/attaching.mdx)
- [The wire protocol](advanced/wire-protocol.mdx)

## Getting started

- [Rendering schemas](03-rendering-schemas.md)
- [Pages](15-pages.md)
- [Infolists](17-infolists.md)
- [Global search](19-global-search.md)
- [Widgets](20-widgets.md)
- [Deferred regions](21-deferred-regions.md)
- [Exporting records](23-exports.md)
- [Importing records](24-imports.md)

## Components

- [Callout](04-components/11-callout.md)
- [Empty state](04-components/12-empty-state.md)
- [Icon, Image and unordered list](04-components/13-primes.md)

## Forms

- [Select](05-forms/04-select.md)
- [File upload](05-forms/13-file-upload.md)
- [Repeater](05-forms/14-repeater.md)
- [Builder](05-forms/15-builder.md)
- [Reactivity](05-forms/16-reactivity.md)
- [Markdown editor](05-forms/21-markdown-editor.md)
- [Rich editor](05-forms/22-rich-editor.md)
- [Saving without navigating](05-forms/23-saving-without-navigating.md)
- [Country](05-forms/24-country.md)
- [Currency](05-forms/25-currency.md)
- [Phone](05-forms/26-phone.md)
- [Field chrome: hints and extra content](05-forms/27-field-chrome.md)
- [Morph-to select](05-forms/29-morph-to-select.md)
- [Saving layout fields to a relationship](05-forms/30-relationship-containers.md)
- [Slider](05-forms/31-slider.md)

## Tables

- [Tables getting started](10-tables/01-getting-started.md)
- [Column manager](10-tables/06-column-manager.md)
- [Summaries](10-tables/07-summaries.md)
- [Layout columns](10-tables/08-layout-columns.md)
- [Record reordering](10-tables/10-record-reordering.md)
- [Grouping records](10-tables/11-grouping.md)
- [Saved views](10-tables/12-saved-views.md)
- [Soft deletes](10-tables/13-soft-deletes.md)
- [Custom data](10-tables/14-custom-data.md)
- [Responsive tables](10-tables/15-responsive-tables.md)

## Interaction


## Appearance and extension

- [Theming](08-theming.md)
- [Extending Oriel](09-extending.md)
- [Extra attributes](22-extra-attributes.md)

## Testing

- [Testing a schema](25-testing-schemas.md)

## Configuration and localization

- [Global configuration](11-global-configuration.md)
- [Localization](12-localization.md)

## Closures

- [Closures](13-closures.md)

## About these docs

- [Documentation tone guide](STYLE.md) (how pages on the documentation site are written)
- [Documentation site plan](SITE-PLAN.md) (the navigation tree, screenshot pipeline, guard and batches for the Mintlify site)
- [Documentation site inventory](SITE-INVENTORY.md) (every legacy page and section with its keep, rewrite or drop verdict)
- [Parity, the short version](parity-summary.md) (a one screen have and missing overview, derived from the inventory below and guarded against drifting from it)
- [Filament parity and API comparison](filament-parity.md) (`composer parity:html` renders it as a filterable dashboard)
- [The 1.0 gap read](gap-to-one.md) (every `missing` and `partial` row binned and sized, clustered by mechanism, with a proposed 1.0 sequence; guarded against drifting from the inventory)
- [The rejection re-examination](parity-reexamination.md) (every `rejected` row sorted into constrained, policy choice, or wrong-or-stale, with a path to parity for the revisitable ones)
- [The consumer audit](consumer-trial.md) (the parity inventory read against a live consumer application, dated and correctable)
- [Security audit](security-audit.md) (the threat model, the per-surface findings, and the postures held by design, dated and correctable)
- [Oriel 1.0 release notes](releases/1.0.md) (what 1.0 ships by domain, what it promises and what it does not)
- [The 1.0 tag gate](releases/tag-gate.md) (the checklist the maintainer walks to push, verify and tag the release)
- [Architecture decision records](adr/README.md)

The architecture decision records explain why Oriel is built the way it is. These pages explain how to use what those decisions produced, and each links the record behind it.
