<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Configurations\BaseSavedConfiguration;

/**
 * The plumbing every named-configuration surface shares: the collection and its registration
 * guards, the two endpoint declarations and the authorization boundary. Everything here is
 * independent of what is configured; the capture, the drift contract and the expansion of an
 * applied view sit in the host's own concern.
 *
 * Storage and per-record authorization are the application's. What is shared here is the identity
 * and label vocabulary, the two scope flags, the `{url, method}` endpoint pair and the fail-closed
 * authorization discipline, so a second consumer supplies a payload and a host concern.
 *
 * Authorization fails closed because applications get it wrong: a common pattern authorizes an
 * update or delete as `owner || shared`, letting any reader rename or delete another reader's
 * shared view. Oriel cannot stop an application writing that, but it refuses to serialize a save
 * endpoint whose authorization was never stated, so the question is always asked.
 */
trait HasSavedConfigurations
{
    /** @var list<string> */
    private const CONFIGURATION_METHODS = ['post', 'put', 'patch'];

    /** @var list<BaseSavedConfiguration> */
    private array $savedConfigurations = [];

    private ?Closure $authorizeSavedConfigurationsCallback = null;

    private bool $savedConfigurationAuthorizationWaived = false;

    /**
     * The host's own, so a closure here gets the bag the host's other closures get.
     *
     * @param  array<string, mixed>  $named
     */
    abstract protected function evaluate(mixed $value, array $named = []): mixed;

    /**
     * Registers the configurations the application loaded from its own storage. A duplicate key
     * refuses at construction: it would make the `view` parameter ambiguous and point the delete
     * endpoint at whichever the lookup reached first.
     *
     * @param  array<BaseSavedConfiguration>  $configurations
     */
    private function registerSavedConfigurations(array $configurations): void
    {
        $seen = [];

        foreach ($configurations as $configuration) {
            $key = $configuration->key();

            if (array_key_exists($key, $seen)) {
                throw new InvalidArgumentException(sprintf(
                    'Two saved configurations share the key "%s". The key identifies one in the URL that applies it, so it has to be unique.',
                    $key,
                ));
            }

            $seen[$key] = true;
        }

        $defaults = [];

        foreach ($configurations as $configuration) {
            if ($configuration->isDefault()) {
                $defaults[] = $configuration;
            }
        }

        if (count($defaults) > 1) {
            throw new InvalidArgumentException(sprintf(
                'Two saved configurations are both marked default (%s). Only one can apply on arrival, so the choice cannot be left to ordering.',
                implode(', ', array_map(static fn (BaseSavedConfiguration $c): string => sprintf('"%s"', $c->key()), $defaults)),
            ));
        }

        $this->savedConfigurations = array_values($configurations);
    }

    /** @return list<BaseSavedConfiguration> */
    private function registeredSavedConfigurations(): array
    {
        return $this->savedConfigurations;
    }

    private function findSavedConfiguration(string $key): ?BaseSavedConfiguration
    {
        return array_find($this->savedConfigurations, static fn ($configuration): bool => $configuration->key() === $key);
    }

    private function defaultSavedConfiguration(): ?BaseSavedConfiguration
    {
        return array_find($this->savedConfigurations, static fn ($configuration): bool => $configuration->isDefault());
    }

    /**
     * The endpoint pair, mirroring `saveUsing()`, `updateStateUsing()` and `reorderUsing()` down
     * to the `{url, method}` wire shape. The verb lists differ on purpose: a save carries state,
     * so `delete` is not among its verbs, and a delete carries none, so it is the only one among
     * its own.
     *
     * @return array<string, string>
     */
    private function configurationEndpoint(string $url, string $method, string $default, string $what): array
    {
        if ($url === '') {
            throw new InvalidArgumentException(sprintf('A saved configuration %s needs the URL it goes to.', $what));
        }

        $allowed = $default === 'delete' ? ['delete', 'post'] : self::CONFIGURATION_METHODS;

        if (! in_array($method, $allowed, true)) {
            throw new InvalidArgumentException(sprintf(
                'A saved configuration %s uses one of %s, not "%s".',
                $what,
                implode(', ', $allowed),
                $method,
            ));
        }

        $endpoint = ['url' => $url];

        if ($method !== $default) {
            $endpoint['method'] = $method;
        }

        return $endpoint;
    }

    /**
     * States who may save or delete a configuration on this surface. The closure runs server side
     * inside the boundary and receives `$viewer`, `$configuration` and `$request` by name.
     */
    private function declareSavedConfigurationAuthorization(Closure $callback): void
    {
        if ($this->savedConfigurationAuthorizationWaived) {
            throw new InvalidArgumentException('A saved-configuration surface declares either its authorization closure or that it needs none, never both.');
        }

        $this->authorizeSavedConfigurationsCallback = $callback;
    }

    private function waiveSavedConfigurationAuthorization(): void
    {
        if ($this->authorizeSavedConfigurationsCallback !== null) {
            throw new InvalidArgumentException('A saved-configuration surface declares either its authorization closure or that it needs none, never both.');
        }

        $this->savedConfigurationAuthorizationWaived = true;
    }

    /**
     * @throws InvalidArgumentException
     */
    private function assertSavedConfigurationAuthorizationDeclared(string $surface, string $declare, string $waive): void
    {
        if ($this->authorizeSavedConfigurationsCallback === null && ! $this->savedConfigurationAuthorizationWaived) {
            throw new InvalidArgumentException(sprintf(
                'A %s declaring a save endpoint must also declare %s to state who may write, or %s to state that nobody needs checking. Omitting both would make an unguarded write indistinguishable from one that needs no guard.',
                $surface,
                $declare,
                $waive,
            ));
        }
    }

    /**
     * Anything other than a literal `true` refuses. `fn ($viewer) =>
     * $viewer?->is($configuration->owner)` answers `null` for a signed-out reader, the value an
     * author returns by accident, and a boundary refusing only `false` would let it through. The
     * refusal runs before the payload is read, so an unauthorized reader learns nothing about what
     * would have been accepted.
     *
     * @throws AuthorizationException
     */
    private function authorizeSavedConfiguration(Request $request, ?BaseSavedConfiguration $configuration, string $message): void
    {
        if ($this->authorizeSavedConfigurationsCallback === null) {
            return;
        }

        $verdict = $this->evaluate($this->authorizeSavedConfigurationsCallback, [
            'viewer' => $request->user(),
            'configuration' => $configuration,
            'request' => $request,
        ]);

        if ($verdict !== true) {
            throw new AuthorizationException($message);
        }
    }
}
