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

## Amendment 2026-12-01: the pieces the sign in page worked around

The playground's Sign in page reached `autocomplete` and `autofocus` through `extraInputAttributes()` and drew its button at its own width. Read at 5.9.0:

- `forms/src/Components/Concerns/CanBeAutocompleted.php:12-40`: `autocomplete(bool|string|Closure|null $autocomplete = true)`, and `getAutocomplete()` maps true to `on`, false to `off`, a string to itself. TextInput (`TextInput.php:23`, drawn at `:359`) and Textarea (`Textarea.php:20`, `:89`) use it.
- `forms/src/Components/Concerns/CanBeAutofocused.php:11-21`: `autofocus(bool|Closure $condition = true)` and `isAutofocused()`, used by `Field.php:33`, so every field takes it. The views that read it: TextInput, Textarea, Select, Checkbox, Toggle, Radio, ToggleButtons, ColorPicker, DateTimePicker (and so the date and time pickers), TagsInput and OneTimeCodeInput.
- `filament/src/Pages/SimplePage.php:5-25` with `Concerns/HasMaxWidth.php`: `$maxWidth` and `getMaxWidth()`, then `getMaxContentWidth()` (`BasePage.php:93`), then the panel's simple page width, `Width::Large` by default (`layout/simple.blade.php:16`).
- `Pages/Concerns/InteractsWithFormActions.php:53`: `hasFullWidthFormActions()` false; `Auth/Pages/Login.php:381-384` returns true and builds its footer `Actions::make(...)->alignment($this->getFormActionsAlignment())->fullWidth($this->hasFullWidthFormActions())` (`:430-436`); `BasePage.php:172` `getFormActionsAlignment()`, `Alignment::Start` by default.
- `widgets/account-widget.blade.php` draws `x-filament-panels::avatar.user`, whose url is `FilamentManager::getUserAvatarUrl()` (`:575-588`): `HasAvatar::getFilamentAvatarUrl()` or the `avatar_url` attribute, a `data:image/` url as given and anything else through `url()`, else the default provider.

Decision:

1. `TextInput` and `Textarea` gain `autocomplete()` and `getAutocomplete()` (concern `CanBeAutocompleted`), wire prop `autocomplete` with v5's mapping, absent when null. Every `Field` gains `autofocus()` and `isAutofocused()` (concern `CanBeAutofocused`), wire prop `autofocus: true`. The renderer's field frame focuses the field's control as it mounts (its own id when focusable, else its first focusable part outside the label row, a roving group's chosen or first item), so a field autofocuses on an Inertia visit and inside a modal, where the HTML attribute would act once per document. The twelve adapters whose v5 view reads it hand it to the frame; the others accept and ignore it, as v5's do. Fixture `nodes/text-input-autocomplete.json`.
2. `SimplePage` gains `$maxWidth`, `$maxContentWidth`, `getMaxWidth()`, `getMaxContentWidth()`, `hasFullWidthFormActions()` and `getFormActionsAlignment()`, sent beside the envelope as `maxWidth` (a `Width` value, refused otherwise; v5 also takes a class string), `fullWidthFormActions: true` and `formActionsAlignment` (absent at start). `OrielSimplePage` draws the card at that width (`max-w-lg` by default) and provides the other two to the page's forms, not a modal's, whose button row spans the card with each button sharing it and aligns as given. v5's schema `Form` has no such setters, so none are added to Oriel's: the page decides, as v5's Login does.
3. `AccountWidget::avatarUrl(string|Closure|null)`, else the user's `avatar_url` attribute, resolved as `getUserAvatarUrl()`; prop `avatarUrl`, drawn as a decorative `img` in place of the initials, as the shell's user avatar is. Not built: the `HasAvatar` contract and avatar providers. Fixture `nodes/account-widget-avatar.json`.

Not built: the static `formActionsAlignment()` and `alignFormActions*()` setters, `autocapitalize()`, and the simple page's signed in topbar.

Browser tests owed: an autofocused field focused after an Inertia visit and inside a modal, the Sign in button spanning the card at phone and desktop widths, the avatar in light and dark, and axe on each.

## Amendment (2026-12-01): the simple page's remaining members and autocapitalize()

The members recorded above as not built are built as v5 has them. `SimplePage` gains v5's static `$formActionsAlignment` with `formActionsAlignment()`, `alignFormActionsStart()`, `alignFormActionsCenter()`, `alignFormActionsEnd()` and the deprecated `alignFormActionsLeft()` and `alignFormActionsRight()` (`filament/src/Pages/BasePage.php:46` and `:141-190`; Oriel keeps them on `SimplePage`, the only page that draws form actions by them), and `getFormActionsAlignment()` reads it. The width may be a class string, sent as given and put on the card in place of a token class, as `layout/simple.blade.php:16-19` and `:53-56` do; the earlier refusal is gone. `$hasTopbar` and `hasTopbar()` (`Pages/Concerns/HasTopbar.php`) send `hasTopbar: false` when off; v5 draws the top bar, a skip link and the user menu (`layout/simple.blade.php:24-44`) only for a signed in reader, so `OrielSimplePage` draws them when the host's wrapper passes its reader as `user` (the shell's `OrielShellUser`) and the page has not turned the bar off. Not built: the database notifications v5 draws in that bar. TextInput gains v5's `autocapitalize()` (`forms/src/Components/Concerns/CanBeAutocapitalized.php:12-38`, read by `TextInput.php:358`), mapped as `autocomplete()` is, drawn as the input's attribute; fixture `nodes/text-input-autocapitalize.json`. Tests: `tests/SignInPiecesTest.php` and `tests/BuilderParityTest.php`, the renderer's `tests/simple-page.test.ts` and `tests/fixture-rendering.test.ts`, each red before.

## Amendment (2026-12-01): autofocus() inside a modal

A form modal focused its first field as it opened, so a later field's `autofocus()` was taken from it in Chromium. v5's modal is an Alpine x-trap, which focuses the `[autofocus]` element before the first focusable (alpinejs `packages/focus/src/index.js:116-118`). The renderer's field frame now marks an autofocus() field (`data-oriel-autofocus`) and the modal focuses that field's control before its first field. Tests: renderer `tests/field-autofocus.test.ts`; the order of the two focus calls only shows in Chromium, so the proof is the playground's `tests/Browser/OrielCallRouteTest.php` "focuses Name report's Owner field", which failed on Title before.


## Amendment (2026-12-01): avatar providers not ported

The maintainer decided on 2026-12-01 that v5's `HasAvatar` contract and avatar providers are not ported ("Keep Oriel's"), a recorded difference: Oriel draws the reader's initials itself and the application passes `avatarUrl()` (or the user's `avatar_url`), so no reader's name goes to an outside service, where v5's default `UiAvatarsProvider` puts the name in a `ui-avatars.com` url (`filament/src/AvatarProviders/UiAvatarsProvider.php:29`).
