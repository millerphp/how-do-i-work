<?php

use App\Models\Endpoint;

/**
 * The single Endpoint at a URI + method for the extracted Laravel fixture repo.
 */
function laravelEndpoint(string $method, string $uri): Endpoint
{
    [$run] = extractLaravelRepo();

    return $run->endpoints()
        ->where('http_method', $method)
        ->where('uri', $uri)
        ->sole();
}

test('a verb route yields an endpoint with method, uri, linked handler, and route middleware', function () {
    [$run] = extractLaravelRepo();

    $endpoint = $run->endpoints()->where('uri', '/posts')->where('http_method', 'GET')->sole();
    $handler = $run->symbols()->where('fully_qualified_name', 'App\Http\Controllers\PostController::index')->sole();

    expect($endpoint->handler_symbol_id)->toBe($handler->id)
        ->and($endpoint->middleware)->toBe(['auth']);
});

test('a route group composes its prefix and middleware into each nested endpoint', function () {
    [$run] = extractLaravelRepo();

    $dashboard = $run->endpoints()->where('uri', '/admin/dashboard')->sole();
    $store = $run->endpoints()->where('uri', '/admin/posts')->where('http_method', 'POST')->sole();

    expect($dashboard->http_method)->toBe('GET')
        ->and($dashboard->middleware)->toBe(['auth', 'admin'])
        ->and($store->middleware)->toBe(['auth', 'admin']);
});

test('a closure route yields an endpoint with no handler symbol', function () {
    $ping = laravelEndpoint('GET', '/ping');

    expect($ping->handler_symbol_id)->toBeNull();
});

test('a controller group resolves a method-only string action against the group controller', function () {
    [$run] = extractLaravelRepo();

    $latest = $run->endpoints()->where('uri', '/latest')->sole();
    $handler = $run->symbols()->where('fully_qualified_name', 'App\Http\Controllers\PostController::latest')->sole();

    expect($latest->handler_symbol_id)->toBe($handler->id);
});

test('a resource route expands into the seven RESTful endpoints with linked handlers', function () {
    [$run] = extractLaravelRepo();

    $index = $run->endpoints()->where('uri', '/photos')->where('http_method', 'GET')->sole();
    $destroy = $run->endpoints()->where('uri', '/photos/{photo}')->where('http_method', 'DELETE')->sole();

    $indexHandler = $run->symbols()->where('fully_qualified_name', 'App\Http\Controllers\PhotoController::index')->sole();
    $destroyHandler = $run->symbols()->where('fully_qualified_name', 'App\Http\Controllers\PhotoController::destroy')->sole();

    expect($run->endpoints()->where('uri', 'like', '/photos%')->count())->toBe(7)
        ->and($index->handler_symbol_id)->toBe($indexHandler->id)
        ->and($destroy->handler_symbol_id)->toBe($destroyHandler->id);
});
