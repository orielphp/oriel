<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Filters\Filter;

/**
 * `live()` in a container that cannot be reactive. A modal action's schema is a component list,
 * not a `Form`, so it owns no reactive endpoint, and a `live()` field there would put a marker on
 * the wire with nothing on the other end. A state-reading conditional in the same position throws
 * (`FormState`'s "needs a reactive form"), so `live()` refuses too rather than shipping an inert
 * control.
 *
 * The guard sits on the container, not on the field. A bare field serialized on its own is in no
 * container, so nothing has claimed reactivity is unavailable to it: `fixtures/nodes/**` is full
 * of bare nodes and `tests/FieldsTest.php` asserts a bare `live()` field's props directly. The
 * container knows it cannot be reactive, so it marks its subtree and the field refuses only under
 * that mark.
 */
describe('live() in a container that owns no reactive endpoint', function (): void {
    it('refuses a live field in a modal action schema', function (): void {
        expect(fn (): array => Action::make('Filter')
            ->action('/reports/run')
            ->schema([Select::make('scope')->options(['all' => 'All'])->live()])
            ->toNode())
            ->toThrow(LogicException::class, 'cannot be live');
    });

    it('refuses a live field in a bulk action schema', function (): void {
        expect(fn (): array => BulkAction::make('Reassign')
            ->action('/tasks/reassign')
            ->schema([Select::make('owner')->options(['a' => 'A'])->live()])
            ->toNode())
            ->toThrow(LogicException::class, 'cannot be live');
    });

    it('refuses a live field in a filter schema', function (): void {
        expect(fn (): array => Filter::make('window')
            ->schema([Select::make('unit')->options(['d' => 'Days'])->live()])
            ->query(fn (Builder $query): Builder => $query)
            ->toArray())
            ->toThrow(LogicException::class, 'cannot be live');
    });

    it('reaches a live field nested below a layout component', function (): void {
        // The walk is reactiveComponents(), so a container between the action
        // and the field changes nothing. Asserted because a children-only check
        // would pass here while the flag is just as inert.
        expect(fn (): array => Action::make('Filter')
            ->action('/reports/run')
            ->schema([Section::make('Scope')->schema([
                Select::make('scope')->options(['all' => 'All'])->live(),
            ])])
            ->toNode())
            ->toThrow(LogicException::class, 'cannot be live');
    });

    it('reaches a live field inside a repeater item template', function (): void {
        // A Repeater keeps its item schema to one side rather than in children, which is why
        // reactiveComponents() exists as its own walk. A template field is as inert here as a
        // top-level one.
        expect(fn (): array => Action::make('Filter')
            ->action('/reports/run')
            ->schema([Repeater::make('rows')->schema([
                Select::make('kind')->options(['a' => 'A'])->live(),
            ])])
            ->toNode())
            ->toThrow(LogicException::class, 'cannot be live');
    });

    it('names the container it refused, so the message is actionable', function (): void {
        expect(fn (): array => Action::make('Filter')
            ->action('/reports/run')
            ->schema([Select::make('scope')->options(['all' => 'All'])->live()])
            ->toNode())
            ->toThrow(LogicException::class, 'scope');
    });
});

/**
 * The positive controls. Every refusal above passes against a guard that refuses `live()`
 * everywhere, so these assert the positions that must stay legal.
 */
describe('live() where reactivity is available or unclaimed', function (): void {
    it('still serializes inside a reactive form', function (): void {
        $node = Form::make('/save')
            ->reactive('/save/_oriel/reactive')
            ->schema([TextInput::make('a')->live()])
            ->toNode();

        expect($node['children'][0]['props']['live'])->toBeTrue();
    });

    it('still serializes on a bare field with no container at all', function (): void {
        expect(TextInput::make('email')->live()->toNode()['props']['live'])->toBeTrue();
    });

    it('lets a reactive Form nested inside an action schema keep its live fields', function (): void {
        // An action schema is a component list, and a Form can be one of its components, which is
        // how a modal form that wants reactivity is written. The action marks the subtree
        // unavailable, then the Form pushes its own context over that mark before the field
        // resolves, so the inner field is reactive and must not be refused.
        //
        // This is what the guard's `reactiveContext() === null` conjunct is for: without it this
        // throws.
        $node = Action::make('Edit')
            ->action('/x')
            ->schema([
                Form::make('/save')
                    ->reactive('/save/_oriel/reactive')
                    ->schema([TextInput::make('a')->live()]),
            ])
            ->toNode();

        expect($node['children'][0]['children'][0]['props']['live'])->toBeTrue();
    });

    it('leaves a non-live field in a modal schema alone', function (): void {
        $node = Action::make('Filter')
            ->action('/reports/run')
            ->schema([Select::make('scope')->options(['all' => 'All'])])
            ->toNode();

        expect($node['children'][0]['props'])->not->toHaveKey('live');
    });
});
