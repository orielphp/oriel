<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Oriel\Oriel\Pages\SimplePage;
use Oriel\Oriel\Schema\Components\AccountWidget;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\OrielInfoWidget;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Enums\Alignment;
use Oriel\Oriel\Schema\Enums\Width;

it('sends revealable on a password input with v5\'s show and hide names', function (): void {
    $node = TextInput::make('password')->password()->revealable()->toNode();

    expect($node['props'])
        ->toMatchArray(['inputType' => 'password', 'revealable' => true])
        ->and($node['props']['translations'])->toBe(['show_password' => 'Show password', 'hide_password' => 'Hide password']);
});

it('omits revealable when off, and refuses it on an input that is not a password, as v5 does', function (): void {
    expect(TextInput::make('password')->password()->revealable(false)->toNode()['props'])
        ->not->toHaveKey('revealable')
        ->not->toHaveKey('translations');

    expect(fn (): array => TextInput::make('email')->revealable()->toNode())
        ->toThrow(LogicException::class, 'The text input [email] is not a [password()], so it cannot be [revealable()].');
});

it('resolves a revealable closure', function (): void {
    expect(TextInput::make('password')->password()->revealable(fn (): bool => false)->toNode()['props'])->not->toHaveKey('revealable');
});

it('draws the account widget for the signed in reader, with the url the application signs out at', function (): void {
    test()->actingAs(new GenericUser(['id' => 1, 'name' => 'Dan Harrin']));

    $grid = Grid::make(2)->schema([AccountWidget::make()->logoutUrl('/logout')]);

    expect($grid->toNode()['children'][0])->toBe([
        'type' => 'account-widget',
        'props' => [
            'logoutUrl' => '/logout',
            'name' => 'Dan Harrin',
            'translations' => ['welcome' => 'Welcome', 'logout' => 'Sign out'],
        ],
    ]);
});

it('hides the account widget from a guest, as v5\'s canView() asks auth()->check()', function (): void {
    $grid = Grid::make(2)->schema([AccountWidget::make()->logoutUrl('/logout'), Section::make('Beside')]);

    expect(array_column($grid->toNode()['children'], 'type'))->toBe(['section']);
});

it('refuses an account widget with no sign out url, since Oriel owns no sign out route', function (): void {
    test()->actingAs(new GenericUser(['id' => 1, 'name' => 'Dan']));

    expect(fn (): array => AccountWidget::make()->toNode())
        ->toThrow(InvalidArgumentException::class, 'AccountWidget::make() requires logoutUrl()');
});

it('composes the info widget from a section naming the framework, its version and two links', function (): void {
    $node = OrielInfoWidget::make()->toNode();

    expect($node['type'])->toBe('section')
        ->and(json_encode($node, JSON_THROW_ON_ERROR))
        ->toContain('"Oriel"')
        ->toContain('"Documentation"')
        ->toContain('"GitHub"')
        ->toContain('https:\/\/github.com\/orielphp\/oriel');
});

class SignInPiecesLoginPage extends SimplePage
{
    protected static ?string $title = 'Login';

    public function getHeading(): string
    {
        return 'Sign in';
    }

    protected function content(): array
    {
        return [TextInput::make('password')->password()->revealable()];
    }
}

it('renders a simple page through its own component, headed, with no shell', function (): void {
    $body = invokePage(new SignInPiecesLoginPage, inertiaRequest());

    expect($body['component'])->toBe('OrielSimplePage')
        ->and($body['props']['title'])->toBe('Login')
        ->and($body['props']['heading'])->toBe('Sign in')
        ->and($body['props'])->not->toHaveKey('subheading');
});

it('heads a simple page by its title by default and honours the config override of its component', function (): void {
    config()->set('oriel.inertia.simple_page_component', 'AuthPage');

    $page = new class extends SimplePage
    {
        protected static ?string $title = 'Register';

        public function getSubheading(): string
        {
            return 'or sign in';
        }

        protected function content(): array
        {
            return [];
        }
    };

    $body = invokePage($page, inertiaRequest());

    expect($body['component'])->toBe('AuthPage')
        ->and($body['props']['heading'])->toBe('Register')
        ->and($body['props']['subheading'])->toBe('or sign in');
});

it('sends v5\'s autocomplete() on a text input and a textarea: true is on, false is off, a token as given, null nothing', function (): void {
    expect(TextInput::make('email')->autocomplete()->toNode()['props']['autocomplete'])->toBe('on')
        ->and(TextInput::make('password')->password()->autocomplete('current-password')->toNode()['props']['autocomplete'])->toBe('current-password')
        ->and(Textarea::make('notes')->autocomplete(false)->toNode()['props']['autocomplete'])->toBe('off')
        ->and(TextInput::make('email')->autocomplete(fn (): string => 'username')->getAutocomplete())->toBe('username')
        ->and(TextInput::make('email')->autocomplete(null)->toNode()['props'])->not->toHaveKey('autocomplete')
        ->and(TextInput::make('email')->toNode()['props'])->not->toHaveKey('autocomplete');
});

it('sends v5\'s autofocus() on any field, as v5 declares it on Field, and nothing when off', function (): void {
    expect(TextInput::make('email')->autofocus()->toNode()['props']['autofocus'])->toBeTrue()
        ->and(Select::make('status')->options(['a' => 'A'])->autofocus()->isAutofocused())->toBeTrue()
        ->and(Checkbox::make('remember')->autofocus(fn (): bool => true)->toNode()['props']['autofocus'])->toBeTrue()
        ->and(TextInput::make('email')->autofocus(false)->toNode()['props'])->not->toHaveKey('autofocus')
        ->and(TextInput::make('email')->toNode()['props'])->not->toHaveKey('autofocus');
});

it('sends a simple page\'s width, full width form actions and their alignment beside the envelope, as v5\'s simple layout reads them', function (): void {
    $page = new class extends SimplePage
    {
        protected Width|string|null $maxWidth = Width::TwoExtraLarge;

        protected function hasFullWidthFormActions(): bool
        {
            return true;
        }

        public function getFormActionsAlignment(): Alignment|string
        {
            return 'center';
        }

        protected function content(): array
        {
            return [];
        }
    };

    $props = invokePage($page, inertiaRequest())['props'];

    expect($props['maxWidth'])->toBe('2xl')
        ->and($props['fullWidthFormActions'])->toBeTrue()
        ->and($props['formActionsAlignment'])->toBe('center');
});

it('leaves a plain simple page\'s width, actions and alignment to v5\'s defaults, and reads maxContentWidth when no maxWidth is set', function (): void {
    $props = invokePage(new SignInPiecesLoginPage, inertiaRequest())['props'];

    expect($props)->not->toHaveKeys(['maxWidth', 'fullWidthFormActions', 'formActionsAlignment']);

    $page = new class extends SimplePage
    {
        protected Width|string|null $maxContentWidth = 'md';

        protected function content(): array
        {
            return [];
        }
    };

    expect(invokePage($page, inertiaRequest())['props']['maxWidth'])->toBe('md');
});

it('sends a simple page width outside the Width vocabulary as the class string v5\'s simple layout puts on its main', function (): void {
    $page = new class extends SimplePage
    {
        protected Width|string|null $maxWidth = 'max-w-[40rem]';

        protected function content(): array
        {
            return [];
        }
    };

    expect(invokePage($page, inertiaRequest())['props']['maxWidth'])->toBe('max-w-[40rem]');
});

it('aligns every simple page\'s form actions through v5\'s static setters', function (): void {
    try {
        SimplePage::alignFormActionsCenter();
        $center = invokePage(new SignInPiecesLoginPage, inertiaRequest())['props']['formActionsAlignment'] ?? null;
        SimplePage::formActionsAlignment(Alignment::End);
        $end = invokePage(new SignInPiecesLoginPage, inertiaRequest())['props']['formActionsAlignment'] ?? null;
        SimplePage::alignFormActionsLeft();
        $left = invokePage(new SignInPiecesLoginPage, inertiaRequest())['props']['formActionsAlignment'] ?? null;
    } finally {
        SimplePage::alignFormActionsStart();
    }

    expect([$center, $end, $left])->toBe(['center', 'end', null]);
});

it('sends hasTopbar false for a simple page that turns v5\'s top bar off, and nothing by default', function (): void {
    $page = new class extends SimplePage
    {
        protected bool $hasTopbar = false;

        protected function content(): array
        {
            return [];
        }
    };

    expect(invokePage($page, inertiaRequest())['props']['hasTopbar'] ?? null)->toBeFalse()
        ->and(invokePage(new SignInPiecesLoginPage, inertiaRequest())['props'])->not->toHaveKey('hasTopbar');
});

it('sends v5\'s autocapitalize() on a text input: true is on, false is off, a value as given, null nothing', function (): void {
    expect(TextInput::make('name')->autocapitalize()->toNode()['props']['autocapitalize'])->toBe('on')
        ->and(TextInput::make('code')->autocapitalize(false)->toNode()['props']['autocapitalize'])->toBe('off')
        ->and(TextInput::make('name')->autocapitalize(fn (): string => 'words')->toNode()['props']['autocapitalize'])->toBe('words')
        ->and(TextInput::make('name')->toNode()['props'])->not->toHaveKey('autocapitalize');
});

it('sends the avatar url the application gives the account widget, resolved as v5\'s getUserAvatarUrl() does, else the user\'s avatar_url, else none', function (): void {
    test()->actingAs(new GenericUser(['id' => 1, 'name' => 'Dan Harrin']));

    expect(AccountWidget::make()->logoutUrl('/logout')->avatarUrl('/avatars/dan.png')->toNode()['props']['avatarUrl'])->toBe(url('/avatars/dan.png'))
        ->and(AccountWidget::make()->logoutUrl('/logout')->avatarUrl('data:image/png;base64,AAAA')->toNode()['props']['avatarUrl'])->toBe('data:image/png;base64,AAAA')
        ->and(AccountWidget::make()->logoutUrl('/logout')->avatarUrl('javascript:alert(1)')->toNode()['props']['avatarUrl'])->toStartWith('http')
        ->and(AccountWidget::make()->logoutUrl('/logout')->toNode()['props'])->not->toHaveKey('avatarUrl');

    test()->actingAs(new GenericUser(['id' => 2, 'name' => 'Ada', 'avatar_url' => 'https://example.com/ada.png']));

    expect(AccountWidget::make()->logoutUrl('/logout')->toNode()['props']['avatarUrl'])->toBe('https://example.com/ada.png')
        ->and(AccountWidget::make()->logoutUrl('/logout')->avatarUrl(fn (): ?string => null)->toNode()['props']['avatarUrl'])->toBe('https://example.com/ada.png');
});
