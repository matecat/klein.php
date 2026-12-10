<?php

declare(strict_types=1);

namespace Matecat\Tests\Klein;

use Closure;
use InvalidArgumentException;
use JsonException;
use Klein\Exceptions\RoutePathCompilationException;
use Klein\Klein;
use Klein\Routes\Route;
use Klein\Tree\FilterRefineRouteIndex;
use Klein\Tree\RadixRouteIndex;
use Matecat\Tests\Klein\Support\Differential\ReferenceMatcher;
use Matecat\Tests\Klein\Support\Differential\RouteCorpus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Compares the route index of Klein with the reference matcher, which tests every route.
 *
 * The default index, FilterRefineRouteIndex, must return exactly the reference matches, in
 * registration order (decision D6). The deprecated RadixRouteIndex keeps only the routes of the
 * longest radix bucket that holds a path match, so it can return FEWER routes than the reference
 * (case C). For it these tests check a weaker rule:
 * - (a) every route Klein matches is a reference match (no false match);
 * - (b) Klein captures the same params as the reference for those routes;
 * - (c) Klein matches exactly the reference catch-all routes (custom regex, negated, "*");
 * - (d) when the reference matches a route of the tree, Klein matches one too (no false 404).
 *
 * The routes are registered with no method, so the method never filters a route out.
 */
final class DifferentialMatcherTest extends TestCase
{
    /** At most this many violations are listed in a failure message. */
    private const int MAX_REPORTED = 20;

    /** URIs no table generates: a pattern as URI, control chars, empty segments, no leading "/". */
    private const array EXTRA_URIS = [
        '/users/[i:id]', '/[i:x]', "/users/7\n", "/users\n", '/users/a.b', '/a/b/c/d/e/f/g/h/i/j/k/l/m/n/o',
        '/users//', '///', 'users', 'users/7', '/users/%20', '/users/a b', '/users/é', '', '/',
    ];

    /**
     * @return iterable<string, array{list<array{string, string}>, int}>
     *
     * @throws JsonException
     */
    public static function tables(): iterable
    {
        yield 'features' => [RouteCorpus::featureTable(), 1];
        yield 'matecat' => [RouteCorpus::mateCatTable(), 2];
        for ($seed = 1; $seed <= 25; $seed++) {
            yield "fuzz-$seed" => [RouteCorpus::fuzzTable($seed), 100 + $seed];
        }
    }

    /**
     * @param list<array{string, string}> $table
     *
     * @throws InvalidArgumentException
     * @throws RoutePathCompilationException
     * @throws RuntimeException
     */
    #[DataProvider('tables')]
    public function testTheDeprecatedIndexAgreesWithTheReference(array $table, int $seed): void
    {
        [$klein, $routes] = self::register($table, new RadixRouteIndex());
        $reference = new ReferenceMatcher($routes);
        $match = self::indexMatcher($klein, $routes);

        $violations = [];
        $uris = RouteCorpus::uris($table, $seed);
        foreach ($uris as $uri) {
            $expected = $reference->match($uri);
            $actual = $match($uri);
            foreach (self::violations($routes, $uri, $expected, $actual) as $violation) {
                $violations[] = $violation;
            }
        }

        self::assertNotSame([], $uris);
        self::assertSame(
            [],
            array_slice($violations, 0, self::MAX_REPORTED),
            sprintf('%d violations over %d URIs', count($violations), count($uris))
        );
    }

    /**
     * The tables of tables(), each with its URIs, plus the fragile table. Every table also gets
     * EXTRA_URIS.
     *
     * @return iterable<string, array{list<array{string, string}>, list<string>}>
     *
     * @throws JsonException
     */
    public static function strictTables(): iterable
    {
        foreach (self::tables() as $name => [$table, $seed]) {
            yield $name => [$table, array_merge(RouteCorpus::uris($table, $seed), self::EXTRA_URIS)];
        }
        yield 'fragile' => [RouteCorpus::fragileTable(), array_merge(RouteCorpus::fragileUris(), self::EXTRA_URIS)];
    }

    /**
     * The default index finds every route the reference matches (no case C), with the same params,
     * in registration order.
     *
     * @param list<array{string, string}> $table
     * @param list<string>                $uris
     *
     * @throws InvalidArgumentException
     * @throws RoutePathCompilationException
     * @throws RuntimeException
     */
    #[DataProvider('strictTables')]
    public function testTheDefaultIndexEqualsTheReference(array $table, array $uris): void
    {
        [$klein, $routes] = self::register($table);
        $reference = new ReferenceMatcher($routes);
        $match = self::matcherInDispatchOrder($klein, $routes);

        $differences = [];
        foreach ($uris as $uri) {
            $expected = $reference->match($uri);
            $actual = $match($uri);
            $ordinals = array_keys($actual);
            $sorted = $ordinals;
            sort($sorted);
            if ($ordinals !== $sorted) {
                $differences[] = sprintf('%s: routes %s not in registration order', $uri, json_encode($ordinals));
            }
            ksort($actual);
            if ($actual !== $expected) {
                $differences[] = sprintf(
                    '%s: index %s, reference %s',
                    $uri,
                    json_encode($actual),
                    json_encode($expected)
                );
            }
        }

        self::assertSame(
            [],
            array_slice($differences, 0, self::MAX_REPORTED),
            sprintf('%d differences over %d URIs', count($differences), count($uris))
        );
    }

    /**
     * Case C: "/users/new" is also a match of "/users/[:name]" and of the other "/users/"
     * routes. The reference and the default index return them all; the deprecated RadixRouteIndex
     * stops at the longest bucket.
     *
     * @throws InvalidArgumentException
     * @throws RoutePathCompilationException
     * @throws RuntimeException
     */
    public function testTheDefaultIndexReturnsEveryMatchAndTheDeprecatedOneOnlyTheLongestBucket(): void
    {
        $table = [
            ['', '/users/[:name]'],
            ['', '/users/new'],
            ['', '/users/[a:slug]'],
            ['', '/users/[i:id]'],
            ['', '*'],
        ];
        [$klein, $routes] = self::register($table);
        $expected = [0 => ['name' => 'new'], 1 => [], 2 => ['slug' => 'new'], 4 => []];

        self::assertSame($expected, (new ReferenceMatcher($routes))->match('/users/new'));
        self::assertSame($expected, self::indexMatcher($klein, $routes)('/users/new'));

        [$klein, $routes] = self::register($table, new RadixRouteIndex());
        self::assertSame([1 => [], 4 => []], self::indexMatcher($klein, $routes)('/users/new'));
    }

    /**
     * @throws InvalidArgumentException
     * @throws RoutePathCompilationException
     * @throws RuntimeException
     */
    public function testTheReferenceAppliesNegationAndNamespaces(): void
    {
        $table = [
            ['', '!/login'],
            ['', '!@^/admin'],
            ['/api', '*'],
            ['/api', '/[i:id]'],
            ['', '@^/api/(?<rest>.+)$'],
        ];
        [, $routes] = self::register($table);
        $reference = new ReferenceMatcher($routes);

        self::assertSame(
            [0 => [], 1 => [], 2 => [], 3 => ['id' => '7'], 4 => ['rest' => '7']],
            $reference->match('/api/7')
        );
        self::assertSame([1 => []], $reference->match('/login'));
        self::assertSame([0 => []], $reference->match('/admin/x'));
    }

    public function testTheCorpusIsDeterministic(): void
    {
        $table = RouteCorpus::fuzzTable(7);

        self::assertSame($table, RouteCorpus::fuzzTable(7));
        self::assertSame(RouteCorpus::uris($table, 3), RouteCorpus::uris($table, 3));
        self::assertNotSame($table, RouteCorpus::fuzzTable(8));
    }

    public function testTheSamplesCoverOptionalPartsAndEveryValueShape(): void
    {
        $samples = RouteCorpus::samples('/users/[i:id]/posts/[i:post]?');

        self::assertContains('/users/42/posts/42', $samples);
        self::assertContains('/users/42/posts', $samples);
        self::assertContains('/users/abc/posts/abc', $samples);
        self::assertContains('/feed', RouteCorpus::samples('/feed/[:format]?'));
        self::assertContains('/feed/xyz', RouteCorpus::samples('/feed/[:format]?'));
        self::assertContains('/odd/', RouteCorpus::samples('/odd[/:sep]?'));
        self::assertContains('/users', RouteCorpus::samples('/users/?'));
        self::assertContains('/users/', RouteCorpus::samples('/users/?'));
    }

    /**
     * Registers the table on a new Klein, with no method and a no-op callback.
     *
     * @param list<array{string, string}> $table
     *
     * @return array{Klein, list<Route>}
     *
     * @throws InvalidArgumentException
     */
    private static function register(array $table, FilterRefineRouteIndex|RadixRouteIndex|null $index = null): array
    {
        $klein = new Klein(radixRouteIndex: $index);
        $routes = [];
        foreach ($table as [$namespace, $path]) {
            $register = static function (Klein $k) use ($path, &$routes): void {
                $routes[] = $k->respond(null, $path, static fn() => null);
            };
            if ($namespace === '') {
                $register($klein);
            } else {
                $klein->with($namespace, $register);
            }
        }

        return [$klein, $routes];
    }

    /**
     * The path matches of Klein's index for a URI, as route ordinal => named params, by ordinal.
     *
     * @param list<Route> $routes
     *
     * @return Closure(string): array<int, array<string, string>>
     */
    private static function indexMatcher(Klein $klein, array $routes): Closure
    {
        $match = self::matcherInDispatchOrder($klein, $routes);

        return static function (string $uri) use ($match): array {
            $out = $match($uri);
            ksort($out);

            return $out;
        };
    }

    /**
     * The path matches of Klein's index for a URI, as route ordinal => named params, in the order
     * dispatch() runs them.
     *
     * @param list<Route> $routes
     *
     * @return Closure(string): array<int, array<string, string>>
     */
    private static function matcherInDispatchOrder(Klein $klein, array $routes): Closure
    {
        $ordinals = [];
        foreach ($routes as $ordinal => $route) {
            $ordinals[spl_object_id($route)] = $ordinal;
        }

        $filter = Closure::bind(
            /** @return array{array<Route>, array<string, array<int|string, string|null>>} */
            function (string $uri): array {
                $params = [];
                $matched = $this->filterMatchingRoutes($uri, 'GET', $params);

                return [$matched, $params];
            },
            $klein,
            Klein::class
        );
        assert($filter instanceof Closure);

        return static function (string $uri) use ($filter, $ordinals): array {
            /** @var array{array<Route>, array<string, array<int|string, string|null>>} $result */
            $result = $filter($uri);
            [$matched, $params] = $result;
            $out = [];
            foreach ($matched as $route) {
                $out[$ordinals[spl_object_id($route)]] = ReferenceMatcher::namedParams($params[$route->hash] ?? []);
            }

            return $out;
        };
    }

    /**
     * @param list<Route>                          $routes
     * @param array<int, array<string, string>>    $expected
     * @param array<int, array<string, string>>    $actual
     *
     * @return list<string>
     */
    private static function violations(array $routes, string $uri, array $expected, array $actual): array
    {
        $out = [];
        $label = static fn(int $ordinal): string => sprintf(
            '#%d %s%s',
            $ordinal,
            $routes[$ordinal]->namespace,
            $routes[$ordinal]->originalPath
        );

        foreach ($actual as $ordinal => $params) {
            if (!array_key_exists($ordinal, $expected)) {
                $out[] = sprintf('(a) %s: %s matched, the reference does not', $uri, $label($ordinal));
            } elseif ($params !== $expected[$ordinal]) {
                $out[] = sprintf(
                    '(b) %s: %s params %s, reference %s',
                    $uri,
                    $label($ordinal),
                    json_encode($params),
                    json_encode($expected[$ordinal])
                );
            }
        }

        $treeMatchExpected = false;
        $treeMatchActual = false;
        foreach ($expected as $ordinal => $params) {
            if (!self::isCatchAll($routes[$ordinal])) {
                $treeMatchExpected = true;
                $treeMatchActual = $treeMatchActual || array_key_exists($ordinal, $actual);
                continue;
            }
            if (!array_key_exists($ordinal, $actual)) {
                $out[] = sprintf('(c) %s: catch-all %s missed', $uri, $label($ordinal));
            }
        }
        foreach (array_keys($actual) as $ordinal) {
            if (!self::isCatchAll($routes[$ordinal])) {
                $treeMatchActual = true;
            }
        }
        if ($treeMatchExpected && !$treeMatchActual) {
            $out[] = sprintf('(d) %s: the reference matches a tree route, the index none', $uri);
        }

        return $out;
    }

    /**
     * Whether the index keeps the route in its catch-all bucket, tested on every dispatch.
     */
    private static function isCatchAll(Route $route): bool
    {
        return $route->isCustomRegex
            || $route->isNegated
            || $route->isNamespaceCatchAll
            || $route->originalPath === Route::NULL_PATH_VALUE;
    }
}
