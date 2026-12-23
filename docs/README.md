# Oriel documentation

Oriel is a server driven user interface framework for Laravel. You describe a page in PHP, and a Vue renderer draws it in the browser. These pages show how to use it.

The documentation site is built with Mintlify from the `.mdx` files listed under "On the documentation site". The `.md` files under "About these docs" are maintainer instruments, and `releases/` holds the draft release notes; neither is published. New here? Start with the [Overview](introduction/overview.mdx) and [Getting started](introduction/getting-started.mdx).

## On the documentation site

### Introduction

- [Overview](introduction/overview.mdx)
- [Installation](introduction/installation.mdx)
- [AI-assisted development](introduction/ai.mdx)
- [Getting started](introduction/getting-started.mdx)
- [Coming from Filament](introduction/coming-from-filament.mdx)
- [Release notes](introduction/release-notes.mdx)
- [How do I](introduction/how-to.mdx)

### Resources

- [Resources](resources/overview.mdx)
- [Listing records](resources/listing.mdx)
- [Creating and editing records](resources/creating-and-editing.mdx)
- [Viewing records](resources/viewing.mdx)
- [Authorization and tenancy](resources/authorization-and-tenancy.mdx)
- [Nested resources](resources/nested.mdx)
- [Sub navigation and related records pages](resources/sub-navigation.mdx)

**Relation managers**

- [Relation managers](resources/relation-managers.mdx)
- [Attaching and associating](resources/relation-managers/attaching.mdx)

### Tables

- [Tables](tables/overview.mdx)
- [Sorting and pagination](tables/sorting-and-pagination.mdx)

**Columns**

- [Columns](tables/columns/overview.mdx)
- [Text column](tables/columns/text.mdx)
- [Icon column](tables/columns/icon.mdx)
- [Image column](tables/columns/image.mdx)
- [Color column](tables/columns/color.mdx)
- [Custom column](tables/columns/custom.mdx)
- [Relationships and aggregates](tables/columns/relationships.mdx)
- [Editable columns](tables/columns/editable.mdx)
- [Column groups](tables/columns/groups.mdx)
- [Column manager](tables/columns/manager.mdx)
- [Search](tables/search.mdx)

**Filters**

- [Filters](tables/filters/overview.mdx)
- [Filter layout](tables/filters/layout.mdx)
- [Query builder](tables/filters/query-builder.mdx)

**Actions**

- [Row actions](tables/actions/row.mdx)
- [Bulk actions](tables/actions/bulk.mdx)
- [Summaries](tables/summaries.mdx)
- [Grouping rows](tables/grouping.mdx)
- [Table layout](tables/layout.mdx)
- [Table regions](tables/regions.mdx)
- [Responsive tables](tables/responsive.mdx)
- [Reordering records](tables/reordering.mdx)
- [Soft deletes](tables/soft-deletes.mdx)
- [Custom data](tables/custom-data.mdx)
- [Deferred loading](tables/deferred-loading.mdx)

### Forms

- [Forms](forms/overview.mdx)

**Fields**

- [Text input](forms/text-input.mdx)
- [Textarea](forms/textarea.mdx)
- [Hidden](forms/hidden.mdx)
- [Date and time pickers](forms/date-time-pickers.mdx)
- [Color picker](forms/color-picker.mdx)
- [Slider](forms/slider.mdx)
- [Currency](forms/currency.mdx)
- [Phone](forms/phone.mdx)

**Choice fields**

- [Select](forms/select.mdx)
- [Checkbox](forms/checkbox.mdx)
- [Checkbox list](forms/checkbox-list.mdx)
- [Radio](forms/radio.mdx)
- [Toggle](forms/toggle.mdx)
- [Toggle buttons](forms/toggle-buttons.mdx)
- [Country](forms/country.mdx)

**Rich content**

- [Rich editor](forms/rich-editor.mdx)
- [Markdown editor](forms/markdown-editor.mdx)
- [File upload](forms/file-upload.mdx)

**Compound fields**

- [Repeater](forms/repeater.mdx)
- [Builder](forms/builder.mdx)
- [Key value](forms/key-value.mdx)
- [Tags input](forms/tags-input.mdx)
- [Morph-to select](forms/morph-to-select.mdx)
- [Modal table select](forms/modal-table-select.mdx)

**Behavior**

- [Validation](forms/validation.mdx)
- [Saving to relationships](forms/relationships.mdx)
- [Saving without navigating](forms/saving-without-navigating.mdx)

### Actions

- [Actions](actions/overview.mdx)
- [Modals](actions/modals.mdx)
- [Action groups](actions/groups.mdx)
- [Multi-step and nested actions](actions/multi-step-and-nested.mdx)
- [Effects](actions/effects.mdx)
- [Action closures](actions/closures.mdx)
- [Lifecycle hooks](actions/lifecycle-hooks.mdx)
- [Prebuilt actions](actions/prebuilt.mdx)

### Schemas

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
- [Callout](schemas/callout.mdx)
- [Empty state](schemas/empty-state.mdx)
- [Icon, image and list](schemas/icon-image-list.mdx)

### Infolists

- [Infolists](infolists/overview.mdx)
- [Text entry](infolists/text-entry.mdx)
- [Other entries](infolists/entries.mdx)
- [Repeatable entry](infolists/repeatable-entry.mdx)

### Notifications

- [Notifications](notifications/overview.mdx)
- [Database notifications](notifications/database.mdx)

### Widgets

- [Stats](widgets/stats.mdx)
- [Charts](widgets/charts.mdx)
- [Dashboards](widgets/dashboards.mdx)

### Pages

- [Pages](pages/overview.mdx)
- [Page regions](pages/regions.mdx)
- [Navigation and breadcrumbs](pages/navigation.mdx)
- [Clusters](pages/clusters.mdx)
- [Application shell](pages/shell.mdx)

### Customizing

- [Theming](advanced/theming.mdx)
- [Localization](advanced/localization.mdx)
- [Extra attributes](advanced/extra-attributes.mdx)
- [Extending](advanced/extending.mdx)
- [Render hooks](advanced/render-hooks.mdx)
- [Building a package](advanced/packages.mdx)
- [Configuration](advanced/configuration.mdx)

### Data

- [Exporting records](advanced/exports.mdx)
- [Importing records](advanced/imports.mdx)
- [Saved views](advanced/saved-views.mdx)
- [Global search](advanced/global-search.mdx)

### Concepts

- [Closures](advanced/closures.mdx)
- [Reactivity](advanced/reactivity.mdx)
- [Enums](advanced/enums.mdx)
- [Deferred regions](advanced/deferred-regions.mdx)

### Testing and operations

- [Testing](advanced/testing.mdx)
- [Deploying](advanced/deploying.mdx)
- [The wire protocol](advanced/wire-protocol.mdx)

## About these docs

- [Documentation tone guide](STYLE.md) (how pages on the documentation site are written)
- [Working rules for agents](agents.md) (the standing rules, doctrine and checkpoint protocol shared by the three repositories, imported by each CLAUDE.md)
- [Documentation site plan](SITE-PLAN.md) (the navigation tree, screenshot pipeline, guard and batches for the Mintlify site)
- [Documentation site inventory](SITE-INVENTORY.md) (every legacy page and section with its keep, rewrite or drop verdict)
- [API review checkpoint](api-review.md) (the 2026-10-19 review of the public PHP API against Filament v5: free wins, then decisions in rounds, awaiting the maintainer's election)
- [Parity, the short version](parity-summary.md) (a one screen have and missing overview, derived from the inventory below and guarded against drifting from it)
- [Filament parity and API comparison](filament-parity.md) (`composer parity:html` renders it as a filterable dashboard)
- [The 1.0 gap read](gap-to-one.md) (every `missing` and `partial` row binned and sized, clustered by mechanism, with a proposed 1.0 sequence; guarded against drifting from the inventory)
- [The rejection re-examination](parity-reexamination.md) (every `rejected` row sorted into constrained, policy choice, or wrong-or-stale, with a path to parity for the revisitable ones)
- [The consumer trial](consumer-trial.md) (the parity inventory read against a private consumer application, then pages built across the substrate wall inside it: the requirements ledger, the generalised mapping, and what is carried)
- [Security audit](security-audit.md) (the threat model, the per-surface findings, and the postures held by design, dated and correctable)
- [Oriel 1.0 release notes](releases/1.0.md) (what 1.0 ships by domain, what it promises and what it does not)
- [The 1.0 tag gate](releases/tag-gate.md) (the checklist the maintainer walks to push, verify and tag the release)
- [Pre-tag brief](releases/pre-tag-brief.md) (the three partial rows sized, the tag gate's steps 3 to 10 as commands with what was verified, and what recreating the repositories would lose; it decides nothing)
- [Architecture decision records](adr/README.md)

The architecture decision records explain why Oriel is built the way it is. These pages explain how to use what those decisions produced, and each links the record behind it.
