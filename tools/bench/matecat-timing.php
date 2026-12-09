<?php

/**
 * One MateCat request lifecycle: register the whole MateCat route table (from the fixture in
 * tests/fixtures/matecat/routes.json), then dispatch one URI. Splits the time between
 * registration and dispatch. Needs no external data.
 *
 *     php -d xdebug.mode=off tools/bench/matecat-timing.php
 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Klein\Klein;
use Klein\Request;
use Matecat\Tests\Klein\Support\MateCatRouteTable;

$routes = MateCatRouteTable::routes();
$uris = [
    '/api/v3/jobs/42/abc123/stats',
    '/translate/proj/en-US-it-IT/123-1-abcdef',
    '/api/v2/projects/7/pwd/urls',
    '/api/app/jobs/42/abc/quality-report/segments',
    '/nope/not/found',
];

$register = [];
$dispatch = [];
for ($i = 0; $i < 200; $i++) {
    foreach ($uris as $uri) {
        $start = hrtime(true);
        $klein = benchNewKlein();
        $klein->onHttpError(static function (): void {
        });
        foreach ($routes as $route) {
            $add = static fn(Klein $k) => $k->respond($route['method'], $route['path'], static function (): void {
                echo 'ok';
            });
            if ($route['namespace'] === '') {
                $add($klein);
            } else {
                $klein->with($route['namespace'], $add);
            }
        }
        $registered = hrtime(true);
        $request = Request::createFromGlobals();
        $request->server()->set('REQUEST_URI', $uri);
        $request->server()->set('REQUEST_METHOD', 'GET');
        $klein->dispatch($request, capture: Klein::DISPATCH_CAPTURE_AND_RETURN);
        $done = hrtime(true);
        $register[] = ($registered - $start) / 1e3;
        $dispatch[$uri][] = ($done - $registered) / 1e3;
    }
}

printf("%s: register %d routes: median %.0f us\n", benchIndexLabel(), count($routes), benchMedian($register));
foreach ($dispatch as $uri => $times) {
    printf("  dispatch %-46s median %.0f us\n", $uri, benchMedian($times));
}
