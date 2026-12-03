<?php

declare(strict_types=1);

namespace Oriel\Oriel\Pages;

use Illuminate\Http\Request;
use Oriel\Oriel\Page;

/**
 * The reactive body of one request (`Page::REACTIVE_KEY`), narrowed once. The renderer posts it on
 * a page form's re-evaluation, a modal's, a modal's mount pass and an action call's form state,
 * and four of the Page's own steps read it, so each reads these members and none narrows the raw
 * body again. A member that is present but of the wrong shape is kept apart from an absent one
 * (`formMalformed`), because the steps answer the two differently.
 *
 * @internal Built and read by Page only.
 */
final readonly class ReactivePayload
{
    /**
     * @param  array<array-key, mixed>|null  $state  The posted state, null when absent or not an array.
     * @param  list<string>  $opening  The fields that still hold what the renderer seeded.
     * @param  mixed  $region  As posted; Page::declaresRegion() owns its shape, answering false for a name that is not a string.
     * @param  mixed  $parents  A nested modal's chain as posted; MountedAction::entries() owns its shape.
     */
    private function __construct(
        public ?array $state,
        public ?string $updated,
        public ?string $action,
        public bool $namesAction,
        public ?string $form,
        public bool $formMalformed,
        public mixed $region,
        public ?string $record,
        public bool $namesOuterRecords,
        public ?string $outerRecordsJson,
        public bool $mounting,
        public array $opening,
        public mixed $parents,
        public ?string $callAction,
        public ?string $callField,
        public ?int $callItem,
    ) {}

    /**
     * The page form this body re-evaluates. A body naming an action, even an empty or a non
     * string one, is a modal's and reaches no page form, so a forged name cannot be read as none.
     */
    public function pageForm(): ?string
    {
        return $this->namesAction ? null : $this->form;
    }

    /** Held on the request, `false` for none, so the steps of one request share one parse. */
    private const string HELD = 'oriel.reactivePayload';

    /** Null when the request carries no reactive body, or one that is not an array. */
    public static function fromRequest(?Request $request): ?self
    {
        if ($request === null) {
            return null;
        }

        $held = $request->attributes->get(self::HELD);

        if ($held !== null) {
            return $held instanceof self ? $held : null;
        }

        $payload = self::parse($request->input(Page::REACTIVE_KEY));
        $request->attributes->set(self::HELD, $payload ?? false);

        return $payload;
    }

    private static function parse(mixed $body): ?self
    {
        if (! is_array($body)) {
            return null;
        }

        $state = $body['state'] ?? null;
        $updated = $body['updated'] ?? null;
        $action = $body[Page::REACTIVE_ACTION_KEY] ?? null;
        $form = $body[Page::REACTIVE_FORM_KEY] ?? null;
        $region = $body[Page::REACTIVE_REGION_KEY] ?? null;
        $record = $body[Page::REACTIVE_RECORD_KEY] ?? null;
        $outer = $body[Page::REACTIVE_OUTER_RECORDS_KEY] ?? null;
        $opening = $body[Page::REACTIVE_OPENING_KEY] ?? null;
        $call = $body[Page::REACTIVE_CALL_KEY] ?? null;
        $call = is_array($call) ? $call : [];
        $item = $call['item'] ?? null;
        $item = is_scalar($item) ? filter_var($item, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0], 'flags' => FILTER_NULL_ON_FAILURE]) : null;

        return new self(
            is_array($state) ? $state : null,
            is_string($updated) ? $updated : null,
            is_string($action) && $action !== '' ? $action : null,
            $action !== null,
            is_string($form) ? $form : null,
            $form !== null && ! is_string($form),
            $region,
            is_string($record) && $record !== '' ? $record : null,
            $outer !== null,
            is_array($outer) ? json_encode($outer) ?: null : null,
            ($body[Page::REACTIVE_MOUNTING_KEY] ?? null) === true,
            is_array($opening) ? array_values(array_filter($opening, 'is_string')) : [],
            $body[Page::REACTIVE_PARENTS_KEY] ?? [],
            is_string($call['action'] ?? null) ? $call['action'] : null,
            is_string($call['field'] ?? null) ? $call['field'] : null,
            is_int($item) ? $item : null,
        );
    }
}
