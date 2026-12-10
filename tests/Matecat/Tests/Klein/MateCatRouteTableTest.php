<?php

declare(strict_types=1);

namespace Matecat\Tests\Klein;

use InvalidArgumentException;
use JsonException;
use Klein\Exceptions\LockedResponseException;
use Klein\Tree\RadixRouteIndex;
use Matecat\Tests\Klein\Support\MateCatRouteTable;
use PHPUnit\Framework\TestCase;

/**
 * Pins how the MateCat route table dispatches. Any routing change that MateCat could see shows
 * up as a diff of tests/fixtures/matecat/dispatch.expected.txt.
 *
 * After an intended change, regenerate the expected file and review its diff:
 *
 *     UPDATE_MATECAT_DUMP=1 ./vendor/bin/phpunit tests/Matecat/Tests/Klein/MateCatRouteTableTest.php
 */
class MateCatRouteTableTest extends TestCase
{
    /**
     * @throws JsonException
     */
    public function testTheFixtureHoldsTheWholeRouteTable(): void
    {
        $routes = MateCatRouteTable::routes();

        // 359 MateCat routes, the CORS and OPTIONS catch-alls, and one plugin route.
        $this->assertCount(362, $routes);
        $this->assertSame(['method' => null, 'namespace' => '', 'path' => '*'], $routes[0]);
        $this->assertSame(['method' => 'OPTIONS', 'namespace' => '', 'path' => '*'], $routes[1]);
    }

    /**
     * @throws InvalidArgumentException
     * @throws JsonException
     */
    public function testTheReplayedRoutesKeepTheirNamespaceAndPath(): void
    {
        $klein = (new MateCatRouteTable())->build();

        $registered = [];
        foreach ($klein->routes() as $route) {
            $registered[] = [
                'method' => $route->method,
                'namespace' => $route->namespace,
                'path' => $route->originalPath,
            ];
        }

        $this->assertSame(MateCatRouteTable::routes(), $registered);
    }

    /**
     * @throws InvalidArgumentException
     * @throws JsonException
     * @throws LockedResponseException
     */
    public function testDispatchMatchesTheExpectedDump(): void
    {
        $dump = implode("\n", (new MateCatRouteTable())->dump()) . "\n";

        if (getenv('UPDATE_MATECAT_DUMP') === '1') {
            file_put_contents(MateCatRouteTable::EXPECTED_DUMP_FILE, $dump);
        }

        $this->assertSame((string)file_get_contents(MateCatRouteTable::EXPECTED_DUMP_FILE), $dump);
    }

    /**
     * The default index runs every route whose path and method match. With the deprecated
     * RadixRouteIndex, a route in a deeper radix bucket hides the others. Only the URIs where
     * MateCat has such a collision dispatch differently.
     *
     * @throws InvalidArgumentException
     * @throws JsonException
     * @throws LockedResponseException
     */
    public function testTheDeprecatedIndexDiffersOnlyOnTheCollisionUris(): void
    {
        $dump = (new MateCatRouteTable())->dump(static fn() => new RadixRouteIndex());
        $expected = explode("\n", rtrim((string)file_get_contents(MateCatRouteTable::EXPECTED_DUMP_FILE)));

        $this->assertCount(count($expected), $dump);

        $uris = [];
        $changed = 0;
        foreach ($dump as $i => $line) {
            if ($line !== $expected[$i]) {
                $changed++;
                $uris[explode(' ', $line)[1]] = true;
            }
        }

        $this->assertSame(21, $changed);
        $this->assertSame(
            [
                '/api/v2/payable_rate/schema',
                '/api/v2/payable_rate/validate',
                '/api/v2/user/metadata',
                '/api/v3/user/metadata',
            ],
            array_keys($uris)
        );
    }
}
