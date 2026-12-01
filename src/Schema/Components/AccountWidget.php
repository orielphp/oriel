<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;

/**
 * v5's `AccountWidget`: the signed in reader's initials, "Welcome", their name and a Sign out
 * button posting to the url the application gives. Oriel owns no authentication, so it reads
 * `auth()->user()` and is hidden from a guest, as v5's `canView()` asks `auth()->check()`.
 */
final class AccountWidget extends Component
{
    use ResolvesChrome;

    #[\Override]
    public static function make(): static
    {
        $widget = self::instantiate();
        $widget->visible(static fn (): bool => auth()->check());
        $widget->configure();

        return $widget;
    }

    /** The application's sign out route, posted to with the CSRF token. */
    public function logoutUrl(string|Closure $url): static
    {
        return $this->prop('logoutUrl', $url);
    }

    /**
     * The reader's picture, else their `avatar_url` attribute, as v5's getUserAvatarUrl(); a path
     * is made absolute and only a `data:image/` url passes as given. None draws the initials.
     */
    public function avatarUrl(string|Closure|null $url): static
    {
        return $this->prop('avatarUrl', $url);
    }

    #[\Override]
    protected function type(): string
    {
        return 'account-widget';
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        if (! is_string($props['logoutUrl'] ?? null) || $props['logoutUrl'] === '') {
            throw new InvalidArgumentException('AccountWidget::make() requires logoutUrl(): the application owns sign out, so the widget needs the url to post to.');
        }

        $user = auth()->user() ?? throw new LogicException('An AccountWidget draws the signed in reader; it is hidden from a guest unless visible() is forced.');

        // v5's getUserName() falls back to the `name` attribute.
        $name = data_get($user, 'name');
        $props['name'] = is_scalar($name) ? (string) $name : '';
        $avatar = $props['avatarUrl'] ?? null;
        $avatar = is_string($avatar) && $avatar !== '' ? $avatar : data_get($user, 'avatar_url');
        unset($props['avatarUrl']);

        if (is_string($avatar) && $avatar !== '') {
            $props['avatarUrl'] = str_starts_with($avatar, 'data:image/') ? $avatar : url($avatar);
        }

        $props['translations'] = [
            'welcome' => $this->chrome('widgets.account_welcome'),
            'logout' => $this->chrome('widgets.account_logout'),
        ];

        return $props;
    }
}
