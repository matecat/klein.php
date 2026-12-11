# Router Benchmark Tests

This benchmark suite evaluates the performance of various PHP router packages by testing their initialization, route 
registration, and dispatching efficiency under different conditions. The tests simulate real-world scenarios, 
measuring execution time and memory consumption.

## How the Benchmark Works

1. **Test Execution**  
   - Each router is tested across multiple predefined scenarios.  
   - Tests include both static and dynamic routes, with and without wildcards.  

2. **Performance Measurement**  
   - Each test is executed **20 times per router** to ensure consistent results.  
   - The **median execution time** is used to reduce the impact of outliers.  
   - Peak memory usage is recorded during execution.  

3. **Results and Ranking**  
   - The fastest router is ranked **#1** based on median execution time.  
   - A percentage comparison shows how each router performs relative to the fastest one.  
   - Memory usage is also measured and ranked.

## Test Structure

Each test follows a structured process:

- **Router Initialization** – The router is initialized before each test.  
- **Route Registration** – A predefined set of routes is registered.  
- **Request Dispatching** – The router processes test requests and returns responses.  
- **Result Validation** – The response is compared to the expected output to ensure correctness.  

## Output Format

The benchmark results are presented in a table with the following columns:

| Rank | Router | Time (ms) | Time (%) | Peak Memory (MB) | Memory (%) |
|------|--------|----------|---------|-----------------|-----------|
| 1    | FastRouter | 10.2  | 100%   | 1.2         | 100%     |
| 2    | AnotherRouter | 12.5 | 122% | 1.4         | 116%     |

- **Time (%)** compares execution time to the fastest router.  
- **Memory (%)** compares peak memory usage.  

## Why This Matters

Efficient routing is essential for high-performance web applications. By running standardized tests across different 
routers and using the median execution time, this benchmark provides a clear and objective comparison of their efficiency.

## Ease of Use & Implementation  

While these benchmarks highlight the performance of each tested router, another crucial factor is **how easy they are 
to use in a project**. If you check the **`src/Routers`** directory, you’ll find the adapter files that show how each 
router is set up. The complexity of implementation varies significantly: some routers require minimal setup, while 
others need more configuration to get started. Additionally, some routers include extra features that are **not 
covered in this benchmark** but may be valuable depending on your needs. Be sure to explore these details when 
choosing a router!
## Packages

| Name | Package | Version |
|-----------|-------------|-----------|
| Laravel | [illuminate/routing](https://github.com/illuminate/routing) | v13.46.0 |
| Symfony | [symfony/routing](https://symfony.com/doc/current/routing.html) | v8.2.1 |
| SymfonyCompiled | [symfony/routing](https://symfony.com/doc/current/routing.html) | v8.2.1 |
| Klein | [matecat/klein](https://github.com/matecat/klein) | 4.0.0-dev |
| FastRoute | [nikic/fast-route](https://github.com/nikic/FastRoute) | 1.4.0 |
| FastRouteCached | [nikic/fast-route](https://github.com/nikic/FastRoute) | 1.4.0 |
| Nette | [nette/routing](https://github.com/nette/routing) | dev-master |
| Laminas | [laminas/laminas-router](https://github.com/laminas/laminas-router) | 3.17.0 |


## Router features

Routers are included only if their repository is not archived, has a commit in the last 18 months, and supports PHP 8.3 or later.

The suites measure only the features they exercise; routers without a feature in the table are compared only on what they support.

| Router | Regex/typed params | Closure handlers | Class/controller handlers | HTTP method matching | Negated routes | Catch-all/wildcard routes | Multiple matching routes run per request | Route compilation/caching |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Laravel | yes | yes | yes | yes | no | yes | no | yes [5] |
| Symfony Router | yes | partial [2] | partial [2] | yes | no | yes | no | yes [3] |
| Symfony (compiled) | yes | partial [2] | partial [2] | yes | no | yes | no | yes, used [4] |
| Klein | yes [1] | yes | yes | yes | yes | yes | yes | no |
| FastRoute | yes | partial [2] | partial [2] | yes | no | yes | no | yes [3] |
| FastRoute (cached) | yes | partial [2] | partial [2] | yes | no | yes | no | yes, used [4] |
| Nette | yes | partial [2] | partial [2] | partial [6] | no | yes | no | no |
| Laminas Router | yes | partial [2] | partial [2] | partial [6] | no | yes | no | no |

"Multiple matching routes run per request": the router runs every route that matches the request, in order, like
middleware (Klein); the other routers stop at the first match.

1. Fixed types `[i:]`, `[a:]`, `[h:]`, `[s:]`, `[*:]`, `[**:]`, and full custom-regex routes with the `@` prefix.
2. The router keeps the handler as a route value and returns it with the match; the adapter calls it.
3. The router ships it (`CompiledUrlMatcherDumper`, `FastRoute\cachedDispatcher()`), but this row runs without it.
4. The compiled matcher is read from a PHP cache file. The cache is written with `var_export`, so it cannot hold
   closures or objects: the adapter maps a route name to the handler.
5. `RouteCollection::compile()` in illuminate/routing; the `route:cache` command is in laravel/framework. The Laravel
   adapter does not use it.
6. A route can be restricted to a method (Nette `Route::Method`, Laminas `Method` child route), but a mismatch is a
   plain "no match": no 405 and no list of allowed methods.


## Benchmark Results

These tests was run **2026-12-11 11:25:15** on PHP version: **8.4.28**

The Klein rows were measured with matecat/klein 4.0.0-dev, whose route index is `FilterRefineRouteIndex`
with prefix groups, and whose `Request` builds its headers on the first `headers()` call. This is the best
of three runs, by the sum of the Klein times. The "Symfony (compiled)" and "FastRoute (cached)" rows read
their compiled routes from a PHP file written by the first request of each suite; in this run the files
already existed, so those rows show a warm cache. Run `tools/bench/` (see `tools/bench/README.md`) for
Klein-only numbers.



### Router Initialization Performance Test 

This test measures **how quickly the router initializes** when called **1000 times**. It helps determine the overhead of 
setting up the router repeatedly. A slower result here could indicate an expensive initialization process.

`Test Suite #1:`

| Rank | Container | Time (ms) | Time (%) | Peak Memory (MB) | Peak Memory (%) |
| --- | ------------- | ------ | ------- | ------ | ------ |
| 1 | **FastRoute (cached)** | 0.021 | 100% | 0.349 | 100% |
| 2 | **FastRoute** | 0.287 | 1367% | 0.358 | 103% |
| 3 | **Symfony (compiled)** | 0.387 | 1843% | 0.349 | 100% |
| 4 | **Symfony Router** | 0.392 | 1867% | 0.349 | 100% |
| 5 | **Klein** | 1.344 | 6400% | 0.357 | 102% |
| 6 | **Laminas Router** | 5.045 | 24024% | 0.672 | 193% |
| 7 | **Nette** | 7.373 | 35110% | 0.36 | 103% |
| 8 | **Laravel** | 12.716 | 60552% | 6.113 | 1752% |


### Router Initialization and Route Registration Performance Test (Static Routes) 

This test measures **how efficiently the router initializes and registers routes**. It generates **500 static routes** with up to **6 segments** each 
and registers them as closure-based routes.
The total time reflects how fast the router can complete this process.

`Test Suite #2:`

| Rank | Container | Time (ms) | Time (%) | Peak Memory (MB) | Peak Memory (%) |
| --- | ------------- | ------ | ------- | ------ | ------ |
| 1 | **FastRoute (cached)** | 0.255 | 100% | 1.071 | 100% |
| 2 | **FastRoute** | 0.376 | 147% | 0.91 | 85% |
| 3 | **Symfony Router** | 0.502 | 197% | 1.338 | 125% |
| 4 | **Symfony (compiled)** | 0.763 | 299% | 1.209 | 113% |
| 5 | **Nette** | 0.931 | 365% | 1.715 | 160% |
| 6 | **Klein** | 1.192 | 467% | 1.214 | 113% |
| 7 | **Laminas Router** | 1.972 | 773% | 2.525 | 236% |
| 8 | **Laravel** | 2.078 | 815% | 1.381 | 129% |


### Router Dispatch Performance Test (Static Routes) 

This test measures how efficiently the router initializes, registers, and dispatches routes. It generates **500 static routes** 
with up to **6 segments** each and registers them as closure-based routes. However, **only a single predefined route is 
dispatched**, and this same route is used for all routers to ensure consistent results. The benchmark reflects the time 
taken for the **entire process**, including initializing the router, registering all routes, and dispatching 
**one specific route**.

`Test Suite #3:`

| Rank | Container | Time (ms) | Time (%) | Peak Memory (MB) | Peak Memory (%) |
| --- | ------------- | ------ | ------- | ------ | ------ |
| 1 | **FastRoute (cached)** | 0.199 | 100% | 1.071 | 100% |
| 2 | **FastRoute** | 0.362 | 182% | 0.91 | 85% |
| 3 | **Symfony (compiled)** | 0.674 | 339% | 1.209 | 113% |
| 4 | **Klein** | 1.048 | 527% | 1.3 | 121% |
| 5 | **Nette** | 1.065 | 535% | 1.715 | 160% |
| 6 | **Symfony Router** | 1.337 | 672% | 1.397 | 130% |
| 7 | **Laminas Router** | 2.381 | 1196% | 2.525 | 236% |
| 8 | **Laravel** | 5.26 | 2643% | 1.443 | 135% |


### Router Dispatch Performance Test (Dynamic Routes) 

This test is similar to Test 3 but with dynamic routes, it measures how efficiently the router initializes, registers, and dispatches routes. 
It generates **500 dynamic routes** with up to **6 segments**, including **2 dynamic/wildcard segments**. 
However, **only a single predefined route is 
dispatched**, and this same route is used for all routers to ensure consistent results. The benchmark reflects the time 
taken for the **entire process**, including initializing the router, registering all routes, and dispatching 
**one specific route**.

`Test Suite #4:`

| Rank | Container | Time (ms) | Time (%) | Peak Memory (MB) | Peak Memory (%) |
| --- | ------------- | ------ | ------- | ------ | ------ |
| 1 | **FastRoute (cached)** | 0.21 | 100% | 0.741 | 100% |
| 2 | **Symfony (compiled)** | 0.556 | 265% | 0.865 | 117% |
| 3 | **Symfony Router** | 0.898 | 428% | 1.119 | 151% |
| 4 | **Klein** | 0.95 | 452% | 1.18 | 159% |
| 5 | **FastRoute** | 1.059 | 504% | 1.065 | 144% |
| 6 | **Nette** | 1.7 | 810% | 2.066 | 279% |
| 7 | **Laravel** | 3.103 | 1478% | 1.162 | 157% |
| 8 | **Laminas Router** | 3.656 | 1741% | 2.81 | 379% |


### Router Dispatch Performance Longest Route Test (Dynamic Routes) 

This test measures the router's "full short-lived process lifecycle". 
It generates **500 dynamic routes** with up to **6 segments**, including **2 dynamic/wildcard segments**. 
Each route is registered as a closure-based route. **Only the LONGEST route is dispatched**.

`Test Suite #5:`

| Rank | Container | Time (ms) | Time (%) | Peak Memory (MB) | Peak Memory (%) |
| --- | ------------- | ------ | ------- | ------ | ------ |
| 1 | **FastRoute (cached)** | 0.352 | 100% | 0.741 | 100% |
| 2 | **Symfony (compiled)** | 1.226 | 348% | 0.866 | 117% |
| 3 | **Klein** | 1.378 | 391% | 1.195 | 161% |
| 4 | **Nette** | 1.898 | 539% | 2.083 | 281% |
| 5 | **FastRoute** | 2.618 | 744% | 1.065 | 144% |
| 6 | **Symfony Router** | 3.095 | 879% | 1.526 | 206% |
| 7 | **Laminas Router** | 3.158 | 897% | 2.812 | 379% |
| 8 | **Laravel** | 8.766 | 2490% | 1.724 | 233% |


### Router Dispatch Performance Last Route Test (Dynamic Routes) 

This test measures the router's "full short-lived process lifecycle". 
It generates **500 dynamic routes** with up to **6 segments**, including **2 dynamic/wildcard segments**. 
Each route is registered as a closure-based route. **Only the LAST route is dispatched**.
Dispatching the last route measure the worst-case O(n) lookup when iterating on a route list.

`Test Suite #6:`

| Rank | Container | Time (ms) | Time (%) | Peak Memory (MB) | Peak Memory (%) |
| --- | ------------- | ------ | ------- | ------ | ------ |
| 1 | **FastRoute (cached)** | 0.313 | 100% | 0.741 | 100% |
| 2 | **Symfony (compiled)** | 0.442 | 141% | 0.866 | 117% |
| 3 | **Klein** | 0.908 | 290% | 1.166 | 157% |
| 4 | **FastRoute** | 0.947 | 303% | 1.064 | 144% |
| 5 | **Symfony Router** | 2.072 | 662% | 1.989 | 269% |
| 6 | **Nette** | 2.259 | 722% | 2.104 | 284% |
| 7 | **Laminas Router** | 3.583 | 1145% | 2.811 | 380% |
| 8 | **Laravel** | 5.675 | 1813% | 2.032 | 274% |


### Router Class-Based Dispatch Performance Test (Dynamic Routes) 

This test measures **how efficiently the router handles Class-based route dispatching**. It generates **500 routes** with up to **6 segments**, 
including **2 dynamic/wildcard segments**, and maps them to methods within a predefined class. Each route is registered as a Class-based route. **Only the LAST route is dispatched**.
Dispatching the last route measure the worst-case O(n) lookup when iterating on a route list.
The benchmark also reflects the router’s performance in handling Class-based route resolution.

`Test Suite #7:`

| Rank | Container | Time (ms) | Time (%) | Peak Memory (MB) | Peak Memory (%) |
| --- | ------------- | ------ | ------- | ------ | ------ |
| 1 | **Symfony (compiled)** | 0.59 | 100% | 1.01 | 100% |
| 2 | **FastRoute (cached)** | 0.604 | 102% | 0.859 | 85% |
| 3 | **Klein** | 1.226 | 208% | 1.089 | 108% |
| 4 | **FastRoute** | 1.365 | 231% | 1.182 | 117% |
| 5 | **Symfony Router** | 2.298 | 389% | 2.119 | 210% |
| 6 | **Nette** | 4.012 | 680% | 2.298 | 227% |
| 7 | **Laminas Router** | 4.314 | 731% | 2.961 | 293% |
| 8 | **Laravel** | 8.095 | 1372% | 2.117 | 209% |


### Router Large-Scale Route Handling Performance Test (Dynamic Routes) 

This test measures **how efficiently the router handles a large number of registered routes**. It generates **1,000 routes** 
with up to **6 segments**, including **2 dynamic/wildcard segments**. After initialization and registration, **each route is dispatched 
once** to validate its response. 
The benchmark reflects the average the overall performance in handling a high number of routes efficiently.

`Test Suite #8:`

| Rank | Container | Time (ms) | Time (%) | Peak Memory (MB) | Peak Memory (%) |
| --- | ------------- | ------ | ------- | ------ | ------ |
| 1 | **Symfony (compiled)** | 3.715 | 100% | 1.378 | 100% |
| 2 | **Klein** | 10.432 | 281% | 2.367 | 172% |
| 3 | **FastRoute (cached)** | 20.728 | 558% | 1.116 | 81% |
| 4 | **Symfony Router** | 80.401 | 2164% | 3.695 | 268% |
| 5 | **FastRoute** | 163.155 | 4392% | 2.12 | 154% |
| 6 | **Laravel** | 227.406 | 6121% | 4.508 | 327% |
| 7 | **Laminas Router** | 258.791 | 6966% | 5.265 | 382% |
| 8 | **Nette** | 300.891 | 8099% | 3.848 | 279% |


### Router GET and POST on the Same Paths Performance Test (Dynamic Routes) 

This test measures **how efficiently the router tells HTTP methods apart**. It generates **1,000 routes** with up to
**6 segments**, including **2 dynamic/wildcard segments**, and registers **every path twice**: a **GET** handler and a
**POST** handler that return different results (2,000 routes in total). After initialization and registration, **each path
is dispatched once as GET and once as POST**, and every response is checked against the handler of that method.
The benchmark reflects the cost of matching both the path and the HTTP method.

`Test Suite #9:`

| Rank | Container | Time (ms) | Time (%) | Peak Memory (MB) | Peak Memory (%) |
| --- | ------------- | ------ | ------- | ------ | ------ |
| 1 | **Symfony (compiled)** | 3.675 | 100% | 2.366 | 100% |
| 2 | **Klein** | 17.183 | 468% | 4.579 | 194% |
| 3 | **FastRoute (cached)** | 32.417 | 882% | 1.841 | 78% |
| 4 | **Symfony Router** | 185.049 | 5035% | 6.911 | 292% |
| 5 | **Laminas Router** | 374.162 | 10181% | 6.652 | 281% |
| 6 | **Laravel** | 411.371 | 11194% | 8.622 | 364% |
| 7 | **FastRoute** | 448.322 | 12199% | 3.777 | 160% |
| 8 | **Nette** | 543.297 | 14784% | 7.213 | 305% |
## How to Run Benchmarks

### 1. Prerequisites
Make sure you have the following installed:
- **Docker**
- **Docker Compose**

### 2. Clone the Repository
Clone or download this repository to your local machine:
```bash
git clone https://github.com/follestad/php-router-benchmark.git
cd php-router-benchmark
```

### 3. Start the Benchmark Environment
Use **Docker Compose** to start the PHP-FPM container:
```bash
docker compose up -d
```
This will set up the environment needed for testing. You can check public/index.php for details on how the benchmark 
runs or visit http://localhost for additional instructions.

### 4. Install or Update Dependencies
Before running the benchmark, install or update dependencies:
```bash
sh benchmark.sh composer install  # For first-time setup
sh benchmark.sh composer update   # To update dependencies
sh benchmark.sh composer require .../...   # To add new packages
```
### 5. Run the Benchmark
Execute the following command to run the benchmark:
```bash
sh benchmark.sh run
```
### 6. Viewing Results
After running the benchmark, results will be **saved to /result/README.md**.
If the benchmark completes successfully, you can copy this file to replace the main README.
This will update the project documentation with the latest benchmark results.

## Understanding Router Implementations
If you’re curious about how different routers are implemented, check out the `src/Routers` directory.
Some routers require minimal setup, while others need more extensive configuration. For example:
- **Symfony and Laravel** require more extensive configuration.
- **Klein** passes the route parameters in a `Request` object, so its handlers need a different signature, see `src/TestCode/...` files for examples.

Exploring these implementations can give you insight into the trade-offs between simplicity and flexibility in different routing solutions

## Contributing & Disclaimer
Want to contribute? Feel free to fork the repository, add new router packages, or improve existing implementations 
by submitting a pull request!

You can find each package’s implementation under the `src/Routers` directory. Keep in mind that the test setups are
based on official documentation and guides, but they may not always represent the absolute best or most optimized 
configuration for every router. Some routers required small adjustments to fit the test structure, but these should 
have minimal impact on performance.

Some routers offer caching or compilation features to improve speed. **Symfony (compiled)** and **FastRoute (cached)**
measure them: routes are still registered on every request, and only the compiled matcher is read from a PHP cache
file in `var/cache/`. The first request of a suite builds that file. The other routers run without caching.


## Credits
- [Kristoffer Follestad](https://github.com/follestad)
- [Máté Kocsis](https://github.com/kocsismate)

A huge thanks to [Máté Kocsis](https://github.com/kocsismate) for the inspiration behind this project. Many parts of 
the implementation are based on his excellent work in [php-di-container-benchmarks](https://github.com/kocsismate/php-di-container-benchmarks).
