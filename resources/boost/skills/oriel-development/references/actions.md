# Actions

`Oriel\Oriel\Schema\Components\Action` is one class for page, table, form and infolist actions.

```php
use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

Action::make('Archive')
    ->key('archive')
    ->authorize('update')
    ->requiresConfirmation()
    ->schema([TextInput::make('reason')->required()])
    ->action(function (Model $record, array $data): void {
        $record->update(['archived_reason' => $data['reason']]);
    })
    ->successNotificationTitle('Archived');
```

- `action()` takes the code to run, on a route Oriel registers for the page. `url()` navigates. `url()->postToUrl()` posts to a route of your own.
- `make()` takes the label. Give an action a `key()` when another action shares its label, or a test addresses it.
- The closure may take `$record`, `$records`, `$data`, `$arguments`, `$action` and `$page`.
- A hidden or disabled action answers 404 when called, and one `authorize()` refuses answers 403.
- A modal draws in `OrielModalHost`, which the app mounts once.
- Ready made: `CreateAction`, `EditAction`, `ViewAction`, `DeleteAction`, `ReplicateAction`, `RestoreAction`, `ForceDeleteAction`, `ImportAction`, `ExportAction` and the `BulkAction` forms. `ActionGroup` puts several behind one menu.
- From a route of your own, `Oriel\Oriel\Effects\Effect` opens or closes a modal: `Effect::closeModal()` then `send()`.

Docs: https://oriel.mintlify.site/actions/overview, https://oriel.mintlify.site/actions/closures and https://oriel.mintlify.site/actions/modals
