# Saving layout fields to a relationship

A layout container can hold the fields of another record, one the form's record reaches through a relation. Bind a `Section`, a `Fieldset`, a `Grid` or a `Flex` with `relationship()`, and the fields inside are filled from that record and saved back to it. It works with a `HasOne`, a `MorphOne`, a `BelongsTo` or a `MorphTo`, and follows Filament v5's own "saving data to relationships".

<!-- oriel:parity nodes/section-relationship.json -->
```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;

Form::make('/members/1')
    ->method('put')
    ->submitLabel('Save member')
    ->schema([
        TextInput::make('name')->label('Name'),
        Section::make('Team')
            ->relationship('team')
            ->schema([TextInput::make('name')->label('Team name')]),
    ])
```

The fields inside take the relation's name as a prefix, so the team's `name` above is the form's `team.name`. That is the key its validation rules and its error messages use, and the path a relative `$get('name')` inside the container reads. The browser posts those fields as one nested object, `team: { name: ... }`, which is the shape Laravel validates and the shape the save reads.

## Filling and saving on your own page

Oriel's form owns no record, so on your own page you fill the container from the record, beside `fill()`: `$form->fill($member->only(['name']))->fillRelationships($member)`.

In the controller that handles the submit, save the record without the relation's state, then let the form save each relation:

```php
$validated = $request->validated();

$member->update($form->withoutRelationships($validated));
$form->saveRelationships($member, $validated);
```

The related record is found through the relation on the server, never from anything the browser sends, so nothing in the request can point the save at another member's team. Only the fields the containers draw are written, so a key your request's rules let through that no field inside draws never reaches the related record. A [resource](../resources/overview.mdx) edit or create page does both for you, and so does a relation manager for the containers its `form()` declares, prefilling them in its edit modal too.

Which containers and fields the reader could see is judged against the state you pass, so pass what the request validated.

## What each relation does

- **An existing record is updated** with the container's state, through `fill()` and `save()`, so your model's `$fillable` decides what is written.
- **A missing `HasOne` or `MorphOne` record is created** through the relation.
- **A missing `BelongsTo` record is created first**, and then the parent is saved again pointing at it. The parent was already saved without it, so the foreign key column must be `nullable()`, exactly as v5 requires.
- **A `MorphTo` record is only updated**, unless you name the class to create with `relationship('sponsor', relatedModel: Organization::class)`, because the relation alone cannot say which type a new record should be.

## Saving conditionally

Pass a condition to save only when it holds. It receives the container's state as `$state`, the parent record as `$record`, and `$get` over the submitted form:

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fieldset;

Fieldset::make('Team')
    ->relationship('team', condition: fn (?array $state): bool => filled($state['name'] ?? null))
    ->schema([TextInput::make('name')->label('Team name')])
```

When the condition is false, a `HasOne` or `MorphOne` record that exists is deleted, as v5 does, since that record is the parent's own. A `BelongsTo` or `MorphTo` record is only dissociated: the parent stops pointing at it and the record stays, because other records may point at it too. This is a deliberate departure from v5, which deletes it.

A container the reader could not see is not posted at all, so nothing is read from it and nothing is written through it.

## Two containers, one relation

Two containers may bind the same relation to lay its fields out in two places. Their fields share the relation's prefix, so they arrive as one object, and the record is saved once. The first container the reader could see decides, with its condition and its related model, as in v5: a hidden container is skipped, so its condition can never delete a record the reader did not see.

## Inside the container

Every field inside is the related record's, however deep in layout, including the fields in a Section's `footer()`, `aside()` and `afterHeader()`, and its closures receive that record as `$record`, or `null` while it does not exist yet. A relationship select inside names a relation of the related record's model, not of the form's. An action inside keeps its modal fields to itself, because they post to the action's own endpoint. A field whose own name has a dot is nested under the relation too, so `meta.color` inside `relationship('team')` is `team.meta.color`.

## What is refused

- `Form::relationship()`. An Oriel form is the page's submit root and owns no record; put the fields in a container instead, or fill the form from the related record and save it in your controller.
- A relation container inside another one.
- A `Repeater` or a `Builder` inside a relation container. Its items are their own state, saved through their own relation ([Repeater](14-repeater.md) `relationship()`).
- A relation that is not singular. A `HasMany` belongs to a repeater.
- A name that is a method every model has, such as `delete` or `save`, which filling or saving would otherwise call on the parent.

v5's `mutateRelationshipDataBeforeFillUsing()`, `mutateRelationshipDataBeforeCreateUsing()` and `mutateRelationshipDataBeforeSaveUsing()` are not offered: your controller already sits where that shaping belongs. Nor is `saveRelationshipsWhenHidden()`, because a hidden container's fields are never posted.

## A relation container or a field with a structured value

A [Key value](../forms/key-value.mdx) field, or an application field that holds an address as one object, stores that value in a column of the form's own record: one name, one value, saved with the record. A relation container's fields are separate fields, each with its own rules, and they are saved to a different record through the relation.

Design rationale: [ADR-0104 Container relationship()](../adr/0104-container-relationship.md), on the verdict of [ADR-0100](../adr/0100-the-page-header-doctrine-sitting.md) D5, and the app-called seam of [ADR-0067](../adr/0067-repeater-relationship-and-order-column.md).

Related pages: [Forms getting started](../forms/overview.mdx), [Validation](../forms/validation.mdx), [Resources](../resources/overview.mdx).
