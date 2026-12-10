<?php

declare(strict_types=1);

namespace Matecat\Tests\Klein;

use Klein\Klein;
use Klein\Request;
use Klein\Tree\FilterRefineRouteIndex;
use Matecat\Tests\Klein\Mocks\MockRequestFactory;
use Throwable;

/**
 * The opt-in FilterRefineRouteIndex, the default of 4.0.0: every route whose path and method
 * match runs, in registration order, as in upstream klein. A route with a longer literal prefix
 * no longer hides the others. These are the 4.0 changes that UPGRADING.md lists for 3.4.0.
 * RadixPrefixFallbackTest keeps the rules of the deprecated default RadixRouteIndex.
 */
class MultiMatchDispatchTest extends AbstractKleinTestCase
{
    protected function setUp(): void
    {
        $this->klein_app = new Klein(radixRouteIndex: new FilterRefineRouteIndex());
    }

    /**
     * @throws Throwable
     */
    public function testAStaticRouteNoLongerHidesAParamRoute(): void
    {
        $this->klein_app->respond('GET', '/users/[:name]', function (): void {
            echo 'profile';
        });
        $this->klein_app->respond('GET', '/users/new', function (): void {
            echo 'new-form';
        });
        $this->registerHttpErrorEcho();

        $this->assertDispatch('profilenew-form', 200, '/users/new');
        $this->assertDispatch('profile', 200, '/users/alice');
    }

    /**
     * A route with another method no longer turns a match of a param route into a 405. Where no
     * route accepts the method, Allow lists the methods of every route whose path matches.
     *
     * @throws Throwable
     */
    public function testAPathMatchWithAnotherMethodNoLongerHidesAParamRoute(): void
    {
        $this->klein_app->respond('GET', '/user/[:key]', function (Request $request): void {
            echo 'uid:' . $request->param('key');
        });
        $this->klein_app->respond('PUT', '/user/metadata', function (): void {
            echo 'metadata-saved';
        });
        $this->registerHttpErrorEcho();

        $this->assertDispatch('uid:metadata', 200, '/user/metadata');
        $this->assertDispatch('metadata-saved', 200, '/user/metadata', 'PUT');
        $this->assertDispatch('405', 405, '/user/metadata', 'POST');
        $this->assertSame('GET, PUT', $this->klein_app->response()->headers()->get('Allow'));
        $this->assertDispatch('', 200, '/user/metadata', 'OPTIONS');
        $this->assertSame('GET, PUT', $this->klein_app->response()->headers()->get('Allow'));
        $this->assertDispatch('uid:abc-def', 200, '/user/abc-def');
        $this->assertDispatch('', 200, '/user/metadata', 'HEAD');
    }

    /**
     * A guard with a shorter literal prefix runs with the deeper routes, in registration order.
     *
     * @throws Throwable
     */
    public function testAGuardRunsWithTheDeeperRoutes(): void
    {
        $this->klein_app->respond('GET', '/api/[*:rest]', function (): void {
            echo 'guard|';
        });
        $this->klein_app->respond('GET', '/api/v1/users', function (): void {
            echo 'users';
        });
        $this->klein_app->respond('GET', '/api/v1/[:what]', function (Request $request): void {
            echo '|what:' . $request->param('what');
        });
        $this->registerHttpErrorEcho();

        $this->assertDispatch('guard|users|what:users', 200, '/api/v1/users');
        $this->assertDispatch('guard||what:jobs', 200, '/api/v1/jobs');
        $this->assertDispatch('guard|', 200, '/api/v2');
        $this->assertDispatch('404', 404, '/other');
    }

    /**
     * A static route no longer shields a param route that matches the same URI.
     *
     * @throws Throwable
     */
    public function testAStaticRouteNoLongerShieldsAParamRoute(): void
    {
        $this->klein_app->respond('GET', '/files/secret', function ($request, $response): void {
            $response->code(403);
            echo 'denied|';
        });
        $this->klein_app->respond('GET', '/files/[:name]', function (Request $request): void {
            echo 'file:' . $request->param('name');
        });
        $this->registerHttpErrorEcho();

        $this->assertDispatch('denied|file:secret', 403, '/files/secret');
        $this->assertDispatch('file:readme', 200, '/files/readme');
    }

    /**
     * In 3.x "$" in a route regex also matches before a final "\n", as with RadixRouteIndex: the guard
     * must still run on such a URI.
     *
     * @throws Throwable
     */
    public function testAGuardRunsOnAUriWithATrailingNewline(): void
    {
        $this->klein_app->respond('GET', '/[:org]/admin', function (): void {
            echo 'guard|';
        });
        $this->klein_app->respond('GET', '/[:org]/[*:page]', function (): void {
            echo 'page';
        });
        $this->klein_app->respond('GET', '/[i:id]/edit', function (): void {
            echo '|edit';
        });
        $this->registerHttpErrorEcho();

        $this->assertDispatch('guard|page', 200, "/acme/admin\n");
        $this->assertDispatch('page|edit', 200, "/5/edit\n");
    }

    /**
     * Dispatches the URI and checks the output and the status code.
     *
     * @throws Throwable
     */
    private function assertDispatch(string $body, int $code, string $uri, string $method = 'GET'): void
    {
        $this->assertSame($body, $this->dispatchAndReturnOutput(MockRequestFactory::create($uri, $method)));
        $this->assertSame($code, $this->klein_app->response()->code());
    }
}
