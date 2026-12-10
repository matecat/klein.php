<?php

declare(strict_types=1);

namespace Klein\Routes;

use RuntimeException;

/**
 * Compiles a route path into a SegmentProgram for the segment tree.
 *
 * The input is the full path of a route indexed in the tree: namespace + path, as the route's
 * own regex is built from it (RouteRegexCompiler::compileRouteRegexp()). Catch-all routes
 * ("@regex", "!path", "!@regex", "*" and a namespaced "*") are not indexed in the tree and are
 * not compiled here.
 *
 * Every step must accept exactly the segments the route regex accepts, and anything that could
 * make that regex reach across a "/" becomes a Tail:
 * - "[*:]", "[**:]", an optional token right after a "/" ("/[:x]?"), and a "?" right after a "/"
 *   ("/users/?") give a Tail under the whole segments before them. When more text follows the
 *   optional part in its segment ("/ab/?cd" matches "/abcd"), that text can join the segment
 *   before, so the Tail moves up one more segment;
 * - a custom type, a backslash, an unescaped regex metachar in a literal (a run that holds a
 *   "?" is not escaped, so "/a.b/x-?" keeps a "." that matches any char, and a "`" there would
 *   end the pattern), "??" in a literal (a third "?" would make the regex invalid), an unescaped
 *   "." prefix, a "?" at the path start, and a param name that is invalid or used twice give a
 *   Tail at the root. Its regex runs on every dispatch, so a bad path still throws at its first
 *   dispatch, as today.
 *
 * Most paths are plain literal segments and whole-segment params: they are split with string
 * functions only. The rest is escaped as for the route regex first, so a Segment regex is the
 * same text the route regex holds for that segment. No regex is compiled or validated here.
 */
final class RouteSegmentCompiler
{
    /** Chars that make a segment more than a plain literal. */
    private const string SPECIAL = '[]?\\.+*^$(){}|';

    /**
     * Chars that, unescaped in a literal, may reach past one segment or break the regex: the
     * metachars and the "`" delimiter. "?" is handled apart.
     */
    private const string METACHARS = '.+*[]^$(){}|`';

    /** The chars of a PCRE group name; the first one must not be a digit. */
    private const string NAME_CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_';

    /**
     * The longest group name every PCRE2 that PHP 8.3 may link accepts: 32 before PCRE2 10.44,
     * 128 since. A longer name gives a root Tail, whose regex then decides as today.
     */
    private const int NAME_MAX = 32;

    /**
     * @throws RuntimeException If the path cannot be split
     */
    public static function compile(string $path): SegmentProgram
    {
        $steps = [];
        $names = [];
        foreach (explode('/', $path) as $index => $segment) {
            if (strpbrk($segment, self::SPECIAL) === false) {
                $steps[] = [SegmentProgram::LITERAL, $segment];
                continue;
            }
            // A whole-segment param "[type:name]", "[type]" or "[:name]" of a built-in type.
            if ($segment[0] === '[' && str_ends_with($segment, ']')) {
                $parts = explode(':', substr($segment, 1, -1));
                $type = $parts[0];
                $name = $parts[1] ?? '';
                if (
                    count($parts) <= 2
                    && strpbrk($type . $name, self::SPECIAL) === false
                    && self::isParamType($type)
                    && ($name === '' || (self::isParamName($name) && !in_array($name, $names, true)))
                ) {
                    $steps[] = self::paramStep($type);
                    if ($name !== '') {
                        $names[$index] = $name;
                    }
                    continue;
                }
            }

            return self::compileEscaped($path);
        }

        return new SegmentProgram($steps, $names);
    }

    /**
     * The general case: the path split as the route regex sees it, after escaping.
     *
     * @throws RuntimeException If the path cannot be split
     */
    private static function compileEscaped(string $path): SegmentProgram
    {
        // A static path: its regex quotes every char, so each segment is a literal.
        if (!str_contains($path, '[') && !str_contains($path, '?')) {
            $steps = [];
            foreach (explode('/', $path) as $segment) {
                $steps[] = [SegmentProgram::LITERAL, $segment];
            }

            return new SegmentProgram($steps);
        }
        if (str_contains($path, '\\') || str_starts_with($path, '?')) {
            return self::rootTail();
        }

        // Escaping never adds or removes a "/", so both lists hold the same segments.
        $rawSegments = explode('/', $path);
        $steps = [];
        $names = [];
        $seen = [];
        $tailAt = null;
        foreach (explode('/', RouteRegexCompiler::escapeLiterals($path)) as $index => $segment) {
            $pieces = RouteRegexCompiler::tokenize($segment);
            $isLiteral = true;
            foreach ($pieces as $piece) {
                if (is_string($piece)) {
                    $unescaped = self::withoutEscapes($piece);
                    if (strpbrk($unescaped, self::METACHARS) !== false || str_contains($unescaped, '??')) {
                        return self::rootTail();
                    }
                    continue;
                }
                $isLiteral = false;
                if (!self::isParamType($piece['type']) || $piece['pre'] === '.') {
                    return self::rootTail();
                }
                if ($piece['name'] !== '') {
                    if (!self::isParamName($piece['name']) || isset($seen[$piece['name']])) {
                        return self::rootTail();
                    }
                    $seen[$piece['name']] = true;
                }
                if ($piece['type'] === '*' || $piece['type'] === '**') {
                    $tailAt ??= $index;
                }
            }
            // "/?" or "/[:x]?": the "/" before this segment is optional. Alone in its segment,
            // the optional part can only drop this segment; with text after it, that text can
            // join the segment before ("/ab/?cd" matches "/abcd"), which is then not whole.
            $first = $pieces[0] ?? '';
            if (
                $index > 0
                && (is_string($first) ? str_starts_with($first, '?') : ($first['pre'] === '' && $first['opt']))
            ) {
                // min(): a "[*:]" later in this segment may have set the Tail here already.
                $alone = count($pieces) === 1 && (is_array($first) || $first === '?');
                $tailAt = min($tailAt ?? $index, $alone ? $index : $index - 1);
            }
            if ($tailAt !== null) {
                // Keep reading: a later segment may still send the route to the root.
                continue;
            }

            $token = $pieces[0] ?? null;
            if (count($pieces) === 1 && is_array($token) && $token['pre'] === '' && !$token['opt']) {
                $steps[] = self::paramStep($token['type']);
                if ($token['name'] !== '') {
                    $names[$index] = $token['name'];
                }
            } elseif ($isLiteral && !str_contains($segment, '?')) {
                // An escaped run never holds a "?", so this segment is plain text: take it raw.
                $steps[] = [SegmentProgram::LITERAL, $rawSegments[$index]];
            } else {
                $steps[] = [SegmentProgram::SEGMENT, '`^' . RouteRegexCompiler::compileTokens($segment) . '$`D'];
            }
        }

        // A Tail keeps the whole segments before it; its own regex captures the params.
        return $tailAt !== null
            ? new SegmentProgram(array_slice($steps, 0, $tailAt), [], true)
            : new SegmentProgram($steps, $names);
    }

    /**
     * A Tail with no steps: its route regex runs on every dispatch.
     */
    private static function rootTail(): SegmentProgram
    {
        return new SegmentProgram([], [], true);
    }

    /**
     * The step of a whole-segment param: checked by its type alone, so params of the same type
     * share one branch; "[:name]" accepts any non-empty segment. Its name goes in the program's
     * names: a Segment regex with several params carries its own group names instead.
     *
     * @return array{string, string}
     */
    private static function paramStep(string $type): array
    {
        return [SegmentProgram::SEGMENT, $type === '' ? '' : '`^' . RouteRegexCompiler::matchType($type) . '$`D'];
    }

    private static function isParamType(string $type): bool
    {
        return RouteRegexCompiler::matchType($type) !== null;
    }

    private static function isParamName(string $name): bool
    {
        return strlen($name) <= self::NAME_MAX
            && strspn($name, self::NAME_CHARS) === strlen($name)
            && !ctype_digit($name[0]);
    }

    /**
     * A literal without its escaped chars. The path holds no backslash of its own (that gives a
     * root Tail), so every backslash here was added by the escaping and escapes the next char
     * (a NUL is escaped as "\000": its "00" is left, which is no metachar).
     *
     * @throws RuntimeException
     */
    private static function withoutEscapes(string $literal): string
    {
        return preg_replace('`\\\\.`s', '', $literal)
            ?? throw new RuntimeException('Unexpected null value from preg_replace');
    }
}
