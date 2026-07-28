<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Contracts;

/**
 * A field that owns every form value beneath it (ADR-0043).
 *
 * Marks the two fields whose own key holds a whole ordered array while their
 * expanded items carry names like `items.0.title` or `content.0.data.text`. The
 * renderer has the same concept as a registry flag (`ownsSubtreeState`), which
 * is what stops the form collecting those names as flat keys; this is the PHP
 * side of the same fact, and it exists so the nesting guard can ask "does this
 * descendant own state below itself" instead of naming classes one at a time.
 *
 * Nesting two of them is refused in v1 whichever way round they sit: a reorder
 * inside a reorder and the two-level Precognition pattern are untested, and the
 * routing snapshot is per level.
 */
interface OwnsSubtreeState {}
