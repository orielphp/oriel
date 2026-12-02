<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Configurations;

/**
 * The chrome of a table's column-manager trigger: a label and an icon, nothing else.
 *
 * Not an `Action`, which is what v5 hands the closure: the renderer draws the trigger as table
 * chrome and reads only its label and icon, so an action's other setters would be inert.
 */
final class ColumnManagerTrigger extends TriggerChrome {}
