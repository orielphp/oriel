<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Configurations;

/**
 * The chrome of a table's reorder-mode toggle: a label and an icon per state, nothing else.
 *
 * Not an `Action`: the toggle is renderer chrome, a real `<Button>` carrying `:aria-pressed`, so
 * an action node would lose the pressed state.
 */
final class ReorderTrigger extends TriggerChrome {}
