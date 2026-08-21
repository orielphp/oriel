<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Configurations\BaseSavedConfiguration;

/**
 * The plumbing every named-configuration surface shares (ADR-0069 D4): the
 * collection and its registration guards, the two endpoint declarations, and the
 * authorization boundary.
 *
 * THIS IS WHERE THE D4 GENERALISATION ACTUALLY LIVES, and the division from the
 * host is the load-bearing part. Everything here is independent of WHAT is being
 * configured. Everything about a table's own state, meaning the capture, the
 * drift contract and the expansion of an applied view, sits in the host's own
 * concern instead, because none of it would mean anything to an export layout.
 *
 * The generalisation is honest about its reach. Storage and per-record
 * authorization are the application's, so the layer the consumer actually shares
 * between its two consumers (one `searches` table, one model, one repository,
 * a `type` column as the only discriminator) is the layer Oriel does not own at
 * all. What is shared HERE is smaller and real: the identity and label
 * vocabulary, the two scope flags, the `{url, method}` endpoint pair, and the
 * fail-closed authorization discipline. A second consumer supplies a payload and
 * a host concern, and reuses all of that unchanged.
 *
 * The authorization discipline is ADR-0068 D3's, deliberately unchanged, because
 * it was built against exactly the failure the consumer here demonstrates.
 * the consumer's saved-view update and delete authorize as `owner || shared`
 * (`UpdateSettings.php:10-13`, `DeleteSettings.php:10-13`, verbatim identical),
 * so any reader may rename or delete another reader's shared view, while the
 * export-layout twin
 * (`UpdateExportLayoutRequest.php:10-13`) additionally calls `parent::authorize()`
 * for the role check the saved-view twin skips. Two write sites, two strengths,
 * and the weaker one is almost certainly not what anyone intended. Nothing Oriel
 * does can stop an application writing that, but refusing to serialize a save
 * endpoint whose authorization was never stated means the question is at least
 * always asked.
 */
trait HasSavedConfigurations
{
    use EvaluatesClosures;

    /** @var list<string> */
    private const CONFIGURATION_METHODS = ['post', 'put', 'patch'];

    /** @var list<BaseSavedConfiguration> */
    private array $savedConfigurations = [];

    private ?Closure $authorizeSavedConfigurationsCallback = null;

    private bool $savedConfigurationAuthorizationWaived = false;

    /**
     * Registers the configurations the application loaded from its own storage.
     *
     * A duplicate key refuses at construction, which is the ADR-0034 duplicate
     * column key precedent: two configurations sharing a key would make the
     * `view` parameter ambiguous and the delete endpoint point at whichever the
     * lookup happened to reach first.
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
        foreach ($this->savedConfigurations as $configuration) {
            if ($configuration->key() === $key) {
                return $configuration;
            }
        }

        return null;
    }

    private function defaultSavedConfiguration(): ?BaseSavedConfiguration
    {
        foreach ($this->savedConfigurations as $configuration) {
            if ($configuration->isDefault()) {
                return $configuration;
            }
        }

        return null;
    }

    /**
     * The endpoint pair, mirroring `saveUsing()`, `updateStateUsing()` and
     * `reorderUsing()` down to the `{url, method}` wire shape so a reader who
     * knows one knows this.
     *
     * The verb lists differ between the two and the difference is the point: a
     * save carries state so `delete` is not among its verbs, and a delete
     * carries none so it is the only one among its own. That is the same
     * reasoning `saveUsing()` recorded for excluding `delete`.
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
     * States who may save or delete a configuration on this surface. The closure
     * is evaluated SERVER SIDE inside the boundary, and receives `$viewer`,
     * `$configuration` and `$request` by name.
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
     * ANYTHING OTHER THAN A LITERAL `true` REFUSES (ADR-0068 D3, unchanged).
     *
     * A closure written as `fn ($viewer) => $viewer?->is($configuration->owner)`
     * answers `null` for a signed-out reader, and `null` is the value an author
     * returns by accident. A boundary refusing only `false` would let it through.
     * The refusal runs BEFORE anything about the payload is read, so an
     * unauthorized reader learns nothing about what the surface would have
     * accepted.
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
