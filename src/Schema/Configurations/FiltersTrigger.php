<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Configurations;

/**
 * The chrome of a table's filters trigger: a label and an icon, nothing else, as `ReorderTrigger`
 * and `ColumnManagerTrigger` are: the renderer draws it as table chrome and reads only its label
 * and icon.
 */
final class FiltersTrigger extends TriggerChrome {}
