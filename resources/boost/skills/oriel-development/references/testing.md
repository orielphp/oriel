# Testing

Tests are plain Laravel HTTP tests. There is no Livewire testing.

## Assert on what a page draws

`Oriel\Oriel\Testing\SchemaAssertions` takes a node, a component, a page or a `TestResponse`.

```php
use Oriel\Oriel\Testing\SchemaAssertions;

$response = $this->get('/projects')->assertOk();

SchemaAssertions::assertSchemaComponentExists($response, 'name');
SchemaAssertions::assertCountTableRecords($response, 2);
SchemaAssertions::assertCanSeeTableRecords($response, [$project]);
SchemaAssertions::assertTableColumnExists($response, 'name');
SchemaAssertions::assertSchemaSeeText($response, 'Projects');
```

A field is addressed by its name and anything else by its `key()`. A hidden component is not in the node, so assert that it does not exist.

## Call an action

Add the `Oriel\Oriel\Testing\CallsActions` trait to the application's test case, then call `callAction()` with the page's url and the action's key.

```php
use Oriel\Oriel\Testing\TestAction;

$this->callAction('/projects', TestAction::make('archive')->table($project), data: ['reason' => 'Done'])
    ->assertNotified('Archived')
    ->assertRedirect();
```

- `TestAction::table()` names a row, `TestAction::bulk()` a selection, `TestAction::region()` a region, `TestAction::fillForm()` posts the page form's state and `TestAction::arguments()` passes arguments.
- `assertNotified()` and `assertNotNotified()` work on any response.
- `assertActionVisible()`, `assertActionHidden()`, `assertActionEnabled()` and `assertActionDisabled()` are on `SchemaAssertions`.
- A relation manager's built in create, edit, delete and bulk actions post to its own routes. Test those with `post()`, `put()` and `delete()`.

A form is tested by posting to its route and asserting the session errors and the database.

Docs: https://oriel.mintlify.site/advanced/testing
