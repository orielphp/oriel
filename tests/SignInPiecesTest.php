<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Oriel\Oriel\Pages\SimplePage;
use Oriel\Oriel\Schema\Components\AccountWidget;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\OrielInfoWidget;
use Oriel\Oriel\Schema\Components\Section;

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
