# Klein.php: Routing Architecture

## Overview

**Package**: `matecat/klein` (MIT, fork of `klein/klein.php`)
**Authors**: Chris O'Hara (original), Trevor Suarez (v2 refactorer), Domenico Lupinetti (v3 refactorer & Matecat fork maintainer)
**Requires**: PHP ≥8.3, ext-ctype, ext-fileinfo
**Namespace**: `Klein\` (PSR-4 → `src/Klein/`)

The original `klein/klein.php` is abandoned. Matecat maintains its own fork with PHP 8.3+ compatibility and, crucially, a **completely rewritten routing engine**.

---

## The New Routing: Route Indexes

The original Klein (v1/v2) dispatched by **linear scan**: every request iterated through every registered route, compiling regex and testing each one. With ~365 routes in Matecat, that's expensive.

The fork splits dispatch in two. A **route index** keeps the routes that can match the URI, before any route regex runs. `Klein::filterMatchingRoutes()` then tests those candidates. Two indexes implement `IndexInterface`:

- **`FilterRefineRouteIndex`**, the default since 4.0.0. One `preg_grep()` over every route path keeps the candidates (see "Route FRP Algorithm" below). Every route whose path and method match runs, in registration order, as in the original klein.php.
- **`RadixRouteIndex`**, the v3 radix tree. It is deprecated in 4.0.0 and kept for one release: `new Klein(radixRouteIndex: new RadixRouteIndex())`. It runs only the routes of the deepest bucket that holds a path match.

### Architecture

```
src/Klein/
├── Klein.php                     ← Main router (dispatch + filterMatchingRoutes)
├── AbstractRouteFactory.php      ← Factory pattern for Route creation
├── Routes/
│   ├── Route.php                 ← Route definition (readonly props, lazy regex, hash identity)
│   ├── RouteFactory.php          ← Default factory (namespace-aware)
│   └── RouteRegexCompiler.php    ← Extracted regex compilation logic
└── Tree/
    ├── IndexInterface.php        ← Interface: findPossibleRoutes(uri), addRoute(route)
    ├── FilterRefineRouteIndex.php ← Default index: one preg_grep over every route path
    └── RadixRouteIndex.php       ← Radix tree implementation (deprecated in 4.0.0)
```

### How `RadixRouteIndex` Works (deprecated)

This section describes the deprecated index. The default index is described in "Route FRP Algorithm".

**Registration time** (`addRoute()`):

1. Extract the **longest literal prefix** from the route path before any dynamic token (`[`, `(`, `.`, `?`, `+`, `*`, `{`)
   - `/api/v3/projects/[:id]` → literal prefix = `/api/v3/projects/`
   - `*` or custom regex → goes to **catch-all bucket** (no prefix indexable)
   - Negated routes (`!/path`, `!@regex`) and a namespaced `*` also go to the catch-all bucket: they must be checked whatever bucket the dispatcher picks
2. Store route under `$radixTree[prefix][route_hash]`
3. Build **parent-prefix links** upward: `/api/v3/projects/` → `/api/v3/` → `/api/` → `/`
   - These are PHP array references (`&$this->radixTree[$prefix]`) so child routes are reachable from any ancestor prefix

**Dispatch time** (`findPossibleRoutesByPrefix(uri)`):

1. Tokenize the URI into segments: `/api/v3/projects/42` → `["", "api", "v3", "projects", "42"]`
2. Search **longest prefix first**: try `/api/v3/projects/42`, then `/api/v3/projects`, then `/api/v3`, etc., down to `/`
3. Collect routes via **DFS traversal** of the tree node (for ≤130K routes) or `array_walk_recursive` (for very large sets)
4. Yield each non-empty bucket in that order. A shorter prefix's bucket contains the routes of the longer ones (parent links).

The dispatcher walks the buckets and stops at the **first bucket that holds a route whose path matches** the URI ("path first, then method"):

- Only the routes of that bucket are dispatched, so a deeper literal prefix still wins over a shorter dynamic route.
- A bucket whose routes all fail the path match no longer hides the shorter buckets. Example: with `GET /users/new` and `GET /users/[:name]/edit`, `/users/new/edit` falls back from bucket `/users/new` to bucket `/users` and runs the edit route.
- The method is checked only after the bucket is chosen. A path match with another method answers 405 (with `Allow`), and the request is not handed to a shorter dynamic route that accepts the method.
- When no bucket holds a path match, the walk ends at `/` and only catch-all routes can still match.

`findPossibleRoutes(uri)` (from `IndexInterface`) returns the first yielded bucket without any path check; the dispatcher does not use it.

### The Dispatch Pipeline (`Klein::dispatch()` → `filterMatchingRoutes()`)

```
Request URI ─┐
             ├─ index->findPossibleRoutesByPrefix(uri) ─ FilterRefineRouteIndex: one bucket, every candidate;
             │                                           RadixRouteIndex: buckets, longest prefix first;
             │                                           keep the first one with a path match
             │
             ├─ index->getCatchAllRoute() ────────────── catch-all routes (regex/wildcard)
             │
             └─ For each candidate:
                  ├─ Static route? → direct string comparison (NO regex)
                  ├─ Dynamic route? → compile regex (lazy, cached) → preg_match
                  ├─ Method match? → matchesMethod() with HEAD/GET special handling
                  └─ Record params, mark matched
                  
             Combined: tree_candidates + catch_all_routes → iterate → dispatch callbacks
```

### Key Optimizations in v3

| Optimization | Where | Impact |
|---|---|---|
| **Route FRP filter** (default) | `FilterRefineRouteIndex` | One `preg_grep()` keeps the candidates; no route regex runs on the others |
| **Radix tree prefix index** (deprecated) | `RadixRouteIndex` | Prunes routes from O(n) to O(subtree) per request |
| **Static route fast-path** | `filterMatchingRoutes()` | Non-dynamic routes skip regex entirely, use `===` comparison |
| **Lazy regex compilation** | `Route::getCompiledRegex()` | Regex only compiled on first match attempt, then cached |
| **Hash-based route identity** | `Route::$hash` = `hrtime(true).spl_object_hash` | O(1) dedup in tree lookups (`RadixRouteIndex`) |
| **DFS vs array_walk_recursive** | `RadixRouteIndex` (deprecated) | Manual DFS for typical sizes (<130K), built-in walk for extreme sizes |
| **Readonly properties** | `Route` | PHP 8.1+ immutability, prevents accidental mutation |
| **`RouteRegexCompiler` extraction** | `RouteRegexCompiler` | Static utility class; regex logic separated from Route state |

---

## Route FRP Algorithm

`Klein\Tree\FilterRefineRouteIndex` is the default index since 4.0.0. FRP stands for Filter-and-Refine Principle. A dispatch takes three steps:

1. **Filter**: one `preg_grep()` over every route path keeps the routes whose path can match the URI.
2. **Refine**: `Klein::filterMatchingRoutes()` tests those candidates with their own regex, as before.
3. **Pick**: every route whose path and method match runs, in registration order.

The filter never drops a route whose path matches the URI. It may keep a route that does not match: the refine step drops it.

### Registration

`addRoute(Route $route)`:

- Catch-all routes are tested on every dispatch, with the same rule as `RadixRouteIndex`: the path `*`, a custom regex, a namespaced `*`, and a negated route. `getCatchAllRoute()` returns them.
- Every other route: `$route->namespace . $route->originalPath` goes into the list `$paths`, and the `Route` into the list `$filterable`. The two lists share their integer keys, in registration order.

Registration does no other work: no tree, no regex.

### Lookup

`findPossibleRoutes(string $uri)`, for a URI that starts with `/`:

1. Split the URI on `/`. The depth is the number of segments, at most 12. A URI with more than 12 segments uses the "12 and more" pattern.
2. The key is the first segments joined by `/`, plus a final `/`. Example: `/api/v2/projects/7` gives depth 4 and key `api/v2/projects/7/`.
3. If the key is longer than 1024 bytes, return every filterable route (see "Fallbacks").
4. Put the key in front of every route path: `substr_replace($paths, $key, 0, 0)`. Example subject: `api/v2/projects/7//api/v2/projects/[:id_project]`.
5. Run one `preg_grep()` with the pattern of that depth. The pattern captures the key segments as groups 1 to depth. Then it walks the route path one segment at a time: each route segment must equal the URI segment at the same position (a back-reference), or be a plain param such as `[i:id]` or `[:name]`.
6. Return the filterable routes whose keys are in the result: the candidates, in registration order.

There are 13 patterns, one per depth from 1 to 12, plus "12 and more". They are built on first use and kept in a static array. No pattern holds a URI value, so PHP's PCRE cache keeps them all. The class docblock of `FilterRefineRouteIndex` shows the full pattern for a 2-segment URI.

A URI with no leading `/` is not a real request path. One fixed pattern handles it: a route made only of plain segments needs its leading `/`, so it is dropped; every other route is kept.

`findPossibleRoutesByPrefix($uri)` yields the candidates as one bucket, or nothing when there are none. So `Klein::filterMatchingRoutes()` reads this index as it reads `RadixRouteIndex`: with one bucket, every route whose path matches is kept.

### When the filter keeps a route without comparing it

A pattern compares a route with the URI only while it can read the route one whole segment at a time. Otherwise it keeps the route, and the refine step decides. These are the rules, with a route that would be lost without each one. The routes are pinned in `FilterRefineRouteIndexTest` and in the fragile table of `DifferentialMatcherTest`.

| Rule in the pattern | Route lost without it, on the URI |
|---|---|
| `[^|]*+\|`: a `|` can split the whole route regex | `/a/x/b|c?` on `/` |
| `(?!/)`: the route has no leading `/` | `[*:r]` on `/`; `.b?` on `/` |
| `loose`, "this segment is not plain" | `/a/[*:r]` on `/a/a`; `/a(/b)?` on `/a`; `/a/[:x].[:y]?` on `/a/a`; `/a/b?` on `/a/`; `/a/[i:x]-?[i:y]?-[:z]` on `/a/7--z`; `/a/[\d{2}:y]` on `/a/42` |
| `loose`, next segment starts with `?` | `/a//?b` on `/a/b`; `/a/b/?` on `/a/b`; `/[:x]/?y` on `/x.y` |
| `loose`, next segment starts with `*` | `/a/*b?` on `/a` |
| `loose`, next segment starts with `{` | `/a/{0}b?` on `/a`; `/a/{0,1}b?` on `/a` |
| `loose`, next segment starts with an optional token | `/a/[i:x]?` on `/a`; `/a/b/[:x]?-c` on `/a/b-c`; `/a/[a/b:n]?` on `/a` |
| `token` accepts only the types `a`, `h`, `i`, `s` and the empty type | `/a/[*:r]` on `/a//`; `/a/[**:r]` on `/a//` |

The walk step is atomic. When a URI segment is the text of a token (`[:a1]`), both branches of the step reach the same `/`, and retrying the other branch could only repeat the same walk. Without the atomic group, a URI made of 12 token texts costs 2^12 backtracking steps.

The patterns mirror the route syntax of `RouteRegexCompiler`. A new token type or a new special character there must be added to the `PIECES` block of the class, or the filter may drop a route. The witnesses in `FilterRefineRouteIndexTest` and the strict differential test in `DifferentialMatcherTest` guard this: keep them in CI. Infection does not mutate the text of a pattern, so the mutation score says nothing about `PIECES`.

### Fallbacks

Both return every filterable route, so the refine step tests them all. That is the cost of an ordinary 404 with `RadixRouteIndex`, so neither adds an attack surface.

- **PCRE limit.** With `pcre.jit=0` and a low `pcre.backtrack_limit`, `preg_grep()` stops at the first subject that hits the limit and returns a partial list with no warning. The class checks `preg_last_error()`.
- **Long key.** The key is copied in front of every path, so the cost grows with the key length, not with the URI length. A URI of any length made of short segments stays cheap, because only the first 12 segments enter the key. The cap is 1024 bytes.

### Cost and limits

MateCat table, 362 routes, `tools/bench/matecat-timing.php`, median of 200 runs, us:

| | `RadixRouteIndex` | `FilterRefineRouteIndex` |
|---|---|---|
| register 362 routes | 678 to 723 | 508 to 524 |
| dispatch a URI that hits a route | 110 to 137 | 134 to 151 |
| dispatch a 404 | 458 to 530 | 126 to 148 |
| register + dispatch, any of the 5 URIs | 788 to 1253 | 634 to 675 |

`tools/bench/scale.php`, register 10000 routes and dispatch 100, median ms: random routes 1875.0 against 99.7; every route under `/[:lang]` 4581.0 against 154.8.

- The filter is linear in the number of routes: every dispatch copies and scans every path. At 10000 routes it is still far cheaper than the radix tree, because registration is cheap. In a long-lived worker that registers once and dispatches many times, a tree built once would win on dispatch alone. Klein under PHP-FPM registers on every request, which is the case measured here.
- A dispatch that hits a route is up to about 35 us slower than with `RadixRouteIndex` at MateCat size (from 3 us faster to 34 us slower per URI, in the runs above). The request total is lower, because registration is about 150 to 200 us cheaper.
- The long-key copy costs memory and time, and the URI is chosen by the client. A key near the 1024-byte cap adds about 1.25 KB per filterable route to each request: about 0.45 MB at MateCat (362 routes), about 12.5 MB and 5 ms at 10000 routes. An app with tens of thousands of routes should keep this in mind.
- MateCat: with the routes of the klein fixture, four URIs change (see `CHANGELOG.md`, "Behavior changes"). They are covered by MateCat route changes already on MateCat `develop`, so the switch changes nothing there; a MateCat branch without those route changes still shows the four changes.

---

## Route Class (v3 Redesign)

The `Route` class was heavily refactored from v2:

- **`readonly` properties**: `$namespace`, `$callback`, `$path`, `$originalPath`, `$method`, `$countMatch`, `$isNegated`, `$isCustomRegex`, `$isNegatedCustomRegex`, `$isDynamic`, `$isNamespaceCatchAll`, `$hash`
- **No match state on the route**: `Klein::dispatch()` keeps the matched routes and their params per dispatch call. `Route::setRouteMatchedAgainstUri()` and the per-URI state it stores are deprecated: that state was never reset, so it leaked from one dispatch to the next.
- **Method validation via enum**: `HttpMethod::tryFrom()` validates at construction, not dispatch
- **Construction-time path analysis**: `$isDynamic`, `$isCustomRegex`, `$isNegated` all computed once, checked cheaply at dispatch

---

## Route Syntax

| Token | Meaning | Regex |
|---|---|---|
| `[i:id]` | Integer | `[0-9]++` |
| `[a:name]` | Alphanumeric | `[0-9A-Za-z]++` |
| `[h:hex]` | Hex | `[0-9A-Fa-f]++` |
| `[s:slug]` | Slug | `[0-9A-Za-z-_]++` |
| `[:param]` | Anything to next `/` | `[^/]+?` |
| `[*]` | Catch-all (lazy) | `.+?` |
| `[**]` | Catch-all (possessive) | `.++` |
| `@regex` | Custom regex | Passed through |
| `!` | Negation | Negative match |
| `[create\|edit:action]` | Enumerated values | Inline alternation |

Two rules apply to every route:

- **`$` is the end of the URI.** Every compiled route regex carries the PCRE `D` modifier, custom `@regex` and `!@regex` routes included. `/users/[i:id]` does not match `"/users/42\n"`.
- **An absent optional param sets no key.** With `/a/[i:x]?/[i:y]` and `/a/5?x=7`, `paramsNamed()` has no `x`, so `param('x')` returns the query value `7`. A group that matched the empty string is still `''`.

---

## How Matecat Uses Klein

**Entry point**: `.htaccess` → `router.php` → `Klein::dispatch()`

**Route files** (7 files, ~365 routes total):

- `lib/Routes/view_routes.php`: 7 HTML page routes
- `lib/Routes/api_v1_routes.php`: legacy (proxied to v2/v3)
- `lib/Routes/api_v2_routes.php`: ~50 REST routes
- `lib/Routes/api_v3_routes.php`: ~60 modern routes
- `lib/Routes/app_routes.php`: ~100 user/auth routes
- `lib/Routes/gdrive_routes.php`: 5 GDrive integration routes
- `lib/Routes/oauth_routes.php`: OAuth callbacks

### Controller Hierarchy

```
IController (interface)
└── KleinController (params extraction, validator chain)
    └── AbstractStatefulKleinController (session)
        ├── BaseKleinViewController (PHPTAL views)
        └── AbstractDownloadController (file streaming)
```

### Route Registration Pattern

```php
// router.php defines route() helper wrapping $klein->respond()
route('/api/v3/teams', 'GET', ['\Controller\API\V3\TeamsProjectsController', 'getPaginated']);

// Grouping via with()
$klein->with('/api/v2/jobs/[:id_job]/[:password]', function () {
    route('', 'GET', ['Controller\API\V2\JobsController', 'show']);
    route('/comments', 'POST', ['Controller\API\V2\CommentsController', 'create']);
});
```

### Validation Middleware

Controllers override `afterConstruct()` to append validators:

```php
protected function afterConstruct(): void
{
    $this->appendValidator(new LoginValidator($this));
}
```

All validators run before the action method. Custom validators extend the `Base` class.

### Error Handling

Central error handling in `router.php`:

- `404` errors → JSON `NotFoundException` or HTML view depending on request type
- Exception mapping to HTTP status codes:
  - `ValidationError` → 400
  - `AuthenticationError` → 401
  - `AuthorizationError` → 403
  - `NotFoundException` → 404
  - `UnprocessableException` → 422
  - `PDOException` → 503
  - Default → 500

### Plugin Routes

`PluginsLoader::loadRoutes($klein)` dynamically loads `manifest.php` from each plugin, registering routes under `/plugins/{feature_code}/`.

---

## Key Classes Reference

### `Klein\Klein`: Main Router

```php
respond(method, path, callback): Route   // Register a route
with(namespace, routes): void            // Group routes under a prefix
dispatch(request?, response?, send?, capture?): void|string
onError(callback): void                  // Register error handler
onHttpError(callback): void              // Register HTTP error handler
afterDispatch(callback): void            // Register post-dispatch callback
getPathFor(route_name, params?, flatten?): string  // Reverse routing

// Convenience aliases
get(path, callback): Route
post(path, callback): Route
put(path, callback): Route
delete(path, callback): Route
patch(path, callback): Route
head(path, callback): Route
options(path, callback): Route

// Dispatch control
skipThis(): void        // Skip current route
skipNext(num): void     // Skip next N routes
skipRemaining(): void   // Stop dispatching
abort(code?): void      // Halt with HTTP error
```

### `Klein\Request`

```php
paramsGet(): DataCollection       // $_GET wrapper
paramsPost(): DataCollection      // $_POST wrapper
paramsNamed(): DataCollection     // Named route parameters
cookies(): DataCollection         // $_COOKIE wrapper
server(): ServerDataCollection    // $_SERVER wrapper
headers(): HeaderDataCollection   // Request headers
files(): DataCollection           // $_FILES wrapper
body(): string                    // Raw request body
param(key, default?): mixed       // Get any parameter
isSecure(): bool                  // HTTPS check
ip(): string                      // Client IP
uri(): string                     // Request URI
method(): string                  // HTTP method (alias: httpMethod())
pathname(): string                // URI path without query string
```

### `Klein\Response` (extends `AbstractResponse`)

```php
body(content?): string|static     // Get/set response body
code(code?): int|static           // Get/set HTTP status code
header(key, value?): static       // Set response header
cookie(name, value, ...): static  // Set cookie
redirect(url, code?): static      // HTTP redirect
json(data, ...): static           // Send JSON response
file(path, ...): static           // Send file
send(): static                    // Send the response
chunk(str?): static               // Chunked transfer
noCache(): static                 // Set no-cache headers
append(content): static           // Append to body
prepend(content): static          // Prepend to body
lock(): static                    // Lock response from further modification
unlock(): static                  // Unlock response
isLocked(): bool                  // Check lock state
```

### `Klein\ServiceProvider`

```php
flash(msg?, type?): string|void   // Flash messages
render(view, data?): void         // Render a view template
layout(layout): void              // Set layout template
escape(str): string               // HTML escape
validate(string): Validator       // Create validator for string
validateParam(param): Validator   // Create validator for request param
addValidator(name, callback): void // Register custom validator
```

### `Klein\Validator`

Chainable validation:

```php
notNull(): static
isLen(len): static
isInt(): static
isFloat(): static
isEmail(): static
isUrl(): static
isIp(): static
isAlpha(): static
isAlnum(): static
contains(str): static
isChars(chars): static
isRegex(pattern): static
// Custom validators via is<Method>()
```

### `Klein\App`

```php
register(name, callback): void   // Lazy service registration
// Magic __get/__call for registered services
```

---

## Summary

Matecat's Klein fork replaces linear route scanning with a **route index** + **static route fast-path** + **lazy regex compilation**, so only the candidate routes run their regex. Since 4.0.0 the default index is `Tree/FilterRefineRouteIndex`: registration only stores the route paths, and one `preg_grep()` per dispatch keeps the routes whose path can match the URI. Every route whose path and method match then runs, in registration order. The v3 `Tree/RadixRouteIndex`, which indexes literal path prefixes and runs only the deepest bucket with a path match, is deprecated and kept for one release.
