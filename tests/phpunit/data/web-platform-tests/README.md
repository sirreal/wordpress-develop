# Web Platform Tests

This directory contains a third-party test suite used for testing the WordPress HTML API.

## HTML sanitizer preset

`sanitizer-default-config.json` contains the expected default configuration from
[`sanitizer-api/sanitizer-default-config.html` at `198cc91d4e5d24def16a19b8e2ec027fa5e5135d`](https://github.com/web-platform-tests/wpt/blob/198cc91d4e5d24def16a19b8e2ec027fa5e5135d/sanitizer-api/sanitizer-default-config.html).

To update this fixture, copy the second argument of `assert_config(d.get(), …)` as JSON.
Keep each top-level list entry on one line and update the commit in the link above.

## HTML parsing

The tests are maintained by the Web Platform Tests project.
The current tests can be found on GitHub at
[`web-platform-tests/wpt/html/syntax/parsing/resources`](https://github.com/web-platform-tests/wpt/tree/master/html/syntax/parsing/resources).

The version of the WPT files was taken from the git commit with
SHA [`d556bd72998c2a11556dc692a3e7c10347d1accc`](https://github.com/web-platform-tests/wpt/commit/d556bd72998c2a11556dc692a3e7c10347d1accc).

### Updating the parser fixtures

If there have been changes to the Web Platform Tests repository, this test suite can be updated. In
order to update:

1. Check out the latest version of git repository mentioned above.
1. Replace the local `html_syntax_parsing_resources/` directory with the WPT repo's `html/syntax/parsing/resources` directory.
1. Update the SHA mentioned in this README file with the new Web Platform Tests SHA.
