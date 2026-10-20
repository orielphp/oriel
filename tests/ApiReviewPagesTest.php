<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Concerns\InteractsWithHeader;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Actions;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Enums\Alignment;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Schema\Support\DeferredRegion;

/**
 * The 2026-10-20 API review, round 3: Section::footerActions() (D31), header hooks for any Page
 * (D32), the page options endpoint (D38) and rescued whenVisible() regions (D41).
 */

// --- D31: Section::footerActions() -------------------------------------------------------------

it('draws footer actions as the actions row the composition recipe built by hand', function (): void {
    $sugar = Section::make('API access')
        ->footerActions([Action::make('Revoke all tokens')->action('/tokens/revoke')->color('danger')])
        ->footerActionsAlignment(Alignment::End)
        ->toNode();

    $recipe = Section::make('API access')
        ->footer([Flex::make([Action::make('Revoke all tokens')->action('/tokens/revoke')->color('danger')->grow(false)])->alignment('end')])
        ->toNode();

    expect($sugar)->toBe($recipe)
        ->and($sugar['slots']['footer'][0]['props'])->toBe(['align' => 'end'])
        ->and($sugar['slots']['footer'][0]['children'][0]['props']['grow'])->toBeFalse();
});

it('reads the alignment at serialization, so it may come before the actions', function (): void {
    $before = Section::make('A')->footerActionsAlignment('center')->footerActions([Action::make('Save')]);
    $after = Section::make('A')->footerActions([Action::make('Save')])->footerActionsAlignment('center');

    expect($before->toNode())->toBe($after->toNode())
        ->and($after->toNode()['slots']['footer'][0]['props'])->toBe(['align' => 'center']);
});

it('folds v5 alignment names onto the flex vocabulary, omitting the start default', function (Alignment|string|Closure|null $alignment, ?array $props): void {
    $row = Section::make('A')->footerActions([Action::make('Save')])->footerActionsAlignment($alignment)->toNode()['slots']['footer'][0];

    expect($row['props'] ?? null)->toBe($props);
})->with([
    'justify folds onto between, as in v5' => [Alignment::Justify, ['align' => 'between']],
    'right folds onto end' => [Alignment::Right, ['align' => 'end']],
    'a closure' => [fn (): string => 'between', ['align' => 'between']],
    'start is omitted' => [Alignment::Start, null],
    'null is the default' => [null, null],
]);

it('refuses an unknown literal alignment when it is declared', function (): void {
    expect(fn () => Section::make('A')->footerActionsAlignment('diagonal'))
        ->toThrow(InvalidArgumentException::class, 'Unknown flex alignment "diagonal"');
});

it('adds to the row on each call, and footer() written later replaces it', function (): void {
    $section = Section::make('A')->footerActions([Action::make('Save')])->footerActions([Action::make('Discard')]);

    expect(array_column(array_column($section->toNode()['slots']['footer'][0]['children'], 'props'), 'label'))->toBe(['Save', 'Discard'])
        ->and($section->footer([Text::make('Saved')])->toNode()['slots']['footer'])->toBe([Text::make('Saved')->toNode()]);
});

it('writes no footer for an empty list, beside a list that writes one', function (): void {
    expect(Section::make('A')->footerActions([])->toNode())->not->toHaveKey('slots')
        ->and(Section::make('A')->footerActions([Action::make('Save')])->toNode()['slots'])->toHaveKey('footer');
});

it('keeps an action that asked not to grow, as the actions row does', function (): void {
    expect(Section::make('A')->footerActions([Action::make('Save')])->toNode()['slots']['footer'][0])
        ->toBe(Actions::make([Action::make('Save')])->toNode());
});

// --- D32: header hooks for any Page ------------------------------------------------------------

class ArpDashboardPage extends Page
{
    use InteractsWithHeader;

    public function getSubheading(): ?string
    {
        return 'Everything your team is working on.';
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('View projects')->url('/projects')];
    }

    protected function getHeaderWidgets(): array
    {
        return [Stat::make('Open', 12), Stat::make('Shipped', 9)->hidden()];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 3;
    }

    protected function content(): array
    {
        return $this->withHeader([Text::make('Body')]);
    }
}

class ArpBarePage extends Page
{
    use InteractsWithHeader;

    protected function content(): array
    {
        return $this->withHeader([Text::make('Body')]);
    }
}

it('composes the header row the pages recipe built by hand, then the widgets, then the body', function (): void {
    $children = (new ArpDashboardPage)->envelope()->toArray()['schema']['children'];

    $recipe = Flex::make([
        Stack::make()->gap(2)->schema([
            Heading::make('Arp Dashboard')->level(1),
            Text::make('Everything your team is working on.')->color('gray')->size('lg'),
        ]),
        Flex::make([Action::make('View projects')->url('/projects')])->grow(false),
    ])->from('sm');

    expect($children)->toHaveCount(3)
        ->and($children[0])->toBe($recipe->toNode())
        ->and($children[1])->toBe(Grid::make(3)->schema([Stat::make('Open', 12)])->toNode())
        ->and($children[2])->toBe(Text::make('Body')->toNode());
});

it('degrades to a bare heading named by the page title, with no band, when the hooks hold nothing', function (): void {
    expect((new ArpBarePage)->envelope()->toArray()['schema']['children'])->toBe([
        Heading::make('Arp Bare')->level(1)->toNode(),
        Text::make('Body')->toNode(),
    ]);
});

// --- D38: the page options endpoint ------------------------------------------------------------

function arpMentorSelect(string $name = 'mentor_id', string $prefix = 'Mentor'): Select
{
    return Select::make($name)->getSearchResultsUsing(fn (string $search): array => ['1' => "{$prefix} {$search}"]);
}

class ArpOptionsPage extends Page
{
    protected function content(): array
    {
        return [
            Form::make('/arp/save')->schema([arpMentorSelect()]),
            Section::make('Hidden')->hidden()->schema([
                Form::make('/arp/hidden')->schema([arpMentorSelect('secret_id')]),
            ]),
            Region::make('notes'),
        ];
    }

    protected function regions(): array
    {
        return ['notes' => fn (): array => [Form::make('/arp/notes')->schema([arpMentorSelect('reviewer_id', 'Reviewer')])]];
    }
}

class ArpPlainPage extends Page
{
    protected function content(): array
    {
        return [Form::make('/arp/save')->schema([arpMentorSelect()])];
    }
}

class ArpTwinPage extends Page
{
    protected function content(): array
    {
        return [
            Form::make('/arp/one')->schema([arpMentorSelect()]),
            Form::make('/arp/two')->schema([arpMentorSelect()]),
        ];
    }
}

class ArpSplitPage extends Page
{
    protected function content(): array
    {
        return [Form::make('/arp/one')->schema([arpMentorSelect()]), Region::make('more')];
    }

    protected function regions(): array
    {
        return ['more' => fn (): array => [Form::make('/arp/two')->schema([arpMentorSelect()])]];
    }
}

it('registers the options endpoint beside the page and its reactive twin, configured with them', function (): void {
    $routes = Page::route('arp', ArpOptionsPage::class, 'arp')->middleware('auth');

    expect($routes->options->uri())->toBe('arp/_oriel/options/{orielField}/{orielRegion?}')
        ->and($routes->options->methods())->toContain('GET')
        ->and($routes->options->getName())->toBe('arp.oriel-options')
        ->and($routes->options->middleware())->toBe(['auth'])
        ->and($routes->page->middleware())->toBe(['auth'])
        ->and($routes->reactive->middleware())->toBe(['auth']);
});

it('points a page form\'s closure select at the endpoint, which answers its search', function (): void {
    Page::route('arp', ArpOptionsPage::class);

    $select = data_get(invokePage(new ArpOptionsPage, inertiaRequest('/arp')), 'props.envelope.schema.children.0.children.0.props');

    expect($select['optionsUrl'])->toBe('/arp/_oriel/options/mentor_id');

    $this->get('/arp/_oriel/options/mentor_id?search=Ann')
        ->assertOk()
        ->assertExactJson([['value' => 1, 'label' => 'Mentor Ann']]);
});

it('leaves a page registered without Page::route() asking for optionsUrl(), beside the routed page that gets one', function (): void {
    Route::get('arp-plain', ArpPlainPage::class);
    Page::route('arp', ArpOptionsPage::class);

    expect(fn () => invokePage(new ArpPlainPage, inertiaRequest('/arp-plain')))
        ->toThrow(InvalidArgumentException::class, 'declares getSearchResultsUsing() outside a resource context')
        ->and(data_get(invokePage(new ArpOptionsPage, inertiaRequest('/arp')), 'props.envelope.schema.children.0.children.0.props.optionsUrl'))
        ->toBe('/arp/_oriel/options/mentor_id');
});

it('addresses a region\'s select by the region, and answers it from that region', function (): void {
    Page::route('arp', ArpOptionsPage::class);

    $select = data_get(invokePage(new ArpOptionsPage, regionPartialRequest(['regions.notes'], uri: '/arp')), 'props.regions.notes.0.children.0.props');

    expect($select['optionsUrl'])->toBe('/arp/_oriel/options/reviewer_id/notes');

    $this->get('/arp/_oriel/options/reviewer_id/notes?search=Bo')->assertOk()->assertExactJson([['value' => 1, 'label' => 'Reviewer Bo']]);
    $this->get('/arp/_oriel/options/reviewer_id')->assertNotFound();
    $this->get('/arp/_oriel/options/reviewer_id/elsewhere')->assertNotFound();
});

it('answers only for a select the page draws', function (): void {
    Page::route('arp', ArpOptionsPage::class);

    $this->get('/arp/_oriel/options/secret_id?search=x')->assertNotFound();
    $this->get('/arp/_oriel/options/unknown?search=x')->assertNotFound();
    $this->get('/arp/_oriel/options/mentor_id?search=x')->assertOk();
});

it('refuses two forms of one scope answering one name, beside the same names split across scopes', function (): void {
    Page::route('arp-twin', ArpTwinPage::class);
    Page::route('arp-split', ArpSplitPage::class);

    expect(fn () => invokePage(new ArpTwinPage, inertiaRequest('/arp-twin')))
        ->toThrow(LogicException::class, 'Two forms or tables answer the async select or filter "mentor_id" in one scope');

    $body = invokePage(new ArpSplitPage, inertiaRequest('/arp-split'));

    expect(data_get($body, 'props.envelope.schema.children.0.children.0.props.optionsUrl'))->toBe('/arp-split/_oriel/options/mentor_id')
        ->and(data_get($body, 'props.regions.more.0.children.0.props.optionsUrl'))->toBe('/arp-split/_oriel/options/mentor_id/more');
});

class ArpTeam extends Model
{
    protected $table = 'arp_teams';

    protected $guarded = [];

    public $timestamps = false;
}

class ArpUser extends Model
{
    protected $table = 'arp_users';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<ArpTeam, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(ArpTeam::class, 'team_id');
    }
}

class ArpMembersPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('members')
                ->query(ArpUser::query())
                ->columns([TextColumn::make('name')])
                ->filters([SelectFilter::make('team')->relationship('team', 'name')->searchable()]),
        ];
    }
}

describe('a table on a page', function (): void {
    beforeEach(function (): void {
        Schema::create('arp_teams', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('arp_users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->foreignId('team_id')->nullable();
        });
        ArpTeam::insert([['id' => 1, 'name' => 'Platform'], ['id' => 2, 'name' => 'Design']]);
    });

    afterEach(function (): void {
        Schema::dropIfExists('arp_users');
        Schema::dropIfExists('arp_teams');
    });

    it('serves a lazy relationship filter from the endpoint', function (): void {
        Page::route('arp-members', ArpMembersPage::class);

        $filters = data_get(invokePage(new ArpMembersPage, inertiaRequest('/arp-members')), 'props.envelope.schema.children.0.props.filters');

        expect(collect($filters)->firstWhere('name', 'team')['optionsUrl'])->toBe('/arp-members/_oriel/options/team');

        $this->get('/arp-members/_oriel/options/team?search=Plat')->assertOk()->assertExactJson([['value' => '1', 'label' => 'Platform']]);
    });

    it('still refuses the filter on a page the endpoint is not routed to', function (): void {
        expect(fn () => invokePage(new ArpMembersPage, inertiaRequest('/arp-members')))
            ->toThrow(InvalidArgumentException::class, 'Give it optionsUrl()');
    });
});

// --- D41: rescued whenVisible() regions --------------------------------------------------------

class ArpVisibleRegionPage extends Page
{
    protected function content(): array
    {
        return [Region::make('cards'), Region::make('stats')];
    }

    protected function regions(): array
    {
        return [
            'cards' => DeferredRegion::make(fn (): array => throw new RuntimeException('The cards service is down.'))->whenVisible(),
            'stats' => DeferredRegion::make(fn (): array => [Text::make('Stats')])->whenVisible(),
        ];
    }
}

it('contains a failing visible region: reported, named in rescuedProps, the page still answered', function (): void {
    Exceptions::fake();

    $body = invokePage(new ArpVisibleRegionPage, regionPartialRequest(['regions.cards']));

    expect($body['rescuedProps'])->toBe(['regions.cards'])
        ->and($body['props']['regions'])->toBe([Page::REGIONS_PLACEHOLDER => true]);
    Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'The cards service is down.');
});

it('resolves a healthy visible region on its partial, with nothing rescued', function (): void {
    $body = invokePage(new ArpVisibleRegionPage, regionPartialRequest(['regions.stats']));

    expect($body['props']['regions']['stats'])->toBe([Text::make('Stats')->toNode()])
        ->and($body)->not->toHaveKey('rescuedProps');
});

it('keeps a visible region out of the first paint and out of deferredProps', function (): void {
    $body = invokePage(new ArpVisibleRegionPage, inertiaRequest());

    expect($body['props']['regions'])->toBe([Page::REGIONS_PLACEHOLDER => true])
        ->and($body)->not->toHaveKey('deferredProps')
        ->and($body)->not->toHaveKey('rescuedProps');
});

// The client deep-merges a partial's `regions` over the page's only when both are JSON objects, so
// a reload whose only region was rescued must not answer `[]`, which would replace the map and
// drop every region already drawn.
it('answers a partial whose only region was rescued with regions as a JSON object, as a healthy reload does', function (string $region, bool $rescued): void {
    Exceptions::fake();

    $request = regionPartialRequest(['regions.'.$region]);
    $page = json_decode((new ArpVisibleRegionPage)($request)->toResponse($request)->getContent(), flags: JSON_THROW_ON_ERROR);

    expect($page->props->regions)->toBeInstanceOf(stdClass::class)
        ->and(property_exists($page->props->regions, $region))->toBe(! $rescued)
        ->and(isset($page->rescuedProps))->toBe($rescued);
})->with([
    'the rescued region' => ['cards', true],
    'the healthy region (positive control)' => ['stats', false],
]);

it('refuses the placeholder as a region name, so no region can collide with it', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [];
        }

        protected function regions(): array
        {
            return [Page::REGIONS_PLACEHOLDER => fn (): array => []];
        }
    };

    expect(fn () => invokePage($page, inertiaRequest()))
        ->toThrow(InvalidArgumentException::class, 'Region name "_oriel" must be kebab-case');
});
