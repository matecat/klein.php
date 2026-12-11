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

These tests was run **2026-12-11 13:52:04** on PHP version: **8.4.28**

The Klein rows were measured with matecat/klein 4.0.0-dev, whose route index is `FilterRefineRouteIndex`
with prefix groups, whose `Request` builds its headers on the first `headers()` call, and whose `dispatch()`
no longer builds the route name keys. This is the best of three runs, by the sum of the Klein times. The
"Symfony (compiled)" and "FastRoute (cached)" rows read their compiled routes from a PHP file written by the
first request of each suite; in this run the files already existed, so those rows show a warm cache. Run
`tools/bench/` (see `tools/bench/README.md`) for Klein-only numbers.



### Router Initialization Performance Test 

This test measures **how quickly the router initializes** when called **1000 times**. It helps determine the overhead of 
setting up the router repeatedly. A slower result here could indicate an expensive initialization process.

`Test Suite #1:`

| Rank | Container | Time (ms) | Time (%) | Peak Memory (MB) | Peak Memory (%) |
| --- | ------------- | ------ | ------- | ------ | ------ |
| 1 | **FastRoute (cached)** | 0.016 | 100% | 0.349 | 100% |
| 2 | **FastRoute** | 0.16 | 1000% | 0.358 | 103% |
| 3 | **Symfony Router** | 0.259 | 1619% | 0.349 | 100% |
| 4 | **Symfony (compiled)** | 0.261 | 1631% | 0.349 | 100% |
| 5 | **Klein** | 1.006 | 6288% | 0.357 | 102% |
| 6 | **Laminas Router** | 3.195 | 19969% | 0.672 | 193% |
| 7 | **Nette** | 4.486 | 28038% | 0.36 | 103% |
| 8 | **Laravel** | 8.325 | 52031% | 6.113 | 1752% |


### Router Initialization and Route Registration Performance Test (Static Routes) 

This test measures **how efficiently the router initializes and registers routes**. It generates **500 static routes** with up to **6 segments** each 
and registers them as closure-based routes.
The total time reflects how fast the router can complete this process.

`Test Suite #2:`

| Rank | Container | Time (ms) | Time (%) | Peak Memory (MB) | Peak Memory (%) |
| --- | ------------- | ------ | ------- | ------ | ------ |
| 1 | **FastRoute (cached)** | 0.114 | 100% | 1.071 | 100% |
| 2 | **FastRoute** | 0.228 | 200% | 0.91 | 85% |
| 3 | **Symfony Router** | 0.261 | 229% | 1.338 | 125% |
| 4 | **Klein** | 0.329 | 289% | 1.146 | 107% |
| 5 | **Symfony (compiled)** | 0.343 | 301% | 1.209 | 113% |
| 6 | **Nette** | 0.658 | 577% | 1.715 | 160% |
| 7 | **Laminas Router** | 1.051 | 922% | 2.525 | 236% |
| 8 | **Laravel** | 1.075 | 943% | 1.381 | 129% |


### Router Dispatch Performance Test (Dynamic Routes) 

This test measures how efficiently the router initializes, registers, and dispatches routes, as a PHP request does.
It generates **500 dynamic routes** with up to **6 segments**, including **2 dynamic/wildcard segments**, and registers
them as closure-based routes. However, **only a single predefined route is
dispatched**, and this same route is used for all routers to ensure consistent results. The benchmark reflects the time 
taken for the **entire process**, including initializing the router, registering all routes, and dispatching 
**one specific route**.

`Test Suite #3:`

| Rank | Container | Time (ms) | Time (%) | Peak Memory (MB) | Peak Memory (%) |
| --- | ------------- | ------ | ------- | ------ | ------ |
| 1 | **FastRoute (cached)** | 0.142 | 100% | 0.741 | 100% |
| 2 | **Symfony (compiled)** | 0.382 | 269% | 0.865 | 117% |
| 3 | **Klein** | 0.431 | 304% | 1.111 | 150% |
| 4 | **Symfony Router** | 0.483 | 340% | 1.119 | 151% |
| 5 | **FastRoute** | 0.682 | 480% | 1.065 | 144% |
| 6 | **Nette** | 1.248 | 879% | 2.066 | 279% |
| 7 | **Laravel** | 1.86 | 1310% | 1.162 | 157% |
| 8 | **Laminas Router** | 2.235 | 1574% | 2.81 | 379% |


### Router Dispatch Performance Test (Static Routes) 

This test is similar to Test 3 but with static routes, it measures how efficiently the router initializes, registers, and dispatches routes.
It generates **500 static routes** with up to **6 segments** each and registers them as closure-based routes.
However, **only a single predefined route is
dispatched**, and this same route is used for all routers to ensure consistent results. The benchmark reflects the time 
taken for the **entire process**, including initializing the router, registering all routes, and dispatching 
**one specific route**.

`Test Suite #4:`

| Rank | Container | Time (ms) | Time (%) | Peak Memory (MB) | Peak Memory (%) |
| --- | ------------- | ------ | ------- | ------ | ------ |
| 1 | **FastRoute (cached)** | 0.125 | 100% | 1.071 | 100% |
| 2 | **FastRoute** | 0.179 | 143% | 0.91 | 85% |
| 3 | **Symfony (compiled)** | 0.372 | 298% | 1.209 | 113% |
| 4 | **Klein** | 0.387 | 310% | 1.232 | 115% |
| 5 | **Symfony Router** | 0.5 | 400% | 1.397 | 130% |
| 6 | **Nette** | 0.701 | 561% | 1.715 | 160% |
| 7 | **Laminas Router** | 1.45 | 1160% | 2.525 | 236% |
| 8 | **Laravel** | 2.042 | 1634% | 1.443 | 135% |


### Router Dispatch Performance Longest Route Test (Dynamic Routes) 

This test measures the router's "full short-lived process lifecycle". 
It generates **500 dynamic routes** with up to **6 segments**, including **2 dynamic/wildcard segments**. 
Each route is registered as a closure-based route. **Only the LONGEST route is dispatched**.

`Test Suite #5:`

| Rank | Container | Time (ms) | Time (%) | Peak Memory (MB) | Peak Memory (%) |
| --- | ------------- | ------ | ------- | ------ | ------ |
| 1 | **FastRoute (cached)** | 0.23 | 100% | 0.741 | 100% |
| 2 | **Symfony (compiled)** | 0.531 | 231% | 0.866 | 117% |
| 3 | **Klein** | 0.543 | 236% | 1.126 | 152% |
| 4 | **Symfony Router** | 1.608 | 699% | 1.537 | 207% |
| 5 | **Nette** | 1.652 | 718% | 2.087 | 282% |
| 6 | **FastRoute** | 2.134 | 928% | 1.065 | 144% |
| 7 | **Laminas Router** | 2.326 | 1011% | 2.812 | 379% |
| 8 | **Laravel** | 5.015 | 2180% | 1.516 | 205% |


### Router Dispatch Performance Last Route Test (Dynamic Routes) 

This test measures the router's "full short-lived process lifecycle". 
It generates **500 dynamic routes** with up to **6 segments**, including **2 dynamic/wildcard segments**. 
Each route is registered as a closure-based route. **Only the LAST route is dispatched**.
Dispatching the last route measure the worst-case O(n) lookup when iterating on a route list.

`Test Suite #6:`

| Rank | Container | Time (ms) | Time (%) | Peak Memory (MB) | Peak Memory (%) |
| --- | ------------- | ------ | ------- | ------ | ------ |
| 1 | **FastRoute (cached)** | 0.275 | 100% | 0.741 | 100% |
| 2 | **Symfony (compiled)** | 0.438 | 159% | 0.866 | 117% |
| 3 | **Klein** | 0.567 | 206% | 1.097 | 148% |
| 4 | **FastRoute** | 1.15 | 418% | 1.064 | 144% |
| 5 | **Symfony Router** | 1.862 | 677% | 1.989 | 269% |
| 6 | **Laminas Router** | 2.086 | 759% | 2.811 | 380% |
| 7 | **Nette** | 2.305 | 838% | 2.104 | 284% |
| 8 | **Laravel** | 4.793 | 1743% | 2.032 | 274% |


### Router Class-Based Dispatch Performance Test (Dynamic Routes) 

This test measures **how efficiently the router handles Class-based route dispatching**. It generates **500 routes** with up to **6 segments**, 
including **2 dynamic/wildcard segments**, and maps them to methods within a predefined class. Each route is registered as a Class-based route. **Only the LAST route is dispatched**.
Dispatching the last route measure the worst-case O(n) lookup when iterating on a route list.
The benchmark also reflects the router’s performance in handling Class-based route resolution.

`Test Suite #7:`

| Rank | Container | Time (ms) | Time (%) | Peak Memory (MB) | Peak Memory (%) |
| --- | ------------- | ------ | ------- | ------ | ------ |
| 1 | **FastRoute (cached)** | 0.277 | 100% | 0.859 | 100% |
| 2 | **Symfony (compiled)** | 0.488 | 176% | 1.01 | 118% |
| 3 | **Klein** | 0.807 | 291% | 1.02 | 119% |
| 4 | **FastRoute** | 0.966 | 349% | 1.182 | 138% |
| 5 | **Laminas Router** | 1.596 | 576% | 2.961 | 345% |
| 6 | **Nette** | 1.838 | 664% | 2.298 | 268% |
| 7 | **Symfony Router** | 2.06 | 744% | 2.119 | 247% |
| 8 | **Laravel** | 4.664 | 1684% | 2.117 | 247% |


### Router Large-Scale Route Handling Performance Test (Dynamic Routes) 

This test measures **how efficiently the router handles a large number of registered routes**. It generates **1,000 routes** 
with up to **6 segments**, including **2 dynamic/wildcard segments**. After initialization and registration, **each route is dispatched 
once** to validate its response. 
The benchmark reflects the average the overall performance in handling a high number of routes efficiently.

`Test Suite #8:`

| Rank | Container | Time (ms) | Time (%) | Peak Memory (MB) | Peak Memory (%) |
| --- | ------------- | ------ | ------- | ------ | ------ |
| 1 | **Symfony (compiled)** | 1.799 | 100% | 1.378 | 100% |
| 2 | **Klein** | 9.161 | 509% | 2.23 | 162% |
| 3 | **FastRoute (cached)** | 16.223 | 902% | 1.116 | 81% |
| 4 | **Symfony Router** | 51.213 | 2847% | 3.695 | 268% |
| 5 | **FastRoute** | 134.766 | 7491% | 2.12 | 154% |
| 6 | **Laravel** | 172.361 | 9581% | 4.508 | 327% |
| 7 | **Laminas Router** | 190.576 | 10593% | 5.265 | 382% |
| 8 | **Nette** | 245.056 | 13622% | 3.848 | 279% |


### Router GET and POST on the Same Paths Performance Test (Dynamic Routes) 

This test measures **how efficiently the router tells HTTP methods apart**. It generates **1,000 routes** with up to
**6 segments**, including **2 dynamic/wildcard segments**, and registers **every path twice**: a **GET** handler and a
**POST** handler that return different results (2,000 routes in total). After initialization and registration, **each path
is dispatched once as GET and once as POST**, and every response is checked against the handler of that method.
The benchmark reflects the cost of matching both the path and the HTTP method.

`Test Suite #9:`

| Rank | Container | Time (ms) | Time (%) | Peak Memory (MB) | Peak Memory (%) |
| --- | ------------- | ------ | ------- | ------ | ------ |
| 1 | **Symfony (compiled)** | 3.371 | 100% | 2.366 | 100% |
| 2 | **Klein** | 17.297 | 513% | 4.305 | 182% |
| 3 | **FastRoute (cached)** | 29.094 | 863% | 1.841 | 78% |
| 4 | **Symfony Router** | 167.761 | 4977% | 6.911 | 292% |
| 5 | **Laravel** | 317.94 | 9432% | 8.622 | 364% |
| 6 | **Laminas Router** | 377.079 | 11186% | 6.652 | 281% |
| 7 | **FastRoute** | 457.894 | 13583% | 3.777 | 160% |
| 8 | **Nette** | 526.926 | 15631% | 7.213 | 305% |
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
