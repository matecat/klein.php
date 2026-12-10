<?php

declare(strict_types=1);

namespace Matecat\Tests\Klein\Tree;

use InvalidArgumentException;
use JsonException;
use Klein\Exceptions\RoutePathCompilationException;
use Klein\Klein;
use Klein\Routes\Route;
use Klein\Tree\FilterRefineRouteIndex;
use Klein\Tree\RadixRouteIndex;
use Matecat\Tests\Klein\Support\Differential\ReferenceMatcher;
use Matecat\Tests\Klein\Support\MateCatRouteTable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The filter step of the Route FRP Algorithm. The candidates it returns go to the refine step of
 * Klein::filterMatchingRoutes(), so a test here checks which routes are kept, never a dispatch.
 */
final class FilterRefineRouteIndexTest extends TestCase
{
    /**
     * @throws InvalidArgumentException
     */
    public function testTheCatchAllRuleIsTheRadixIndexRule(): void
    {
        $index = new FilterRefineRouteIndex();
        $radix = new RadixRouteIndex();
        foreach ([$index, $radix] as $target) {
            $klein = new Klein(radixRouteIndex: $target);
            foreach (['*', '/*', '@^/re/\d+$', '!/login', '/plain'] as $path) {
                $klein->respond(null, $path, static fn() => null);
            }
            $klein->with('/ns', static function (Klein $k): void {
                $k->respond(null, '*', static fn() => null);
                $k->respond(null, '/in', static fn() => null);
            });
        }

        $catchAll = $index->getCatchAllRoute();
        $this->assertSame(['*', '/*', '@^/re/\d+$', '!/login', '/ns*'], self::fullPaths($catchAll));
        $this->assertSame(self::fullPaths($radix->getCatchAllRoute()), self::fullPaths($catchAll));
        foreach ($catchAll as $hash => $route) {
            $this->assertSame($route->hash, $hash);
        }
        $this->assertSame(['/ns/in'], self::fullPaths($index->findPossibleRoutes('/ns/in')));
    }

    public function testAnEmptyIndexHasNoCandidates(): void
    {
        $index = new FilterRefineRouteIndex();

        $this->assertSame([], $index->findPossibleRoutes('/x'));
        $this->assertSame([], iterator_to_array($index->findPossibleRoutesByPrefix('/x')));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testTheCandidatesComeAsOneBucket(): void
    {
        $index = self::index(['/a/b', '/a/[i:id]', '/x/y', '/a/[*:rest]']);

        $buckets = iterator_to_array($index->findPossibleRoutesByPrefix('/a/b'));
        $this->assertCount(1, $buckets);
        $this->assertSame($index->findPossibleRoutes('/a/b'), $buckets[0]);
        $this->assertSame(['/a/b', '/a/[i:id]', '/a/[*:rest]'], self::fullPaths($buckets[0]));

        $this->assertSame([], iterator_to_array($index->findPossibleRoutesByPrefix('/nope')));
    }

    /**
     * Each pair is a route that matches the URI although the filter cannot compare them one whole
     * segment at a time. Without the matching rule of the pattern, the route would be lost.
     *
     * @return array<string, array{string, string}>
     */
    public static function guardWitnesses(): array
    {
        $pairs = [
            // "|" can split the whole route regex.
            ['/a/x/b|c?', '/'],
            // No leading "/".
            ['[*:r]', '/'],
            ['.b?', '/'],
            // A segment that is not plain.
            ['/a/[*:r]', '/a/a'],
            ['/a/[**:r]', '/a/a'],
            ['/[i:id]?[*:r]', '/'],
            ['/a(/b)?', '/a'],
            ['/a/.b?', '/a/a'],
            ['/a/[:x].[:y]?', '/a/a'],
            ['/a/b?', '/a/'],
            ['/a.b/c?', '/a/b/'],
            ['/(a/b)?/c', '//c'],
            ['/a/[i:x]-?[i:y]?-[:z]', '/a/7--z'],
            ['/a/[\d{2}:y]', '/a/42'],
            // The next segment starts with "?".
            ['/a//?b', '/a/b'],
            ['/a/b/?', '/a/b'],
            ['/a/?/?b', '/ab'],
            ['/ab/?cd', '/abcd'],
            ['/x/a/?/?b', '/x/ab'],
            ['/[:x]/?y', '/x.y'],
            // The next segment starts with "*" or "{".
            ['/a/*b?', '/a'],
            ['/a/{0}b?', '/a'],
            ['/a/{0,1}b?', '/a'],
            // The next segment starts with an optional token.
            ['/a/[i:x]?', '/a'],
            ['/a/b/[:x]?-c', '/a/b-c'],
            // The type of the optional token holds a "/".
            ['/a/[a/b:n]?', '/a'],
            ['/a/[.+/.+:n]?', '/a'],
            // A "[*:]" or "[**:]" param can be empty or hold a "/".
            ['/a/[*:r]', '/a//'],
            ['/a/[**:r]', '/a//'],
        ];

        $cases = [];
        foreach ($pairs as [$path, $uri]) {
            $cases["$path on $uri"] = [$path, $uri];
        }

        return $cases;
    }

    /**
     * @throws InvalidArgumentException
     * @throws RoutePathCompilationException
     * @throws RuntimeException
     */
    #[DataProvider('guardWitnesses')]
    public function testARouteTheFilterCannotCompareIsKept(string $path, string $uri): void
    {
        $index = self::index([$path]);
        $candidates = $index->findPossibleRoutes($uri);

        $this->assertSame([$path], self::fullPaths($candidates));
        $this->assertNotNull(ReferenceMatcher::pathMatch(array_values($candidates)[0], $uri));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testOnlyTheFirstTwelveSegmentsFilter(): void
    {
        $twelve = '/a/b/c/d/e/f/g/h/i/j/k/l';
        $index = self::index([
            $twelve,
            $twelve . '/m',
            $twelve . '/m/n',
            $twelve . '/[i:n]',
            '/a/b/c/d/e/f/g/h/i/j/k/x/m',
            '/a/b',
            '/a/b/[*:rest]',
        ]);
        $longer = [$twelve . '/m', $twelve . '/m/n', $twelve . '/[i:n]', '/a/b/[*:rest]'];

        $this->assertSame([$twelve, '/a/b/[*:rest]'], self::candidatePaths($index, $twelve));
        $this->assertSame($longer, self::candidatePaths($index, $twelve . '/m'));
        $this->assertSame($longer, self::candidatePaths($index, $twelve . '/m/n'));
        $this->assertSame([], self::candidatePaths($index, '/'));
        $this->assertSame(['/a/b'], self::candidatePaths($index, '/a/b'));
        $this->assertSame(['/a/b/[*:rest]'], self::candidatePaths($index, '/a/b/'));
    }

    /**
     * Upper bounds, so a refreshed fixture does not fail this test for a harmless reason.
     *
     * @return array<string, array{string, int}>
     */
    public static function mateCatUris(): array
    {
        return [
            'jobs stats' => ['/api/v3/jobs/42/abc123/stats', 6],
            'translate' => ['/translate/proj/en-US-it-IT/123-1-abcdef', 1],
            'project urls' => ['/api/v2/projects/7/pwd/urls', 1],
            'quality report' => ['/api/app/jobs/42/abc/quality-report/segments', 2],
            'not found' => ['/nope/not/found', 0],
            'user metadata' => ['/api/v2/user/metadata', 2],
            'root' => ['/', 1],
        ];
    }

    /**
     * @throws InvalidArgumentException
     * @throws JsonException
     */
    #[DataProvider('mateCatUris')]
    public function testTheFilterKeepsFewMateCatRoutes(string $uri, int $most): void
    {
        $index = new FilterRefineRouteIndex();
        (new MateCatRouteTable())->build(static fn() => $index);

        $this->assertCount(2, $index->getCatchAllRoute());
        $this->assertLessThanOrEqual($most, count($index->findPossibleRoutes($uri)));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testAPcreLimitKeepsEveryRoute(): void
    {
        $index = self::index(['/a/b', '/a/[i:id]', '/x/y', '/a/[*:rest]']);
        $matching = ['/a/b', '/a/[i:id]', '/a/[*:rest]'];

        // The pattern is compiled with JIT first, then the limits change.
        $this->assertSame($matching, self::candidatePaths($index, '/a/b'));
        try {
            ini_set('pcre.jit', '0');
            ini_set('pcre.backtrack_limit', '1');
            $this->assertSame(['/a/b', '/a/[i:id]', '/x/y', '/a/[*:rest]'], self::candidatePaths($index, '/a/b'));
        } finally {
            ini_restore('pcre.jit');
            ini_restore('pcre.backtrack_limit');
        }
        $this->assertSame($matching, self::candidatePaths($index, '/a/b'));
    }

    /**
     * A URI segment that is the token text itself matches both the URI segment and the token. The walk
     * must not try both: on 12 segments that is 2^12 walks, and the fallback would keep every route.
     *
     * @throws InvalidArgumentException
     */
    public function testAUriOfTokenTextsDoesNotBacktrack(): void
    {
        $tokens = '';
        for ($i = 1; $i <= 12; $i++) {
            $tokens .= '/[:a' . $i . ']';
        }
        $index = self::index([$tokens . '/x']);

        try {
            ini_set('pcre.jit', '0');
            ini_set('pcre.backtrack_limit', '10000');
            $this->assertSame([], self::candidatePaths($index, $tokens));
        } finally {
            ini_restore('pcre.jit');
            ini_restore('pcre.backtrack_limit');
        }
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testAKeyOverTheCapKeepsEveryRoute(): void
    {
        $index = self::index(['/a/b', '/x/[:name]', '/[:one]']);

        $this->assertSame(['/[:one]'], self::candidatePaths($index, '/' . str_repeat('a', 1023)));
        $this->assertSame(
            ['/a/b', '/x/[:name]', '/[:one]'],
            self::candidatePaths($index, '/' . str_repeat('a', 1024))
        );
        $this->assertSame([], self::candidatePaths($index, str_repeat('/ab', 3000)));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testAUriWithNoLeadingSlashDropsOnlyThePlainRoutes(): void
    {
        $index = self::index(['/a/b', '/a/[i:id]', 'users/[i:id]', '[*:rest]', '/a/b?', '/']);
        $kept = ['users/[i:id]', '[*:rest]', '/a/b?'];

        $this->assertSame($kept, self::candidatePaths($index, ''));
        $this->assertSame($kept, self::candidatePaths($index, 'users/7'));
    }

    /**
     * @param list<string> $paths
     *
     * @throws InvalidArgumentException
     */
    private static function index(array $paths): FilterRefineRouteIndex
    {
        $index = new FilterRefineRouteIndex();
        $klein = new Klein(radixRouteIndex: $index);
        foreach ($paths as $path) {
            $klein->respond(null, $path, static fn() => null);
        }

        return $index;
    }

    /**
     * @return list<string>
     */
    private static function candidatePaths(FilterRefineRouteIndex $index, string $uri): array
    {
        return self::fullPaths($index->findPossibleRoutes($uri));
    }

    /**
     * @param array<array-key, Route> $routes
     *
     * @return list<string>
     */
    private static function fullPaths(array $routes): array
    {
        return array_values(array_map(static fn(Route $route) => $route->namespace . $route->originalPath, $routes));
    }
}
