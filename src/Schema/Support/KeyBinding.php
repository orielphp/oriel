<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use InvalidArgumentException;

/**
 * The bounded key-binding vocabulary (ADR-0082), validated where the author
 * writes it rather than where it silently fails to fire.
 *
 * THE SPELLING IS MOUSETRAP'S, because it is v5's. v5 binds an action's
 * shortcut through Alpine's `x-mousetrap.global.{binding}` directive
 * (`support/src/View/Concerns/CanGenerateButtonHtml.php:195-197` at v5.8.2 and
 * the four sibling generators), so an author porting a screen writes `mod+s`
 * and expects it to work. Inventing a second spelling would make every ported
 * line wrong in a way nothing reports.
 *
 * WHAT IS BOUNDED, AND WHY IT IS NOT MOUSETRAP'S WHOLE GRAMMAR. Mousetrap
 * accepts sequences (`g i`), key names Oriel's matcher does not map, and
 * `keypress`-level distinctions a `keydown` listener cannot make. This admits
 * the single-chord form alone: zero or more modifiers and exactly one key.
 * A sequence has no matcher here, so accepting one would take a binding the
 * author believes in and never fire it, which is the inert control this project
 * refuses.
 */
final class KeyBinding
{
    /**
     * `mod` is Command on a Mac and Control elsewhere, resolved in the browser
     * because only the browser knows which it is.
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
