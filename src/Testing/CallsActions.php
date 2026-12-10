<?php

declare(strict_types=1);

namespace Oriel\Oriel\Testing;

use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Page;
use Symfony\Component\HttpFoundation\Response;

/**
 * For the application's test case: calls an action of an Oriel page the way the renderer does,
 * on the page's call route, without the test naming that route.
 */
// The application's TestCase uses it; the package's own tests do through `uses()`, which PHPStan does not read.
// @phpstan-ignore trait.unused
trait CallsActions
{
    /**
     * POSTs the call the renderer sends for an action holding an `action()` closure. `$url` is the
     * page's own url, and its query string rides the call as the table's state does in the
     * browser. `$data` is the modal form's data. A page form's state and an action's arguments
     * are not sent: the arguments are sealed to the page that drew them.
     *
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    public function callAction(string $url, string|TestAction $action, array $data = []): TestResponse
    {
        $action = is_string($action) ? TestAction::make($action) : $action;
        [$path, $query] = array_pad(explode('?', $url, 2), 2, '');

        parse_str($query, $query);

        $query = [...$query, ...Arr::whereNotNull([
            Page::CALL_REGION => $action->regionName(),
            Page::CALL_BULK => $action->selectedKeys() === null ? null : '1',
        ])];

        $uri = rtrim($path, '/').'/'.Page::CALL_SEGMENT.'/'.rawurlencode($action->key)
            .($action->rowKey() === null ? '' : '/'.rawurlencode($action->rowKey()))
            .($query === [] ? '' : '?'.Arr::query($query));

        $selection = $action->selectedKeys();

        return $this->post($uri, $selection === null ? $data : ['mode' => 'explicit', 'records' => $selection, ...$data]);
    }
}
