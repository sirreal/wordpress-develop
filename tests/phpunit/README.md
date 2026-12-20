# PHPUnit Tests

PHPUnit is the official testing framework chosen by the core team to test PHP code.

For more information, please review the relevant Core Handbook pages:
- [PHP: PHPUnit](https://make.wordpress.org/core/handbook/testing/automated-testing/phpunit/)
- [Writing PHP Tests](https://make.wordpress.org/core/handbook/testing/automated-testing/writing-phpunit-tests/)

## Run on a host that prohibits loopback listening

Set `WP_TESTS_SKIP_HTTP_LOOPBACK=1` in the PHPUnit process environment if the host prohibits listening on a local TCP port. When PHP cannot reserve a port, PHPUnit skips only the HTTP transport tests that need the local fixture server. If PHP reserves a port, the tests run normally and server startup errors still fail.

## Keep the REST API client fixture unchanged

Set `WP_TESTS_SKIP_REST_API_CLIENT_FIXTURE_WRITE=1` in the PHPUnit process environment when a PHPUnit run must leave `tests/qunit/fixtures/wp-api-generated.js` unchanged. The REST API schema test still runs its assertions.

For Docker runs with `npm run test:php`, copy `phpunit.xml.dist` to `phpunit.xml`, which Git ignores and PHPUnit loads in its place, then add this entry inside its `<php>` section. Runs that pass `-c` read the file it names instead. The Docker command does not forward this variable from your shell.

```xml
<env name="WP_TESTS_SKIP_REST_API_CLIENT_FIXTURE_WRITE" value="1" />
```

## Run the full matrix on a pull request

Add the `Full PHPUnit Matrix` label to a pull request in `WordPress/wordpress-develop` to run the same PHP and database combinations as the weekly scheduled run. The label-triggered workflow uses the same path filters as normal PHPUnit runs.

If you cannot apply labels, leave a PR comment asking a reviewer with triage access to add it. Fork PRs follow GitHub's usual workflow approval requirements.

Adding the label starts a separate run without another code push. An existing reduced-matrix run continues alongside it; its checks and results are preserved. New commits run the full matrix while the label remains. Remove and reapply it to request another run for the current revision, or remove it to return subsequent runs to the reduced matrix.

Unrelated labels skip only the label-triggered workflow's `full-matrix` job and do not replace or cancel PHPUnit checks.

Look for `PHPUnit Tests (full matrix)` in GitHub Actions and the PHPUnit checks on the PR. Each run tests the PR's merge commit and retains its own logs and results, so check the revision before relying on an older run.

## Run the opt-in fuzz tests

Install Composer dependencies and run this command from the repository root.

```sh
vendor/bin/phpunit -c tests/phpunit/fuzz.xml
```

This configuration requires no WordPress installation or database. The default and multisite configurations only discover tests under `tests/phpunit/tests/`, outside the `fuzz/` directory. Use `--group fuzz-runner` to check seed generation and replay.

To select a component, use a group or class filter instead of passing a test file to PHPUnit. The HTML and block generators produce inputs without parse errors.

- `--group html-api` checks ordered events and their depths for up to three levels of `ol` and `ul` lists. Items contain text in a `span`, `strong`, `em` or `p` element and may include a nested list. Only `</p>` and `</li>` may be omitted. Text and `title` values vary among literal UTF-8, named references and decimal and hexadecimal character references.
- `--group blocks` checks up to three levels of paired and self-closing blocks with optional JSON attributes. It checks freeform HTML around top-level blocks and the placement of child blocks among HTML fragments, including the string `0`.
- `--group hooks` registers, replaces and removes closures on a `WP_Hook` instance before running an action and then a filter. It checks callback order, argument counts, removal results and the final filtered value. The hook can be empty. Callbacks never change the hook during dispatch.
- `--group dependencies` enqueues batches of handles on `WP_Dependencies`. All handles are registered first, with no cycles or groups. The test checks the queue, pending work and processing order after each batch. The model visits queued handles in enqueue order and expands dependencies in declared order. Each required handle runs once, after its dependencies.

By default each component runs 100 cases from a shared random starting seed. The suite prints the random start to standard error before any test runs. Set `WP_FUZZ_SEED` (0 to 999999999) and `WP_FUZZ_CASES` (1 to 1000) to choose a range. Use decimal integers without leading zeros. Seeds increase by one and wrap to zero. The count limit bounds memory because PHPUnit loads all data sets before filtering.

```sh
WP_FUZZ_SEED=42 WP_FUZZ_CASES=1 vendor/bin/phpunit -c tests/phpunit/fuzz.xml --group html-api
```

Each generated PHPUnit data set names its seed. If a run stops, repeat the command with the same starting seed, count and filters and add `--debug`. The last started data set identifies the case. To replay it alone, set `WP_FUZZ_SEED` to that seed, set `WP_FUZZ_CASES=1` and filter by class. If the failure depends on earlier cases, repeat the original range in the same order.

A mismatch prints the input as a PHP string, a one-case replay command with a class filter and the PHPUnit diff. If several cases fail, start with the shortest failing input. Replay at the same revision because changing the generator can change what a seed produces. Save a confirmed regression as a focused unit test using the input itself.

### Add a component

1. Add a file ending in `Test.php` under `tests/phpunit/fuzz/`. Extend `WP_Fuzz_TestCase` and give the class a component `@group`. Load any additional dependencies in `fuzz/bootstrap.php`.
2. Implement `generate_case()` to return `array( $input, $expected )`. Build the expected result independently from the WordPress code being tested. Use `$this->pick( $choices )` with a nonempty list for each choice. The class name, seed and choice number determine the result. Bound both the depth and number of children in recursive generators.
3. Implement `evaluate( string $input )` to return the actual result. The base class compares results with `assertSame()`. Check that a deliberately incorrect expectation fails, then replay it using the printed command.
