<?php

declare(strict_types=1);

namespace Oriel\Oriel\Http;

use Illuminate\Http\Request;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\PolicyCheck;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Resources\SelectOptionsController;
use Oriel\Oriel\Results\CreatedOption;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Support\ReactiveContext;
use Symfony\Component\HttpFoundation\Response;

/**
 * A resource select's create-option route, the POST beside its options GET, registered by the
 * resource. It rebuilds the resource form, finds the select the page draws enabled (a hidden,
 * disabled or unknown one 404s), validates the posted modal with the rules its fields declare,
 * asks the related model's `create` policy when the select has a relationship, creates the
 * option and flashes it to the select that asked through CreatedOption. An item select's posted
 * search shares the url and is sent on to the search.
 */
final class CreateOptionController
{
    public function __invoke(Request $request): Response
    {
        if ($request->has(Page::REACTIVE_KEY)) {
            return (new SelectOptionsController)($request);
        }

        /** @var class-string<\Oriel\Oriel\Resources\Resource>|null $resource */
        $resource = $request->route('resource');

        abort_unless(is_string($resource) && is_subclass_of($resource, Resource::class), 404);

        $resource::enterParentBoundary();

        $field = $request->route('field');
        $key = $request->route('record');

        // The route names no page: the pages that draw this form host the write, and a refusal that depends on no row confirms nothing about one.
        $hosts = array_intersect_key($resource::getPages(), array_flip(is_string($key) ? ['edit', 'index'] : ['create', 'index']));

        abort_if($hosts !== [] && array_filter($hosts, static fn (string $page): bool => $page::canAccess()) === [], 403);

        abort_unless(is_string($field) && $field !== '', 404);

        $record = is_string($key) ? $resource::resolveRecord($key) : null;

        // A write from the create or edit page the form is drawn on: that page's ability, after a nested resource's parent's update.
        $resource::authorizeWrite($record === null ? 'create' : 'update', $record);
        $form = $resource::requestForm()->operation($record !== null ? Operation::Edit : Operation::Create)->record($record);
        $form->applyReactiveContext(ReactiveContext::recordOnly($record, $form->getOperation(), $resource::getModel()));

        $select = $form->findCreateOptionSelect($field);

        abort_if($select === null, 404);

        $related = $select->getRelationship()?->getRelated();

        if ($related !== null) {
            PolicyCheck::authorize('create', $related::class);
        }

        $modal = Form::make()->operation(Operation::Create)->schema($select->createOptionComponents());

        if ($related !== null) {
            $modal->model($related::class);
        }

        $validate = static fn (): array => $request->validate($modal->getValidationRules($request), $modal->getValidationMessages($request), $modal->getValidationAttributes($request));

        if ($request->isAttemptingPrecognition()) {
            return Precognition::answer($request, $validate);
        }

        $option = $select->createOption($validate());

        CreatedOption::make($option['value'], $option['label'])->send();

        return back();
    }
}
