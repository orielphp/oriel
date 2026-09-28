<?php

declare(strict_types=1);

use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Text;

/*
 * ADR-0114 amendment: a nested action whose modal has no form (a confirmation, or content only)
 * runs the same mount pass before it opens. v5 mounts every action before its modal opens, form or
 * not (InteractsWithActions.php:196-199, the modal synced open only at :242).
 */

final class MufSpy
{
    /** @var list<mixed> */
    public static array $mounted = [];
}

function mufArchiveAction(): Action
{
    return Action::make('Archive plan')
        ->key('archive-plan')
        ->action('/muf/archive')
        ->requiresConfirmation()
        ->modalHeading('Archive this plan?')
        ->mountUsing(function (MountedAction $parentAction): void {
            MufSpy::$mounted[] = $parentAction->getValidatedData();
        });
}

function mufPreviewAction(): Action
{
    return Action::make('Preview plan')
        ->key('preview-plan')
        ->mountUsing(function (MountedAction $parentAction): void {
            MufSpy::$mounted[] = $parentAction->getValidatedData();
        })
        ->modalContent([Text::make('What the plan will look like.')]);
}

class MufPage extends Page
{
    protected function content(): array
    {
        return [
            Action::make('Plan a task')
                ->key('plan-task')
                ->action('/muf/plan')
                ->schema([TextInput::make('title')->required()])
                // A footer takes plain actions only; a group sits in the content.
                ->modalContent([
                    ActionGroup::make([
                        Action::make('Grouped archive')->key('grouped-archive')->action('/muf/grouped')->requiresConfirmation()->mountUsing(function (MountedAction $parentAction): void {
                            MufSpy::$mounted[] = 'grouped:'.$parentAction->getKey();
                        }),
                    ]),
                ])
                ->extraModalFooterActions([
                    mufArchiveAction(),
                    mufPreviewAction(),
                    Action::make('Hidden archive')->key('hidden-archive')->action('/muf/hidden')->visible(false)->requiresConfirmation()->mountUsing(function (): void {
                        MufSpy::$mounted[] = 'hidden';
                    }),
                    Action::make('Plain archive')->key('plain-archive')->action('/muf/plain')->requiresConfirmation(),
                ]),
        ];
    }
}

/**
 * @param  array<string, mixed>  $payload
 * @return array<string, mixed>|null
 */
function mufScope(mixed $test, array $payload): ?array
{
    return $test->post('/muf/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => $payload], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);
}

/**
 * What the renderer sends for a formless modal: no form, so nothing seeded and nothing opening.
 *
 * @param  array<string, mixed>  $parentState
 * @return array<string, mixed>
 */
function mufMountPass(string $action, array $parentState): array
{
    return [
        'state' => [],
        'updated' => null,
        'action' => $action,
        'parents' => [['key' => 'plan-task', 'state' => $parentState]],
        Page::REACTIVE_OPENING_KEY => [],
        Page::REACTIVE_MOUNTING_KEY => true,
    ];
}

/**
 * @param  array<mixed>  $tree
 * @return array<string, mixed>|null
 */
function mufFind(array $tree, string $key): ?array
{
    if (($tree['key'] ?? null) === $key) {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = mufFind($value, $key)) !== null) {
            return $found;
        }
    }

    return null;
}

beforeEach(function (): void {
    MufSpy::$mounted = [];
    Page::route('muf', MufPage::class);
});

it('wires a confirmation and a content modal for a mount pass, and runs nothing at first paint', function (): void {
    $envelope = $this->get('/muf', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');

    foreach (['archive-plan', 'preview-plan', 'grouped-archive'] as $key) {
        $props = mufFind($envelope, $key)['props'];

        expect($props['opensAfterMount'] ?? null)->toBeTrue()
            ->and($props['reactive'] ?? null)->toEndWith('/muf/'.Page::REACTIVE_SEGMENT)
            // Nothing reads it: a formless modal sends no open pass.
            ->and($props)->not->toHaveKey('readsParent');
    }

    expect(mufFind($envelope, 'archive-plan')['props']['confirm'])->toBeTrue()
        ->and(MufSpy::$mounted)->toBe([]);
});

it('leaves a confirmation without mountUsing() unwired, the positive control', function (): void {
    $envelope = $this->get('/muf', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');
    $plain = mufFind($envelope, 'plain-archive')['props'];

    expect($plain)->not->toHaveKey('reactive')
        ->and($plain)->not->toHaveKey('opensAfterMount')
        ->and($plain['confirm'])->toBeTrue();
});

it('declines a confirmation with the parent\'s errors under its place in the chain', function (): void {
    $scope = mufScope($this, mufMountPass('archive-plan', ['title' => '']));

    expect($scope)->toBe([
        'type' => 'action',
        'key' => 'archive-plan',
        'props' => ['mountErrors' => [
            '_oriel_parents.0.title' => 'The title field is required.',
            '_oriel_parents' => __('oriel::actions.parent_needs_attention'),
        ]],
    ])->and(MufSpy::$mounted)->toBe([]);
});

it('opens a confirmation on a parent that passes, handing mountUsing() its validated data', function (): void {
    $scope = mufScope($this, mufMountPass('archive-plan', ['title' => 'March', 'smuggled' => 'x']));

    expect(MufSpy::$mounted)->toBe([['title' => 'March']])
        ->and($scope['key'])->toBe('archive-plan')
        ->and($scope['props'])->not->toHaveKey('mountErrors')
        ->and($scope['props']['confirm'])->toBeTrue()
        ->and($scope['props']['modal']['heading'])->toBe('Archive this plan?');
});

it('runs the same check before a content modal opens, answering its content', function (): void {
    $declined = mufScope($this, mufMountPass('preview-plan', ['title' => '']));

    expect($declined['props']['mountErrors']['_oriel_parents.0.title'])->toBe('The title field is required.');

    $opened = mufScope($this, mufMountPass('preview-plan', ['title' => 'March']));

    expect(json_encode($opened))->toContain('What the plan will look like.')
        ->and($opened['props'])->not->toHaveKey('mountErrors');
});

it('reaches a formless action inside a group in the content', function (): void {
    mufScope($this, mufMountPass('grouped-archive', ['title' => 'March']));

    expect(MufSpy::$mounted)->toBe(['grouped:plan-task']);
});

it('answers nothing for a hidden formless action, and runs no mountUsing()', function (): void {
    expect(mufScope($this, mufMountPass('hidden-archive', ['title' => 'March'])))->toBeNull()
        ->and(MufSpy::$mounted)->toBe([]);
});

it('still refuses mountUsing() on a nested action that opens no modal at all', function (): void {
    $build = fn (): array => Action::make('Save')->key('save')->action('/save')->mountUsing(fn (): null => null)->toNode();

    expect($build)->toThrow(LogicException::class, 'opens no modal');
});

it('builds mountUsing() on a confirmation and on a content modal, the positive control for the refusal', function (): void {
    $confirmation = Action::make('Archive')->key('archive')->action('/archive')->requiresConfirmation()->mountUsing(fn (): null => null)->reactive('/_oriel/reactive')->toNode();
    $content = Action::make('Preview')->key('preview')->modalContent([Text::make('Soon.')])->mountUsing(fn (): null => null)->reactive('/_oriel/reactive')->toNode();

    expect($confirmation['props']['opensAfterMount'])->toBeTrue()
        ->and($content['props']['opensAfterMount'])->toBeTrue();
});
