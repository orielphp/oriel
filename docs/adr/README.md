# Architecture Decision Records

This is the index of Oriel's architecture decision records. Each record captures one decision, the context that forced it, the alternatives weighed, and its consequences. A record is immutable once accepted; a later change is a dated amendment appended to the record, or a new record that supersedes it.

This index is the single current source for record numbering and for what is planned next. It supersedes any deferral numbering printed inside older records, notably the forward map in ADR-0002, whose penciled numbers were reassigned as later records were written.

## Accepted

| Record | Title | Summary |
| --- | --- | --- |
| ADR-0001 | Repository topology and local linking | Three repos (core, Vue renderer, playground), how they link locally, and that fixtures and records live in core. |
| ADR-0002 | Wire protocol v1 | The envelope and node shape, canonical minimisation, kebab case types, named slots, and forward compatibility. |
| ADR-0003 | Component sourcing and styling | UI components are CLI vendored from shadcn-vue and wrapped by thin Oriel adapters; runtime dependencies are externalized. |
| ADR-0004 | Container layout defaults | Container regions stack children vertically by default at a gap of 1rem; horizontal layout is deferred. Amended to drop the region marker attributes. |
| ADR-0005 | Forms wire protocol v1 | The form node, three field types, Inertia native submission, error bags, and live validation. Amended to add resetOnSuccess. |
| ADR-0006 | Choice fields v1 | The select node (ordered value and label options, a default selection) and the toggle node (a boolean sibling of the checkbox). |
| ADR-0007 | Notifications v1 | A server side Notification builder, a flashed side channel auto shared to Inertia, and a host mounted toaster that shows each notification once. |
| ADR-0008 | Actions v1 | An action node that renders a button, either navigating to a url or posting to an application route, raising its effects through the ADR-0007 notification channel and a redirect, with opt in confirmation and a shared Filament color vocabulary. |
| ADR-0009 | Testing strategy | Five verification layers from fixture parity to agent-browser visual review, which layer owns which confidence, a playground browser suite as integration reality, and the mock boundary lesson from the toaster defect. Amended to promote accessibility to a serious-level browser gate. |
| ADR-0010 | Theming and tokens v1 | A single shipped CSS entry a shadcn host imports in one line, the reka-nova variant layer and content-scan path moved into the package, an extended success/warning/info palette as layered oklch fallbacks, Text::color, and accessibility promoted to a gate. |
| ADR-0011 | Tables v1 | A table node with a text column, sortable whitelist, and a Laravel paginator, whose state lives in the URL as spatie/laravel-query-builder compatible parameters. Rows serialize only declared column keys plus a reserved row key. Ships declarative date and numeric formatting, empty and skeleton loading states, and moves field default resolvers into the renderer registry. |
| ADR-0012 | Table interaction v2 | Search, filters, and row actions extending the v1 table. Columns opt into a derived global search, a `SelectFilter` applies strict equality on a real column, and `recordActions` carry a reserved `{key}` placeholder reusing the ADR-0008 action. Filter and search parameters are parsed by Oriel itself, spatie compatible with no new dependency, and the serializer whitelists searchable columns, filter keys, and option values. A distinct filtered empty state and one internal URL state composable land alongside. Amended to relayout the toolbar, add active filter chips, and default row actions to a lighter treatment. |
| ADR-0013 | Global configuration | A static `Component::configureUsing(Closure)` registered in a service provider boot, applied inside `make()` after construction so a per instance setter still overrides the global default, and hierarchy aware so a base type reaches its subclasses. Scoped to the schema component hierarchy plus the notification builder. Configuration closures run at build time and never reach the wire, and a `Component::flushConfiguration()` resets the static registry for test isolation. |
| ADR-0014 | Localization | Package translations via spatie `hasTranslations` under the `oriel::` namespace. Every node owned chrome string resolves through `trans()` at serialization and is always present on the wire, a recorded exception to canonical minimisation, with the renderer keeping English literals only as tolerance fallbacks. Setterless table chrome travels in a per node `translations` bag present per active feature; strings with a setter stay individual props. Locale resolves per request at serialization with no client switching, and the vendored pagination labels are a documented v1 limitation. |
| ADR-0015 | Action groups | An `action-group` node that collects actions behind one dropdown trigger, usable as a row action or anywhere an action appears. Grouping is explicit with automatic overflow deferred; children are `action` and nested `action-group` nodes, where a nested group is a labelled section rather than a submenu, capped at one section level. The default trigger is a ghost vertical ellipsis icon button with a localized accessible name. The renderer extracts a shared `useOrielAction` composable so the standalone action and a menu item are two presentations of one behaviour, and hoists confirmation dialogs out of the menu. `recordActions` broadens to mix actions and groups, with `{key}` substitution and the construction guards recursing through groups. |
| ADR-0016 | Internal architecture conventions | The behavior frozen refactor conventions adopted after ADR-0015: Filament v5 named capability concern traits that group a builder's configuration while the serialization spine and the ADR-0011 D3 security boundary stay on the class, construction time invariants, closure free value objects assembling canonical form through shared `prop`/`propUnless`/`chrome` helpers, renderer decomposition into internal unexported child components, and the rigor levels (core PHPStan 9 at a zero baseline, renderer TypeScript strict plus ratchets, pint `declare_strict_types`). Records the deferred and rejected findings with their reasons. |

## Planned

These are the records expected next, in no fixed order and without pinned numbers until each is written. They take numbers from ADR-0010 onward as they land.

- Effects payload: a dedicated effects vocabulary beyond the flash and redirect that ADR-0008 reuses, covering component refresh and modal chaining.
- TypeScript generation: generating renderer types from the protocol schema.
- Server page abstraction: a server side page or resource abstraction above the raw envelope.
- Dev mode node annotation: an opt in way to trace a rendered element back to its wire node during development, parked from ADR-0004.
