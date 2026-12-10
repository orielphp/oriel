# ADR-0176: Test helpers for writes

Date: 2026-12-10
Status: accepted and built (2026-12-10). Additive: no wire change and no change to a builder.

## Context

Oriel's test helpers read a page (`SchemaAssertions` and its concerns) and had nothing for a write. A test that wanted to run an action with a closure had to know the route Oriel registers for it (`{page}/_oriel/call/{key}/{record?}`, ADR-0170) and its query markers (`bulk`, `region`), and a test that wanted to know whether an action told the reader something had to read the session by hand.

v5 has `callAction()`, `TestAction` (`make()`, `table()`, `bulk()`) and `assertNotified()` and `assertNotNotified()` on a Livewire test (`10-testing/05-testing-actions` and `06-testing-notifications`). Oriel has no mounted component. A test is an ordinary HTTP test, so the helpers work on a url and a `TestResponse`.

## Decision

1. **`callAction()` is a trait for the application's test case.** `Oriel\Oriel\Testing\CallsActions::callAction(string $url, string|TestAction $action, array $data = []): TestResponse`. It must send a request, and a request is made by the test case (`$this->post()`), which a static method of `SchemaAssertions` would have to be handed. As a trait it reads `$this->callAction('/posts', 'publish')` and returns the `TestResponse`, so Laravel's own assertions chain. The read helpers stay static because they hold no request.
2. **It builds the request the renderer builds.** `Page::CALL_SEGMENT` after the page's own url, then the action key, then the row key for a row action; `region` and `bulk=1` as query members, as `Page::prepareActionCalls()` writes them; the page url's own query string rides along, as it does from the browser, so the row is found under the search and filters the test passes. A bulk call posts `{mode: 'explicit', records: [...]}` as the table's selection envelope (`ResolvesSelection`), and the modal form's data is the flat body the route validates (`callMountedAction()`). It never renders the page first: the route is derived from the page url and the key alone.
3. **`TestAction` names where the page draws the action.** `TestAction::make($key)`, `table($record)` (a model, an array row with `_key`, or the key), `bulk($records)` and `region($name)`. A bare string is a page action. The records ride `bulk()` because there is no mounted component to hold a selection, where v5 has `selectTableRecords()`.
4. **The notification assertions are `TestResponse` macros.** `assertNotified(string|Notification|null)` and `assertNotNotified(string|Notification|null)`, registered by the service provider when `Illuminate\Testing\TestResponse` exists, as v5 chains them after the call. They read the shared `oriel.notifications` prop of an Inertia page response (the share pulls the flash, so the session is empty by then) and otherwise the flashed session channel, which is where a redirect carries it. A title matches the `title`. A `Notification` matches when its payload equals one sent, the random `id` aside. No argument matches any notification.
5. **Validation needs no helper.** A failed modal form or page form redirects back with errors in the session, and Laravel's `assertSessionHasErrors()` on the returned response reads it. v5's `assertHasActionErrors()` and `assertHasFormErrors()` would only rename it.

## Divergences from v5

- No `arguments` parameter. The arguments are sealed to the page that drew them (`SealedArguments`), so a test cannot forge them.
- No page form state is posted, so a closure reading `$get` sees an empty state.
- No `TestAction` from an action class, no `mountAction()`, `fillForm()`, `assertActionVisible()` and its siblings, and no `selectTableRecords()`.
- `TestAction::table()` does not send the `table` marker the renderer sends where a table action shares its key with a page action, so such a call reaches the page action. A test names a distinct key.
- A redirect's notification is read from the session of the last request, not from the response, so it is asserted right after the call.

## Tests

`tests/ActionTestingTest.php`, red first (the trait did not exist): a page action, a row action by array row and by key, a bulk action, an action in a region, a modal form's data with a validation failure, a query string, a missing action and row answering 404, and the notification assertions by any, by title and by instance, in both directions with the failures proven, on a redirect and on an Inertia response.

## Amendment (2026-12-10): resources, the gaps closed, and the read assertions

The coordinator's follow-up, recorded as such. What changed:

1. **Resources.** `callAction()` is proven on a resource's list page (the built-in `EditAction` with its modal data and a validation failure, `DeleteAction`, `DeleteBulkAction`, `CreateAction` with data) and on an edit and a view page's header action (`tests/ActionTestingResourceTest.php`). Nothing needed fixing: the presets run on the call route (ADR-0170).
2. **Relation managers.** A manager's own row and header action with a closure is called in the region that draws its table (`region()`). Its built-in create, edit, delete and bulk actions are not on the call route, they post to the manager's own routes (`RelationManager::routes()`), so `callAction()` answers 404 for them and a plain `$this->delete()` reaches them. A table in a row's modal is addressed with `outer()` (the `outer` query member), and a repeater or builder item with `schemaComponent()` plus `fillForm()` (the `item` marker and the reactive body's `call` and `state`, ADR-0172).
3. **Action classes.** `TestAction::make(DeleteAction::class)` resolves the key the class gives itself.
4. **The table marker.** The renderer marks a table action with `?table=1` only where a page action of the page shares its key, and the call answers 404 for the mark where none does, so it cannot be sent always. `table($record = null, bool $sharesKey = false)` sends it when told. A call with no record is a header, toolbar or empty state action.
5. **Page form state.** `fillForm(array $state, ?string $form = null)` on `TestAction`, the smallest thing for an HTTP test: it is where v5 puts it and it rides the one call. It posts `_oriel_reactive` with `form` (the form's `key()` or url) and `state`, as the renderer posts it with a click.
6. **Arguments.** A test can make the seal: the seal binds the arguments to `post` and the url the page draws for the action, and a test holds the application key. `arguments()` rebuilds that url from the page url, the marker, the region, the outer placeholder and the row placeholder, as `Page::prepareActionCalls()` writes them, and seals with `SealedArguments`. The test `hands the arguments a test passes to a page, a row and a bulk action` fails if the two drift, and a seal for another url is refused. Item actions take none: their arguments are merged by the page after it finds the item.
7. **Read assertions.** `SchemaAssertions::assertActionExists()`, `assertActionDoesNotExist()`, `assertActionVisible()`, `assertActionHidden()`, `assertActionEnabled()` and `assertActionDisabled()`, taking a key or a `TestAction`. Oriel omits a hidden page or table action from the node, so for those Visible is Exists and Hidden is DoesNotExist. A row's action is drawn for the table and marked in the row's `_hiddenActions` and `_actionProps`, so `table($record)` asks the row. A `Page` or `Component` that holds a closure `action()` cannot serialize unrouted, so a test passes the response.
8. **The trait's PHPStan ignore.** The repo has two inline `@phpstan-ignore trait.unused` on traits used only through a host (`HasFilters`, `HasFiltersForm`), written on the trait line. `CallsActions` follows that.

