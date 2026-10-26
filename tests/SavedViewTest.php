<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Schema\Columns\ColumnGroup;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Configurations\SavedView;
use Oriel\Oriel\Schema\Filters\QueryBuilder;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Schema\QueryBuilder\InvalidRuleTree;
use Oriel\Oriel\Schema\QueryBuilder\TextConstraint;

/**
 * A real model on in-memory sqlite, because the capture runs through the resolvers and a mock
 * would let a whitelist pass that a builder would not.
 */
class ViewedMember extends Model
{
    protected $table = 'viewed_members';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('viewed_members', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('role');
        $table->string('team');
    });

    ViewedMember::insert([
        ['name' => 'Ada Lovelace', 'role' => 'admin', 'team' => 'core'],
        ['name' => 'Grace Hopper', 'role' => 'member', 'team' => 'core'],
        ['name' => 'Katherine Johnson', 'role' => 'member', 'team' => 'ops'],
    ]);
});

afterEach(function (): void {
    Schema::dropIfExists('viewed_members');
});

/** @return array<string, mixed> */
function viewProps(Table $table, Request $request = new Request): array
{
    app()->instance('request', $request);

    return $table->toNode()['props'];
}

function viewTable(): Table
{
    return Table::make('members')
        ->query(ViewedMember::query())
        ->columns([
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('role')->sortable()->toggleable(),
            TextColumn::make('team')->toggleable(),
        ])
        ->filters([
            SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member'])->multiple(),
        ])
        ->groups([Group::make('team')]);
}

// ---------------------------------------------------------------------------
// The wire, and every table that never asked for this
// ---------------------------------------------------------------------------

it('emits nothing for a table that declares no saved views', function (): void {
    // The suppression half. Its positive control is the very next test.
    expect(viewProps(viewTable()))->not->toHaveKey('savedViews');
});

it('emits the picker for a table that declares one, minimised', function (): void {
    $props = viewProps(viewTable()->savedViews([
        SavedView::make('admins', 'Admins first')->parameters(['sort' => '-role']),
    ]));

    expect($props['savedViews']['items'])->toBe([
        ['key' => 'admins', 'label' => 'Admins first'],
    ]);
});

it('rides the two scope flags only when they are set', function (): void {
    $props = viewProps(viewTable()->savedViews([
        SavedView::make('team', 'Team wide')->shared()->parameters(['sort' => 'name']),
        SavedView::make('mine', 'My default')->default()->parameters(['sort' => 'name']),
    ]));

    expect($props['savedViews']['items'][0])->toBe(['key' => 'team', 'label' => 'Team wide', 'shared' => true])
        ->and($props['savedViews']['items'][1])->toBe(['key' => 'mine', 'label' => 'My default', 'default' => true]);
});

it('emits the two endpoints as the shipped {url, method} pair, omitting a default verb', function (): void {
    $props = viewProps(
        viewTable()
            ->savedViews([SavedView::make('a', 'A')->parameters(['sort' => 'name'])])
            ->saveViewUsing('/views')
            ->deleteViewUsing('/views/{key}')
            ->savedViewsWithoutAuthorization()
    );

    expect($props['savedViews']['save'])->toBe(['url' => '/views'])
        ->and($props['savedViews']['delete'])->toBe(['url' => '/views/{key}']);
});

it('carries a non-default verb when the author states one', function (): void {
    $props = viewProps(
        viewTable()
            ->saveViewUsing('/views', 'put')
            ->deleteViewUsing('/views/{key}', 'post')
            ->savedViewsWithoutAuthorization()
    );

    expect($props['savedViews']['save'])->toBe(['url' => '/views', 'method' => 'put'])
        ->and($props['savedViews']['delete'])->toBe(['url' => '/views/{key}', 'method' => 'post']);
});

// ---------------------------------------------------------------------------
// Construction guards
// ---------------------------------------------------------------------------

it('refuses two views sharing a key', function (): void {
    viewTable()->savedViews([
        SavedView::make('same', 'One'),
        SavedView::make('same', 'Two'),
    ]);
})->throws(InvalidArgumentException::class, 'share the key "same"');

it('refuses two views both marked default', function (): void {
    viewTable()->savedViews([
        SavedView::make('a', 'A')->default(),
        SavedView::make('b', 'B')->default(),
    ]);
})->throws(InvalidArgumentException::class, 'both marked default');

it('refuses a key that could not survive a query string', function (string $key): void {
    SavedView::make($key, 'Label');
})->with(['a[b]', 'a]b', 'a&b', 'a=b'])->throws(InvalidArgumentException::class);

it('refuses an empty key and an empty label', function (): void {
    expect(fn () => SavedView::make('', 'Label'))->toThrow(InvalidArgumentException::class, 'needs a key')
        ->and(fn () => SavedView::make('k', ''))->toThrow(InvalidArgumentException::class, 'needs a label');
});

it('refuses a stored parameter family a capture could never produce', function (): void {
    SavedView::make('a', 'A')->parameters(['page' => '2']);
})->throws(InvalidArgumentException::class, '"page" is not one of them');

it('refuses a delete URL with no {key} placeholder', function (): void {
    viewTable()->deleteViewUsing('/views');
})->throws(InvalidArgumentException::class, 'needs a {key} placeholder');

it('refuses a verb the transport cannot express', function (): void {
    viewTable()->saveViewUsing('/views', 'delete');
})->throws(InvalidArgumentException::class, 'uses one of post, put, patch');

it('refuses to serialize a save endpoint whose authorization was never stated', function (): void {
    viewProps(viewTable()->saveViewUsing('/views'));
})->throws(InvalidArgumentException::class, 'authorizeSavedViewsUsing()');

it('serializes once the author states who may write', function (): void {
    // The positive control for the refusal above: the same table, one line added.
    $props = viewProps(viewTable()->saveViewUsing('/views')->savedViewsWithoutAuthorization());

    expect($props['savedViews']['save'])->toBe(['url' => '/views']);
});

// ---------------------------------------------------------------------------
// The column payload
// ---------------------------------------------------------------------------

it('carries column state only when a view opts in', function (): void {
    $props = viewProps(viewTable()->savedViews([
        SavedView::make('plain', 'Plain')->parameters(['sort' => 'name']),
        SavedView::make('trimmed', 'Trimmed')->columns(['role', 'name', 'team'], ['team']),
    ]));

    expect($props['savedViews']['items'][0])->not->toHaveKey('columns')
        ->and($props['savedViews']['items'][1]['columns'])->toBe([
            'order' => ['role', 'name', 'team'],
            'hidden' => ['team'],
        ]);
});

it('treats an empty column declaration as "reset to declared" rather than absence', function (): void {
    $props = viewProps(viewTable()->savedViews([
        SavedView::make('reset', 'Reset')->columns([], []),
    ]));

    expect($props['savedViews']['items'][0]['columns'])->toBe([]);
});

// ---------------------------------------------------------------------------
// The apply mechanism: ?view=<key>, expanded server side
// ---------------------------------------------------------------------------

it('expands an applied view into table state', function (): void {
    $props = viewProps(
        viewTable()->savedViews([
            SavedView::make('desc', 'By role')->parameters(['sort' => '-role', 'search' => 'Ada']),
        ]),
        Request::create('/members?view=desc'),
    );

    expect($props['sort'])->toBe(['column' => 'role', 'direction' => 'desc'])
        ->and($props['search']['value'])->toBe('Ada')
        ->and($props['savedViews']['active'])->toBe('desc')
        ->and($props['savedViews'])->not->toHaveKey('modified');
});

it('lets the request override one family and reports the view as modified', function (): void {
    $props = viewProps(
        viewTable()->savedViews([
            SavedView::make('desc', 'By role')->parameters(['sort' => '-role', 'search' => 'Ada']),
        ]),
        Request::create('/members?view=desc&sort=name'),
    );

    // Seeding, not overriding: the reader's sort wins and the view's search stays.
    expect($props['sort'])->toBe(['column' => 'name', 'direction' => 'asc'])
        ->and($props['search']['value'])->toBe('Ada')
        ->and($props['savedViews']['modified'])->toBeTrue();
});

it('applies the default view on arrival', function (): void {
    $props = viewProps(
        viewTable()->savedViews([
            SavedView::make('unverified', 'Unverified')->default()->parameters(['sort' => '-name']),
        ]),
        Request::create('/members'),
    );

    expect($props['sort'])->toBe(['column' => 'name', 'direction' => 'desc'])
        ->and($props['savedViews']['active'])->toBe('unverified');
});

it('does not apply the default view once the request states any state of its own', function (): void {
    $props = viewProps(
        viewTable()->savedViews([
            SavedView::make('unverified', 'Unverified')->default()->parameters(['sort' => '-name']),
        ]),
        Request::create('/members?sort=role'),
    );

    expect($props['sort'])->toBe(['column' => 'role', 'direction' => 'asc'])
        ->and($props['savedViews'])->not->toHaveKey('active');
});

it('reports a view key naming nothing, and does not quietly fall back to the default', function (): void {
    $props = viewProps(
        viewTable()->savedViews([
            SavedView::make('unverified', 'Unverified')->default()->parameters(['sort' => '-name']),
        ]),
        Request::create('/members?view=deleted-last-week'),
    );

    expect($props['savedViews']['unknown'])->toBe('deleted-last-week')
        ->and($props['savedViews'])->not->toHaveKey('active')
        // The default's sort must NOT have been applied: a reader who named a
        // view gets told it is gone rather than handed a different one.
        ->and($props['sort'] ?? null)->toBeNull();
});

it('expands under a query string identity, so a view stores logical keys', function (): void {
    // The whole portability claim: the stored parameters are un-namespaced, and
    // the same row is correct for a namespaced table.
    $props = viewProps(
        viewTable()->queryStringIdentifier('members')->savedViews([
            SavedView::make('desc', 'By role')->parameters(['sort' => '-role']),
        ]),
        Request::create('/p?members[view]=desc'),
    );

    expect($props['sort'])->toBe(['column' => 'role', 'direction' => 'desc'])
        ->and($props['savedViews']['active'])->toBe('desc');
});

it('resolves a bulk action riding ?view= against the view own matching set (ADR-0022)', function (): void {
    // Render equals resolution: the expansion sits at the single state read, so
    // matchingKeys() sees the view's filters without a second code path.
    $table = viewTable()->savedViews([
        SavedView::make('admins', 'Admins')->parameters(['filter' => ['role' => ['values' => ['admin']]]]),
    ]);

    $keys = $table->matchingKeys(Request::create('/members?view=admins'));

    expect($keys)->toBe(['1']);
});

it('gives a records() table the picker but never claims an active view', function (): void {
    // A records() table is request blind: serializeRecords() never reads the state, so no view is
    // applied to its rows and saying one was would be a lie the reader could see.
    $props = viewProps(
        Table::make('members')
            ->columns([TextColumn::make('name')->sortable()])
            ->records([['_key' => '1', 'name' => 'Ada Lovelace']])
            ->savedViews([SavedView::make('desc', 'By name')->default()->parameters(['sort' => '-name'])]),
        Request::create('/members?view=desc'),
    );

    expect($props['savedViews']['items'])->toHaveCount(1)
        ->and($props['savedViews'])->not->toHaveKey('active')
        ->and($props['savedViews'])->not->toHaveKey('unresolved');
});

// ---------------------------------------------------------------------------
// The drift contract
// ---------------------------------------------------------------------------

it('surfaces a stored sort naming a column that is no longer sortable', function (): void {
    $props = viewProps(
        viewTable()->savedViews([
            SavedView::make('legacy', 'Legacy scoring')->parameters(['sort' => '-score']),
        ]),
        Request::create('/members?view=legacy'),
    );

    expect($props['savedViews']['unresolved'])->toBe(['sort'])
        // And the dialect's own posture is unchanged underneath: the dead sort
        // dropped to the table's order rather than reaching SQL.
        ->and($props['sort'] ?? null)->toBeNull();
});

it('surfaces a PARTIAL filter drift, which a presence check would miss', function (): void {
    $props = viewProps(
        viewTable()->savedViews([
            SavedView::make('two', 'Two roles')->parameters([
                'filter' => ['role' => ['values' => ['admin', 'retired']]],
            ]),
        ]),
        Request::create('/members?view=two'),
    );

    // One member survived the option whitelist, so the family applied but not as
    // it was stored, and that is exactly the case a presence check reads as fine.
    expect($props['savedViews']['unresolved'])->toBe(['filter']);
});

it('stays quiet when every stored family resolves', function (): void {
    // The positive control for both surfacing tests above.
    $props = viewProps(
        viewTable()->savedViews([
            SavedView::make('clean', 'Clean')->parameters([
                'sort' => '-role',
                'filter' => ['role' => ['values' => ['admin']]],
            ]),
        ]),
        Request::create('/members?view=clean'),
    );

    expect($props['savedViews'])->not->toHaveKey('unresolved');
});

it('does not report a family the reader overrode as drift', function (): void {
    $props = viewProps(
        viewTable()->savedViews([
            SavedView::make('legacy', 'Legacy')->parameters(['sort' => '-score']),
        ]),
        Request::create('/members?view=legacy&sort=name'),
    );

    // The reader replaced the dead family on purpose; there is nothing to report.
    expect($props['savedViews'])->not->toHaveKey('unresolved');
});

it('CONTAINS the one family that throws, instead of 422-ing the page load', function (): void {
    // The single most consequential line of the drift contract. Six families drop an unresolvable
    // value silently; the QueryBuilder filter throws `InvalidRuleTree`, a real 422, and
    // `resolveFilters()` has no catch. A view holding a rule tree for a constraint the author has
    // since removed would otherwise break the page outright rather than degrading.
    $table = Table::make('members')
        ->query(ViewedMember::query())
        ->columns([TextColumn::make('name')->sortable()])
        ->filters([QueryBuilder::make('q')->constraints([TextConstraint::make('name')])])
        ->savedViews([
            SavedView::make('legacy', 'Legacy rules')->parameters([
                'sort' => 'name',
                'filter' => ['q' => ['rules' => [
                    // `salary` is not among the declared constraints: this is the
                    // author having removed one after the view was saved.
                    ['type' => 'salary', 'operator' => 'above', 'settings' => ['number' => '1']],
                ]]],
            ]),
        ]);

    $props = viewProps($table, Request::create('/members?view=legacy'));

    // The page rendered, the surviving family applied, and the reader is told.
    expect($props['rows'])->toHaveCount(3)
        ->and($props['sort'])->toBe(['column' => 'name', 'direction' => 'asc'])
        ->and($props['savedViews']['unresolved'])->toBe(['filter']);
});

it('still refuses a crafted rule tree that arrives on the REQUEST rather than from a view', function (): void {
    // The positive control for the containment above, and the line that keeps it from being a
    // hole: the catch is scoped to expansion, so the boundary is untouched for a tree a client
    // sends directly.
    $table = Table::make('members')
        ->query(ViewedMember::query())
        ->columns([TextColumn::make('name')->sortable()])
        ->filters([QueryBuilder::make('q')->constraints([TextConstraint::make('name')])]);

    expect(fn (): array => viewProps($table, Request::create(
        '/members?filter[q][rules][0][type]=salary&filter[q][rules][0][operator]=above&filter[q][rules][0][settings][number]=1',
    )))->toThrow(InvalidRuleTree::class);
});

it('surfaces a stored group naming an undeclared group', function (): void {
    $props = viewProps(
        viewTable()->savedViews([
            SavedView::make('byoffice', 'By office')->parameters(['group' => 'office']),
        ]),
        Request::create('/members?view=byoffice'),
    );

    expect($props['savedViews']['unresolved'])->toBe(['group']);
});

// ---------------------------------------------------------------------------
// The boundary: validateSavedView and validateSavedViewDeletion
// ---------------------------------------------------------------------------

it('captures the resolved state through the resolvers, in the logical spelling', function (): void {
    $table = viewTable()
        ->saveViewUsing('/views')
        ->savedViewsWithoutAuthorization();

    $captured = $table->validateSavedView(
        Request::create('/members?sort=-role&search=Ada&filter[role][values][]=admin&per_page=25'),
    );

    expect($captured['parameters'])->toBe([
        'filter' => ['role' => ['values' => ['admin']]],
        'per_page' => '25',
        'search' => 'Ada',
        'sort' => '-role',
    ]);
});

it('refuses a sort, a filter and a page size the dialect never whitelisted', function (): void {
    $table = viewTable()->saveViewUsing('/views')->savedViewsWithoutAuthorization();

    $captured = $table->validateSavedView(
        Request::create('/members?sort=-secret&filter[nobody][values][]=x&per_page=999'),
    );

    expect($captured['parameters'])->not->toHaveKey('sort')
        ->and($captured['parameters'])->not->toHaveKey('filter')
        // per_page always captures, but as the CLAMPED value rather than the
        // requested one.
        ->and($captured['parameters']['per_page'])->toBe('10');
});

it('bounds the column state a client sent against the declared columns', function (): void {
    $table = viewTable()->saveViewUsing('/views')->savedViewsWithoutAuthorization();

    $captured = $table->validateSavedView(Request::create('/members', 'POST', [
        'columns' => ['order' => ['team', 'gone', 'name', 'team'], 'hidden' => ['gone', 'role']],
    ]));

    // A key naming no column is DROPPED rather than refusing the whole save, and
    // a duplicate is dropped with it. The stale-localStorage case is ordinary.
    expect($captured['columns'])->toBe([
        'order' => ['team', 'name'],
        'hidden' => ['role'],
    ]);
});

it('drops a hidden key the column manager cannot toggle, and keeps the toggleable one beside it', function (): void {
    $table = viewTable()->saveViewUsing('/views')->savedViewsWithoutAuthorization();

    $captured = $table->validateSavedView(Request::create('/members', 'POST', [
        'columns' => ['order' => ['name', 'role'], 'hidden' => ['name', 'role']],
    ]));

    expect($captured['columns']['hidden'])->toBe(['role'])
        ->and($captured['columns']['order'])->toBe(['name', 'role']);
});

it('refuses a save when the authorization closure does not answer a literal true', function (mixed $verdict): void {
    $table = viewTable()
        ->saveViewUsing('/views')
        ->authorizeSavedViewsUsing(fn (): mixed => $verdict);

    $table->validateSavedView(Request::create('/members'));
})->with([null, false, 0, '', 'yes', 1])->throws(AuthorizationException::class);

it('allows a save on a literal true', function (): void {
    // The positive control: the same boundary, the one verdict that passes.
    $table = viewTable()
        ->saveViewUsing('/views')
        ->authorizeSavedViewsUsing(fn (): bool => true);

    expect($table->validateSavedView(Request::create('/members?sort=name'))['parameters']['sort'])->toBe('name');
});

it('refuses a deletion naming a view this table does not serve', function (): void {
    $table = viewTable()
        ->savedViews([SavedView::make('mine', 'Mine')])
        ->deleteViewUsing('/views/{key}')
        ->savedViewsWithoutAuthorization();

    $table->validateSavedViewDeletion(Request::create('/members'), 'somebody-elses');
})->throws(AuthorizationException::class);

it('hands back the view being deleted, and gives the closure that view', function (): void {
    $seen = null;

    $table = viewTable()
        ->savedViews([SavedView::make('mine', 'Mine')->shared()])
        ->deleteViewUsing('/views/{key}')
        ->authorizeSavedViewsUsing(function (mixed $configuration) use (&$seen): bool {
            $seen = $configuration;

            return true;
        });

    $view = $table->validateSavedViewDeletion(Request::create('/members'), 'mine');

    expect($view->key())->toBe('mine')
        ->and($seen)->toBe($view)
        ->and($view->isShared())->toBeTrue();
});

// ---------------------------------------------------------------------------
// A saved view's column order and the column groups
// ---------------------------------------------------------------------------

function groupedViewTable(bool $reorderable = true): Table
{
    $table = Table::make('members')
        ->query(ViewedMember::query())
        ->columns([
            TextColumn::make('name'),
            ColumnGroup::make('Access', [
                TextColumn::make('role')->toggleable(),
                TextColumn::make('team')->toggleable(),
                TextColumn::make('clearance')->hidden(),
            ]),
            TextColumn::make('note'),
        ])
        ->saveViewUsing('/views')
        ->savedViewsWithoutAuthorization();

    return $reorderable ? $table->reorderableColumns() : $table;
}

/** @param  array<string, mixed>  $columns */
function saveViewColumns(Table $table, array $columns): array
{
    return $table->validateSavedView(Request::create('/members', 'POST', ['columns' => $columns]));
}

function refusedColumnOrder(Table $table, array $columns): ValidationException
{
    try {
        saveViewColumns($table, $columns);
    } catch (ValidationException $exception) {
        return $exception;
    }

    throw new RuntimeException('The save was accepted.');
}

it('stores an order that moves a whole group as one block', function (): void {
    $captured = saveViewColumns(groupedViewTable(), ['order' => ['role', 'team', 'note', 'name'], 'hidden' => []]);

    expect($captured['columns']['order'])->toBe(['role', 'team', 'note', 'name']);
});

it('refuses an order that carries a member out of its group', function (array $order): void {
    $exception = refusedColumnOrder(groupedViewTable(), ['order' => $order]);

    expect($exception->errors())->toHaveKey('columns.order');
})->with([
    'a foreign column between the members' => [['role', 'name', 'team', 'note']],
    'a member sent to the far end' => [['role', 'name', 'note', 'team']],
    'duplicates dropped to reveal the split' => [['role', 'name', 'role', 'team']],
]);

it('accepts an order the reconciliation keeps whole, partial as it is', function (array $order): void {
    expect(saveViewColumns(groupedViewTable(), ['order' => $order])['columns']['order'])->toBe($order);
})->with([
    'a partial order that leaves the group to the declared tail' => [['note', 'name']],
    'an order naming the group alone' => [['role', 'team']],
    'a member named once, its sibling seated beside it' => [['team', 'name']],
    'a member named once, the order going on without its sibling' => [['role', 'name']],
]);

it('judges a fixed column where the renderer puts it, at the start, and only where fixed() takes effect', function (): void {
    $fixed = fn (bool $reorderable): Table => Table::make('members')
        ->query(ViewedMember::query())
        ->columns([
            TextColumn::make('name')->fixed(),
            ColumnGroup::make('Access', [TextColumn::make('role'), TextColumn::make('team')]),
        ])
        ->saveViewUsing('/views')
        ->savedViewsWithoutAuthorization()
        ->reorderableColumns($reorderable);

    // The renderer lifts the fixed column out from between the members, so the group stays whole.
    expect(saveViewColumns($fixed(true), ['order' => ['role', 'name', 'team']])['columns']['order'])->toBe(['role', 'name', 'team']);

    // POSITIVE CONTROL: where fixed() is inert the same order does split the group.
    expect(refusedColumnOrder($fixed(false), ['order' => ['role', 'name', 'team']])->errors())->toHaveKey('columns.order');
});

it('refuses a split on a table that is not reorderable too, because the renderer applies the same rule', function (): void {
    expect(refusedColumnOrder(groupedViewTable(reorderable: false), ['order' => ['role', 'name', 'team', 'note']])->errors())->toHaveKey('columns.order');
});

it('drops a group label and an undeclared key as it drops any unknown column, and stores the rest', function (): void {
    $captured = saveViewColumns(groupedViewTable(), ['order' => ['Access', 'group::Access', 'team', 'role', 'name'], 'hidden' => ['Access']]);

    expect($captured['columns'])->toBe(['order' => ['team', 'role', 'name'], 'hidden' => []]);
});

it('never stores or names a member the author hid, however the payload mentions it', function (): void {
    $table = groupedViewTable();

    $stored = saveViewColumns($table, ['order' => ['clearance', 'role', 'team'], 'hidden' => ['clearance']]);

    expect($stored['columns'])->toBe(['order' => ['role', 'team'], 'hidden' => []]);

    $refusal = refusedColumnOrder($table, ['order' => ['clearance', 'role', 'name', 'team'], 'hidden' => ['clearance']]);

    expect(json_encode([$refusal->errors(), $refusal->getMessage()]))->not->toContain('clearance');
});

it('refuses a split before the application stores anything, so the caller never sees a half bound order', function (): void {
    $table = groupedViewTable();

    expect(fn () => saveViewColumns($table, ['order' => ['role', 'name', 'team'], 'hidden' => ['team']]))->toThrow(ValidationException::class);
});

it('marks a shortcut view and leaves the others unmarked, naming the bar only when one is drawn', function () {
    $table = fn (bool $shortcut): array => Table::make('views')
        ->columns([TextColumn::make('name')])
        ->savedViews([SavedView::make('pro', 'Pro')->shortcut($shortcut), SavedView::make('all', 'All')])
        ->records([])
        ->toNode()['props'];

    expect($table(true)['savedViews']['items'][0]['shortcut'])->toBeTrue()
        ->and($table(true)['savedViews']['items'][1])->not->toHaveKey('shortcut')
        ->and($table(true)['translations'])->toHaveKey('savedViewShortcuts')
        ->and($table(false)['savedViews']['items'][0])->not->toHaveKey('shortcut')
        ->and($table(false)['translations'])->not->toHaveKey('savedViewShortcuts');
});
