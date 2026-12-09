<?php

declare(strict_types=1);

namespace Matecat\Tests\Klein;

use Klein\Exceptions\RoutePathCompilationException;
use Klein\Exceptions\ValidationException;
use Klein\Request;
use Klein\Response;
use Klein\Routes\RouteRegexCompiler;
use Klein\ServiceProvider;
use Klein\Validator;
use Matecat\Tests\Klein\Mocks\MockRequestFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Throwable;

/**
 * Regression tests for the security audit items that could be fixed without changing
 * the behavior of valid input: M10, M11, M12, M13, M16, M18, L19, L20, L23, L24, L27.
 * (L25 is a README fix and has no test.)
 */
class SecurityAuditHardeningTest extends AbstractKleinTestCase
{
    // ---------------------------------------------------------------
    // M10: an invalid custom regex route fails with a compilation error
    // ---------------------------------------------------------------

    /**
     * @throws Throwable
     */
    public function testInvalidCustomRegexRouteThrowsCompilationException(): void
    {
        $this->klein_app->respond('GET', '@/foo(', function (): void {
            echo 'never';
        });
        $this->klein_app->respond('GET', '/bar', function (): void {
            echo 'bar';
        });

        // Custom regex routes are checked on every dispatch, so the error surfaces even for
        // an unrelated URI. It must be the clear compilation error, not a TypeError.
        $this->expectException(RoutePathCompilationException::class);
        $this->dispatchAndReturnOutput(MockRequestFactory::create('/bar'));
    }

    /**
     * @throws Throwable
     */
    public function testValidCustomRegexRouteStillMatches(): void
    {
        $this->klein_app->respond('GET', '@^/files/(?<name>[a-z]+)\.txt$', function (Request $request): void {
            echo 'file-' . $request->param('name');
        });

        $this->assertSame('file-abc', $this->dispatchAndReturnOutput(MockRequestFactory::create('/files/abc.txt')));
    }

    // ---------------------------------------------------------------
    // M11: a literal backslash in a static path is escaped
    // ---------------------------------------------------------------

    /**
     * @throws Throwable
     */
    public function testStaticPathWithBackslashMatchesOnlyTheLiteralBackslash(): void
    {
        $regex = RouteRegexCompiler::compileRouteRegexp('/a\b', false);

        $this->assertSame(1, preg_match($regex, '/a\b'));
        $this->assertSame(0, preg_match($regex, '/a'));
    }

    /**
     * @throws Throwable
     */
    public function testStaticPathWithoutSpecialCharsKeepsTheFastPath(): void
    {
        $this->assertSame('`^/a/b$`', RouteRegexCompiler::compileRouteRegexp('/a/b', false));
    }

    // ---------------------------------------------------------------
    // M12: CR/LF in a header value no longer drops the header
    // ---------------------------------------------------------------

    /**
     * @throws Throwable
     */
    #[RunInSeparateProcess]
    public function testHeaderValueWithCrLfIsSentWithoutTheLineBreaks(): void
    {
        // CLI headers can only be observed through Xdebug: calibrate first, skip if not recorded.
        header('X-Probe: 1');
        if (!function_exists('xdebug_get_headers') || !in_array('X-Probe: 1', xdebug_get_headers(), true)) {
            $this->markTestSkipped('Sent headers cannot be observed without Xdebug');
        }

        $response = new Response();
        $response->redirect("/next\r\nSet-Cookie: admin=1");
        $response->sendHeaders(false, true);

        $headers = xdebug_get_headers();
        $this->assertContains('Location: /nextSet-Cookie: admin=1', $headers);
        foreach ($headers as $header) {
            $this->assertStringNotContainsString("\n", $header);
            $this->assertStringStartsNotWith('Set-Cookie', $header);
        }
    }

    /**
     * @return array<string, array{string, mixed, string}>
     */
    public static function headerLineProvider(): array
    {
        return [
            'plain value is unchanged' => ['Location', '/next', 'Location: /next'],
            'int value is unchanged' => ['Content-Length', 42, 'Content-Length: 42'],
            'CR and LF are stripped' => ['Location', "/next\r\nSet-Cookie: a=1", 'Location: /nextSet-Cookie: a=1'],
            'lone LF is stripped' => ['Location', "/a\nb", 'Location: /ab'],
            'lone CR is stripped' => ['Location', "/a\rb", 'Location: /ab'],
            'NUL is stripped' => ['X-Name', "a\0b", 'X-Name: ab'],
        ];
    }

    /**
     * Runs without Xdebug, so the mutation tests cover it too.
     *
     * @throws Throwable
     */
    #[DataProvider('headerLineProvider')]
    public function testHeaderLineStripsLineBreaksAndNul(string $key, mixed $value, string $expected): void
    {
        $line = new \ReflectionMethod(Response::class, 'headerLine');

        $this->assertSame($expected, $line->invoke(new Response(), $key, $value));
    }

    // ---------------------------------------------------------------
    // M13: file() builds a safe Content-Disposition header
    // ---------------------------------------------------------------

    /**
     * @return array<string, array{string, string}>
     */
    public static function contentDispositionProvider(): array
    {
        return [
            'plain name is unchanged' => ['report-2026.pdf', 'attachment; filename="report-2026.pdf"'],
            'name with space is unchanged' => ['my report.pdf', 'attachment; filename="my report.pdf"'],
            'double quote is escaped' => ['ev"il.txt', 'attachment; filename="ev\"il.txt"'],
            'backslash is escaped' => ['a\b.txt', 'attachment; filename="a\\\\b.txt"'],
            'CR and LF are removed' => ["x\r\ny.txt", 'attachment; filename="xy.txt"'],
            'trailing LF is removed' => ["x.txt\n", 'attachment; filename="x.txt"'],
            'non-ASCII gets filename*' => [
                'résumé.pdf',
                "attachment; filename=\"r__sum__.pdf\"; filename*=UTF-8''r%C3%A9sum%C3%A9.pdf",
            ],
        ];
    }

    /**
     * @throws Throwable
     */
    #[DataProvider('contentDispositionProvider')]
    public function testFileContentDispositionIsSafe(string $filename, string $expected): void
    {
        $response = new Response();

        ob_start();
        try {
            $response->file(__FILE__, $filename);
        } finally {
            ob_end_clean();
        }

        $this->assertSame($expected, $response->headers()->get('Content-Disposition'));
    }

    // ---------------------------------------------------------------
    // M16: isSecure() treats HTTPS=off as not secure
    // ---------------------------------------------------------------

    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function isSecureProvider(): array
    {
        return [
            'missing' => [[], false],
            'empty string' => [['HTTPS' => ''], false],
            'zero string' => [['HTTPS' => '0'], false],
            'off' => [['HTTPS' => 'off'], false],
            'OFF uppercase' => [['HTTPS' => 'OFF'], false],
            'on' => [['HTTPS' => 'on'], true],
            'one string' => [['HTTPS' => '1'], true],
            'bool true' => [['HTTPS' => true], true],
        ];
    }

    /**
     * @param array<string, mixed> $server
     */
    #[DataProvider('isSecureProvider')]
    public function testIsSecure(array $server, bool $expected): void
    {
        $this->assertSame($expected, (new Request([], [], [], $server))->isSecure());
    }

    // ---------------------------------------------------------------
    // M18: a custom validator may return any type
    // ---------------------------------------------------------------

    /**
     * @return array<string, array{mixed, bool}>
     */
    public static function validatorResultProvider(): array
    {
        return [
            'non-empty string' => ['yes', true],
            'empty string' => ['', false],
            'non-empty array' => [['x'], true],
            'empty array' => [[], false],
            'object' => [new \stdClass(), true],
            'int one' => [1, true],
            'int zero' => [0, false],
        ];
    }

    /**
     * @throws Throwable
     */
    #[DataProvider('validatorResultProvider')]
    public function testCustomValidatorResultIsCastToBool(mixed $result, bool $truthy): void
    {
        Validator::addValidator('auditResult', fn(?string $str) => $result);

        $is = true;
        try {
            (new Validator('x'))->__call('isAuditResult', []);
        } catch (ValidationException) {
            $is = false;
        }

        $not = true;
        try {
            (new Validator('x'))->__call('notAuditResult', []);
        } catch (ValidationException) {
            $not = false;
        }

        $this->assertSame($truthy, $is);
        $this->assertSame(!$truthy, $not);
    }

    /**
     * Integer results keep the original bitwise XOR, so their behavior is unchanged:
     * 2 ^ true is 3, so a "not" validator returning 2 still passes.
     *
     * @throws Throwable
     */
    public function testIntegerValidatorResultKeepsTheOriginalXor(): void
    {
        Validator::addValidator('auditTwo', fn(?string $str) => 2);

        (new Validator('x'))->__call('isAuditTwo', []);
        (new Validator('x'))->__call('notAuditTwo', []);
        $this->addToAssertionCount(2);
    }

    // ---------------------------------------------------------------
    // L19: a NUL byte in the path is rejected with 400
    // ---------------------------------------------------------------

    /**
     * @return array<string, array{string}>
     */
    public static function nulPathProvider(): array
    {
        return [
            'encoded' => ['/files/x%00y'],
            'raw' => ["/files/x\0y"],
        ];
    }

    /**
     * @throws Throwable
     */
    #[DataProvider('nulPathProvider')]
    public function testNulByteInPathIsRejectedBeforeAnyRoute(string $uri): void
    {
        $this->klein_app->respond('GET', '/files/[:name]', function (Request $request): void {
            echo 'served-' . $request->param('name');
        });
        $this->registerHttpErrorEcho();

        $this->assertSame('400', $this->dispatchAndReturnOutput(MockRequestFactory::create($uri)));
    }

    /**
     * @throws Throwable
     */
    public function testPercentEncodedPathWithoutNulIsStillServed(): void
    {
        $this->klein_app->respond('GET', '/files/[:name]', function (Request $request): void {
            echo 'served-' . $request->param('name');
        });

        $this->assertSame('served-x y', $this->dispatchAndReturnOutput(MockRequestFactory::create('/files/x%20y')));
    }

    // ---------------------------------------------------------------
    // L20: the request id keeps its formats
    // ---------------------------------------------------------------

    /**
     * @throws Throwable
     */
    public function testRequestIdFormatsAreUnchangedAndIdsDiffer(): void
    {
        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/D', (string)(new Request())->id());
        $this->assertMatchesRegularExpression('/^[0-9a-f]{13}$/D', (string)(new Request())->id(false));
        $this->assertNotSame((new Request())->id(false), (new Request())->id(false));
    }

    // ---------------------------------------------------------------
    // L23: validateParam() on an array validates null, not "Array"
    // ---------------------------------------------------------------

    /**
     * @throws Throwable
     */
    public function testValidateParamOnArrayValidatesNull(): void
    {
        // An array GET param, as PHP builds it from "?tags[]=a&tags[]=b".
        $request = new Request();
        $request->paramsGet()->set('tags', ['a', 'b']);
        $service = new ServiceProvider($request, new Response());

        // Before the fix this cast the array to "Array" (warning) and isNull() failed.
        $service->validateParam('tags')->isNull();

        $this->expectException(ValidationException::class);
        $service->validateParam('tags')->notNull();
    }

    /**
     * @throws Throwable
     */
    public function testValidateParamOnScalarIsUnchanged(): void
    {
        $service = new ServiceProvider(new Request(['n' => '12345']), new Response());

        $service->validateParam('n')->isLen(5)->isInt();
        $this->addToAssertionCount(1);
    }

    // ---------------------------------------------------------------
    // L24: query() works without QUERY_STRING
    // ---------------------------------------------------------------

    public function testQueryWithoutQueryString(): void
    {
        $request = new Request([], [], [], ['REQUEST_URI' => '/list']);

        $this->assertSame('/list?page=2', $request->query('page', 2));
    }

    // ---------------------------------------------------------------
    // L27: HEAD with DISPATCH_CAPTURE_AND_RETURN returns no body
    // ---------------------------------------------------------------

    /**
     * @throws Throwable
     */
    public function testHeadCaptureAndReturnReturnsEmptyBody(): void
    {
        $this->klein_app->respond('GET', '/page', function (): void {
            echo 'BODY';
        });

        $this->assertSame('', $this->dispatchAndReturnOutput(MockRequestFactory::create('/page', 'HEAD')));
        $this->assertSame('BODY', $this->dispatchAndReturnOutput(MockRequestFactory::create('/page')));
    }
}
