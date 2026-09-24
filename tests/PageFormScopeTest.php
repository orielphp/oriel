<?php

declare(strict_types=1);

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Utilities\Get;

// The ADR-0048 amendment of 2026-09-24: a reactive form's state belongs to the
// form that posted it. A re-evaluation names its form, the page hands the posted
// state to that form alone, and the answer can be that form alone, under the
// `formScope` prop, the page form's counterpart of ADR-0102's `actionScope`.
//
// The shipped defect this pins at the server (filed at ADR-0103 F8): the page
// handed one form's posted state to every reactive form it built, so a second
// form was serialized against the first form's entries and lost the fields its
// own state revealed.

/** The plan select reveals a purchase order field on the annual plan. */
function pfsPlanForm(): Form
{
    return Form::make('/pfs/plan')->schema([
        Select::make('plan')->options(['monthly' => 'Monthly', 'annual' => 'Annual'])->live(),
        TextInput::make('purchase_order')->visible(fn (Get $get): bool => $get('plan') === 'annual'),
    ]);
}

/** Its OWN default reveals the email field, so a foreign state hides it. */
function pfsContactForm(): Form
{
    return Form::make('/pfs/contact')->schema([
        Select::make('notify')->options(['yes' => 'Yes', 'no' => 'No'])->default('yes')->live(),
        TextInput::make('email')->visible(fn (Get $get): bool => $get('notify') === 'yes'),
    ]);
}

class PfsPage extends Page
{
    protected function content(): array
    {
        return [
            pfsPlanForm(),
            pfsContactForm(),
            Section::make('Hidden')->visible(false)->schema([
                Form::make('/pfs/buried')->schema([
                    Select::make('kind')->options(['a' => 'A'])->live(),
                    TextInput::make('detail')->visible(fn (Get $get): bool => $get('kind') === 'a'),
                ]),
            ]),
            Form::make('/pfs/keyed')->key('keyed-form')->schema([
                Select::make('size')->options(['s' => 'S', 'l' => 'L'])->live(),
                TextInput::make('reason')->visible(fn (Get $get): bool => $get('size') === 'l'),
            ]),
            Section::make('Deferred')->key('pfs-deferred')->deferLoading()->schema([TextInput::make('outside')]),
        ];
    }
}

class PfsRegionPage extends Page
{
    protected function content(): array
    {
        return [pfsPlanForm(), Region::make('contact')];
    }

    protected function regions(): array
    {
        return ['contact' => fn (): array => [pfsContactForm()]];
    }
}

class PfsTwinPage extends Page
{
    protected function content(): array
    {
        return [pfsPlanForm(), pfsPlanForm()];
    }
}

/** Reactive forms no action names: one with none, one with an empty one. */
class PfsNamelessPage extends Page
{
    protected function content(): array
    {
        return [
            Form::make()->schema([
                Select::make('plan')->options(['monthly' => 'Monthly', 'annual' => 'Annual'])->live(),
                TextInput::make('purchase_order')->visible(fn (Get $get): bool => $get('plan') === 'annual'),
            ]),
            Form::make('')->schema([
                Select::make('notify')->options(['yes' => 'Yes', 'no' => 'No'])->default('yes')->live(),
                TextInput::make('email')->visible(fn (Get $get): bool => $get('notify') === 'yes'),
            ]),
        ];
    }
}

class PfsSaveOnlyPage extends Page
{
    protected function content(): array
    {
        return [
            Form::make()->saveUsing('/pfs/items/ada')->saveWithoutAuthorization()->schema([
                Select::make('plan')->options(['monthly' => 'Monthly', 'annual' => 'Annual'])->live()->savesOnChange(),
                TextInput::make('purchase_order')->visible(fn (Get $get): bool => $get('plan') === 'annual'),
            ]),
        ];
    }
}

class PfsDuplicateKeyPage extends Page
{
    protected function content(): array
    {
        return [pfsPlanForm()->key('billing'), pfsContactForm()->key('billing')];
    }
}

class PfsWithheldPage extends Page
{
    protected function content(): array
    {
        return [Section::make('Later')->key('later')->deferLoading()->schema([pfsPlanForm()])];
    }
}

class PfsReservedPropPage extends Page
{
    protected function content(): array
    {
        return [pfsPlanForm()];
    }

    protected function extraProps(): array
    {
        return [Page::FORM_SCOPE_PROP => 'mine'];
    }
}

const PFS_INERTIA = ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'];

/**
 * @param  array<string, mixed>  $payload
 * @param  array<string, string>  $headers
 * @return array<string, mixed>
 */
function pfsPost(mixed $test, string $uri, array $payload, string $only, array $headers = []): array
{
    return $test->post($uri.'/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => $payload], [
        ...PFS_INERTIA,
        'X-Inertia-Partial-Component' => 'OrielPage',
        'X-Inertia-Partial-Data' => $only,
        ...$headers,
    ])->assertOk()->json('props');
}

/**
 * @param  array<string, mixed>  $form
 * @return list<string>
 */
function pfsNames(array $form): array
{
    return array_values(array_filter(array_map(
        static fn (array $child): ?string => $child['props']['name'] ?? null,
        $form['children'] ?? [],
    )));
}

beforeEach(function (): void {
    Page::route('pfs', PfsPage::class);
    Page::route('pfs-region', PfsRegionPage::class);
    Page::route('pfs-twin', PfsTwinPage::class);
    Page::route('pfs-reserved', PfsReservedPropPage::class);
    Page::route('pfs-nameless', PfsNamelessPage::class);
    Page::route('pfs-duplicate-key', PfsDuplicateKeyPage::class);
    Page::route('pfs-save-only', PfsSaveOnlyPage::class);
    Page::route('pfs-withheld', PfsWithheldPage::class);
});

it('hands a re-evaluation\'s state to the form it names and to no other', function (): void {
    $envelope = pfsPost($this, '/pfs', ['state' => ['plan' => 'annual'], 'updated' => 'plan', Page::REACTIVE_FORM_KEY => '/pfs/plan'], 'envelope')['envelope'];

    [$plan, $contact] = $envelope['schema']['children'];

    // The named form answers from what it posted.
    expect(pfsNames($plan))->toBe(['plan', 'purchase_order'])
        // The other form answers from its OWN seed: its default reveals the
        // email field. Handed the plan form's state, it read `notify` as null and
        // lost it, which is the defect.
        ->and(pfsNames($contact))->toBe(['notify', 'email']);
});

it('hands a payload that names no form to none of them', function (): void {
    $unnamed = pfsPost($this, '/pfs', ['state' => ['plan' => 'annual'], 'updated' => 'plan'], 'envelope')['envelope']['schema']['children'][0];
    // The positive control: the same state, naming the form, reveals the field.
    $named = pfsPost($this, '/pfs', ['state' => ['plan' => 'annual'], 'updated' => 'plan', Page::REACTIVE_FORM_KEY => '/pfs/plan'], 'envelope')['envelope']['schema']['children'][0];

    expect(pfsNames($unnamed))->toBe(['plan'])
        ->and(pfsNames($named))->toBe(['plan', 'purchase_order']);
});

it('answers a re-evaluation under the form scope with that form alone and leaves the envelope unbuilt', function (): void {
    $props = pfsPost($this, '/pfs', ['state' => ['plan' => 'annual'], 'updated' => 'plan', Page::REACTIVE_FORM_KEY => '/pfs/plan'], Page::FORM_SCOPE_PROP);

    $scope = $props[Page::FORM_SCOPE_PROP];

    expect($props)->not->toHaveKey('envelope')
        ->and($scope['type'])->toBe('form')
        ->and($scope['props']['action'])->toBe('/pfs/plan')
        ->and($scope['props']['reactive'])->toEndWith('/pfs/'.Page::REACTIVE_SEGMENT)
        ->and(pfsNames($scope))->toBe(['plan', 'purchase_order']);
});

it('names a keyed form by its key and an unkeyed one by its action', function (): void {
    $keyed = pfsPost($this, '/pfs', ['state' => ['size' => 'l'], 'updated' => 'size', Page::REACTIVE_FORM_KEY => 'keyed-form'], Page::FORM_SCOPE_PROP)[Page::FORM_SCOPE_PROP];
    // A keyed form's action does not name it: the key does.
    $byAction = pfsPost($this, '/pfs', ['state' => ['size' => 'l'], 'updated' => 'size', Page::REACTIVE_FORM_KEY => '/pfs/keyed'], Page::FORM_SCOPE_PROP);

    expect($keyed['key'])->toBe('keyed-form')
        ->and(pfsNames($keyed))->toBe(['size', 'reason'])
        ->and($byAction[Page::FORM_SCOPE_PROP])->toBeNull();
});

it('answers nothing for a form the reader cannot see or the page does not carry', function (): void {
    $hidden = pfsPost($this, '/pfs', ['state' => ['kind' => 'a'], 'updated' => 'kind', Page::REACTIVE_FORM_KEY => '/pfs/buried'], Page::FORM_SCOPE_PROP);
    $unknown = pfsPost($this, '/pfs', ['state' => [], 'updated' => null, Page::REACTIVE_FORM_KEY => '/nowhere'], Page::FORM_SCOPE_PROP);
    // The positive control: a visible form answers.
    $visible = pfsPost($this, '/pfs', ['state' => [], 'updated' => null, Page::REACTIVE_FORM_KEY => '/pfs/plan'], Page::FORM_SCOPE_PROP);

    expect($hidden[Page::FORM_SCOPE_PROP])->toBeNull()
        ->and($unknown[Page::FORM_SCOPE_PROP])->toBeNull()
        ->and($visible[Page::FORM_SCOPE_PROP])->not->toBeNull();
});

it('builds only the region the request names', function (): void {
    $scope = pfsPost($this, '/pfs-region', ['state' => ['notify' => 'no'], 'updated' => 'notify', Page::REACTIVE_FORM_KEY => '/pfs/contact', Page::REACTIVE_REGION_KEY => 'contact'], Page::FORM_SCOPE_PROP)[Page::FORM_SCOPE_PROP];
    // The page's own content does not hold the contact form.
    $content = pfsPost($this, '/pfs-region', ['state' => ['notify' => 'no'], 'updated' => 'notify', Page::REACTIVE_FORM_KEY => '/pfs/contact'], Page::FORM_SCOPE_PROP)[Page::FORM_SCOPE_PROP];
    $undeclared = pfsPost($this, '/pfs-region', ['state' => [], 'updated' => null, Page::REACTIVE_FORM_KEY => '/pfs/contact', Page::REACTIVE_REGION_KEY => 'elsewhere'], Page::FORM_SCOPE_PROP)[Page::FORM_SCOPE_PROP];

    expect(pfsNames($scope))->toBe(['notify'])
        ->and($content)->toBeNull()
        ->and($undeclared)->toBeNull();
});

it('refuses two reactive forms one name would address, on the maintainer\'s verdict', function (): void {
    $this->withoutExceptionHandling();

    $this->get('/pfs-twin', PFS_INERTIA);
})->throws(LogicException::class, 'Two reactive forms answer to "/pfs/plan"');

it('refuses a reactive form nothing names, an empty action naming nothing (review finding 5)', function (): void {
    $this->withoutExceptionHandling();

    $this->get('/pfs-nameless', PFS_INERTIA);
})->throws(LogicException::class, 'has no key(), no action and no saveUsing() url');

it('names a save-only form by its save url, and it reacts (review finding 4)', function (): void {
    [$form] = $this->get('/pfs-save-only', PFS_INERTIA)->assertOk()->json('props.envelope.schema.children');

    expect($form)->not->toHaveKey('key')
        ->and($form['props']['save']['url'])->toBe('/pfs/items/ada');

    $scope = pfsPost($this, '/pfs-save-only', ['state' => ['plan' => 'annual'], 'updated' => 'plan', Page::REACTIVE_FORM_KEY => '/pfs/items/ada'], Page::FORM_SCOPE_PROP)[Page::FORM_SCOPE_PROP];

    expect(pfsNames($scope))->toBe(['plan', 'purchase_order']);
});

it('refuses two reactive forms an author gave one key', function (): void {
    $this->withoutExceptionHandling();

    $this->get('/pfs-duplicate-key', PFS_INERTIA);
})->throws(LogicException::class, 'Two reactive forms answer to "billing"');

it('answers nothing for a form inside a container the request leaves withheld (review finding 6)', function (): void {
    $withheld = pfsPost($this, '/pfs-withheld', ['state' => ['plan' => 'annual'], 'updated' => 'plan', Page::REACTIVE_FORM_KEY => '/pfs/plan'], Page::FORM_SCOPE_PROP);
    // The positive control: named in the loaded set, the container is filled and the form answers.
    $loaded = pfsPost($this, '/pfs-withheld', ['state' => ['plan' => 'annual'], 'updated' => 'plan', Page::REACTIVE_FORM_KEY => '/pfs/plan'], Page::FORM_SCOPE_PROP, [Page::LOADED_HEADER => 'later']);

    expect($withheld[Page::FORM_SCOPE_PROP])->toBeNull()
        ->and(pfsNames($loaded[Page::FORM_SCOPE_PROP]))->toBe(['plan', 'purchase_order']);
});

it('refuses extraProps that declare the reserved form scope prop', function (): void {
    $this->withoutExceptionHandling();

    $this->get('/pfs-reserved', PFS_INERTIA);
})->throws(RuntimeException::class, 'reserved "formScope" prop');
