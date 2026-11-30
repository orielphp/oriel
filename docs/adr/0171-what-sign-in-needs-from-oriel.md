# ADR-0171: What sign in needs from Oriel

Date: 2026-11-30
Status: accepted and built (2026-11-30). The maintainer decided on 2026-11-30 that the playground's sign in is optional ("Optional sign in"): the site stays open to guests, a Sign in page with the demo's prefilled credentials is added, and a signed in reader gets the account widget, the user menu and Sign out. This records the framework's half.

## Where v5 does the work (read at 5.9.0, `vendor/filament/filament`)

- `filament/src/Auth/Pages/Login.php:243-307`: the form is `TextInput::make('email')->email()->required()->autocomplete()->autofocus()`, `TextInput::make('password')->password()->revealable(filament()->arePasswordsRevealable())->autocomplete('current-password')->required()` and `Checkbox::make('remember')`; `authenticate()` (67-164) rate limits, asks the guard, regenerates the session. The panel owns the guard, the route and the redirect.
- `src/Pages/SimplePage.php`: `$layout = 'filament-panels::components.layout.simple'`, `hasLogo()` true. `resources/views/components/layout/simple.blade.php`: no sidebar, one `main` centred in the screen at the panel's simple page width (`Width::Large` by default), a topbar with the user menu only when signed in. `resources/views/components/page/simple.blade.php` and `header/simple.blade.php`: the logo, an `h1` heading and a subheading above the content.
- `forms/src/Components/TextInput.php:150-175`: `revealable()` adds `ShowPasswordAction` and `HidePasswordAction` as suffix actions, and `isPasswordRevealable()` throws "The text input [path] is not a [password()], so it cannot be [revealable()]." `TextInput/Actions/ShowPasswordAction.php` and `HidePasswordAction.php` toggle Alpine's `isPasswordRevealed`, labelled "Show password" and "Hide password" (`packages/forms/resources/lang/en/components.php:877-883`).
- `src/Widgets/AccountWidget.php` (`canView()` is `Filament::auth()->check()`) and `resources/views/widgets/account-widget.blade.php`: a section with the user's avatar, an `h2` "Welcome", the user's name, and a form posting to `filament()->getLogoutUrl()` with `@csrf`, its gray button "Sign out" labelled from `sm`. `src/Widgets/FilamentInfoWidget.php` with its view: the framework's logo, `InstalledVersions::getPrettyVersion('filament/filament')`, and Documentation and GitHub links opening in a new tab.

## Oriel's seam (rule 10)

Authentication is the panel's work in v5, and Oriel has no panel. Oriel owns no guard, no login controller and no sign in or sign out route, and this ADR adds none: the application signs the reader in and out on its own routes, and Oriel draws the pieces around them. What Oriel owns is the wire (a field's props, a node type) and the Inertia component a page renders, which is what the host's layout resolver keys on.

## Decision

1. **`TextInput::revealable(bool|Closure)`**, v5's name. The wire carries `revealable: true` and `translations.show_password` and `translations.hide_password`; the renderer draws one button inside the input's border, after its suffix, that switches the input between `password` and `text`, named "Show password" or "Hide password" for what it does next. v5 draws two actions and shows one; one button whose name changes is the same thing to a reader. On an input that is not `password()` it throws v5's message at serialization. Fixture `nodes/text-input-revealable.json`.
2. **`AccountWidget`**, node type `account-widget`, props `name`, `logoutUrl` and `translations` (`welcome`, `logout`). It reads `auth()->user()` and its `name` attribute (v5's `getUserName()` fallback), and `make()` makes it visible only to a signed in reader, as `canView()`. `logoutUrl()` is required: the application owns sign out. The renderer draws a card with the initials (v5's default avatar draws them; no avatar url is sent), the `h2` "Welcome", the name, and a Sign out button posting through Inertia's router, which sends the XSRF token as the shell's sign out does. It sits in a Grid like `stat` and `chart`. Fixture `nodes/account-widget.json`.
3. **`OrielInfoWidget::make()`**, the counterpart of `FilamentInfoWidget`: a Section of existing nodes (a heading "Oriel", the installed `oriel/oriel` version, Documentation and GitHub links opening in a new tab), so no node type. Its `book-open` and `github` icons come from the host's registry.
4. **`Oriel\Oriel\Pages\SimplePage`**, v5's name: an abstract Page with `getHeading()` (the title by default), `getSubheading()` and `hasLogo()`, rendering the Inertia component `oriel.inertia.simple_page_component` (`OrielSimplePage` by default) with `heading`, `subheading` and, when false, `hasLogo` beside the envelope. The renderer exports `OrielSimplePage`: v5's simple layout at `max-w-lg`, the brand from a `brand` slot or `brandName`, the heading and subheading, then the page. The host gives this component no shell in its layout resolver. Page gains the protected hooks `inertiaComponent()` and `layoutProps()`.

## Not built

The simple page's own width setter (`$maxWidth`), its topbar with the user menu for a signed in reader, `autocomplete()` and `autofocus()` on TextInput (`extraInputAttributes()` reaches both), and an avatar url on the account widget.

## Browser tests owed

The reveal button inside the border in light and dark with its focus ring, the account widget's Sign out request with its XSRF header, a simple page centred at phone and desktop widths, and axe on each.
