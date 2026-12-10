# Klein Upgrade Guide

## 3.3.x to 3.4.0

### Deprecations

`Klein\Tree\RadixRouteIndex` is deprecated. It stays the default index in 3.x and is removed in
4.0.0, where the default is `Klein\Tree\FilterRefineRouteIndex` (Route FRP Algorithm). The default
index and the dispatch order do not change in 3.4.0.

`Route::setRouteMatchedAgainstUri()`, `Route::routeMatchedAgainstUri()` and
`Route::getRegexMatchingParams()` are deprecated. The dispatcher no longer sets them: after a
dispatch they return `false` and `[]`, unless the caller sets the state itself.

### Behavior changes

Some security and bug fixes change what valid input does. Check these before you upgrade;
`CHANGELOG.md` gives the details.

- `Response::json()` throws `InvalidArgumentException` when the JSON-P prefix is not an identifier
  path such as `cb` or `app.handlers.cb`: the empty string, `cb[0]` and `window["cb"]` included (H3).
- A `*` route inside `with()` now runs on the namespace root and every path below it; before, it
  never ran (H5).
- `with()` loads a route file with `require`: a file mounted twice registers its routes twice,
  and a file that declares a function or a class fails with "Cannot redeclare" on its second
  load, also when the app already required it (M8).
- An invalid custom regex route such as `@/foo(` makes every dispatch throw
  `RoutePathCompilationException`; before, it raised a PHP warning and never matched (M10).
- Plain negated routes such as `!/login` are checked on every URI, as catch-all routes.
- A URI that answered 404 because a route with a deeper literal prefix hid a valid route now
  reaches that route: 200, or 405 when it has another method.
- A path with a NUL byte, raw or as `%00`, answers 400 before any route runs (L19).
- HEAD with `DISPATCH_CAPTURE_AND_RETURN` returns `''` (L27).
- `Response::file()` builds a new `Content-Disposition` for a non-ASCII or quoted name (M13),
  `HTTPS=off` is no longer secure (M16), and `Request::id()` values are no longer time-ordered
  (L20).
- A `RadixRouteIndex` subclass that overrides `findPossibleRoutes()` no longer changes dispatch;
  override `findPossibleRoutesByPrefix()` instead.

Some audit fixes change valid behavior too much for a minor release and come with 4.0.0 only:
M14, M15, M17 (in part), L21, L22, L26, L28, L29 and L31. `CHANGELOG.md`, "Not fixed in 3.x",
lists them with a mitigation. In short: do not pass request data into a `markdown()` link
template, and do not trust `_method` or a cookie that has the name of a GET or POST param.

### Preparing for 4.0.0

With `FilterRefineRouteIndex` every route whose path and method match runs, in registration
order, as in upstream klein. With `RadixRouteIndex` only the routes of the deepest radix bucket
with a path match run. Try the 4.0 dispatch on 3.4.0:

```php
$klein = new Klein(radixRouteIndex: new \Klein\Tree\FilterRefineRouteIndex());
```

What an app can see:

- With `GET /users/[:name]` and `GET /users/new`, `/users/new` runs only the second route with
  `RadixRouteIndex`, and both with `FilterRefineRouteIndex`.
- A guard registered with a shorter literal prefix runs with the deeper routes: with
  `GET /api/[*:rest]` and `GET /api/v1/[:what]`, `/api/v1/jobs` runs only the second route with
  `RadixRouteIndex`, and both with `FilterRefineRouteIndex`.
- A 405 can become a 200. With `GET /user/[:key]` and `PUT /user/metadata`, `GET /user/metadata`
  answers 405 with `Allow: PUT` with `RadixRouteIndex`; with `FilterRefineRouteIndex` the first
  route runs. Where it stays a 405, `Allow` lists the methods of every route whose path matches
  (`GET, PUT`), and so does an `OPTIONS` answer.
- A static route no longer shields a param route that matches the same URI. If
  `GET /files/secret` answers 403 while `GET /files/[:name]` serves files, both run on
  `/files/secret`.

An app that relies on "the most specific route wins" must change the param route, in any
registration order:

- Make it narrower: a typed param such as `[i:id]`, or a custom regex that leaves out the static
  segment, such as `@^/users/(?!new$)(?<name>[^/]+)$`.
- Or let it step aside for the static value. `$klein` is the fifth argument of a route callback:

```php
$klein->respond('GET', '/users/[:name]', function ($request, $response, $service, $app, $klein) {
    if ($request->param('name') === 'new') {
        $klein->skipThis();
    }
    // ...
});
```

Do not use `skipRemaining()` for this. It stops only the routes registered after the current one,
and the route that calls it is not counted as a match, so a lone match answers 404.

The opt-in index previews only which routes run. The rest of 4.0.0 comes with 4.0.0: `$` in a
route regex no longer matches before a final `"\n"`, an absent optional param sets no named
param, and the fixes listed under "Not fixed in 3.x" in `CHANGELOG.md`.

## 3.1.0 to 3.2.0

### Behavior Changes

- The execution order of the route callbacks is no more guaranteed to be the same as the order in which they were registered when mixing catch all routes and routes with specified paths.
  - The `HeaderDataCollection` class now uses `ucwords()` sanitization
     Underscores are not allowed in the header field names since 
     nginx and Apache will silently drop HTTP headers with underscores 
     (which are perfectly valid, according to the HTTP standard). 
     This is done to prevent ambiguities when mapping headers to CGI variables, 
     as both dashes and underscores are mapped to underscores during that process.
  - Fields are now case-sensitive.
      
    Ex: 
```shell
    curl -H 'content-TOP: FooBar' -H 'content-type: application/json' https://localhost
    [
        'Host' => 'localhost',
        'User-Agent' => 'curl/8.5.0',
        'Accept' => '*/*',
        'content-TOP' => 'Fake',
        'content-type' => 'application/json',
    ] => 
    HeaderDataCollection::get('content-TOP') => NULL
    HeaderDataCollection::get('content-type') => NULL
    HeaderDataCollection::get('Content-Top') => 'FooBar'
    HeaderDataCollection::get('Content-Type') => 'application/json'
```

### Breaking Changes

- Renamed `Request::method` to `Request::httpMethod` to allow the Klein library to be mocked with PHPUnit >= 12
  - Because of PHPUnit decision to not allow methods named "method" to be mocked (it throws an Exception), we must introduce a big breaking change: https://github.com/sebastianbergmann/phpunit/issues/5415

## 2.1.1 to 2.1.2

### Interface Changes

- The `RoutePathCompilationException::createFromRoute()` method signature has changed to allow both `Exception` and `Throwable` types with dual support for PHP 5 and PHP 7
- The 4th parameter to the callbacks supported by `Klein#onError` will now be able to receive `Throwable` types under PHP 7


## 2.1.0 to 2.1.1

### Deprecations

- The `HeaderDataCollection::normalizeName()` method has been deprecated in favor of using new normalization options (via constant switches) and other more specific methods on the same class

### Interface Changes

- Three of the Klein internal callback attributes have changed both name and data structure. These attributes are protected, so the effect will only be felt by users that have extended and/or overwritten Klein's internal behaviors. The following changes were made:
    - `Klein#errorCallbacks` was renamed to `Klein#error_callbacks` and it's array data-structure was changed to use an `SplStack`
    - `Klein#httpErrorCallbacks` was renamed to `Klein#http_error_callbacks` and it's array data-structure was changed to use an `SplStack`
    - `Klein#afterFilterCallbacks` was renamed to `Klein#after_filter_callbacks` and it's array data-structure was changed to use an `SplQueue`
- `Validator#defaultAdded` was renamed to `Validator#default_added`


## 2.0.x to 2.1.0

### Deprecations

- Handling 404 and 405 errors with a specially registered route callback is now deprecated. It's now suggested to use Klein's new `onHttpError()` method instead.
- Autoloading the library with Composer no longer utilizes the PSR-0 spec. The composer autoloader now uses PSR-4.

### Interface Changes

- Some of the route callback params have changed. This will effect any route definitions with callbacks using the more advanced parameters.
    - The old params were (in order):
        - `Request $request`
        - `Response $response`
        - `Service $service`
        - `App $app`
        - `int $matched`
        - `array $methods_matched`
    - The new params are (in order):
        - `Request $request`
        - `Response $response`
        - `Service $service`
        - `App $app`
        - `Klein $klein`
        - `RouteCollection $matched`
        - `array $methods_matched`
- Non-match routes (routes that are wildcard and shouldn't consider as "matches") will no longer be considered as part of the "methods matched" array, since they aren't supposed to be matches in the first place
    - This may have implications for users that have created "match-all" OPTIONS method routes, as the OPTIONS method will no longer be considered a match.
    - If you'd like to conserve the old match behavior, you can simply mark the route as one that should be counted as a match with `$route->setCountMatch(true)`
