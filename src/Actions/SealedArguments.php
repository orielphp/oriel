<?php

declare(strict_types=1);

namespace Oriel\Oriel\Actions;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;

/**
 * An action's arguments as they ride the wire and come back on its request (ADR-0117): the JSON of
 * the values and an HMAC binding them to the request the action makes, its method and its
 * declared url, under the application's key. The handler builds the action as the page builds it,
 * so it names the same target, and a reader can send only arguments the server issued for that
 * route. Tamper-evident, not secret: the values are readable, since the page already shows what
 * they name. Not the key: per-instance actions on one route carry keys of their own.
 *
 * @internal
 */
final class SealedArguments
{
    /** Where an action's request carries its own seal. */
    public const string REQUEST_KEY = '_oriel_arguments';

    /** Where each parent's entry in the chain carries its seal. */
    public const string CHAIN_KEY = 'arguments';

    private const string PURPOSE = 'oriel.action-arguments';

    /**
     * @param  array<string, mixed>  $arguments
     */
    public static function seal(string $target, array $arguments, string $label): string
    {
        if (self::named($arguments) === null) {
            throw new InvalidArgumentException(sprintf('The action "%s" carries arguments with a key that is not a name. v5\'s arguments are a map of names to values, such as [\'post\' => 7].', $label));
        }

        self::refuseNonJson($arguments, $label);

        try {
            $body = self::encode(json_encode($arguments, JSON_THROW_ON_ERROR));
        } catch (JsonException $exception) {
            throw new InvalidArgumentException(sprintf('The arguments of the action "%s" cannot ride the wire: %s', $label, $exception->getMessage()), previous: $exception);
        }

        return $body.'.'.self::encode(self::mac($target, $body, self::keys()[0]));
    }

    /**
     * The arguments a seal carries for `$target`, or an empty map when there is no seal: a v5
     * action given none reads none.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException when the seal was changed or issued for another action
     */
    public static function open(string $target, mixed $seal): array
    {
        if ($seal === null) {
            return [];
        }

        if (! is_string($seal) || substr_count($seal, '.') !== 1) {
            throw self::refused();
        }

        [$body, $mac] = explode('.', $seal);
        $given = self::decode($mac);

        foreach (self::keys() as $applicationKey) {
            if ($given !== null && hash_equals(self::mac($target, $body, $applicationKey), $given)) {
                $json = self::decode($body);
                $arguments = $json === null ? null : self::named(json_decode($json, true));

                return $arguments ?? throw self::refused();
            }
        }

        throw self::refused();
    }

    /**
     * The value as a map of names, or null when it is not one.
     *
     * @return array<string, mixed>|null
     */
    private static function named(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        $named = [];

        foreach ($value as $name => $item) {
            if (! is_string($name)) {
                return null;
            }

            $named[$name] = $item;
        }

        return $named;
    }

    private static function mac(string $target, string $body, string $applicationKey): string
    {
        $derived = hash_hmac('sha256', self::PURPOSE, $applicationKey, true);

        return hash_hmac('sha256', $target."\0".$body, $derived, true);
    }

    /**
     * The application's key, then its previous keys, so a seal issued before a rotation still
     * opens. Read from the configuration the encrypter is built from.
     *
     * @return non-empty-list<string>
     */
    private static function keys(): array
    {
        $current = config('app.key');
        $previous = config('app.previous_keys', []);
        $keys = [];

        foreach ([$current, ...(is_array($previous) ? $previous : [])] as $key) {
            if (is_string($key) && $key !== '') {
                $keys[] = Str::startsWith($key, 'base64:') ? (string) base64_decode(substr($key, 7), true) : $key;
            }
        }

        return $keys === [] ? throw new InvalidArgumentException('An action\'s arguments are sealed with the application key, and app.key is not set.') : $keys;
    }

    /**
     * JSON values only: the handler reads back exactly what the page declared, so a model or any
     * other object has no honest round trip. Pass its key instead.
     */
    private static function refuseNonJson(mixed $value, string $label): void
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                self::refuseNonJson($item, $label);
            }

            return;
        }

        if ($value !== null && ! is_scalar($value)) {
            throw new InvalidArgumentException(sprintf('The action "%s" carries an argument of type %s. Arguments ride the wire and come back as JSON, so pass a key or another plain value, not an object.', $label, get_debug_type($value)));
        }
    }

    private static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function decode(string $text): ?string
    {
        $bytes = base64_decode(strtr($text, '-_', '+/'), true);

        return $bytes === false ? null : $bytes;
    }

    private static function refused(): ValidationException
    {
        return ValidationException::withMessages([self::REQUEST_KEY => [__('oriel::actions.arguments_refused')]]);
    }
}
