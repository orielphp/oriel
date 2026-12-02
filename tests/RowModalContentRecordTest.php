<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;

/*
 * The row's record for every action a row modal draws. v5 hands a nested action its parent's
 * record unless it holds one, footer and content alike, so here the row action owns the row
 * and every action its modal draws takes, in order, its own record, the record the modal
 * lends it, or the row fetched by key on its own round trip.
 */

final class RmcProject extends Model
{
    protected $table = 'rmc_projects';

    public $timestamps = false;

    protected $guarded = [];
}

final class RmcSpy
{
    /** @var list<string> */
    public static array $mounted = [];
}

function rmcMounts(string $label): Closure
{
    return function (?Model $record) use ($label): void {
        RmcSpy::$mounted[] = $label.':'.($record?->getAttribute('name') ?? 'NULL');
    };
}

class RmcPage extends Page
{
    protected function content(): array
    {
        $rename = Action::make('Rename')->key('rename')->action('/rmc/rename/{key}');

        if (request()->query('plain') !== '1') {
            $rename->hiddenForRecord(fn (RmcProject $record): bool => $record->getAttribute('code') === 'secret');
        }

        return [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
            $rename
                ->schema([TextInput::make('name')])
                ->modalContent([
                    Action::make('Inspect')->key('inspect')->action('/rmc/inspect')->mountUsing(rmcMounts('inspect'))->schema([TextInput::make('note')]),
                    Section::make('More')->schema([
                        Action::make('Deep')->key('deep')->action('/rmc/deep')->mountUsing(rmcMounts('deep'))->schema([TextInput::make('note')]),
                    ]),
                    ActionGroup::make([
                        Action::make('Grouped')->key('grouped')->action('/rmc/grouped')->mountUsing(rmcMounts('grouped'))->schema([TextInput::make('note')]),
                    ]),
                    Action::make('Archive')->key('archive')->action('/rmc/archive')->requiresConfirmation()->mountUsing(rmcMounts('archive')),
                ]),
        ])];
    }
}

// A formless footer action drawing the lent record.
class RmcFootPeekPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')
                ->key('rename')
                ->action('/rmc/rename/{key}')
                ->schema([TextInput::make('name')->default(fn (?RmcProject $record): ?string => $record?->getAttribute('name'))])
                ->extraModalFooterActions([
                    Action::make('Foot peek')->key('foot-peek')->modalContent([Text::make()->content(fn (?Model $record): string => 'Foot peek at '.$record?->getAttribute('name'))]),
                ]),
        ])];
    }
}

// A formless mounter naming its row withholds what it draws, as a withheld form does, so
// nothing in it is drawn with no record on the page.
class RmcStrictMountPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')->key('rename')->action('/rmc/rename/{key}')->schema([TextInput::make('name')])
                ->modalContent([
                    Action::make('Strict')->key('strict')->mountUsing(fn (): null => null)->modalContent([
                        Text::make()->content(fn (Model $record): string => 'Strict at ['.$record->getAttribute('name').']'),
                    ]),
                    Action::make('Outer')->key('outer')->mountUsing(fn (): null => null)->modalContent([
                        Action::make('Lent')->key('lent')->modalContent([Text::make()->content(fn (?Model $record): string => 'Lent at ['.$record?->getAttribute('name').']')]),
                    ]),
                    // A confirmation draws no content and, serialized, reads no record.
                    Action::make('Confirm strict')->key('confirm-strict')->action('/rmc/confirm')->requiresConfirmation()->mountUsing(fn (): null => null)->modalContent([
                        Text::make()->content(fn (Model $record): string => 'Confirm at ['.$record->getAttribute('name').']'),
                    ]),
                ]),
        ])];
    }
}

// The row modal's own form reads nothing; only a formless action in its content draws the record.
class RmcGlancePage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Tag')
                ->key('tag')
                ->action('/rmc/tag/{key}')
                ->schema([TextInput::make('label')])
                ->modalContent([
                    Action::make('Glance')->key('glance')->modalContent([Text::make()->content(fn (?Model $record): string => 'Glance at ['.$record?->getAttribute('name').']')]),
                ]),
        ])];
    }
}

// A content action with a form whose field reads the record fetches the row itself.
class RmcAnnotatePage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Note')
                ->key('note')
                ->action('/rmc/note/{key}')
                ->schema([TextInput::make('label')])
                ->modalContent([
                    Action::make('Annotate')->key('annotate')->action('/rmc/annotate')->schema([
                        TextInput::make('body')->default(fn (?Model $record): string => 'rec:'.($record?->getAttribute('name') ?? 'NULL')),
                    ]),
                ]),
        ])];
    }
}

// The row modal itself reads the record, so it is fetched, and lends that record to its content.
class RmcLentPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')
                ->key('rename')
                ->action('/rmc/rename/{key}')
                ->schema([TextInput::make('name')->default(fn (?RmcProject $record): ?string => $record?->getAttribute('name'))])
                ->modalContent([
                    Action::make('Inspect')->key('inspect')->action('/rmc/inspect')->mountUsing(rmcMounts('inspect'))->schema([TextInput::make('note')]),
                ]),
        ])];
    }
}

// An author's own record wins over the row, as v5's `! $action->hasRecord()` keeps it.
class RmcPinnedPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')
                ->key('rename')
                ->action('/rmc/rename/{key}')
                ->schema([TextInput::make('name')])
                ->extraModalFooterActions([
                    Action::make('Pinned')->key('pinned')->action('/rmc/pinned')->record(RmcProject::query()->where('name', 'Pinned')->first())->mountUsing(rmcMounts('pinned'))->schema([TextInput::make('note')]),
                ]),
        ])];
    }
}

// A records() table cannot find a row by key, so a nested action fetching one is refused there.
class RmcRecordsPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->records([['id' => 1, 'name' => 'Apollo']])->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')
                ->key('rename')
                ->action('/rmc/rename/{key}')
                ->schema([TextInput::make('name')])
                ->modalContent([
                    Action::make('Inspect')->key('inspect')->action('/rmc/inspect')->mountUsing(static function (?array $record): void {
                        RmcSpy::$mounted[] = 'inspect:'.($record['name'] ?? 'NULL');
                    })->schema([TextInput::make('note')]),
                ]),
        ])];
    }
}

// A formless mounter whose content reads the record its row modal lends.
class RmcPeekMountPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')
                ->key('rename')
                ->action('/rmc/rename/{key}')
                ->schema([TextInput::make('name')])
                ->modalContent([
                    Action::make('Peek')->key('peek')->mountUsing(fn (): null => null)->modalContent([Text::make()->content(fn (?Model $record): string => 'Peek at ['.$record?->getAttribute('name').']')]),
                ])
                ->extraModalFooterActions([
                    Action::make('Foot peek')->key('foot-peek')->mountUsing(fn (): null => null)->modalContent([Text::make()->content(fn (?Model $record): string => 'Foot peek at ['.$record?->getAttribute('name').']')]),
                ]),
        ])];
    }
}

// records() tables and their nested fetchers.
class RmcRecordsSubmenuPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->records([['id' => 1, 'name' => 'Apollo']])->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')
                ->key('rename')
                ->action('/rmc/rename/{key}')
                ->schema([TextInput::make('name')])
                ->modalContent([
                    ActionGroup::make([
                        ActionGroup::make([
                            Action::make('Deep')->key('deep')->action('/rmc/deep')->schema([TextInput::make('note')->default(fn (?array $record): string => 'deep:'.($record['name'] ?? ''))]),
                        ])->label('Sub'),
                    ]),
                ]),
        ])];
    }
}

class RmcRecordsPinnedPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->records([['id' => 1, 'name' => 'Apollo']])->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')
                ->key('rename')
                ->action('/rmc/rename/{key}')
                ->schema([TextInput::make('name')])
                ->modalContent([
                    Action::make('Pinned')->key('pinned')->action('/rmc/pinned')->record(new RmcProject(['name' => 'Pinned']))->mountUsing(rmcMounts('pinned'))->schema([TextInput::make('note')]),
                ]),
        ])];
    }
}

// A formless nested action drawing its own record withholds nothing.
class RmcOwnRecordPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')
                ->key('rename')
                ->action('/rmc/rename/{key}')
                ->schema([TextInput::make('name')])
                ->modalContent([
                    Action::make('About')->key('about')->record(new RmcProject(['name' => 'Fixed']))->modalContent([Text::make()->content(fn (?Model $record): string => 'About '.$record?->getAttribute('name'))]),
                ]),
        ])];
    }
}

// An opener holding a record that is not a row lends it to the mounts inside.
class RmcRecordOpenerPage extends Page
{
    protected function content(): array
    {
        $apollo = RmcProject::query()->where('name', 'Apollo')->first();

        return [
            Action::make('Edit')
                ->key('edit')
                ->action('/rmc/edit')
                ->record($apollo)
                ->schema([TextInput::make('name')])
                ->modalContent([
                    Action::make('Check')->key('check')->action('/rmc/check')->requiresConfirmation()->mountUsing(rmcMounts('check')),
                    Action::make('Look')->key('look')->mountUsing(rmcMounts('look'))->modalContent([Text::make()->content(fn (?Model $record): string => 'Look at ['.$record?->getAttribute('name').']')]),
                ]),
        ];
    }
}

// For a table inside a row modal's content, which asks visibility of its own rows only.
final class RmcTask extends Model
{
    protected $table = 'rmc_tasks';

    public $timestamps = false;

    protected $guarded = [];
}

class RmcInnerTablePage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Open')
                ->key('open')
                ->hiddenForRecord(fn (RmcProject $record): bool => $record->getAttribute('code') === 'secret')
                ->modalContent([
                    Table::make('tasks')->query(RmcTask::query())->columns([TextColumn::make('title')])->recordActions([
                        Action::make('Retitle')->key('retitle')->action('/rmc/retitle/{key}')->schema([TextInput::make('title')->default(fn (?RmcTask $record): ?string => $record?->getAttribute('title'))]),
                    ]),
                ]),
        ])];
    }
}

// An unkeyed content action that fetches its row.
class RmcUnkeyedPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')->key('rename')->action('/rmc/rename/{key}')->schema([TextInput::make('name')])->modalContent([
                Action::make()->label(fn (): string => 'Annotate')->action('/rmc/annotate')->schema([TextInput::make('body')->default(fn (?Model $record): string => 'x')]),
            ]),
        ])];
    }
}

// A column's action is never answered by its page, so the advice says so.
class RmcColumnActionPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RmcProject::query())->columns([
            TextColumn::make('name')->action(Action::make('Inner')->key('inner')->action('/rmc/inner/{key}')->schema([TextInput::make('note')->default(fn (?Model $record): string => 'inner:'.$record?->getAttribute('name'))])),
        ])];
    }
}

// A content mounter reading the row, under a formless row action.
class RmcContentMountPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('View')->key('view')->modalContent([
                Action::make('Peek')->key('peek')->mountUsing(rmcMounts('peek'))->modalContent([Text::make('What the row holds.')]),
            ]),
        ])];
    }
}

// A nested action whose visible() reads its record.
class RmcVisiblePage extends Page
{
    protected function content(): array
    {
        $apollo = RmcProject::query()->where('name', 'Apollo')->first();

        return [
            Action::make('Edit')->key('edit')->action('/rmc/edit')->record($apollo)->schema([TextInput::make('name')])->modalContent([
                Action::make('Seen')->key('seen')->action('/rmc/seen')->requiresConfirmation()->visible(fn (?Model $record): bool => $record !== null)->mountUsing(rmcMounts('seen')),
            ]),
            Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
                Action::make('Rename')->key('rename')->action('/rmc/rename/{key}')->schema([TextInput::make('name')])->modalContent([
                    Action::make('Annotate')->key('annotate')->action('/rmc/annotate')->visible(fn (?Model $record): bool => $record !== null)->schema([
                        TextInput::make('body')->default(fn (?Model $record): string => 'rec:'.($record?->getAttribute('name') ?? 'NULL')),
                    ]),
                ]),
            ]),
        ];
    }
}

class RmcOpenerNonNullablePage extends Page
{
    protected function content(): array
    {
        $apollo = RmcProject::query()->where('name', 'Apollo')->first();

        return [
            Action::make('Edit')->key('edit')->action('/rmc/edit')->record($apollo)->schema([TextInput::make('name')])->extraModalFooterActions([
                Action::make('Check')->key('check')->action('/rmc/check')->requiresConfirmation()->mountUsing(function (RmcProject $record): void {
                    RmcSpy::$mounted[] = 'check:'.$record->getAttribute('name');
                }),
            ]),
        ];
    }
}

class RmcUnkeyedMountPage extends Page
{
    protected function content(): array
    {
        return [
            Action::make('Plan')->key('plan')->action('/rmc/plan')->schema([TextInput::make('title')])->extraModalFooterActions([
                Action::make()->label(fn (): string => 'Share')->action('/rmc/share')->requiresConfirmation()->mountUsing(fn (): null => null),
            ]),
        ];
    }
}

// A table inside a modal no table row opens: its row actions stay reachable though the
// opener's visibility reads a record.
class RmcOpenerInnerTablePage extends Page
{
    protected function content(): array
    {
        return [
            Action::make('Browse')->key('browse')->hiddenForRecord(fn (?RmcProject $record): bool => $record?->getAttribute('code') === 'secret')->modalContent([
                Table::make('tasks')->query(RmcTask::query())->columns([TextColumn::make('title')])->recordActions([
                    Action::make('Retitle')->key('retitle')->action('/rmc/retitle/{key}')->schema([TextInput::make('title')->default(fn (?RmcTask $record): ?string => $record?->getAttribute('title'))]),
                ]),
            ]),
        ];
    }
}

// An opener holding its own record inside a row modal lends that record to what its modal
// draws, as v5's prepareModalAction() hands a nested action its parent's unless it holds
// one, so nothing under it fetches the row.
class RmcPinnedOpenerPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')->key('rename')->action('/rmc/rename/{key}')->schema([TextInput::make('name')])
                ->modalContent([
                    Action::make('Project')->key('project')->record(RmcProject::query()->where('name', 'Pinned')->first())->modalContent([
                        Action::make('Nested')->key('nested')->action('/rmc/nested')->mountUsing(rmcMounts('nested'))->schema([
                            TextInput::make('note')->default(fn (?Model $record): string => 'rec:'.($record?->getAttribute('name') ?? 'NULL')),
                        ]),
                        Section::make('Deeper')->schema([
                            Action::make('Between')->key('between')->modalContent([
                                Action::make('Deep')->key('deep')->mountUsing(rmcMounts('deep'))->modalContent([Text::make()->content(fn (?Model $record): string => 'Deep at ['.$record?->getAttribute('name').']')]),
                            ]),
                        ]),
                        Action::make('Own')->key('own')->action('/rmc/own')->record(RmcProject::query()->where('name', 'Own')->first())->mountUsing(rmcMounts('own'))->schema([TextInput::make('note')]),
                    ]),
                ]),
        ])];
    }
}

// Positive control: an opener holding no record lends the row, so what it draws still names
// the row and fetches it.
class RmcPlainOpenerPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')->key('rename')->action('/rmc/rename/{key}')->schema([TextInput::make('name')])
                ->modalContent([
                    Action::make('Plain')->key('plain')->modalContent([
                        Action::make('Fetches')->key('fetches')->action('/rmc/fetches')->mountUsing(rmcMounts('fetches'))->schema([TextInput::make('note')]),
                    ]),
                ]),
        ])];
    }
}

class RmcRecordsPinnedOpenerPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->records([['id' => 1, 'name' => 'Apollo']])->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')->key('rename')->action('/rmc/rename/{key}')->schema([TextInput::make('name')])
                ->modalContent([
                    Action::make('Project')->key('project')->record(new RmcProject(['name' => 'Pinned']))->modalContent([
                        Action::make('Nested')->key('nested')->action('/rmc/nested')->mountUsing(rmcMounts('nested'))->schema([TextInput::make('note')]),
                    ]),
                ]),
        ])];
    }
}

// An intermediate opener whose visible() reads the record it is lent. It was drawn with the
// row, so what it opens names the row on every round trip and it is asked against that row.
class RmcGatePage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')->key('rename')->action('/rmc/rename/{key}')->schema([TextInput::make('name')])
                ->modalContent([
                    Action::make('Gate')->key('gate')->visible(fn (RmcProject $record): bool => $record->getAttribute('code') !== 'closed')->modalContent([
                        Action::make('Reads')->key('reads')->action('/rmc/reads')->schema([TextInput::make('body')->default(fn (?Model $record): string => 'rec:'.($record?->getAttribute('name') ?? 'NULL'))]),
                        Action::make('Live')->key('live')->action('/rmc/live')->schema([TextInput::make('body')->live()->afterStateUpdated(fn (): null => null)]),
                        Action::make('Mounts')->key('mounts')->mountUsing(rmcMounts('mounts'))->modalContent([Text::make('Nothing from the row.')]),
                    ]),
                ]),
        ])];
    }
}

// The gate is lent the opener's own record, so nothing under it names the row, and the gate
// is asked against that record.
class RmcPinnedGatePage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')->key('rename')->action('/rmc/rename/{key}')->schema([TextInput::make('name')])
                ->modalContent([
                    Action::make('Project')->key('project')->record(RmcProject::query()->where('name', 'Pinned')->first())->modalContent([
                        Action::make('Gate')->key('gate')->visible(fn (RmcProject $record): bool => $record->getAttribute('code') !== 'closed')->modalContent([
                            Action::make('Live')->key('live')->action('/rmc/live')->schema([TextInput::make('body')->live()->afterStateUpdated(fn (): null => null)]),
                        ]),
                    ]),
                ]),
        ])];
    }
}

// A table inside a row modal names the outer row too, so the outer row action's record
// visibility is asked before the inner table's row is answered.
class RmcOuterRowPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Open')
                ->key('open')
                ->hiddenForRecord(fn (RmcProject $record): bool => $record->getAttribute('code') === 'secret')
                ->modalContent([
                    Table::make('tasks')->query(RmcTask::query())->columns([TextColumn::make('title')])->recordActions([
                        Action::make('Retitle')->key('retitle')->action('/rmc/retitle/{key}')->schema([TextInput::make('title')->default(fn (?RmcTask $record): ?string => $record?->getAttribute('title'))]),
                        Action::make('Nudge')->key('nudge')->action('/rmc/nudge/{key}'),
                    ]),
                ]),
        ])];
    }
}

// An outer table whose query leaves a row out, to prove a key naming it is not found through the
// query.
class RmcScopedOuterRowPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RmcProject::query()->where('code', '!=', 'ghost')->orWhereNull('code'))->columns([TextColumn::make('name')])->recordActions([
            Action::make('Open')
                ->key('open')
                ->modalContent([
                    Table::make('tasks')->query(RmcTask::query())->columns([TextColumn::make('title')])->recordActions([
                        Action::make('Retitle')->key('retitle')->action('/rmc/retitle/{key}')->schema([TextInput::make('title')->default(fn (?RmcTask $record): ?string => $record?->getAttribute('title'))]),
                    ]),
                ]),
        ])];
    }
}

// The outer row cannot be found by key in a records() table, so a fetcher of a table in its row
// modal is refused there, as one in the row modal itself is.
class RmcRecordsOuterRowPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->records([['id' => 1, 'name' => 'Apollo']])->columns([TextColumn::make('name')])->recordActions([
            Action::make('Open')->key('open')->modalContent([
                Table::make('tasks')->query(RmcTask::query())->columns([TextColumn::make('title')])->recordActions([
                    Action::make('Retitle')->key('retitle')->action('/rmc/retitle/{key}')->schema([TextInput::make('title')->default(fn (?RmcTask $record): ?string => $record?->getAttribute('title'))]),
                ]),
            ]),
        ])];
    }
}

// A withheld modal still refuses a parent reader in its content as the page loads, as a
// modal drawn whole does, rather than on its first round trip.
function rmcParentReader(): Text
{
    return Text::make()->content(fn (?MountedAction $parentAction): string => 'Parent '.($parentAction?->getKey() ?? 'none'));
}

class RmcWithheldParentReaderPage extends Page
{
    protected function content(): array
    {
        $shape = request()->query('shape');

        return [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
            match ($shape) {
                'form' => Action::make('Rename')->key('rename')->action('/rmc/rename/{key}')->schema([TextInput::make('name')->default(fn (?Model $record): mixed => $record?->getAttribute('name'))])->modalContent([rmcParentReader()]),
                'formless' => Action::make('Rename')->key('rename')->action('/rmc/rename/{key}')->schema([TextInput::make('name')])->modalContent([
                    Action::make('Peek')->key('peek')->mountUsing(fn (?Model $record): null => null)->modalContent([rmcParentReader()]),
                ]),
                'confirm' => Action::make('Rename')->key('rename')->action('/rmc/rename/{key}')->schema([TextInput::make('name')])->modalContent([
                    Action::make('Archive')->key('archive')->action('/rmc/archive')->requiresConfirmation()->mountUsing(fn (?Model $record): null => null)->modalContent([rmcParentReader()]),
                ]),
                // The positive control: the same reader in a modal drawn whole was always refused.
                default => Action::make('Rename')->key('rename')->action('/rmc/rename/{key}')->schema([TextInput::make('name')])->modalContent([rmcParentReader()]),
            },
        ])];
    }
}

// An action whose own visible() reads the lent row; a nested action's record visibility,
// which the drawing never asks; tables two deep under an outer row action hidden for every
// row.
class RmcReviewPage extends Page
{
    protected function shape(): string
    {
        return 'two-deep';
    }

    protected function content(): array
    {
        return match ($this->shape()) {
            'own-visible' => [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
                Action::make('Rename')->key('rename')->action('/rmc/rename/{key}')->schema([TextInput::make('name')])->modalContent([
                    Action::make('Self')->key('self')->action('/rmc/self')->visible(fn (RmcProject $record): bool => $record->getAttribute('code') !== 'closed')->schema([TextInput::make('body')->live()->afterStateUpdated(fn (): null => null)]),
                ]),
            ])],
            'nested-hidden-for-record' => [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
                Action::make('Rename')->key('rename')->action('/rmc/rename/{key}')->schema([TextInput::make('name')->default(fn (?Model $record): mixed => $record?->getAttribute('name'))])->modalContent([
                    Action::make('Inspect')->key('inspect')->action('/rmc/inspect')->schema([TextInput::make('note')->default(fn (?Model $record): string => 'rec:'.$record?->getAttribute('name'))]),
                ]),
            ])],
            default => [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
                ($this->shape() === 'two-deep' ? Action::make('Open')->key('open')->hiddenForRecord(fn (): bool => true) : Action::make('Open')->key('open'))->modalContent([
                    Table::make('tasks')->queryStringIdentifier('tasks')->query(RmcTask::query())->columns([TextColumn::make('title')])->recordActions([
                        Action::make('Peek')->key('peek')->modalContent([
                            Table::make('subtasks')->queryStringIdentifier('subtasks')->query(RmcTask::query())->columns([TextColumn::make('title')])->recordActions([
                                Action::make('Retitle')->key('retitle')->action('/rmc/retitle/{key}')->schema([TextInput::make('title')->default(fn (?RmcTask $record): ?string => $record?->getAttribute('title'))]),
                            ]),
                        ]),
                    ]),
                ]),
            ])],
        };
    }
}

class RmcReviewOwnVisiblePage extends RmcReviewPage
{
    protected function shape(): string
    {
        return 'own-visible';
    }
}

class RmcReviewNestedHiddenPage extends RmcReviewPage
{
    protected function shape(): string
    {
        return 'nested-hidden-for-record';
    }
}

class RmcReviewTwoDeepPlainPage extends RmcReviewPage
{
    protected function shape(): string
    {
        return 'two-deep-plain';
    }
}

// A table's header or toolbar action is not a row action, so nothing under it is lent a row
// to be asked against. A row group's other member asking its record visibility says nothing
// about the row action on the chain.
class RmcToolbarNestedPage extends Page
{
    protected function content(): array
    {
        $nested = fn (string $key): Action => Action::make('New')->key($key)->action('/rmc/new')->schema([TextInput::make('name')])->modalContent([
            Action::make('Sub')->key('sub-'.$key)->action('/rmc/sub')->visible(fn (?Model $record): bool => $record === null)->schema([TextInput::make('body')->live()->afterStateUpdated(fn (): null => null)]),
        ]);

        return [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->headerActions([$nested('header')])->toolbarActions([$nested('toolbar')])];
    }
}

class RmcTwoDeepGroupPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([
            ActionGroup::make([
                Action::make('Open')->key('open')->modalContent([
                    Table::make('tasks')->queryStringIdentifier('tasks')->query(RmcTask::query())->columns([TextColumn::make('title')])->recordActions([
                        Action::make('Peek')->key('peek')->modalContent([
                            Table::make('subtasks')->queryStringIdentifier('subtasks')->query(RmcTask::query())->columns([TextColumn::make('title')])->recordActions([
                                Action::make('Retitle')->key('retitle')->action('/rmc/retitle/{key}')->schema([TextInput::make('title')->default(fn (?RmcTask $record): ?string => $record?->getAttribute('title'))]),
                            ]),
                        ]),
                    ]),
                ]),
                Action::make('Delete')->key('delete')->action('/rmc/delete/{key}')->requiresConfirmation()->hiddenForRecord(fn (): bool => false),
            ])->key('row-group'),
        ])];
    }
}

// A table inside a row's modal under something asked its visibility of the outer row. Its
// row actions that re-evaluate name their row, so the outer row can be lent.
class RmcOuterReaderPage extends Page
{
    protected function shape(): string
    {
        return 'section';
    }

    protected function content(): array
    {
        $live = fn (string $key): Action => Action::make(ucfirst($key))->key($key)->action('/rmc/'.$key)->schema([TextInput::make('body')->live()->afterStateUpdated(fn (): null => null)]);
        $gate = fn (RmcProject $record): bool => $record->getAttribute('code') !== 'closed';
        $tasks = fn (): Table => Table::make('tasks')->queryStringIdentifier('tasks')->query(RmcTask::query())->columns([TextColumn::make('title')]);
        $open = fn (array $content): Action => Action::make('Open')->key('open')->action('/rmc/open/{key}')->schema([TextInput::make('name')])->modalContent($content);
        $projects = fn (Action $open): Table => Table::make('projects')->query(RmcProject::query())->columns([TextColumn::make('name')])->recordActions([$open]);

        return match ($this->shape()) {
            'opener' => [$projects($open([Action::make('Mid')->key('mid')->visible($gate)->modalContent([$tasks()->recordActions([$live('live')])])]))],
            'pinned', 'pinned-closed' => [$projects($open([Section::make('Tasks')->visible($gate)->schema([$tasks()->recordActions([$live('live')])])])->record(RmcProject::query()->where('name', $this->shape() === 'pinned' ? 'Pinned' : 'Closed')->firstOrFail()))],
            'bare' => [$projects($open([$tasks()->recordActions([$live('live')])]))],
            // Two row modals deep the page cannot lend a row further out than one, and a
            // records() table cannot find its row, so neither names the outer row.
            'middle', 'middle-hidden', 'middle-nested' => (function () use ($open, $projects, $tasks, $live): array {
                $subtasks = Section::make('Subtasks')->visible(fn (?RmcTask $record): bool => $record?->getAttribute('title') !== 'Done')->schema([
                    Table::make('subtasks')->queryStringIdentifier('subtasks')->query(RmcTask::query())->columns([TextColumn::make('title')])->recordActions([$live('deep')]),
                ]);
                $content = $this->shape() === 'middle-nested' ? [Action::make('More')->key('more')->modalContent([$subtasks])] : [$subtasks];

                return [$projects(($this->shape() === 'middle' ? $open([]) : $open([])->hiddenForRecord(fn (): bool => false))->modalContent([$tasks()->recordActions([$live('ob')->modalContent($content)])]))];
            })(),
            'records', 'records-typed' => [$projects($open([Section::make('Tasks')->visible($this->shape() === 'records' ? fn (?RmcProject $record): bool => $record?->getAttribute('code') !== 'closed' : $gate)->schema([
                Table::make('tasks')->records([['id' => 1, 'title' => 'Brief']])->columns([TextColumn::make('title')])->recordActions([$live('live')]),
            ])]))],
            'pushed' => (function () use ($tasks, $open, $projects, $gate, $live): array {
                $inner = $tasks();
                $page = [$projects($open([Section::make('Tasks')->visible($gate)->schema([$inner])]))];
                $inner->pushRecordActions([$live('live')]);

                return $page;
            })(),
            'header' => [$projects($open([Section::make('Tasks')->visible(fn (?RmcProject $record): bool => $record?->getAttribute('code') !== 'closed')->schema([
                $tasks()->headerActions([$live('head')])->toolbarActions([$live('tool')])->emptyStateActions([$live('empty')]),
            ])]))],
            default => [$projects($open([Section::make('Tasks')->visible($gate)->schema([$tasks()->recordActions([
                $live('live')->modalContent([$live('sub')]),
                $live('held')->record(new RmcTask(['title' => 'Held'])),
                Action::make('Plain')->action('/rmc/plain/{key}')->schema([TextInput::make('body')]),
                Action::make('Kept')->key('kept')->action('/rmc/kept/{key}')->schema([TextInput::make('body')]),
            ])])]))],
        };
    }
}

class RmcOuterReaderOpenerPage extends RmcOuterReaderPage
{
    protected function shape(): string
    {
        return 'opener';
    }
}

class RmcOuterReaderPinnedPage extends RmcOuterReaderPage
{
    protected function shape(): string
    {
        return 'pinned';
    }
}

class RmcOuterReaderPinnedClosedPage extends RmcOuterReaderPage
{
    protected function shape(): string
    {
        return 'pinned-closed';
    }
}

class RmcOuterReaderBarePage extends RmcOuterReaderPage
{
    protected function shape(): string
    {
        return 'bare';
    }
}

class RmcOuterReaderPushedPage extends RmcOuterReaderPage
{
    protected function shape(): string
    {
        return 'pushed';
    }
}

class RmcOuterReaderMiddlePage extends RmcOuterReaderPage
{
    protected function shape(): string
    {
        return 'middle';
    }
}

class RmcOuterReaderMiddleHiddenPage extends RmcOuterReaderPage
{
    protected function shape(): string
    {
        return 'middle-hidden';
    }
}

class RmcOuterReaderRecordsPage extends RmcOuterReaderPage
{
    protected function shape(): string
    {
        return 'records';
    }
}

class RmcOuterReaderRecordsTypedPage extends RmcOuterReaderPage
{
    protected function shape(): string
    {
        return 'records-typed';
    }
}

class RmcOuterReaderMiddleNestedPage extends RmcOuterReaderPage
{
    protected function shape(): string
    {
        return 'middle-nested';
    }
}

class RmcOuterReaderHeaderPage extends RmcOuterReaderPage
{
    protected function shape(): string
    {
        return 'header';
    }
}

/**
 * @param  array<mixed>  $tree
 * @return array<string, mixed>|null
 */
function rmcFindType(array $tree, string $type): ?array
{
    if (($tree['type'] ?? null) === $type) {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = rmcFindType($value, $type)) !== null) {
            return $found;
        }
    }

    return null;
}

/** @return array<string, mixed> */
function rmcEnvelope(mixed $test, string $uri): array
{
    return $test->get($uri, ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');
}

/**
 * @param  array<string, mixed>  $payload
 * @return array<string, mixed>|null
 */
function rmcScope(mixed $test, string $uri, array $payload): ?array
{
    return $test->post($uri.'/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => $payload], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);
}

/** @return array<string, mixed> */
function rmcMountPass(string $action, Model $row, array $state = []): array
{
    return ['state' => $state, 'updated' => null, 'action' => $action, Page::REACTIVE_RECORD_KEY => (string) $row->getKey(), Page::REACTIVE_OPENING_KEY => array_keys($state), Page::REACTIVE_MOUNTING_KEY => true];
}

/**
 * @param  array<mixed>  $tree
 * @return array<string, mixed>|null
 */
function rmcFind(array $tree, string $key): ?array
{
    if (($tree['key'] ?? null) === $key) {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = rmcFind($value, $key)) !== null) {
            return $found;
        }
    }

    return null;
}

beforeEach(function (): void {
    RmcSpy::$mounted = [];
    Schema::create('rmc_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('code')->nullable();
    });
    Page::route('rmc', RmcPage::class);
    Page::route('rmc-foot-peek', RmcFootPeekPage::class);
    Page::route('rmc-glance', RmcGlancePage::class);
    Page::route('rmc-annotate', RmcAnnotatePage::class);
    Page::route('rmc-pinned', RmcPinnedPage::class);
    Page::route('rmc-lent', RmcLentPage::class);
    Page::route('rmc-peek-mount', RmcPeekMountPage::class);
    Page::route('rmc-records-submenu', RmcRecordsSubmenuPage::class);
    Page::route('rmc-records-pinned', RmcRecordsPinnedPage::class);
    Page::route('rmc-own-record', RmcOwnRecordPage::class);
    Page::route('rmc-record-opener', RmcRecordOpenerPage::class);
    Page::route('rmc-inner-table', RmcInnerTablePage::class);
    Page::route('rmc-unkeyed', RmcUnkeyedPage::class);
    Page::route('rmc-column-action', RmcColumnActionPage::class);
    Page::route('rmc-content-mount', RmcContentMountPage::class);
    Page::route('rmc-visible', RmcVisiblePage::class);
    Page::route('rmc-opener-non-nullable', RmcOpenerNonNullablePage::class);
    Page::route('rmc-unkeyed-mount', RmcUnkeyedMountPage::class);
    Page::route('rmc-opener-inner-table', RmcOpenerInnerTablePage::class);
    Page::route('rmc-strict-mount', RmcStrictMountPage::class);
    Schema::create('rmc_tasks', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
    });
    Page::route('rmc-records', RmcRecordsPage::class);
    Page::route('rmc-pinned-opener', RmcPinnedOpenerPage::class);
    Page::route('rmc-plain-opener', RmcPlainOpenerPage::class);
    Page::route('rmc-records-pinned-opener', RmcRecordsPinnedOpenerPage::class);
    Page::route('rmc-gate', RmcGatePage::class);
    Page::route('rmc-pinned-gate', RmcPinnedGatePage::class);
    Page::route('rmc-outer-row', RmcOuterRowPage::class);
    Page::route('rmc-scoped-outer-row', RmcScopedOuterRowPage::class);
    Page::route('rmc-records-outer-row', RmcRecordsOuterRowPage::class);
    Page::route('rmc-withheld-parent-reader', RmcWithheldParentReaderPage::class);
    Page::route('rmc-review', RmcReviewPage::class);
    Page::route('rmc-review-own-visible', RmcReviewOwnVisiblePage::class);
    Page::route('rmc-review-nested-hidden', RmcReviewNestedHiddenPage::class);
    Page::route('rmc-review-two-deep-plain', RmcReviewTwoDeepPlainPage::class);
    Page::route('rmc-toolbar-nested', RmcToolbarNestedPage::class);
    Page::route('rmc-two-deep-group', RmcTwoDeepGroupPage::class);
    Page::route('rmc-outer-reader', RmcOuterReaderPage::class);
    Page::route('rmc-outer-reader-opener', RmcOuterReaderOpenerPage::class);
    Page::route('rmc-outer-reader-pinned', RmcOuterReaderPinnedPage::class);
    Page::route('rmc-outer-reader-pinned-closed', RmcOuterReaderPinnedClosedPage::class);
    Page::route('rmc-outer-reader-bare', RmcOuterReaderBarePage::class);
    Page::route('rmc-outer-reader-pushed', RmcOuterReaderPushedPage::class);
    Page::route('rmc-outer-reader-header', RmcOuterReaderHeaderPage::class);
    Page::route('rmc-outer-reader-middle', RmcOuterReaderMiddlePage::class);
    Page::route('rmc-outer-reader-middle-hidden', RmcOuterReaderMiddleHiddenPage::class);
    Page::route('rmc-outer-reader-middle-nested', RmcOuterReaderMiddleNestedPage::class);
    Page::route('rmc-outer-reader-records', RmcOuterReaderRecordsPage::class);
    Page::route('rmc-outer-reader-records-typed', RmcOuterReaderRecordsTypedPage::class);
});

afterEach(function (): void {
    Schema::dropIfExists('rmc_projects');
    Schema::dropIfExists('rmc_tasks');
});

it('has every action in a row modal\'s content name its row, directly, in a layout and in a group', function (): void {
    RmcProject::create(['name' => 'Apollo']);

    $rename = rmcFind(rmcEnvelope($this, '/rmc?plain=1'), 'rename');

    // The row modal itself draws nothing from the record, so it is drawn whole.
    expect($rename['props'])->not->toHaveKey('record');

    foreach (['inspect', 'deep', 'grouped', 'archive'] as $key) {
        expect(rmcFind($rename, $key)['props']['record'] ?? null)->toBe('{key}', $key)
            ->and(rmcFind($rename, $key)['props']['opensAfterMount'] ?? null)->toBeTrue();
    }
});

it('hands a content action\'s mountUsing() the row\'s record on a mount pass naming it', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);

    foreach (['inspect' => ['note' => ''], 'deep' => ['note' => ''], 'grouped' => ['note' => ''], 'archive' => []] as $key => $state) {
        rmcScope($this, '/rmc', rmcMountPass($key, $apollo, $state));
    }

    expect(RmcSpy::$mounted)->toBe(['inspect:Apollo', 'deep:Apollo', 'grouped:Apollo', 'archive:Apollo']);
});

// Withholding reads the action's OWN record: the record its row modal lends draws it, but its own
// round trips still have to name the row, which only the placeholder on its node can carry.
it('still has a content action name its row inside the row modal\'s own answer, lent record and all', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);

    $scope = rmcScope($this, '/rmc-lent', ['state' => ['name' => ''], 'updated' => null, 'action' => 'rename', Page::REACTIVE_RECORD_KEY => (string) $apollo->getKey()]);
    $inspect = rmcFind($scope, 'inspect');

    expect($scope['children'][0]['props']['default'])->toBe('Apollo')
        ->and($inspect['props']['record'] ?? null)->toBe('{key}')
        ->and($inspect['props']['opensAfterMount'] ?? null)->toBeTrue()
        ->and($inspect)->not->toHaveKey('children');
});

it('runs no content action\'s mountUsing() for a row whose modal around it is hidden for that record', function (): void {
    $secret = RmcProject::create(['name' => 'Secret', 'code' => 'secret']);

    expect(rmcScope($this, '/rmc', rmcMountPass('inspect', $secret, ['note' => ''])))->toBeNull()
        ->and(RmcSpy::$mounted)->toBe([]);
});

it('opens a row modal whose footer holds a formless action drawing the lent record', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);

    $scope = rmcScope($this, '/rmc-foot-peek', ['state' => [], 'updated' => null, 'action' => 'rename', Page::REACTIVE_RECORD_KEY => (string) $apollo->getKey()]);

    expect($scope)->not->toBeNull()
        ->and(json_encode($scope))->toContain('Foot peek at Apollo');
});

it('withholds a row modal whose only record reader is a formless action in its content, and lends it the row', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);

    $tag = rmcFind(rmcEnvelope($this, '/rmc-glance'), 'tag');

    expect($tag['props']['record'] ?? null)->toBe('{key}')
        ->and($tag)->not->toHaveKey('slots');

    $scope = rmcScope($this, '/rmc-glance', ['state' => ['label' => ''], 'updated' => null, 'action' => 'tag', Page::REACTIVE_RECORD_KEY => (string) $apollo->getKey()]);

    expect(json_encode($scope))->toContain('Glance at [Apollo]');
});

it('withholds a content action whose form reads the record until it names its row, and draws it against that row', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);

    $annotate = rmcFind(rmcEnvelope($this, '/rmc-annotate'), 'annotate');

    expect($annotate['props']['record'] ?? null)->toBe('{key}')
        ->and($annotate)->not->toHaveKey('children');

    $scope = rmcScope($this, '/rmc-annotate', ['state' => ['body' => ''], 'updated' => null, 'action' => 'annotate', Page::REACTIVE_RECORD_KEY => (string) $apollo->getKey()]);

    expect($scope['children'][0]['props']['default'])->toBe('rec:Apollo');
});

it('keeps a nested action\'s own record over the row, as v5 does', function (): void {
    RmcProject::create(['name' => 'Apollo']);
    RmcProject::create(['name' => 'Pinned']);

    $scope = rmcScope($this, '/rmc-pinned', ['state' => ['note' => ''], 'updated' => null, 'action' => 'pinned', Page::REACTIVE_OPENING_KEY => ['note'], Page::REACTIVE_MOUNTING_KEY => true]);

    expect($scope)->not->toBeNull()
        ->and(RmcSpy::$mounted)->toBe(['pinned:Pinned']);
});

it('mounts a nested action fetching its row in a records() table with the array row, as v5 finds it by key', function (): void {
    expect(rmcFind(rmcEnvelope($this, '/rmc-records'), 'inspect')['props']['record'] ?? null)->toBe('{key}')
        ->and(rmcScope($this, '/rmc-records', ['state' => ['note' => ''], 'updated' => null, 'action' => 'inspect', Page::REACTIVE_RECORD_KEY => '0', Page::REACTIVE_OPENING_KEY => ['note'], Page::REACTIVE_MOUNTING_KEY => true]))->not->toBeNull()
        ->and(RmcSpy::$mounted)->toBe(['inspect:Apollo'])
        ->and(rmcScope($this, '/rmc-records', ['state' => ['note' => ''], 'updated' => null, 'action' => 'inspect', Page::REACTIVE_RECORD_KEY => '9', Page::REACTIVE_OPENING_KEY => ['note'], Page::REACTIVE_MOUNTING_KEY => true]))->toBeNull();
});

it('validates a content link\'s placeholders by its opener\'s rules, as a footer link\'s are', function (): void {
    $toolbar = fn () => Table::make('t')->records([])->columns([TextColumn::make('name')])->toolbarActions([
        Action::make('Help')->modalContent([Action::make('Docs')->url('/docs/{key}')]),
    ]);
    $row = fn () => Table::make('t')->records([])->columns([TextColumn::make('name')])->recordActions([
        Action::make('Help')->modalContent([Action::make('Docs')->url('/docs/{slug}')]),
    ]);
    $rowKey = Table::make('t')->records([])->columns([TextColumn::make('name')])->recordActions([
        Action::make('Help')->modalContent([Action::make('Docs')->url('/docs/{key}')]),
    ]);

    expect($toolbar)->toThrow(InvalidArgumentException::class, '{key}')
        ->and($row)->toThrow(InvalidArgumentException::class, '{slug}')
        ->and($rowKey)->toBeInstanceOf(Table::class);
});

// A formless content modal arrives as a record and no fields, which a withheld form's shape
// also is; `formless` on the wire says which, so it names its row on its mount pass and is
// answered drawn against that row, in the content and in the footer.
it('names its row from a formless content modal in a row modal, and says it has no form', function (): void {
    RmcProject::create(['name' => 'Apollo']);

    $envelope = rmcEnvelope($this, '/rmc-peek-mount');
    $rename = rmcFind($envelope, 'rename');

    foreach (['peek', 'foot-peek'] as $key) {
        expect(rmcFind($envelope, $key)['props'] ?? [])->toMatchArray(['opensAfterMount' => true, 'record' => '{key}', 'formless' => true]);
    }

    // The positive controls: a withheld form names its row too and carries no such bit, and neither
    // does a confirmation naming its row, which says what it is by `confirm`.
    $archive = rmcFind(rmcEnvelope($this, '/rmc?plain=1'), 'archive');

    expect(rmcFind(rmcEnvelope($this, '/rmc-content-mount'), 'peek')['props'] ?? [])->toMatchArray(['record' => '{key}', 'formless' => true])
        ->and($rename['props'])->not->toHaveKey('formless')
        ->and($archive['props'] ?? [])->toMatchArray(['confirm' => true, 'record' => '{key}'])
        ->and($archive['props'] ?? [])->not->toHaveKey('formless');
});

it('answers a formless content modal\'s mount pass drawn against the row it names', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);

    $peek = rmcScope($this, '/rmc-peek-mount', rmcMountPass('peek', $apollo));
    $foot = rmcScope($this, '/rmc-peek-mount', rmcMountPass('foot-peek', $apollo));
    rmcScope($this, '/rmc-content-mount', rmcMountPass('peek', $apollo));

    expect(json_encode($peek))->toContain('Peek at [Apollo]')
        ->and(json_encode($foot))->toContain('Foot peek at [Apollo]')
        ->and(RmcSpy::$mounted)->toBe(['peek:Apollo']);
});

it('withholds what a formless mounter naming its row draws, so the page never draws it with no record', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);
    $this->withoutExceptionHandling();

    $envelope = rmcEnvelope($this, '/rmc-strict-mount');
    $strict = rmcFind($envelope, 'strict');
    $outer = rmcFind($envelope, 'outer');

    expect($strict['props'] ?? [])->toMatchArray(['record' => '{key}', 'formless' => true, 'opensAfterMount' => true])
        ->and($strict)->not->toHaveKey('slots')
        ->and($outer)->not->toHaveKey('slots')
        ->and(rmcFind($envelope, 'confirm-strict'))->not->toHaveKey('slots')
        ->and(rmcFind($envelope, 'confirm-strict')['props'] ?? [])->toMatchArray(['confirm' => true, 'record' => '{key}', 'opensAfterMount' => true])
        ->and(rmcFind($envelope, 'confirm-strict')['props'] ?? [])->not->toHaveKey('formless')
        ->and(json_encode(rmcScope($this, '/rmc-strict-mount', rmcMountPass('strict', $apollo))))->toContain('Strict at [Apollo]')
        // A formless action drawing the lent record inside it is drawn on the mounter's own answer.
        ->and(json_encode(rmcScope($this, '/rmc-strict-mount', rmcMountPass('outer', $apollo))))->toContain('Lent at [Apollo]');
});

it('keeps a withheld form free of the formless bit, all its fields hidden for the row or not', function (): void {
    RmcProject::create(['name' => 'Apollo']);

    $rename = rmcFind(rmcEnvelope($this, '/rmc-foot-peek'), 'rename');

    expect($rename['props'])->toHaveKey('record')
        ->and($rename['props'])->not->toHaveKey('formless');
});

it('answers a row fetcher in a submenu of a records() table\'s row modal with the array row', function (): void {
    expect(rmcScope($this, '/rmc-records-submenu', ['state' => [], 'updated' => null, 'action' => 'deep', Page::REACTIVE_RECORD_KEY => '0'])['children'][0]['props']['default'] ?? null)->toBe('deep:Apollo');
});

it('leaves a nested action with its own record alone in a records() table, since it fetches nothing', function (): void {
    $this->get('/rmc-records-pinned', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk();
});

it('withholds no row modal for a formless nested action drawing its own record', function (): void {
    RmcProject::create(['name' => 'Apollo']);

    $rename = rmcFind(rmcEnvelope($this, '/rmc-own-record'), 'rename');

    expect($rename['props'])->not->toHaveKey('record')
        ->and(json_encode($rename))->toContain('About Fixed');
});

it('hands the mounts inside an opener holding a record that record, as v5 hands a nested action its parent\'s', function (): void {
    RmcProject::create(['name' => 'Apollo']);

    rmcScope($this, '/rmc-record-opener', ['state' => [], 'updated' => null, 'action' => 'check', Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true]);
    $look = rmcScope($this, '/rmc-record-opener', ['state' => [], 'updated' => null, 'action' => 'look', Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true]);

    expect(RmcSpy::$mounted)->toBe(['check:Apollo', 'look:Apollo'])
        ->and(json_encode($look))->toContain('Look at [Apollo]');
});

// Allowed, not refused: refusing this construct took whole pages down, so the refusal was
// reverted rather than patched.
it('asks a table inside a row modal about its own row, not the outer row action about it', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);
    $task = RmcTask::create(['title' => 'Brief']);

    // The outer row is named too, and asked of the outer row action.
    $scope = rmcScope($this, '/rmc-inner-table', ['state' => ['title' => ''], 'updated' => null, 'action' => 'retitle', Page::REACTIVE_RECORD_KEY => (string) $task->getKey(), Page::REACTIVE_OUTER_RECORDS_KEY => [(string) $apollo->getKey()]]);

    expect($scope['children'][0]['props']['default'] ?? null)->toBe('Brief');
});

it('asks an unkeyed row fetcher for a key in the words of its record, not of state', function (): void {
    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/rmc-unkeyed', ['X-Inertia' => 'true']))->toThrow(LogicException::class, 'fetches its row\'s record');
});

it('points a column\'s record-reading action at recordActions() and prefill(), since its page never answers it', function (): void {
    RmcProject::create(['name' => 'Apollo']);
    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/rmc-column-action', ['X-Inertia' => 'true']))->toThrow(LogicException::class, 'keep the table out of a column\'s or an entry\'s action modal');
});

it('asks a nested action\'s own visibility once its record is bound, from its opener or its row', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);

    $seen = rmcScope($this, '/rmc-visible', ['state' => [], 'updated' => null, 'action' => 'seen', Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true]);
    $annotate = rmcScope($this, '/rmc-visible', ['state' => ['body' => ''], 'updated' => null, 'action' => 'annotate', Page::REACTIVE_RECORD_KEY => (string) $apollo->getKey()]);

    expect($seen)->not->toBeNull()
        ->and(RmcSpy::$mounted)->toBe(['seen:Apollo'])
        ->and($annotate['children'][0]['props']['default'] ?? null)->toBe('rec:Apollo');
});

it('takes a non-nullable $record in a mount under an opener that holds one', function (): void {
    RmcProject::create(['name' => 'Apollo']);

    rmcScope($this, '/rmc-opener-non-nullable', ['state' => [], 'updated' => null, 'action' => 'check', Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true]);

    expect(RmcSpy::$mounted)->toBe(['check:Apollo']);
});

it('asks an unkeyed mounter for a key in the words of its mount, not of state', function (): void {
    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/rmc-unkeyed-mount', ['X-Inertia' => 'true']))->toThrow(LogicException::class, 'runs mountUsing() on a mount pass');
});

it('lets a formless row action hold a content mounter without counting what the mounter draws', function (): void {
    RmcProject::create(['name' => 'Apollo']);

    // The row action is not withheld for its mounter's reader; the mounter names the row itself.
    $view = rmcFind(rmcEnvelope($this, '/rmc-content-mount'), 'view');

    expect($view['props'])->not->toHaveKey('record')
        ->and(rmcFind($view, 'peek')['props'] ?? [])->toMatchArray(['record' => '{key}', 'formless' => true]);
});

it('asks a table\'s own row visibility of its own row actions only, not of the opener around the table', function (): void {
    $task = RmcTask::create(['title' => 'Brief']);

    $scope = rmcScope($this, '/rmc-opener-inner-table', ['state' => ['title' => ''], 'updated' => null, 'action' => 'retitle', Page::REACTIVE_RECORD_KEY => (string) $task->getKey()]);

    expect($scope['children'][0]['props']['default'] ?? null)->toBe('Brief');
});

it('hands what an opener holding its own record draws in a row modal that record, and names no row', function (): void {
    RmcProject::create(['name' => 'Apollo']);
    RmcProject::create(['name' => 'Pinned']);
    RmcProject::create(['name' => 'Own']);
    $this->withoutExceptionHandling();

    $envelope = rmcEnvelope($this, '/rmc-pinned-opener');

    foreach (['nested', 'deep', 'own'] as $key) {
        expect(rmcFind($envelope, $key)['props'] ?? [])->not->toHaveKey('record', $key);
    }

    expect(rmcFind($envelope, 'nested')['children'][0]['props']['default'] ?? null)->toBe('rec:Pinned')
        ->and(json_encode(rmcFind($envelope, 'deep')))->toContain('Deep at [Pinned]');
});

it('mounts what an opener holding its own record draws against that record, the row named or not', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);
    RmcProject::create(['name' => 'Pinned']);
    RmcProject::create(['name' => 'Own']);

    $unnamed = fn (string $key, array $state = []): array => ['state' => $state, 'updated' => null, 'action' => $key, Page::REACTIVE_OPENING_KEY => array_keys($state), Page::REACTIVE_MOUNTING_KEY => true];

    rmcScope($this, '/rmc-pinned-opener', $unnamed('nested', ['note' => '']));
    $deep = rmcScope($this, '/rmc-pinned-opener', $unnamed('deep'));
    rmcScope($this, '/rmc-pinned-opener', $unnamed('own', ['note' => '']));
    // A payload naming a row, as an older client or a forger would send, changes nothing.
    rmcScope($this, '/rmc-pinned-opener', rmcMountPass('nested', $apollo, ['note' => '']));

    expect(RmcSpy::$mounted)->toBe(['nested:Pinned', 'deep:Pinned', 'own:Own', 'nested:Pinned'])
        ->and(json_encode($deep))->toContain('Deep at [Pinned]');
});

it('still has what an opener holding no record draws name the row and fetch it', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);

    expect(rmcFind(rmcEnvelope($this, '/rmc-plain-opener'), 'fetches')['props']['record'] ?? null)->toBe('{key}');

    rmcScope($this, '/rmc-plain-opener', rmcMountPass('fetches', $apollo, ['note' => '']));

    expect(RmcSpy::$mounted)->toBe(['fetches:Apollo']);
});

it('leaves what an opener holding its own record draws alone in a records() table, since it fetches nothing', function (): void {
    $this->get('/rmc-records-pinned-opener', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk();
});

it('has what an intermediate opener reading its lent record opens name the row, whatever it reads itself', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);

    $rename = rmcScope($this, '/rmc-gate', ['state' => ['name' => ''], 'updated' => null, 'action' => 'rename', Page::REACTIVE_RECORD_KEY => (string) $apollo->getKey()]);

    foreach (['reads', 'live', 'mounts'] as $key) {
        expect(rmcFind($rename, $key)['props']['record'] ?? null)->toBe('{key}', $key);
    }

    expect(rmcFind($rename, 'mounts')['props'] ?? [])->toMatchArray(['formless' => true, 'opensAfterMount' => true]);
});

it('asks an intermediate opener\'s visible() against the row it was drawn with on every round trip under it', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);

    $reads = rmcScope($this, '/rmc-gate', ['state' => ['body' => ''], 'updated' => null, 'action' => 'reads', Page::REACTIVE_RECORD_KEY => (string) $apollo->getKey()]);
    $live = rmcScope($this, '/rmc-gate', ['state' => ['body' => 'x'], 'updated' => 'body', 'action' => 'live', Page::REACTIVE_RECORD_KEY => (string) $apollo->getKey()]);
    $mounts = rmcScope($this, '/rmc-gate', rmcMountPass('mounts', $apollo));

    expect($reads['children'][0]['props']['default'] ?? null)->toBe('rec:Apollo')
        ->and($live['key'] ?? null)->toBe('live')
        ->and($mounts['key'] ?? null)->toBe('mounts')
        ->and(RmcSpy::$mounted)->toBe(['mounts:Apollo']);
});

it('answers nothing under an intermediate opener its row hid, as the drawing hid it', function (): void {
    $closed = RmcProject::create(['name' => 'Closed', 'code' => 'closed']);

    expect(rmcScope($this, '/rmc-gate', ['state' => ['body' => ''], 'updated' => null, 'action' => 'reads', Page::REACTIVE_RECORD_KEY => (string) $closed->getKey()]))->toBeNull()
        ->and(rmcScope($this, '/rmc-gate', ['state' => ['body' => 'x'], 'updated' => 'body', 'action' => 'live', Page::REACTIVE_RECORD_KEY => (string) $closed->getKey()]))->toBeNull()
        ->and(rmcScope($this, '/rmc-gate', rmcMountPass('mounts', $closed)))->toBeNull()
        ->and(RmcSpy::$mounted)->toBe([]);
});

it('answers nothing under an intermediate opener reading the row when the round trip names none', function (): void {
    RmcProject::create(['name' => 'Apollo']);

    expect(rmcScope($this, '/rmc-gate', ['state' => ['body' => 'x'], 'updated' => 'body', 'action' => 'live']))->toBeNull();
});

it('asks an intermediate opener under an opener holding its own record against that record, naming no row', function (): void {
    RmcProject::create(['name' => 'Apollo']);
    RmcProject::create(['name' => 'Pinned']);

    $envelope = rmcEnvelope($this, '/rmc-pinned-gate');

    expect(rmcFind($envelope, 'live')['props'] ?? [])->not->toHaveKey('record')
        ->and(rmcScope($this, '/rmc-pinned-gate', ['state' => ['body' => 'x'], 'updated' => 'body', 'action' => 'live'])['key'] ?? null)->toBe('live');
});

it('answers nothing under an intermediate opener its opener\'s own record hides', function (): void {
    RmcProject::create(['name' => 'Apollo']);
    RmcProject::create(['name' => 'Pinned', 'code' => 'closed']);

    expect(rmcFind(rmcEnvelope($this, '/rmc-pinned-gate'), 'live'))->toBeNull()
        ->and(rmcScope($this, '/rmc-pinned-gate', ['state' => ['body' => 'x'], 'updated' => 'body', 'action' => 'live']))->toBeNull();
});

it('has a table inside a row modal name the outer row, and a table outside one name none', function (): void {
    RmcProject::create(['name' => 'Apollo']);

    $inner = rmcFindType(rmcFind(rmcEnvelope($this, '/rmc-outer-row'), 'open') ?? [], 'table');

    expect($inner['props']['record'] ?? null)->toBe('{key}')
        ->and(rmcFindType(rmcFind(rmcEnvelope($this, '/rmc-opener-inner-table'), 'browse') ?? [], 'table')['props'] ?? [])->not->toHaveKey('record');
});

it('answers a fetcher of a table inside a row modal only for an outer row its row action is visible for', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);
    $secret = RmcProject::create(['name' => 'Secret', 'code' => 'secret']);
    $task = RmcTask::create(['title' => 'Brief']);

    $payload = fn (?string $outer): array => ['state' => ['title' => ''], 'updated' => null, 'action' => 'retitle', Page::REACTIVE_RECORD_KEY => (string) $task->getKey(), ...($outer === null ? [] : [Page::REACTIVE_OUTER_RECORDS_KEY => [$outer]])];

    expect(rmcScope($this, '/rmc-outer-row', $payload((string) $apollo->getKey()))['children'][0]['props']['default'] ?? null)->toBe('Brief')
        ->and(rmcScope($this, '/rmc-outer-row', $payload((string) $secret->getKey())))->toBeNull()
        ->and(rmcScope($this, '/rmc-outer-row', $payload(null)))->toBeNull()
        ->and(rmcScope($this, '/rmc-outer-row', $payload('999')))->toBeNull();
});

it('no longer reads the retired single outerRecord member, so a request naming only it answers nothing', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);
    $task = RmcTask::create(['title' => 'Brief']);
    $payload = ['state' => ['title' => ''], 'updated' => null, 'action' => 'retitle', Page::REACTIVE_RECORD_KEY => (string) $task->getKey()];

    expect(rmcScope($this, '/rmc-outer-row', [...$payload, 'outerRecord' => (string) $apollo->getKey()]))->toBeNull()
        ->and(rmcScope($this, '/rmc-outer-row', [...$payload, Page::REACTIVE_OUTER_RECORDS_KEY => [(string) $apollo->getKey()]])['children'][0]['props']['default'] ?? null)->toBe('Brief');
});

it('answers a fetcher of a table inside a row modal only for an outer key its table reaches, and only a non-empty string', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);
    $ghost = RmcProject::create(['name' => 'Ghost', 'code' => 'ghost']);
    $task = RmcTask::create(['title' => 'Brief']);

    $payload = fn (mixed $outer): array => ['state' => ['title' => ''], 'updated' => null, 'action' => 'retitle', Page::REACTIVE_RECORD_KEY => (string) $task->getKey(), Page::REACTIVE_OUTER_RECORDS_KEY => [$outer]];

    expect(rmcScope($this, '/rmc-scoped-outer-row', $payload((string) $apollo->getKey()))['children'][0]['props']['default'] ?? null)->toBe('Brief')
        ->and(rmcScope($this, '/rmc-scoped-outer-row', $payload((string) $ghost->getKey())))->toBeNull()
        ->and(rmcScope($this, '/rmc-scoped-outer-row', $payload('')))->toBeNull()
        ->and(rmcScope($this, '/rmc-scoped-outer-row', $payload([(string) $apollo->getKey()])))->toBeNull();
});

it('answers a fetcher of a table inside a records() table\'s row modal against the outer array row', function (): void {
    $task = RmcTask::create(['title' => 'Brief']);
    $payload = fn (string $outer): array => ['state' => ['title' => ''], 'updated' => null, 'action' => 'retitle', Page::REACTIVE_RECORD_KEY => (string) $task->getKey(), Page::REACTIVE_OUTER_RECORDS_KEY => [$outer]];

    expect(rmcScope($this, '/rmc-records-outer-row', $payload('0'))['children'][0]['props']['default'] ?? null)->toBe('Brief')
        ->and(rmcScope($this, '/rmc-records-outer-row', $payload('9')))->toBeNull();
});

it('refuses a parent reader in a withheld modal\'s content as the page loads, as in a modal drawn whole', function (string $shape): void {
    RmcProject::create(['name' => 'Apollo']);
    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/rmc-withheld-parent-reader?shape='.$shape, ['X-Inertia' => 'true']))->toThrow(LogicException::class, 'reads $parentAction or $mountedActions');
})->with(['form', 'formless', 'confirm', 'drawn whole']);

it('has an action whose own visible() reads the lent row name its row, and asks it against that row', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);
    $closed = RmcProject::create(['name' => 'Closed', 'code' => 'closed']);
    $live = fn (RmcProject $row): array => ['state' => ['body' => 'x'], 'updated' => 'body', 'action' => 'self', Page::REACTIVE_RECORD_KEY => (string) $row->getKey()];

    $rename = rmcScope($this, '/rmc-review-own-visible', ['state' => ['name' => ''], 'updated' => null, 'action' => 'rename', Page::REACTIVE_RECORD_KEY => (string) $apollo->getKey()]);

    expect(rmcFind($rename, 'self')['props']['record'] ?? null)->toBe('{key}')
        ->and(rmcScope($this, '/rmc-review-own-visible', $live($apollo))['key'] ?? null)->toBe('self')
        ->and(rmcScope($this, '/rmc-review-own-visible', $live($closed)))->toBeNull()
        ->and(rmcScope($this, '/rmc-review-own-visible', ['state' => ['body' => 'x'], 'updated' => 'body', 'action' => 'self']))->toBeNull();
});

it('draws a row modal\'s nested action whole, with the row the modal lends it', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);

    $rename = rmcScope($this, '/rmc-review-nested-hidden', ['state' => ['name' => ''], 'updated' => null, 'action' => 'rename', Page::REACTIVE_RECORD_KEY => (string) $apollo->getKey()]);
    $inspect = rmcScope($this, '/rmc-review-nested-hidden', ['state' => ['note' => ''], 'updated' => null, 'action' => 'inspect', Page::REACTIVE_RECORD_KEY => (string) $apollo->getKey()]);

    expect(rmcFind($rename, 'inspect'))->not->toBeNull()
        ->and($inspect['children'][0]['props']['default'] ?? null)->toBe('rec:Apollo');
});

dataset('places a modal draws an action', [
    'its content' => fn (Action $inner): Action => Action::make('Open')->key('open')->modalContent([$inner]),
    'its footer' => fn (Action $inner): Action => Action::make('Open')->key('open')->requiresConfirmation()->extraModalFooterActions([$inner]),
    'a group in its content' => fn (Action $inner): Action => Action::make('Open')->key('open')->modalContent([ActionGroup::make([$inner])->key('menu')]),
    'a group in a group' => fn (Action $inner): Action => Action::make('Open')->key('open')->modalContent([ActionGroup::make([ActionGroup::make([$inner])->key('deep')->label('Deeper')])->key('menu')]),
    'a nested modal' => fn (Action $inner): Action => Action::make('Open')->key('open')->modalContent([Action::make('Mid')->key('mid')->modalContent([$inner])]),
    'its form, in a section' => fn (Action $inner): Action => Action::make('Open')->key('open')->action('/open')->schema([TextInput::make('a'), Section::make('S')->schema([$inner])]),
    'its form, beside a field label' => fn (Action $inner): Action => Action::make('Open')->key('open')->action('/open')->schema([TextInput::make('a')->afterLabel([$inner])]),
]);

it('asks visibleForRecord() and hiddenForRecord() of an action a modal draws as visible() and hidden()', function (Closure $place): void {
    $drawn = json_encode($place(Action::make('Inner')->key('inner')->hiddenForRecord(fn (?Model $record): bool => $record !== null))->toNode());
    $hidden = json_encode($place(Action::make('Inner')->key('inner')->visibleForRecord(fn (?Model $record): bool => $record !== null))->toNode());

    expect($drawn)->toContain('"key":"inner"')
        ->and($hidden)->not->toContain('"key":"inner"');
})->with('places a modal draws an action');

it('serializes the same placements with a plain condition, and a row action with its own per row condition', function (Closure $place): void {
    $inner = Action::make('Inner')->key('inner')->hidden(fn (?Model $record): bool => $record?->getAttribute('code') === 'closed');

    expect($place($inner)->toNode()['type'])->toBe('action')
        ->and(Action::make('Row')->key('row')->hiddenForRecord(fn (): bool => true)->toNode()['type'])->toBe('action');
})->with('places a modal draws an action');

it('answers nothing two tables deep under an outer row action hidden for its row, even for the chain that names it', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);
    $task = RmcTask::create(['title' => 'Brief']);

    $payload = ['state' => ['title' => ''], 'updated' => null, 'action' => 'retitle', Page::REACTIVE_RECORD_KEY => (string) $task->getKey(), Page::REACTIVE_OUTER_RECORDS_KEY => [(string) $apollo->getKey(), (string) $task->getKey()]];

    expect(rmcScope($this, '/rmc-review', $payload))->toBeNull()
        // The positive control: an outermost row action that asks nothing of its row answers.
        ->and(rmcScope($this, '/rmc-review-two-deep-plain', $payload)['children'][0]['props']['default'] ?? null)->toBe('Brief');
});

it('answers what a table\'s header or toolbar action draws, which no row lends a record to', function (): void {
    RmcProject::create(['name' => 'Apollo']);

    foreach (['header', 'toolbar'] as $key) {
        expect(rmcScope($this, '/rmc-toolbar-nested', ['state' => ['body' => 'x'], 'updated' => 'body', 'action' => 'sub-'.$key])['key'] ?? null)->toBe('sub-'.$key);
    }
});

it('answers two tables deep past a row group whose other member asks its record visibility', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);
    $task = RmcTask::create(['title' => 'Brief']);

    $scope = rmcScope($this, '/rmc-two-deep-group', ['state' => ['title' => ''], 'updated' => null, 'action' => 'retitle', Page::REACTIVE_RECORD_KEY => (string) $task->getKey(), Page::REACTIVE_OUTER_RECORDS_KEY => [(string) $apollo->getKey(), (string) $task->getKey()]]);

    expect($scope['children'][0]['props']['default'] ?? null)->toBe('Brief');
});

// A row action of a table in a row's modal, under something asked its visibility of the
// outer row, re-evaluating with no record of its own to fetch.
function rmcLive(string $action, ?Model $row = null, ?Model $outer = null): array
{
    return ['state' => ['body' => 'x'], 'updated' => 'body', 'action' => $action, ...($row === null ? [] : [Page::REACTIVE_RECORD_KEY => (string) $row->getKey()]), ...($outer === null ? [] : [Page::REACTIVE_OUTER_RECORDS_KEY => [(string) $outer->getKey()]])];
}

/** @return array<string, mixed> */
function rmcOpenAnswer(mixed $test, string $uri, Model $row): array
{
    return rmcScope($test, $uri, ['state' => ['name' => ''], 'updated' => null, 'action' => 'open', Page::REACTIVE_RECORD_KEY => (string) $row->getKey()]) ?? [];
}

it('names the row of a re-evaluating row action under a layout reading the outer row, and answers it against that row', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);
    $closed = RmcProject::create(['name' => 'Closed', 'code' => 'closed']);
    $task = RmcTask::create(['title' => 'Brief']);
    $open = rmcOpenAnswer($this, '/rmc-outer-reader', $apollo);

    expect(rmcFindType($open, 'table')['props']['record'] ?? null)->toBe('{key}')
        ->and(rmcFind($open, 'live')['props']['record'] ?? null)->toBe('{key}')
        ->and(rmcFind($open, 'held')['props']['record'] ?? null)->toBe('{key}')
        ->and(rmcScope($this, '/rmc-outer-reader', rmcLive('live', $task, $apollo))['children'][0]['props']['name'] ?? null)->toBe('body')
        ->and(rmcScope($this, '/rmc-outer-reader', rmcLive('held', $task, $apollo))['key'] ?? null)->toBe('held')
        ->and(rmcFind(rmcScope($this, '/rmc-outer-reader', rmcLive('live', $task, $apollo)) ?? [], 'sub')['props']['record'] ?? null)->toBe('{key}')
        ->and(rmcScope($this, '/rmc-outer-reader', rmcLive('sub', $task, $apollo))['key'] ?? null)->toBe('sub')
        ->and(rmcScope($this, '/rmc-outer-reader', rmcLive('live', $task, $closed)))->toBeNull()
        ->and(rmcScope($this, '/rmc-outer-reader', rmcLive('live')))->toBeNull();
});

it('names the row of a row action under an intermediate opener reading the outer row', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);
    $closed = RmcProject::create(['name' => 'Closed', 'code' => 'closed']);
    $task = RmcTask::create(['title' => 'Brief']);

    expect(rmcFind(rmcOpenAnswer($this, '/rmc-outer-reader-opener', $apollo), 'live')['props']['record'] ?? null)->toBe('{key}')
        ->and(rmcScope($this, '/rmc-outer-reader-opener', rmcLive('live', $task, $apollo))['key'] ?? null)->toBe('live')
        ->and(rmcScope($this, '/rmc-outer-reader-opener', rmcLive('live', $task, $closed)))->toBeNull();
});

it('lends a pinned opener\'s record to a layout above the inner table, naming no row', function (): void {
    RmcProject::create(['name' => 'Pinned']);
    RmcProject::create(['name' => 'Closed', 'code' => 'closed']);

    expect(rmcFind(rmcEnvelope($this, '/rmc-outer-reader-pinned'), 'live')['props'] ?? null)->toBeArray()->not->toHaveKey('record')
        ->and(rmcScope($this, '/rmc-outer-reader-pinned', rmcLive('live'))['key'] ?? null)->toBe('live')
        ->and(rmcScope($this, '/rmc-outer-reader-pinned-closed', rmcLive('live')))->toBeNull();
});

it('names the row of a row action pushed after its table was drawn in the row modal', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);
    $task = RmcTask::create(['title' => 'Brief']);

    expect(rmcFind(rmcOpenAnswer($this, '/rmc-outer-reader-pushed', $apollo), 'live')['props']['record'] ?? null)->toBe('{key}')
        ->and(rmcScope($this, '/rmc-outer-reader-pushed', rmcLive('live', $task, $apollo))['key'] ?? null)->toBe('live');
});

it('leaves a static-form row action under a layout reading the outer row drawn inline and unnamed, keyed or not', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);
    $actions = collect(rmcFindType(rmcOpenAnswer($this, '/rmc-outer-reader', $apollo), 'table')['props']['recordActions'] ?? [])->keyBy(fn (array $action): string => $action['props']['label']);

    expect($actions['Plain']['props'])->not->toHaveKey('record')
        ->and($actions['Plain']['children'][0]['props']['name'] ?? null)->toBe('body')
        ->and($actions['Kept']['props'])->not->toHaveKey('record')
        ->and($actions['Kept']['children'][0]['props']['name'] ?? null)->toBe('body');
});

it('leaves a row action of a table under nothing reading the outer row unnamed', function (): void {
    RmcProject::create(['name' => 'Apollo']);

    expect(rmcFind(rmcEnvelope($this, '/rmc-outer-reader-bare'), 'live')['props'] ?? null)->toBeArray()->not->toHaveKey('record')
        ->and(rmcScope($this, '/rmc-outer-reader-bare', rmcLive('live'))['key'] ?? null)->toBe('live');
});

// The inner table's header, toolbar and empty-state actions name no row, so they still
// answer.
it('answers the header, toolbar and empty-state actions of a table under a layout reading the outer row', function (): void {
    RmcProject::create(['name' => 'Apollo']);

    foreach (['head', 'tool', 'empty'] as $key) {
        expect(rmcScope($this, '/rmc-outer-reader-header', rmcLive($key))['key'] ?? null)->toBe($key);
    }
});

// Where the page cannot lend the outer row, the row actions name none.
it('leaves the row actions of a table two row modals deep unnamed, so they answer as before (R4-1)', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);
    $task = RmcTask::create(['title' => 'Brief']);

    foreach (['/rmc-outer-reader-middle', '/rmc-outer-reader-middle-hidden', '/rmc-outer-reader-middle-nested'] as $uri) {
        $ob = rmcScope($this, $uri, ['state' => ['body' => ''], 'updated' => null, 'action' => 'ob', Page::REACTIVE_RECORD_KEY => (string) $task->getKey(), Page::REACTIVE_OUTER_RECORDS_KEY => [(string) $apollo->getKey()]]);

        expect(rmcFind($ob ?? [], 'deep')['props'] ?? null)->toBeArray()->not->toHaveKey('record')
            ->and(rmcScope($this, $uri, rmcLive('deep'))['key'] ?? null)->toBe('deep');
    }
});

it('leaves the row actions of a records() table under a layout reading the outer row unnamed, so its modal opens (R4-2)', function (): void {
    $apollo = RmcProject::create(['name' => 'Apollo']);

    expect(rmcFind(rmcOpenAnswer($this, '/rmc-outer-reader-records', $apollo), 'live')['props'] ?? null)->toBeArray()->not->toHaveKey('record')
        ->and(rmcScope($this, '/rmc-outer-reader-records', rmcLive('live'))['key'] ?? null)->toBe('live')
        ->and(rmcFind(rmcOpenAnswer($this, '/rmc-outer-reader-records-typed', $apollo), 'live'))->not->toBeNull();
});
