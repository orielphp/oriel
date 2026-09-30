<?php

declare(strict_types=1);

namespace Oriel\Oriel\Support;

use Illuminate\Encryption\Encrypter;

/**
 * The application's encrypter with its current and previous keys each derived for one purpose, so
 * a value the application encrypted for anything else (an encrypted cast, say) never decrypts as
 * one of ours.
 */
final class PurposeEncrypter
{
    public static function for(string $purpose): Encrypter
    {
        /** @var Encrypter $application */
        $application = app('encrypter');
        $derive = static fn (string $key): string => substr(hash_hmac('sha256', $purpose, $key, true), 0, strlen($key));
        $cipher = config('app.cipher');

        return (new Encrypter($derive($application->getKey()), is_string($cipher) ? $cipher : 'aes-256-cbc'))
            ->previousKeys(array_map($derive, $application->getPreviousKeys()));
    }
}
