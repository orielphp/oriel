<?php

declare(strict_types=1);

namespace Oriel\Oriel\Testing;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Action;

/**
 * Names the action a test calls and where the page draws it, as v5's `TestAction` does:
 * `TestAction::make('send')->table($invoice)` is a row action, `->bulk($invoices)` a bulk action
 * over a selection, `->region('aside')` an action drawn in a declared region. A bare key is a page
 * action. Oriel has no mounted component to read the selection or the form from, so the records
 * ride `bulk()` and the page form's state rides `fillForm()`.
 */
final class TestAction
{
    public private(set) ?string $row = null;

    public private(set) bool $inTable = false;

    public private(set) bool $sharesKey = false;

    /** @var list<string>|null */
    public private(set) ?array $selection = null;

    public private(set) ?string $region = null;

    /** @var list<string> */
    public private(set) array $outerRows = [];

    /** @var array<string, mixed> */
    public private(set) array $arguments = [];

    /** @var array<string, mixed>|null */
    public private(set) ?array $formState = null;

    public private(set) ?string $form = null;

    public private(set) ?string $field = null;

    public private(set) ?int $item = null;

    private function __construct(public readonly string $key) {}

    /** The key itself, or an action class, whose key is the one it gives itself by default. */
    public static function make(string $key): self
    {
        if (is_subclass_of($key, Action::class)) {
            $key = $key::make()->requireCallKey();
        }

        return new self($key);
    }

    /**
     * The table the action is drawn in, and the row of a row action: a model, an array row with a
     * `_key`, or the row key. With no record it names a header, toolbar or empty state action.
     * `$sharesKey` marks a table action whose key a page action of the same page also has, as the
     * renderer marks it, since the call finds a page action first otherwise.
     *
     * @param  Model|array<string, mixed>|string|int|null  $record
     */
    public function table(Model|array|string|int|null $record = null, bool $sharesKey = false): self
    {
        $this->inTable = true;
        $this->sharesKey = $sharesKey;
        $this->row = $record === null ? null : self::keyOf($record);

        return $this;
    }

    /**
     * The selection a bulk action runs over, each a model, an array row or a row key. Asserting
     * on a bulk action's presence takes none.
     *
     * @param  iterable<Model|array<string, mixed>|string|int>  $records
     */
    public function bulk(iterable $records = []): self
    {
        $this->inTable = true;
        $this->selection = [];

        foreach ($records as $record) {
            $this->selection[] = self::keyOf($record);
        }

        return $this;
    }

    public function region(string $region): self
    {
        $this->region = $region;

        return $this;
    }

    /**
     * The rows a table inside a row's modal sits under, outermost first: each is a model, an array
     * row or a row key.
     *
     * @param  list<Model|array<string, mixed>|string|int>  $records
     */
    public function outer(array $records): self
    {
        $this->outerRows = array_map(self::keyOf(...), $records);

        return $this;
    }

    /**
     * v5's `arguments`: the call carries them sealed to the request the page draws for the action,
     * as the renderer's own click does.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function arguments(array $arguments): self
    {
        $this->arguments = $arguments;

        return $this;
    }

    /**
     * v5's `fillForm()`: the page form's state the call posts, as the renderer posts it with a
     * click. `$form` is the form's `key()`, or the url it posts to, and is left out for a form with neither.
     *
     * @param  array<string, mixed>  $state
     */
    public function fillForm(array $state, ?string $form = null): self
    {
        $this->formState = $state;
        $this->form = $form;

        return $this;
    }

    /**
     * v5's `schemaComponent()`: the repeater or builder field whose item the action is drawn on,
     * and the item's position. The item's state is the form's, so it rides `fillForm()`.
     */
    public function schemaComponent(string $field, int $item): self
    {
        $this->field = $field;
        $this->item = $item;

        return $this;
    }

    /** @param  Model|array<string, mixed>|string|int  $record */
    private static function keyOf(Model|array|string|int $record): string
    {
        $key = match (true) {
            $record instanceof Model => $record->getKey(),
            is_array($record) => $record['_key'] ?? null,
            default => $record,
        };

        return is_scalar($key) ? (string) $key : throw new InvalidArgumentException('A row is a model, an array row with a "_key" or its key.');
    }
}
