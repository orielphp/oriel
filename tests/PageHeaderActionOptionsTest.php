<?php

declare(strict_types=1);

use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Concerns\InteractsWithHeader;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Text;

/** An async select in a page header action's modal searches through the page's options route (ADR-0160). */
class PhoPage extends Page
{
    use InteractsWithHeader;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('Assign')->key('assign')->action('/pho/assign')->schema([
                Select::make('owner')->searchable()->getSearchResultsUsing(fn (string $search): array => ['o' => 'Owner '.$search]),
            ]),
            Action::make('Hidden')->key('hidden')->action('/pho/hidden')->hidden()->schema([
                Select::make('secret')->searchable()->getSearchResultsUsing(fn (string $search): array => ['s' => 'SECRET']),
            ]),
        ];
    }

    protected function content(): array
    {
        return $this->withHeader([Text::make('Body')]);
    }
}

beforeEach(function (): void {
    Page::route('pho', PhoPage::class);
});

it('points the header action\'s select at the page\'s options route and answers it, a hidden action\'s 404ing', function (): void {
    $json = (string) json_encode($this->get('/pho', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope'), JSON_UNESCAPED_SLASHES);

    expect($json)->toContain('"optionsUrl":"/pho/_oriel/options/owner"');

    $this->getJson('/pho/_oriel/options/owner?search=a')->assertOk()->assertExactJson([['value' => 'o', 'label' => 'Owner a']]);
    $this->getJson('/pho/_oriel/options/secret?search=a')->assertNotFound();
});
