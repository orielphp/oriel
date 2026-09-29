<?php

declare(strict_types=1);

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Entries\RepeatableEntry;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Envelope;

/*
 * The actions residue, member 4 (the 0b review's F2): a savesForm() action with no form around it
 * at all drew a live button that did nothing, since the renderer finds no form to save and the
 * form's own coherence check never sees an action outside it. Refused by name wherever the page
 * serializes one, as one drawn in a modal already is.
 */

function ostSave(): Action
{
    return Action::make('Save')->savesForm();
}

function ostForm(array $schema): Form
{
    return Form::make('/ost')->key('ost')->saveUsing('/ost/save')->saveWithoutAuthorization()->schema($schema);
}

class OstRegionPage extends Page
{
    protected function content(): array
    {
        return [Region::make('side')];
    }

    protected function regions(): array
    {
        return ['side' => fn (): array => [Section::make('Side')->schema([ostSave()])]];
    }
}

// Review round one, S-F3: a region drawn inside a form saves that form, as the renderer draws it
// in place, so its trigger is not an orphan.
class OstRegionInFormPage extends Page
{
    protected function content(): array
    {
        return [ostForm([TextInput::make('name'), Region::make('side')])];
    }

    protected function regions(): array
    {
        return ['side' => fn (): array => [Section::make('Side')->schema([ostSave()])]];
    }
}

beforeEach(function (): void {
    Page::route('ost-region', OstRegionPage::class);
    Page::route('ost-region-in-form', OstRegionInFormPage::class);
});

it('refuses a savesForm() action with no form around it, by name', function (Closure $build): void {
    expect(fn () => Envelope::make($build())->toArray())->toThrow(LogicException::class, 'savesForm() and no form around it');
})->with([
    'at the root of a section' => [fn () => Section::make('Access')->schema([ostSave()])],
    'in a group' => [fn () => Section::make('Access')->schema([ActionGroup::make([ostSave()])])],
    'in a table\'s header' => [fn () => Table::make('t')->records([])->columns([TextColumn::make('name')])->headerActions([ostSave()])],
    'as the root itself' => [fn () => ostSave()],
    // Review round one, S-F2: a value's own action sits beside the walk.
    'as a column\'s action' => [fn () => Table::make('t')->records([])->columns([TextColumn::make('name')->action(ostSave())])],
    'as an entry\'s action' => [fn () => Infolist::make()->record(['name' => 'Ada'])->schema([TextEntry::make('name')->action(ostSave())])],
    'as a stat\'s action' => [fn () => Section::make('Totals')->schema([Stat::make('Open', 1)->action(ostSave())])],
    // R2-4: an item schema is a template, not a child.
    'in a repeatable entry\'s item schema' => [fn () => Infolist::make()->record(['items' => [['name' => 'Ada']]])->schema([RepeatableEntry::make('items')->schema([TextEntry::make('name')->action(ostSave())])])],
]);

// S-F4 and R2-4: a trigger a form draws through a table, a value's own action or an item template
// is that form's trigger, though none is a child.
it('counts a trigger drawn through a table, a cell action or an item template as its form\'s', function (Closure $trigger): void {
    $envelope = Envelope::make(ostForm([TextInput::make('name'), $trigger()]))->toArray();

    expect(json_encode($envelope))->toContain('"savesForm":true');
})->with([
    'a table header action' => [fn () => Table::make('t')->records([])->columns([TextColumn::make('name')])->headerActions([ostSave()])],
    'a table row action' => [fn () => Table::make('t')->records([['name' => 'a']])->columns([TextColumn::make('name')])->recordActions([ostSave()])],
    'a column action' => [fn () => Table::make('t')->records([])->columns([TextColumn::make('name')->action(ostSave())])],
    'an entry action' => [fn () => Infolist::make()->record(['name' => 'Ada'])->schema([TextEntry::make('name')->action(ostSave())])],
    'a repeatable item action' => [fn () => Infolist::make()->record(['items' => [['name' => 'Ada']]])->schema([RepeatableEntry::make('items')->schema([TextEntry::make('name')->action(ostSave())])])],
]);

it('still refuses a saveUsing() form whose table and cells carry no trigger, the positive control', function (): void {
    expect(fn () => Envelope::make(ostForm([TextInput::make('name'), Table::make('t')->records([])->columns([TextColumn::make('name')->action(Action::make('Open')->url('/x'))])]))->toArray())
        ->toThrow(InvalidArgumentException::class, 'nothing triggers it');
});

it('refuses one in a region, which serializes outside the envelope', function (): void {
    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/ost-region', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1', 'X-Inertia-Partial-Data' => 'regions.side', 'X-Inertia-Partial-Component' => 'OrielPage']))->toThrow(LogicException::class, 'savesForm() and no form around it');
});

it('keeps a savesForm() action inside its form, directly, in a section and in a group, the positive control', function (): void {
    $envelope = Envelope::make(Section::make('Page')->schema([ostForm([
        TextInput::make('name'),
        Section::make('Access')->schema([ostSave()]),
        ActionGroup::make([Action::make('Save and close')->savesForm()]),
    ])]))->toArray();

    expect(json_encode($envelope))->toContain('"savesForm":true');
});

it('keeps a savesForm() action in a region drawn inside its form', function (): void {
    $this->withoutExceptionHandling();

    $this->get('/ost-region-in-form', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1', 'X-Inertia-Partial-Data' => 'regions.side', 'X-Inertia-Partial-Component' => 'OrielPage'])
        ->assertOk()
        ->assertSee('savesForm', false);
});
