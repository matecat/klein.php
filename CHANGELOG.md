# CHANGELOG

## 3.4.0

### Security

- **Route match state leaked across `dispatch()` calls (H1).** The matched flag and the captured params were stored on the `Route` object, so a second `dispatch()` on the same `Klein` instance (long-running workers, tests) skipped the method check: 404, 405 and method-based guards no longer held. The state is now kept per `dispatch()` call.
- **XSS through control characters in `ServiceProvider::markdown()` links (H2).** A URL such as `"\x01javascript:..."` passed the scheme blocklist, and browsers strip the control character before parsing the scheme. Links whose URL contains a C0 control character or DEL are now dropped.
- **Script injection through the JSON-P prefix of `Response::json()` (H3).** A `?callback=` value could inject script. The prefix must now be a JavaScript identifier path (for example `cb` or `app.handlers.cb`), otherwise `json()` throws.
- **Negated custom-regex routes (`!@...`) were not negated (H4).** The catch-all filter never rejected them, so a `!@^/admin` route ran on every URI, `/admin` included. They now apply the same negation rule as the other routes: they run only on the URIs that do not match the pattern. A namespaced `!@` pattern is compiled positive, so the negation is applied once.
- **Dangerous schemes in `ServiceProvider::markdown()` link URLs built from args (M17, partial).** With `markdown('[x](%s)', [$url])` the scheme check ran on the template, before `vsprintf()` put the arg in the URL, so `javascript:alert(1)` became a link. The links are now checked again after the substitution, and an unsafe one keeps only its text. The full M17 fix changes how args are substituted, so it comes with 4.0.0 (see "Not fixed in 3.x").


### Features

- Added `Klein\Tree\FilterRefineRouteIndex`, the route index of the Route FRP Algorithm (Filter-and-Refine Principle). One `preg_grep()` keeps the routes whose path can match the URI, then each of them is tested as before. Every route whose path matches is found, so all the matching routes run, in registration order. It is not the default yet: select it with `new Klein(radixRouteIndex: new FilterRefineRouteIndex())`. With it, a route under a shorter literal prefix also runs when a longer one matches, as in upstream klein: with `/x/schema` (GET) and `/x/[:id]` (DELETE), `DELETE /x/schema` runs the `[:id]` route instead of answering 405, and the `Allow` header of a 405 lists the methods of all these routes. A route path that does not compile throws only on the URIs the filter keeps it for. On a URI that ends in `"\n"` every route is tested, because in 3.x `$` in a route regex also matches before a final newline, as with `RadixRouteIndex`.

### Fixes

- A `*` route inside `with()` now matches the namespace root and every path below it, as in upstream klein (H5). It is indexed as a catch-all and checked with its compiled regex, so the radix lookup of the other routes is unchanged. A trailing `/` of the namespace is ignored: with `with("/api/", ...)` the `*` route runs on `/api`, `/api/` and `/api/foo`, not on `/apifoo`, and with `with("/", ...)` it runs on every path.
- `Request::userAgent()` reads the normalized `User-Agent` header, with the legacy `USER_AGENT` key as fallback, and returns `''` when it is absent instead of throwing a `TypeError` (M6).
- `with()` restores the outer namespace in a `finally` block, so an exception thrown while mounting routes no longer leaves the namespace set for the routes registered after it (M7).
- `with()` loads a route file with `require` instead of `require_once`, so one route file can be mounted under several namespaces (M8).
- A custom regex route (`@...`) is now validated when it is compiled, like the other routes. An invalid pattern such as `@/foo(` throws `RoutePathCompilationException` (M10). Before, `preg_match()` failed with a PHP warning, the route never matched and the other routes kept working.
- A literal backslash in a static path is escaped. Before, `/a\b` compiled to a word-boundary assertion and matched `/a`, never `/a\b` (M11). A static path is now escaped with `preg_quote()`, the `` ` `` regex delimiter included, and so are the literal parts of a dynamic path: a path with a `` ` `` gave an invalid regex before.
- `AbstractResponse::sendHeaders()` percent-encodes CR, LF and NUL in each header value (`%0D`, `%0A`, `%00`) and strips them from the header name. PHP refuses a header line with a line break, so a redirect URL built from user input could make the `Location` header disappear (M12). Encoding instead of stripping keeps a value such as `"/\n/evil.example"` a same-site path (`/%0A/evil.example`): stripped, it would become the protocol-relative URL `//evil.example`.
- `Response::file()` builds a safe `Content-Disposition` header: control characters are removed, `"` and `\` are escaped, and a non-ASCII name is sent in `filename*` (RFC 6266), with `_` for the non-ASCII bytes in `filename`. A plain printable ASCII name gives the same header as before (M13).
- `Request::isSecure()` returns `false` when `HTTPS` is `off` (as set by IIS); any other non-empty value still means HTTPS (M16).
- A custom validator may return a value of any type: every non-integer result is cast to `bool`. Before, the negation XOR threw a `TypeError` for a string, an array or an object, and truncated a float (`0.5` failed). Integer, boolean and `null` results behave as before (M18).
- A request whose path contains a NUL byte, raw or as `%00`, answers 400 before any route runs, so a NUL can no longer reach a named param (L19).
- `Request::id()` uses `random_bytes()` instead of `uniqid()`, which could be guessed. The formats are unchanged: 40 hex chars, or 13 with `id(false)` (L20). `id()` now declares `@throws Random\RandomException`, which `random_bytes()` throws only when the system has no secure random source; code analysed with checked exceptions must declare or catch it.
- `ServiceProvider::validateParam()` validates `null` when the param is an array (e.g. `?tags[]=a`), instead of the string `"Array"` with a warning (L23).
- `Request::query()` works when `QUERY_STRING` is not set; it threw a `TypeError` (L24).
- Two README examples used the positional forms `respond('/path', $cb)` and `respond($cb)`, which throw a `TypeError` in this fork. They now use named arguments (L25).
- A HEAD request dispatched with `DISPATCH_CAPTURE_AND_RETURN` returns an empty string and clears the response body, as it already sends no body in the other modes (L27). When the response is locked (the route or an `onError()` handler locked it) the body is kept, and the return value is still `''`.
- A HEAD request dispatched without capture now discards the output of the route when the route locked the response. Before, clearing the locked body threw first, so the output buffer opened by `dispatch()` stayed open, and PHP sent its content (the body of the GET handler) at the end of the script. The locked body is kept, as with `DISPATCH_CAPTURE_AND_RETURN`, and the after-dispatch callbacks still run.

- Fixed false 404s caused by the radix index. Dispatch used only the bucket of the longest indexed literal prefix of the URI, even when none of its routes matched the path, so a route with a deeper literal prefix could hide a valid route with a shorter one. Example: with `GET /users/new` and `GET /users/[:name]/edit`, the URI `/users/new/edit` answered 404. `Klein::filterMatchingRoutes()` now walks the buckets from the longest prefix to the shortest (`RadixRouteIndex::findPossibleRoutesByPrefix()`) and stops at the first bucket that holds a route whose **path** matches. The HTTP method is checked only after that choice: a path match with another method still answers 405 with the `Allow` header, and the request is not handed to a shorter dynamic route that accepts the method.

### Behavior changes

- URIs that answered 404 only because of the bug now reach the route with the shorter prefix: they answer 200, or 405 when that route has another method. This also holds where a catch-all route (`*`, `@...`, a negated route) already answered: the route with the shorter prefix now runs with it. A route in a shorter bucket whose path does not compile (for example a duplicate param name) is now tested on more URIs, so its `RoutePathCompilationException` shows up on more URIs.
- Plain negated routes such as `!/login` are now indexed as catch-all routes, like the negated custom-regex routes (`!@...`), so they are always checked: they fire on every URI except their own path, as in upstream klein. Before, a negated route was indexed under its literal path, so it was tested only when the radix lookup happened to pick a bucket containing it. It was skipped when another route matched in a deeper bucket, and it could itself stop the lookup and hide a valid shorter route: with `!/users/new` and `/users/[:name]/edit`, the URI `/users/new/edit` ran only the negated route. Review negated routes used as guards. Inside `with()` the negated path includes the namespace, so `!/admin` mounted on `/api` fires on every URI except `/api/admin`, outside `/api` too, as the namespaced `!@` routes already did. Before, it fired outside `/api` only on the URIs whose radix bucket held it: not on `/other/x` when another route was indexed under `/other`.
- A negated route that accepts the request method now turns a 405 into a 200 on the URIs where it fires (the request has a matching route), and `OPTIONS` then answers without the `Allow` header. A negated route restricted to other methods does not change the 405, because negated routes never add methods to `Allow`.
- `Klein` no longer calls `RadixRouteIndex::findPossibleRoutes()` during dispatch. The method is kept (it is part of `IndexInterface`) and returns the first bucket of `findPossibleRoutesByPrefix()`, but a subclass that overrides it no longer changes dispatch; override `findPossibleRoutesByPrefix()` instead.
- A 404 for a URI with a deep indexed prefix now tests the routes of the shorter buckets too, down to the root bucket. Each route is tested once: a shorter bucket also holds the routes of the longer ones, and the routes that already failed are skipped. Requests that match a route cost the same as before. Such a 404 costs more: with 4,000 routes, a 404 on `/sN/item/5` where only `/sN/item` exists went from about 27 µs to about 2.2 ms. `FilterRefineRouteIndex` stays at about 0.2 ms; an app with many routes and many 404s can try it.
- Some security and bug fixes change valid input:
  - `Response::json()` throws `InvalidArgumentException` for a JSON-P prefix that is not an identifier path, the empty string and bracket notation (`cb[0]`, `window["cb"]`) included; before, they were sent (H3).
  - A `*` route inside `with()` never ran before; it now runs on the namespace root and every path below it (H5). Review the `*` routes mounted with `with()`.
  - A route file mounted twice with `with()` now registers its routes under both namespaces; before, the second mount registered nothing (M8). A route file that declares a function or a class now ends in a "Cannot redeclare" fatal error on its second load, also when the app already required it.
  - An invalid custom regex route (`@/foo(`) makes every dispatch throw `RoutePathCompilationException`, whatever the URI, because custom regex routes are checked on every dispatch; before, it only raised a PHP warning (M10).
  - A non-ASCII or quoted `file()` name gets the new `Content-Disposition` (M13), `HTTPS=off` is no longer secure (M16), and `id()` values are no longer time-ordered (L20).
  - An arg of `markdown()` used as a link URL with a dangerous scheme gives the link text only (M17, partial).
- The other hardening fixes change malformed input. A path with a NUL byte answers 400 (before: the matching route, or 404), and no route runs, `*` routes included. HEAD with `DISPATCH_CAPTURE_AND_RETURN` returns `''` instead of the captured output.
- The dispatcher no longer sets the match state of a `Route`: after a dispatch `Route::routeMatchedAgainstUri()` returns `false` and `Route::getRegexMatchingParams()` returns `[]`, unless the caller sets the state itself (H1).

### Deprecations

- `Klein\Tree\RadixRouteIndex` is deprecated and removed in 4.0.0. It stays the default index in 3.x. In 4.0.0 the default is `FilterRefineRouteIndex`, so every route whose path and method match runs, as in upstream klein; with this index only the routes of the deepest radix bucket with a path match run, so a guard registered with a shorter literal prefix (`/admin/[*:rest]`) does not run when a deeper route (`/admin/users`) matches. Try the 4.0 dispatch now with `new Klein(radixRouteIndex: new FilterRefineRouteIndex())`; `UPGRADING.md` lists what changes.
- `Route::setRouteMatchedAgainstUri()`, `Route::routeMatchedAgainstUri()` and `Route::getRegexMatchingParams()` are deprecated. The dispatcher no longer sets or reads them, because the match state is now kept per `dispatch()` call (H1), so they return `false` and `[]` unless the caller sets the state. They are kept for backward compatibility and removed in 4.0.0.

### Not fixed in 3.x

These audit fixes change valid behavior, so they come with 4.0.0 only:

- M14: on a POST request, `X-HTTP-Method-Override` or a `_method` param from any source (cookies and named params included) still overrides the method, with any method string. Mitigation: do not rely on the request method alone for authorization.
- M15: `Request::params()` and `param()` still let a cookie override a GET or POST value of the same name. Mitigation: read `paramsGet()` or `paramsPost()` where the source matters.
- M17 (full fix): `markdown()` args are still substituted with `vsprintf()` after the Markdown conversion, so an arg can start Markdown and `%c` is not encoded; the link URL placeholder comes before the link text placeholder. The scheme check on link URLs is backported (see Security). Mitigation: do not pass request data into a link template.
- L21: two different routes with the same name do not throw.
- L22: an `onError()` handler that throws leaves the response code unchanged (no 500).
- L26: the route path `"!*"` is accepted.
- L28: response cookies have no `SameSite` attribute by default. Mitigation: send the cookie with a `Set-Cookie` header that sets it.
- L29: `Validator::isLen()` counts bytes, not characters.
- L31: `ServiceProvider::startSession()` does not return the ID of a session started outside it.

### CI/CD

- Added Infection mutation testing as a `mutation` job after the tests (PHP 8.3, Xdebug). Pull requests mutate only the changed lines and require MSI >= 80; pushes to `master` or a `release/**` branch mutate the whole `src/` and require MSI >= 84. The workflow now also runs on `release/**` branches. The report is uploaded as the `mutation-report` artifact. Run it locally with `XDEBUG_MODE=coverage ./vendor/bin/infection --threads=max`.
- Added tests that pin the observable behavior exposed by escaped mutants (dispatch, errors, request, response, `markdown()`, validator). MSI on `src/` is 87.42% on 3.4.0 (1,083 of 1,240 mutants killed).
- `phpunit.xml.dist` no longer enables Xdebug path coverage (`pathCoverage="false"`). With it, the coverage run of the `FilterRefineRouteIndex` differential tests took more than 15 minutes; it now takes under a minute. Clover, SonarCloud and Infection use line coverage only.

### Dependencies

- Raised `squizlabs/php_codesniffer` to `^4.0.4`: 4.0.1 is affected by CVE-2026-67434 (GHSA-hmqg-cxww-wqhq, OS command injection, fixed in 4.0.2).

## 3.3.1

### Fixes

- Restored the original klein.php route dispatch order: matched routes now execute in **registration order**, so a catch-all route (`respond()` with no method/path, or `'*'`) registered before concrete routes runs first again. The radix index surfaced concrete (tree) routes before catch-all routes, which inverted the classic middleware / before-hook contract (a first-registered handler no longer ran first). Fixed by sorting the matched routes by their insertion sequence (`routeRegistrationOrder`) in `Klein::filterMatchingRoutes()`; radix pruning is preserved, so the sort is `O(k log k)` over the matched routes only.
- Added regression tests covering a catch-all route registered both **before** and **after** a concrete route, and reverted two HEAD-method tests whose expected output had been altered to mask the ordering change.

## 3.3.0

### Security

- Hardened `ServiceProvider::markdown()` against XSS injection: input strings are now HTML-escaped before Markdown conversion, dangerous URL schemes (`javascript:`, `data:`, `vbscript:`) are blocked in links, and `rel="noopener noreferrer"` is added to all generated anchor tags.

### Features

- Full PHPStan level 8 compliance across the entire codebase (production and tests), including checked exception annotations (`@throws`).
- Migrated CI from Travis CI to GitHub Actions with parallel PHP 8.3/8.4 matrix, SonarCloud integration, and code coverage reporting.

### Fixes

- Removed `ext-xdebug` from `composer.json` `require-dev` to fix CI failures on PHP 8.4 (xdebug is a runtime tool, not a dependency).
- Fixed PHP 8.4 deprecation: explicit nullable type for implicitly nullable parameters.

### CI/CD

- Migrated from Travis CI to GitHub Actions.
- Updated all GitHub Actions to latest Node.js 24-compatible versions (`checkout@v6`, `cache@v5`, `upload-artifact@v7`, `download-artifact@v8`, `sonarqube-scan-action@v8`).
- Added SonarCloud analysis as a dedicated post-test job.

### Refactoring

- Added `@throws` PHPDoc annotations to all production and test methods for PHPStan checked exception compliance.
- Replaced `assertTrue($x instanceof Y)` with `assertInstanceOf()` across all test files.
- Added proper return types, parameter types, and PHPDoc type annotations to all test methods and helpers.

## 3.2.3

### Features

- Added abstract `json()` method to `AbstractResponse` class, enforcing a consistent JSON response contract across all response implementations.
- Added `declare(strict_types=1)` to all source files for improved type safety.
- Resolved all PHPStan static analysis errors across the codebase.

### Refactoring

- Refactored tests and benchmarks with updated namespaces and structural improvements.

### Documentation

- Added routing architecture technical documentation (`docs/routing-architecture.md`).
- Updated Packagist badge link in `README.md`.

## 3.2.0

### Features

- Lightning fast routing! From **100x to 1000x** faster dispatch. Big performance improvements for large route collections with radix Tree routing. [Benchmarks](BENCHMARKS.md)
- 100% Code Coverage
- Breaking changes, see [UPGRADING.md](UPGRADING.md)

## 3.1.0

### Features

- Support for PHP 8.3
- Dropped support for previous PHP versions
- Updated PHPUnit to version 12

## 3.0.0

### Features

- Support for PHP >= 8.1
- Dropped support for previous PHP versions
- Removed the "magical" way of inputting mask in DataCollections in favor of PHP 8 named arguments.
- Removed use of 404/405 "routes" (deprecated in previous versions). Use `$klein->onHttpError()` instead.
- Removed "magical" callback behavior in favor of PHP 8.3 named arguments. Now the function accepts an optional string path as the first parameter and a NOT optional callback.
- Removed "magical" markdown behavior. Now the function accepts a string and an optional array of values.
- Removed "magical" markdown behavior. Now the function accepts a string and an optional array of values.
- Removed "magical" behavior of `ServiceProvider::flash()` method. Now the function accepts a string and an optional array of values.
- Updated PHPUnit to version 10

## 2.1.2

### Features

- PHP 7 `Throwable`s will now properly be caught and sent up the exception handling chain.
- Expanded compatibility with other exception types in some method signatures

### Bug fixes

- Broad exception catch statements will now properly handle PHP 7 `Throwable` types


## 2.1.1

### Features

- Header keys are now normalized, by default, to their canonical MIME format for consistency
- Header key normalization is now customizable
- Internal callback data-structures were moved from arrays to more appropriate SplQueue and SplStack instances, providing performance and memory footprint improvements
- The PHPUnit version used for tests has been updated for HHVM compatibility
- PHP 7.0 and HHVM compatibility!

### Bug fixes

- A few internal property/attribute names have been updated for consistency
- An iteration bug effecting tests run under certain HHVM runtime versions has been fixed
- The README document has been updated to fix a few errors
- The `file()` method in the `Response` class has been updated to fix an issue found when run under PHP-FPM
- The `file()` method in the `Response` class will no longer send the `Content-Length` header when the response has been chunked, to comply with the HTTP requirements defined in RFC 2616
- References to the old https://github.com/chriso/klein.php repository URL have been updated to the new repository URL home of Klein: https://github.com/klein/klein.php
- Tests were updated to pass under an expanded number of PHP runtime versions and configurations
- A potential output buffer stack miss-handling in the dispatch process has been fixed


## 2.1.0

### Features

- New exception and helper methods to help control the dispatch flow
- New `abort()` method to allow stopping the routing process and returning a response code
- Routes are now instances of a new `Route` class, instead of just being a set of meta properties and a callback
- Routes are now stored in a `RouteCollection` class, which extends the `DataCollection` class
- New `keys()` and `clear()` methods for the `DataCollection` class
- Added the capability of reverse routing!
- Now allowing for route callbacks to change the response object by returning a new ApiResponse instance
- New "slug" type for route param matching
- New `isEmpty()` and `cloneEmpty()` methods for the `DataCollection` class
- The `$matched` route callback parameter is now an instance of a `RouteCollection`, instead of just an integer
- Route callbacks are now passed the Klein instance for easier closure/class-scope use
- Regular expression routing is now more accurate and will match more special characters in a similar way to Sinatra
- Routes are now built with a dependency injected `AbstractRouteFactory` instance, allowing the building of routes to be customized more easily
- New `options()` and `head()` alias methods for matching OPTIONS and HEAD requests respectively
- The `Response` class has been abstracted into an `AbstractResponse` and a separate `Response` class for cleaner 3rd-party extension
- New "after dispatch" callbacks can be registered for firing a series of callbacks after the dispatch loop has completed
- New `patch()` alias method for matching PATCH requests
- New HTTP error handling via exceptions and callback registration for a more direct (and less magical) API for controlling HTTP errors
- The `escape()` method in the `ServiceProvider` class now allows for the passing of entity escaping flags
- Route regular expressions are now validated and provide helpful errors upon a validation failure
- Routes can now contain an empty string path
- The composer autoloader is now compatible with the PSR-4 standard.
- Regular expression compilation performance has been improved
- 100% Code Coverage

### Bug fixes

- The README document has been updated to fix a few typos and inconsistencies
- Route params are now properly URL decoded
- 404/405 routes now properly set the appropriate status code automatically
- Silencing the locked response exceptions as the behavior is designed to be transparent/automatic
- Allow route callables to be an array suitable for `call_user_func()` callable behavior
- More proper handling for 404's that also call the 404 error handlers
- The `file()` and `json()` methods in the `Response` class no longer override system-configured time processing limits
- Now checking if the output buffer is open before attempting to close it
- The methods matched counter (`$methods_matched`) is now much more accurate, not counting methods that shouldn't have been considered matches
- Various PHPdoc inaccuracies and inconsistencies have been fixed
- Regular expressions are now quoted during compilation in a much safer manner
- The PHPdoc tags have been updated to use the more modern syntax
