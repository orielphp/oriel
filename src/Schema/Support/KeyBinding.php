<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use InvalidArgumentException;

/**
 * The bounded key-binding vocabulary, validated where the author writes it rather than where it
 * silently fails to fire.
 *
 * The spelling is Mousetrap's because it is v5's: v5 binds a shortcut through Alpine's
 * `x-mousetrap.global.{binding}`, so an author porting a screen writes `mod+s` and expects it to
 * work.
 *
 * Only the single-chord form is admitted: zero or more modifiers and exactly one key. Mousetrap
 * also accepts sequences (`g i`), key names Oriel's matcher does not map, and `keypress`
 * distinctions a `keydown` listener cannot make; accepting those would take a binding that never
 * fires.
 */
final class KeyBinding
{
    /**
     * `mod` is Command on a Mac and Control elsewhere, resolved in the browser, which alone knows
     * which it is.
     */
    public const array MODIFIERS = ['mod', 'ctrl', 'control', 'alt', 'option', 'shift', 'meta', 'command'];

    /**
     * The named keys the renderer's matcher maps. Everything else must be a
     * single printable character, which `KeyboardEvent.key` reports directly.
     */
    public const array NAMED_KEYS = [
        'enter', 'esc', 'escape', 'space', 'tab', 'backspace', 'del', 'delete', 'ins', 'insert',
        'up', 'down', 'left', 'right', 'home', 'end', 'pageup', 'pagedown',
        'f1', 'f2', 'f3', 'f4', 'f5', 'f6', 'f7', 'f8', 'f9', 'f10', 'f11', 'f12',
    ];

    public static function assertValid(string $binding): void
    {
        $normalized = strtolower(trim($binding));

        if (str_contains($normalized, ' ')) {
            throw new InvalidArgumentException(sprintf('The key binding "%s" is a SEQUENCE, and only a single chord is supported. Write one combination such as "mod+s".', $binding));
        }

        $parts = explode('+', $normalized);
        $key = array_pop($parts);

        if ($key === '') {
            throw new InvalidArgumentException(sprintf('The key binding "%s" names modifiers and no key.', $binding));
        }

        foreach ($parts as $modifier) {
            if (! in_array($modifier, self::MODIFIERS, true)) {
                throw new InvalidArgumentException(sprintf('Unknown modifier "%s" in the key binding "%s"; expected one of %s.', $modifier, $binding, implode(', ', self::MODIFIERS)));
            }
        }

        if (in_array($key, self::NAMED_KEYS, true)) {
            return;
        }

        if (mb_strlen($key) === 1) {
            return;
        }

        throw new InvalidArgumentException(sprintf('Unknown key "%s" in the key binding "%s"; expected a single character or one of %s.', $key, $binding, implode(', ', self::NAMED_KEYS)));
    }
}
