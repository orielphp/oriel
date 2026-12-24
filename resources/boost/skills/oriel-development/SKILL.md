---
name: oriel-development
description: Builds Inertia pages and CRUD screens from PHP with Oriel. Use when creating, changing or testing an Oriel page, resource, relation manager, table, form, infolist, action, notification, widget, navigation item or render hook, or when porting Filament code to Oriel.
---

# Oriel development

Oriel describes an interface with PHP builders, sends it as a JSON tree over Inertia, and the `@orielphp/vue3` Vue renderer draws it. There is no Livewire and no Blade view. Builder names follow Filament v5, so write what you know from Filament, then check the points below.

Read the application's existing pages and resources first and follow them. A method is real when it exists in `vendor/oriel/oriel/src`, so confirm one there before you rely on a Filament name.

## Where Oriel differs from Filament

- **Routes are yours.** There is no `Panel`. Register a resource with `ProjectResource::routes()` and a page with `Page::route()` in the routes file, inside your own middleware group.
- **Generate files first.** Run `php artisan make:oriel-resource`, `make:oriel-page`, `make:oriel-relation-manager`, `make:oriel-cluster`, `make:oriel-exporter` or `make:oriel-importer`, then edit what it wrote. Pass `--generate` to write fields and columns from the model's table, and `--help` to see the flags. Do the step each command prints. See https://oriel.mintlify.site/introduction/generators.
- **Namespaces** start at `Oriel\Oriel`. Fields are in `Schema\Components\Fields`, layout, `Form`, `Table` and actions in `Schema\Components`, columns in `Schema\Columns`, filters in `Schema\Filters`, entries in `Schema\Entries`, `Get` and `Set` in `Schema\Components\Utilities`.
- **Closures run on the server**, during one request. There is no component to hold state and no `$livewire`. Take `$record`, `$get`, `$state`, `$data`, `$arguments` or `$page` by name.
- **Writes are ordinary requests.** A form posts to a route. A resource validates with the `FormRequest` classes in `$storeRequest` and `$updateRequest`, and a form request extending `SchemaFormRequest` derives its rules from the form.
- **Authorization is Laravel's.** A resource asks the model's policy, and a model with no policy allows the request. A page asks `canAccess()`. An action asks `authorize()`. Scope a tenant in the table's query, which also bounds which records a route can reach.
- **Icons are names**, such as `'trash-2'`. The renderer ships a small Lucide set, so register any other name in the app's JavaScript with the renderer's `registerIcons`, or nothing draws.
- **Colors are tokens**: `gray`, `primary`, `success`, `warning`, `danger`, `info`, or a name the app declares as `--color-<name>` in CSS. PHP defines no shades.
- **Custom drawing is Vue.** Declare a `Custom` node, a `CustomField` or a `CustomColumn` with a `vendor:name` type and register a component for it. The `oriel-vue3-development` skill covers that side.

## Not available

- `View`, `ViewEntry`, Blade views and JavaScript expressions: the wire carries data, so use a custom component.
- `CodeEditor`: use a textarea.
- `NavigationBuilder`: items come from classes and `Oriel::navigationItems()`.
- Tenancy and a panel plugin class: use middleware and query scopes, and ship a package as a service provider plus a Vue plugin object.

Some Filament methods are refused and throw with a message that says why. Follow the message.

## Reference

Read the file for the area you are changing.

- [Pages and resources](references/pages-and-resources.md)
- [Tables](references/tables.md)
- [Forms and reactivity](references/forms.md)
- [Infolists and layout](references/infolists-and-layout.md)
- [Actions](references/actions.md)
- [Relation managers](references/relation-managers.md)
- [Notifications and widgets](references/notifications-and-widgets.md)
- [Navigation and clusters](references/navigation.md)
- [Render hooks](references/render-hooks.md)
- [Testing](references/testing.md)

The documentation is at https://oriel.mintlify.site/llms.txt, which lists every page. Append `.md` to a page's URL to read it as Markdown, and open the page before using an option these files do not show.

## Verify

Cover what you changed with a test from [Testing](references/testing.md), and run the application's own test command. A new icon, custom component or CSS token also needs the front end built.
