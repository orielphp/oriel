<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use InvalidArgumentException;

/**
 * The one shape guard every author attribute bag shares: refuses a key that cannot become an
 * attribute name at all, and nothing for being dangerous (`docs/security-audit.md`).
 */
final class AttributeNames
{
    /**
     * Keys the renderer's framework reads as props and not as attributes, so no HTML attribute can
     * be meant by them.
     */
    private const array FRAMEWORK_KEYS = ['ref', 'key', 'ref_for', 'ref_key', 'innerHTML', 'textContent', 'outerHTML', 'className', 'modelValue'];

    /**
     * @param  array<mixed>  $attributes
     */
    public static function assert(array $attributes): void
    {
        foreach (array_keys($attributes) as $name) {
            if (! is_string($name) || $name === '') {
                throw new InvalidArgumentException(sprintf(
                    'An extra attribute name must be a non-empty string, and this bag carries %s. A bare list such as [\'data-flag\'] is the usual cause; write [\'data-flag\' => true].',
                    is_string($name) ? 'an empty one' : get_debug_type($name),
                ));
            }

            if (preg_match('/[\s"\'>\/=\x00-\x1f\x7f]/', $name) === 1) {
                throw new InvalidArgumentException(sprintf('"%s" cannot be an HTML attribute name: a name carrying whitespace or one of " \' > / = makes the browser refuse to draw the element.', $name));
            }

            if (in_array($name, self::FRAMEWORK_KEYS, true) || str_starts_with($name, 'onVnode') || preg_match('/^__/', $name) === 1) {
                throw new InvalidArgumentException(sprintf('"%s" is not an attribute: the renderer reads it as a framework prop, where it would replace a template ref, a key, or the element\'s own content. Write an attribute, or change the content on the server.', $name));
            }
        }
    }
}
