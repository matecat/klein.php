<?php

declare(strict_types=1);

namespace Klein\Tree;

use Generator;
use Klein\Routes\Route;

/**
 * Route index of the Route FRP Algorithm (Filter-and-Refine Principle).
 *
 * Filter: one preg_grep() over the full path of every route, with a pattern that depends only on
 * the number of URI segments. It keeps every route whose path can match the URI, and may keep some
 * that cannot.
 * Refine: Klein::filterMatchingRoutes() tests each candidate ("===" for a static route, the
 * compiled regex for a dynamic one), so a route kept by mistake costs one test and nothing else.
 *
 * A route dropped by mistake would be a routing bug. So each pattern keeps a route whenever it
 * cannot compare the route with the URI one whole segment at a time.
 *
 * Example: the pattern for a URI of two segments, such as "/a/7", with the named subpatterns of
 * PIECES written out. The subject is the key "a/7/" followed by the route path: "a/7//a/[i:id]".
 * Each step compares one route segment with the URI segment (\g{1}, \g{2}) or with a plain token.
 * Where a segment cannot be compared that way, "loose" (the second branch of each step) keeps the
 * route. The last two branches keep a route with no leading "/" and a route with a "|".
 *
 *     `^
 *     ([^/]*+)/
 *     ([^/]*+)/
 *     (?:
 *       (?:
 *         /(?>(?:\g{1}|\[[ahis]?(?::[A-Za-z_][A-Za-z0-9_]{0,31})?\])(?=/|\z))
 *         (?:
 *           /(?>(?:\g{2}|\[[ahis]?(?::[A-Za-z_][A-Za-z0-9_]{0,31})?\])(?=/|\z))
 *           \z
 *         | /(?:(?!(?:[^/\[\]?\\.+*^$(){}|\x60]*+|\[[ahis]?(?::[A-Za-z_][A-Za-z0-9_]{0,31})?\])(?=/|\z))
 *             |[^/]*+/(?:[?*+{]|\[[^\]]*+\]\?))
 *         )
 *       | /(?:(?!(?:[^/\[\]?\\.+*^$(){}|\x60]*+|\[[ahis]?(?::[A-Za-z_][A-Za-z0-9_]{0,31})?\])(?=/|\z))
 *           |[^/]*+/(?:[?*+{]|\[[^\]]*+\]\?))
 *       )
 *     | (?!/)
 *     | [^|]*+\|
 *     )`x
 *
 * It keeps "/a/[i:id]", "/a/7", "/[:x]/[i:n]" and "/a/*b?"; it drops "/a/b", "/x/[i:id]" and "/a".
 *
 * PIECES mirrors the route syntax of RouteRegexCompiler: the match types that never accept "/" and the
 * special chars. A change to that syntax must change PIECES too; FilterRefineRouteIndexTest and
 * DifferentialMatcherTest compare the filter with the compiled route regex.
 *
 * Unlike RadixRouteIndex, the candidates are keyed by registration ordinal, not by route hash.
 */
final class FilterRefineRouteIndex implements IndexInterface
{
    /** Longer URIs: the first MAX_DEPTH segments filter, the rest is left to the route regex. */
    private const int MAX_DEPTH = 12;

    /**
     * The key (the first MAX_DEPTH segments of the URI) is copied in front of every route path.
     * With a longer key the filter is skipped and every route goes to the refine step.
     */
    private const int MAX_KEY_BYTES = 1024;

    /**
     * The pieces of every pattern (x flag: spaces and "#" comments are not part of the pattern).
     * No backtick in here: it is the pattern delimiter.
     */
    private const string PIECES = <<<'REGEX'
        (?(DEFINE)
          # A plain "[type:name]" segment: a type that never accepts "/", a name PCRE accepts.
          (?<token> \[[ahis]?(?::[A-Za-z_][A-Za-z0-9_]{0,31})?\] )
          # A whole segment: no special char of the route syntax, or a plain token.
          (?<plain> (?:[^/\[\]?\\.+*^$(){}|\x60]*+|(?&token))(?=/|\z) )
          # The walk cannot go on one whole segment at a time: this segment is not plain, or the next
          # one starts with an optional part or a quantifier that takes the "/" before it ("/ab/?cd").
          # The type of an optional part may hold "/" ("[a/b:n]?"), as RouteRegexCompiler accepts it.
          (?<loose> /(?:(?!(?&plain))|[^/]*+/(?:[?*+{]|\[[^\]]*+\]\?)) )
        )
        REGEX;

    /** @var list<string> namespace . path of each route in $filterable */
    private array $paths = [];

    /** @var list<Route> the routes the filter compares with the URI, same keys as $paths */
    private array $filterable = [];

    /** @var array<string, Route> the routes tested on every dispatch, by route hash */
    private array $catchAllRoute = [];

    /** @var array<int, string> pattern by depth; MAX_DEPTH + 1 for a URI longer than MAX_DEPTH segments */
    private static array $patterns = [];

    public function addRoute(Route $route): void
    {
        // Same rule as RadixRouteIndex::addRoute(), whose literal prefix is empty only for the path "*".
        if (
            $route->path === Route::NULL_PATH_VALUE
            || $route->isCustomRegex
            || $route->isNamespaceCatchAll
            || $route->isNegated
        ) {
            $this->catchAllRoute[$route->hash] = $route;

            return;
        }

        $this->paths[] = $route->namespace . $route->originalPath;
        $this->filterable[] = $route;
    }

    /**
     * @return array<string, Route> The routes the filter does not cover: "*", custom regex, negated
     *                              routes and a "*" inside a namespace.
     */
    public function getCatchAllRoute(): array
    {
        return $this->catchAllRoute;
    }

    /**
     * @return array<int, Route> The routes whose path can match the URI, in registration order. It
     *                           holds every route whose path matches; the catch-all routes are not in it.
     */
    public function findPossibleRoutes(string $uri): array
    {
        if ($this->paths === []) {
            return [];
        }

        if (str_ends_with($uri, "\n")) {
            // In 3.x a route regex ends in "$" without the D modifier, so it also matches before a final
            // "\n". The filter compares segments exactly: let every route through instead.
            return $this->filterable;
        }

        if (!str_starts_with($uri, '/')) {
            // Not a real request path. A chain of plain segments needs its leading "/": drop those routes.
            $hits = preg_grep('`^(?:/(?&plain))++\z' . self::PIECES . '`x', $this->paths, PREG_GREP_INVERT);
        } else {
            $segments = explode('/', $uri, self::MAX_DEPTH + 2);
            $depth = min(count($segments) - 1, self::MAX_DEPTH);
            $longer = isset($segments[$depth + 1]);
            $key = implode('/', array_slice($segments, 1, $depth)) . '/';
            if (strlen($key) > self::MAX_KEY_BYTES) {
                return $this->filterable;
            }

            $pattern = self::$patterns[$depth + (int)$longer] ??= self::pattern($depth, $longer);
            $hits = preg_grep($pattern, substr_replace($this->paths, $key, 0, 0));
        }

        // preg_grep() stops at the first subject that hits a PCRE limit and returns what it has so far.
        if ($hits === false || preg_last_error() !== PREG_NO_ERROR) {
            return $this->filterable;
        }

        return array_intersect_key($this->filterable, $hits);
    }

    /**
     * The candidates as one bucket, so Klein::filterMatchingRoutes() reads this index as it reads
     * RadixRouteIndex.
     *
     * @return Generator<int, array<int, Route>>
     */
    public function findPossibleRoutesByPrefix(string $uri): Generator
    {
        $candidates = $this->findPossibleRoutes($uri);
        if ($candidates !== []) {
            yield $candidates;
        }
    }

    /**
     * The pattern for a URI of $depth segments; $longer: the URI goes on after them. The subject is
     * the key ("seg1/seg2/.../") followed by the route path.
     * PIECES comes last: placed first, its groups would take the numbers of the URI segments.
     */
    private static function pattern(int $depth, bool $longer): string
    {
        $key = '';
        $walk = $longer ? '(?=/)' : '\z';
        for ($i = $depth; $i >= 1; $i--) {
            $key = '([^/]*+)/' . $key;
            // Atomic: when the URI segment is the token text itself, both branches end at the same "/",
            // so trying the other one again can only repeat the same walk (2^depth on a hostile URI).
            $walk = '(?: /(?>(?:\g{' . $i . '}|(?&token))(?=/|\z)) ' . $walk . ' | (?&loose) )';
        }

        // The last two: a route with no leading "/", and a "|" that can split the whole route regex.
        return '`^' . $key . ' (?: ' . $walk . ' | (?!/) | [^|]*+\| ) ' . self::PIECES . '`x';
    }
}
