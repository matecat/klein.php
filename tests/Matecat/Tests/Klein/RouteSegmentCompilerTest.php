<?php

declare(strict_types=1);

namespace Matecat\Tests\Klein;

use Klein\Routes\RouteRegexCompiler;
use Klein\Routes\RouteSegmentCompiler;
use Klein\Routes\SegmentProgram;
use Matecat\Tests\Klein\Support\Differential\RouteCorpus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The segment compiler turns a route path into the steps of the segment tree: one step per URI
 * segment, or a Tail that runs the route's own regex. These tests check the shape of the
 * programs; equivalence with the regex matcher is proved by the differential test once the tree
 * matcher exists.
 */
final class RouteSegmentCompilerTest extends TestCase
{
    private const string INT = '`^[0-9]++$`D';
    private const string ALNUM = '`^[0-9A-Za-z]++$`D';
    private const string HEX = '`^[0-9A-Fa-f]++$`D';
    private const string SLUG = '`^[0-9A-Za-z-_]++$`D';

    private const string S = SegmentProgram::LITERAL;
    private const string R = SegmentProgram::SEGMENT;

    /**
     * Every route of RouteCorpus::featureTable() that is indexed in the tree (not a catch-all),
     * keyed by its full path (namespace + path), plus the corpus additions.
     *
     * @return array<string, array{list<array{string, string}>, array<int, string>, bool}>
     */
    private static function featurePrograms(): array
    {
        $s = self::S;
        $r = self::R;

        return [
            '/' => [[[$s, ''], [$s, '']], [], false],
            '/users' => [[[$s, ''], [$s, 'users']], [], false],
            '/users/' => [[[$s, ''], [$s, 'users'], [$s, '']], [], false],
            '/users/?' => [[[$s, ''], [$s, 'users']], [], true],
            '/users/new' => [[[$s, ''], [$s, 'users'], [$s, 'new']], [], false],
            '/users/[i:id]' => [[[$s, ''], [$s, 'users'], [$r, self::INT]], [2 => 'id'], false],
            '/users/[a:slug]' => [[[$s, ''], [$s, 'users'], [$r, self::ALNUM]], [2 => 'slug'], false],
            '/users/[h:hex]' => [[[$s, ''], [$s, 'users'], [$r, self::HEX]], [2 => 'hex'], false],
            '/users/[s:handle]' => [[[$s, ''], [$s, 'users'], [$r, self::SLUG]], [2 => 'handle'], false],
            '/users/[:name]' => [[[$s, ''], [$s, 'users'], [$r, '']], [2 => 'name'], false],
            '/users/[:name]/edit' => [
                [[$s, ''], [$s, 'users'], [$r, ''], [$s, 'edit']], [2 => 'name'], false,
            ],
            '/users/[i:id]?' => [[[$s, ''], [$s, 'users']], [], true],
            '/users/[i]' => [[[$s, ''], [$s, 'users'], [$r, self::INT]], [], false],
            '/users/[i:id]/posts/[i:post]?' => [
                [[$s, ''], [$s, 'users'], [$r, self::INT], [$s, 'posts']], [], true,
            ],
            '/files/[*:path]' => [[[$s, ''], [$s, 'files']], [], true],
            '/files/[*:path]/raw' => [[[$s, ''], [$s, 'files']], [], true],
            '/blobs/[**:path]' => [[[$s, ''], [$s, 'blobs']], [], true],
            '/feed/[:format]?' => [[[$s, ''], [$s, 'feed']], [], true],
            '/feed.[:format]' => [
                [[$s, ''], [$r, '`^feed(?:\.(?P<format>[^/]+?))$`D']], [], false,
            ],
            '/feeds.[:format]?' => [
                [[$s, ''], [$r, '`^feeds(?:\.(?P<format>[^/]+?))?$`D']], [], false,
            ],
            '/odd[/:sep]?' => [[], [], true],
            '/v[i:n]/x' => [[[$s, ''], [$r, '`^v(?:(?P<n>[0-9]++))$`D'], [$s, 'x']], [], false],
            '/y/[\d{4}:year]' => [[], [], true],
            '/translate/[:p]/[:lang]/[i:jid]-?[i:split]?-[:password]' => [
                [
                    [$s, ''],
                    [$s, 'translate'],
                    [$r, ''],
                    [$r, ''],
                    // "?-" follows a "]": a run with a "?" is not escaped, so "-" stays bare.
                    [$r, '`^(?:(?P<jid>[0-9]++))-?(?:(?P<split>[0-9]++))?-(?:(?P<password>[^/]+?))$`D'],
                ],
                [2 => 'p', 3 => 'lang'],
                false,
            ],
            '/analyze/[:name]/[i:pid]-[:password]' => [
                [
                    [$s, ''],
                    [$s, 'analyze'],
                    [$r, ''],
                    [$r, '`^(?:(?P<pid>[0-9]++))\-(?:(?P<password>[^/]+?))$`D'],
                ],
                [2 => 'name'],
                false,
            ],
            '/api/[:version]/status' => [
                [[$s, ''], [$s, 'api'], [$r, ''], [$s, 'status']], [2 => 'version'], false,
            ],
            '/api/v2/jobs' => [[[$s, ''], [$s, 'api'], [$s, 'v2'], [$s, 'jobs']], [], false],
            '/api/[*:rest]' => [[[$s, ''], [$s, 'api']], [], true],
            '/check/' => [[[$s, ''], [$s, 'check'], [$s, '']], [], false],
            '/check' => [[[$s, ''], [$s, 'check']], [], false],
            '/a/b/c/[i:id]' => [
                [[$s, ''], [$s, 'a'], [$s, 'b'], [$s, 'c'], [$r, self::INT]], [4 => 'id'], false,
            ],
            '/a/[:x]/c/d' => [
                [[$s, ''], [$s, 'a'], [$r, ''], [$s, 'c'], [$s, 'd']], [2 => 'x'], false,
            ],
            '/[:lang]/about' => [[[$s, ''], [$r, ''], [$s, 'about']], [1 => 'lang'], false],
            '/ns' => [[[$s, ''], [$s, 'ns']], [], false],
            '/ns/x' => [[[$s, ''], [$s, 'ns'], [$s, 'x']], [], false],
            '/ns/[i:id]' => [[[$s, ''], [$s, 'ns'], [$r, self::INT]], [2 => 'id'], false],
            '/ns/[:v]/item/[i:id]' => [
                [[$s, ''], [$s, 'ns'], [$r, ''], [$s, 'item'], [$r, self::INT]],
                [2 => 'v', 4 => 'id'],
                false,
            ],
            '/mid/[i:x]?/[i:y]' => [[[$s, ''], [$s, 'mid']], [], true],
            '/mid/[:a]?/end' => [[[$s, ''], [$s, 'mid']], [], true],
            '/glue/[i:x]?-y' => [[[$s, '']], [], true],
            '/ab/?cd' => [[[$s, '']], [], true],
            '/q.v/x-?' => [[], [], true],
        ];
    }

    /**
     * @return array<string, array{string, list<array{string, string}>, array<int, string>, bool}>
     */
    public static function featureProgramProvider(): array
    {
        $cases = [];
        foreach (self::featurePrograms() as $path => [$steps, $names, $isTail]) {
            $cases[$path] = [$path, $steps, $names, $isTail];
        }

        return $cases;
    }

    /**
     * Paths the tree cannot split exactly, or that must throw at their first dispatch as today,
     * become a Tail at the root: their own regex then runs on every dispatch.
     *
     * @return array<string, array{string, list<array{string, string}>, array<int, string>, bool}>
     */
    public static function rootTailProvider(): array
    {
        $cases = [
            'custom type' => '/y/[\d{4}:year]',
            'custom type "/"' => '/odd[/:sep]?',
            'backslash in a literal' => '/a\b/[i:x]',
            'dot in a run that also holds "?": any char, also "/"' => '/a.b/x-?',
            'alternation in a run that also holds "?"' => '/a|b/x-?',
            'stray closing bracket' => '/a]b/[i:x]',
            'stray opening bracket' => '/a/b[c/[i:x]',
            'unescaped dot before a token' => '/a-?.[:f]',
            '"?" at the start of the path' => '?/x/[i:y]',
            'duplicate param name' => '/a/[:x]/b/[:x]',
            'duplicate param name, one inside a segment' => '/a/[:x]/b-[:x]',
            'param name starting with a digit' => '/a/[:1x]',
            'param name with a dash' => '/a/[i:a-b]',
            // PCRE2 before 10.44 allows 32 chars; a Tail leaves the choice to the route regex.
            'param name over 32 chars' => '/a/[:' . str_repeat('n', 33) . ']',
            'root cause after a local Tail cause' => '/a/[*:x]/b|c?',
            'delimiter in a run that also holds "?"' => '/a`b?/[i:x]',
            'delimiter after a token in a run with "?"' => '/a/[i:x]-`?',
            'three "?" in a row: invalid regex' => '/a???',
            'three "?" after an optional token' => '/[i:x]???',
            'two "?" in a row' => '/a/b??',
        ];

        return array_map(static fn(string $path): array => [$path, [], [], true], $cases);
    }

    /**
     * @return array<string, array{string, list<array{string, string}>, array<int, string>, bool}>
     */
    public static function edgeProgramProvider(): array
    {
        $s = self::S;
        $r = self::R;

        return [
            'empty path' => ['', [[$s, '']], [], false],
            'no leading slash' => ['users', [[$s, 'users']], [], false],
            'double slash' => ['//x', [[$s, ''], [$s, ''], [$s, 'x']], [], false],
            'static path keeps special chars as literals' => [
                '/a.b/c+d', [[$s, ''], [$s, 'a.b'], [$s, 'c+d']], [], false,
            ],
            'escaped literal in a dynamic path' => [
                '/a.b/c-d/[i:x]', [[$s, ''], [$s, 'a.b'], [$s, 'c-d'], [$r, self::INT]], [3 => 'x'], false,
            ],
            'optional char inside a segment' => [
                '/ab-?/[i:x]', [[$s, ''], [$r, '`^ab-?$`D'], [$r, self::INT]], [2 => 'x'], false,
            ],
            // Offsets and "/" are bytes: a multibyte char never holds a "/" byte.
            'multibyte literal before a token' => [
                '/città/[i:id]', [[$s, ''], [$s, 'città'], [$r, self::INT]], [2 => 'id'], false,
            ],
            'multibyte literal glued to a token' => [
                '/è[i:n]/x', [[$s, ''], [$r, '`^è(?:(?P<n>[0-9]++))$`D'], [$s, 'x']], [], false,
            ],
            'unnamed any param' => ['/a/[:]', [[$s, ''], [$s, 'a'], [$r, '']], [], false],
            'param name of 32 chars' => [
                '/a/[:' . str_repeat('n', 32) . ']',
                [[$s, ''], [$s, 'a'], [$r, '']],
                [2 => str_repeat('n', 32)],
                false,
            ],
            // preg_quote() escapes a NUL as "\000": the literal step keeps the raw byte.
            'NUL byte in a literal of an escaped path' => [
                "/p\0q/[i:a]-x?",
                [[$s, ''], [$s, "p\0q"], [$r, '`^(?:(?P<a>[0-9]++))-x?$`D']],
                [],
                false,
            ],
            'NUL byte in a literal of a plain path' => [
                "/p\0q/[i:a]", [[$s, ''], [$s, "p\0q"], [$r, self::INT]], [2 => 'a'], false,
            ],
            'whole-segment param with a "." prefix' => [
                '/a/[:x]/.[i:y]', [[$s, ''], [$s, 'a'], [$r, ''], [$r, '`^(?:\.(?P<y>[0-9]++))$`D']], [2 => 'x'], false,
            ],
        ];
    }

    /**
     * A Tail keeps the whole segments before its first cross-segment part, and no names: its own
     * regex captures the params.
     *
     * @return array<string, array{string, list<array{string, string}>, array<int, string>, bool}>
     */
    public static function tailPlacementProvider(): array
    {
        $s = self::S;
        $r = self::R;

        return [
            'greedy param glued to a literal' => ['/files/x[*:p]', [[$s, ''], [$s, 'files']], [], true],
            'optional slash after a param' => ['/[:lang]/users/?', [[$s, ''], [$r, ''], [$s, 'users']], [], true],
            'optional token at the start' => ['/[:x]?', [[$s, '']], [], true],
            'optional token after a Segment regex' => [
                '/v[i:n]/[i:x]?', [[$s, ''], [$r, '`^v(?:(?P<n>[0-9]++))$`D']], [], true,
            ],
            // Text after the optional part can join the segment before: one segment less.
            'text after an optional slash' => ['/a/b/?cd', [[$s, ''], [$s, 'a']], [], true],
            'text after an optional token' => ['/a/b/[:x]?-c', [[$s, ''], [$s, 'a']], [], true],
            'token after an optional token' => ['/v/[i:n]?[h:c]', [[$s, '']], [], true],
            'text after an optional token in the first segment' => ['/[i:x]?[i:y]', [], [], true],
            'greedy param after an optional token' => ['/a/b/[:x]?[*:r]', [[$s, ''], [$s, 'a']], [], true],
        ];
    }

    /**
     * @param list<array{string, string}> $steps
     * @param array<int, string> $names
     *
     * @throws RuntimeException
     */
    #[DataProvider('featureProgramProvider')]
    #[DataProvider('rootTailProvider')]
    #[DataProvider('edgeProgramProvider')]
    #[DataProvider('tailPlacementProvider')]
    public function testPathCompilesToItsProgram(string $path, array $steps, array $names, bool $isTail): void
    {
        $program = RouteSegmentCompiler::compile($path);

        $this->assertSame([$steps, $names, $isTail], [$program->steps, $program->names, $program->isTail]);
    }

    /**
     * A route added to the feature table must get its expected program above.
     */
    public function testEveryTreeRouteOfTheFeatureTableHasAnExpectedProgram(): void
    {
        $expected = self::featurePrograms();
        foreach (RouteCorpus::featureTable() as [$namespace, $path]) {
            // The catch-alls stay out of the tree.
            if ($path === '*' || str_starts_with($path, '!') || str_starts_with($path, '@')) {
                continue;
            }
            $this->assertArrayHasKey($namespace . $path, $expected, "No expected program for $namespace$path");
        }
    }

    /**
     * @return array<string, array{string, list<string|array{pre: string, type: string, name: string, opt: bool}>}>
     */
    public static function tokenizeProvider(): array
    {
        return [
            'literals and tokens' => [
                '/users/[i:id]-x\.[:f]?/end',
                [
                    '/users',
                    ['pre' => '/', 'type' => 'i', 'name' => 'id', 'opt' => false],
                    '-x',
                    ['pre' => '\.', 'type' => '', 'name' => 'f', 'opt' => true],
                    '/end',
                ],
            ],
            'no token' => ['/a/b', ['/a/b']],
            'empty path' => ['', []],
            'unnamed and custom types' => [
                '/[i][\d{4}:y]',
                [
                    ['pre' => '/', 'type' => 'i', 'name' => '', 'opt' => false],
                    ['pre' => '', 'type' => '\d{4}', 'name' => 'y', 'opt' => false],
                ],
            ],
        ];
    }

    /**
     * @param list<string|array{pre: string, type: string, name: string, opt: bool}> $pieces
     *
     * @throws RuntimeException
     */
    #[DataProvider('tokenizeProvider')]
    public function testTokenizeSplitsLiteralsAndTokens(string $path, array $pieces): void
    {
        $this->assertSame($pieces, RouteRegexCompiler::tokenize($path));
    }
}
