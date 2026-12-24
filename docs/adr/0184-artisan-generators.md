# ADR-0184: Artisan generators

Date: 2026-12-24
Status: accepted and built 2026-12-24, additive.

## Context

Filament v5 generates its classes with `make:filament-*` commands. Oriel refused a scaffolding command as tooling and said the first consumer ask would reopen it. The maintainer asked, so that people and coding agents get files right the first time.

## Facts verified

Filament 5.x source, read on 2026-12-24.

1. `make:filament-resource {model?}` takes `--view`, `--simple`, `--soft-deletes`, `--generate`, `--cluster`, `--record-title-attribute`, `--model-namespace` and `--force`, among others. `make:filament-relation-manager {resource?} {relationship?} {recordTitleAttribute?}` takes `--view`, `--attach`, `--associate`, `--soft-deletes` and `--generate`.
2. Its form generator skips the primary key, the timestamps, `deleted_at`, `*_token` columns and hidden attributes other than passwords.
3. Its exporter generator keeps the primary key and timestamps and leaves out hidden attributes, passwords and tokens. Its importer generator writes a `resolveRecord()` that returns a new model.

## Decision

Six commands, each named `make:oriel-*` after its Filament counterpart: resource, page, relation manager, cluster, exporter and importer. They extend Laravel's `GeneratorCommand`, ship their stubs in the package and are registered with the other commands. `--generate` reads the table through the schema builder and never writes to a database. A command writes all of its files or none. It never runs a method the framework declares while looking for a relationship.

## Where they differ from Filament

1. Files follow the Oriel documentation: `App\Resources`, `App\Resources\Pages`, `App\Resources\RelationManagers`, `App\Pages`, `App\Clusters`, `App\Exports` and `App\Imports`. There is no panel, and no directory per resource.
2. A resource keeps `form()` and `table()` on the class. There are no schema or table classes, so there is no `--embed-schemas`.
3. A resource's writes validate with form requests, so the commands write them. A request that exists is never overwritten, `--force` included, because its rules belong to the application. A relation manager's requests are named after both models, so they cannot pick up a resource's.
4. Only a missing name is asked for. A flag left off stays off, so a run by an agent is the same as a run by a person who presses enter.
5. A password field shows on the create page alone. A hidden attribute never prefills an edit form, so a required password there would block every save.
6. An image column gets a `TextInput`. `FileUpload` needs an upload route the application owns.
7. A column cast to an array gets no form field or table column.
8. A cluster is the class named, with no `Cluster` suffix and no folder of its own.
9. A refusal exits with a failure code, where Laravel's own generators exit with success.

## Left out

`--model`, `--migration` and `--factory` (Laravel's `make:model` does them), `--nested`, `--panel`, resource page types on `make:oriel-page`, custom field, column, entry, widget and schema generators, published stubs, and panel and theme generators.

## Consequences

A change to a builder or a base class the stubs name fails `tests/MakeCommandsTest.php`, which generates into a temporary application path and builds what was written. Column types are read as the SQLite driver reports them there. Other drivers are matched from their type names and are not tested.
