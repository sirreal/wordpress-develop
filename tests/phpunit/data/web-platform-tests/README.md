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

## Sanitizer API

The `sanitizer_api/` directory contains test cases for `WP_HTML_Sanitizer` from
[`web-platform-tests/wpt/sanitizer-api`](https://github.com/web-platform-tests/wpt/tree/master/sanitizer-api).

The version of these files was taken from the git commit with
SHA [`ba885e561ace91f25d4517ad1f92100c692a7a12`](https://github.com/web-platform-tests/wpt/commit/ba885e561ace91f25d4517ad1f92100c692a7a12).

The directory includes the files with `Element.setHTML()` test cases in a `DIV` context:

- `sanitizer-basic-filtering.html`
- `sanitizer-in-adoption-agency.sub.dat`
- `sanitizer-in-noahs-ark.html`
- `sanitizer-javascript-url.html`
- `sanitizer-mathml-elements.html`
- `sanitizer-processing-instructions.html`
- `sanitizer-script-tokenizer.sub.dat`
- `sethtml-safety.sub.dat`
- `sethtml-tree-construction.sub.dat`

The `.html` files are test pages. The tests read the test cases from their `<script type="html5lib-testcases">` elements.

### Updating

1. Check out the latest version of the git repository mentioned above.
1. Copy each file listed above from the WPT repo's `sanitizer-api` directory into the local `sanitizer_api/` directory.
1. Check the WPT repo for new or removed sanitizer test case files and update the list above and `Tests_HtmlApi_SanitizerWebPlatformTests::FIXTURES`.
1. Update the SHA mentioned in this section with the new Web Platform Tests SHA.
