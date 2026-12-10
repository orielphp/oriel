<?php

declare(strict_types=1);

namespace Oriel\Oriel\Testing;

use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Actions\SealedArguments;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Support\PlaceholderScope;
use Symfony\Component\HttpFoundation\Response;

/**
 * For the application's test case: calls an action of an Oriel page the way the renderer does,
 * on the page's call route, without the test naming that route.
 */
trait CallsActions /** @phpstan-ignore trait.unused */
{
    /**
     * POSTs the call the renderer sends for an action holding an `action()` closure. `$url` is the
     * page's own url, and its query string rides the call as the table's state does in the
     * browser. `$data` is the modal form's data. An action class stands for the key it gives itself.
     *
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    public function callAction(string $url, string|TestAction $action, array $data = []): TestResponse
    {
        $action = is_string($action) ? TestAction::make($action) : $action;
        [$path, $query] = array_pad(explode('?', $url, 2), 2, '');
        $path = rtrim($path, '/');

        parse_str($query, $pageQuery);

        // What the renderer's click carries on the url, in its own order: the page's query, then the marker of the kind, then the region.
        $marker = match (true) {
            $action->selection !== null => [Page::CALL_BULK => '1'],
            $action->item !== null => [Page::CALL_ITEM => '1'],
            $action->sharesKey => [Page::CALL_TABLE => '1'],
            default => [],
        };
        $region = $action->region === null ? [] : [Page::CALL_REGION => $action->region];
        $drawn = Arr::except($pageQuery, [Page::CALL_REGION, Page::CALL_BULK, Page::CALL_TABLE, Page::CALL_OUTER, 'tableAction', 'tableActionRecord', 'tableActionArguments']);
        $call = $path.'/'.Page::CALL_SEGMENT.'/'.rawurlencode($action->key);
        $body = $data;

        if ($action->selection !== null) {
            $body = ['mode' => 'explicit', 'records' => $action->selection, ...$body];
        }

        if ($action->formState !== null || $action->item !== null) {
            $body[Page::REACTIVE_KEY] = [
                ...($action->form === null ? [] : [Page::REACTIVE_FORM_KEY => $action->form]),
                'state' => $action->formState ?? [],
                ...($action->item === null ? [] : [Page::REACTIVE_CALL_KEY => ['field' => $action->field, 'item' => $action->item]]),
            ];
        }

        $outer = $action->outerRows === [] ? [] : [Page::CALL_OUTER => json_encode($action->outerRows)];

        if ($action->arguments !== []) {
            // Sealed to the url the page draws for the action, placeholders and all (Page::prepareActionCalls()).
            $drawnQuery = implode('&', array_filter([Arr::query([...$drawn, ...$marker, ...$region]), $action->outerRows === [] ? '' : Page::CALL_OUTER.'='.Page::OUTER_PLACEHOLDER]));
            $target = $call.($action->row === null ? '' : '/'.PlaceholderScope::KEY_PLACEHOLDER).($drawnQuery === '' ? '' : '?'.$drawnQuery);
            $body[SealedArguments::REQUEST_KEY] = SealedArguments::seal('post '.$target, $action->arguments, $action->key);
        }

        $uri = $call.($action->row === null ? '' : '/'.rawurlencode($action->row));
        $query = Arr::query([...$drawn, ...$marker, ...$region, ...$outer]);

        return $this->post($uri.($query === '' ? '' : '?'.$query), $body);
    }
}
