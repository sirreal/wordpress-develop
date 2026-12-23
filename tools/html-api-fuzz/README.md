# HTML API Fuzzer

Fuzzer for the WordPress HTML API under `src/wp-includes/html-api`. It compares
`WP_HTML_Processor` against one of three pinned, independent tree-construction
oracles using an html5lib-style textual tree, and separately checks the API
invariants described below:

- source-built Lexbor at the commit in `oracles/lexbor/COMMIT`;
- source-built html5ever 0.39.0 with a locked crate graph and Rust 1.88.0;
- Chrome for Testing 150.0.7871.114, driven directly through CDP with no
  Playwright or npm dependency.

`lexbor-source` is the default oracle.

## Requirements

- PHP 8.4+ with SQLite3 and the extensions required by WordPress trunk.
- Run from the repository root.
- Lexbor build: `git`, `cmake`, and a C compiler.
- html5ever build: `curl`; the setup script installs its pinned Rust toolchain
  in the ignored repository cache.
- Chrome oracle: Node 20+ and `curl`/`unzip`. The pinned browser is installed
  under the oracle directory's ignored cache.

## Common Commands

Build/install all three pinned oracles:

```sh
tools/html-api-fuzz/setup-oracles.sh
```

Run one generated seed with the default pinned Lexbor oracle:

```sh
php tools/html-api-fuzz/worker.php --seed 1 --output-dir artifacts/html-api-fuzz/seed-1
```

Run one generated seed with a specific terminal payload policy:

```sh
php tools/html-api-fuzz/worker.php --seed 1 --payload-policy valid-utf8 --output-dir artifacts/html-api-fuzz/seed-1
```

Run a batch in worker subprocesses (seeds are batched into shared worker
processes, 25 per process by default; see `--batch-size`):

```sh
php tools/html-api-fuzz/runner.php --max-seeds 100 --duration-seconds 60
```

Run a structural UTF-8-biased batch with a post-generation byte cap:

```sh
php tools/html-api-fuzz/runner.php --max-seeds 100 --payload-policy valid-utf8 --max-input-bytes 4096
```

Build and run against the source-built Lexbor oracle:

```sh
tools/html-api-fuzz/oracles/lexbor/build.sh
php tools/html-api-fuzz/worker.php --seed 1 --dom-oracle lexbor-source --output-dir artifacts/html-api-fuzz/seed-1-lexbor
php tools/html-api-fuzz/runner.php --max-seeds 100 --dom-oracle lexbor-source --duration-seconds 60
```

Use `--lexbor-oracle-bin PATH` or `HTML_API_FUZZ_LEXBOR_ORACLE` when the
oracle binary is not at
`tools/html-api-fuzz/oracles/lexbor/build/lexbor-tree-oracle`.

Build and run against html5ever:

```sh
tools/html-api-fuzz/setup-oracles.sh
php tools/html-api-fuzz/worker.php --seed 1 --dom-oracle html5ever-source --output-dir artifacts/html-api-fuzz/seed-1-html5ever
```

Install and run against direct-CDP Chrome for Testing:

```sh
tools/html-api-fuzz/oracles/chrome/install.sh
php tools/html-api-fuzz/worker.php --seed 1 --dom-oracle chrome-cdp --oracle-timeout-ms 15000 --output-dir artifacts/html-api-fuzz/seed-1-chrome
```

The Chrome runner starts one daemon per lane and shares it across isolated
worker batches through a local Unix socket. Full documents use base64 data
URLs with author scripts disabled and external network schemes blocked;
fragments use contextual `Range.createContextualFragment()` parsing. Use
`--chrome-executable PATH`, `--chrome-oracle-script PATH`, and `--node-bin
PATH` only for explicit compatible paths; the Chrome executable must still
report the tracked pinned version. See `oracles/chrome/README.md`.

Run the bounded shared-seed preflight against all three oracles (100 seeds by
default):

```sh
tools/html-api-fuzz/preflight.sh
# or: MAX_SEEDS=250 ./run.sh
```

The verifier requires an exact finite row count with no duplicate seeds, valid
and identical `(seed,input_sha1)` rows, exact recorded pins, one persistent
Chrome browser PID, and no oracle/worker infrastructure failures across the
three result stores.

Give some lanes html5ever, which reports bugs that Lexbor shares with
WordPress. Inputs with processing instructions count as `oracle-unsupported`
there, because html5ever 0.39.0 predates them:

```sh
php tools/html-api-fuzz/launcher.php --lanes 8 --html5ever-lanes 2 --max-input-bytes 4096
```

Run indefinitely:

```sh
php tools/html-api-fuzz/runner.php --duration-seconds 0 --max-seeds 0
```

Run parallel lanes and triage failures after completion:

```sh
php tools/html-api-fuzz/launcher.php --lanes 4 --max-seeds 1000 --watcher
```

`launcher-state.json` records lane completion separately from the requested
workflow. `campaignFinished`/`campaignOk` describe the lane processes;
`finished` means the launcher has reached a terminal state, while
`workflowCompleted` is true only when every lane and a requested watcher
succeeded. Watcher intent and its final exit code, timeout, duration, and log
path are durable in `watcherResult` and in lifecycle events. A requested
watcher timeout or nonzero exit makes launcher output report `ok: false` and
the launcher exits nonzero, while the completed campaign evidence remains
available for later triage.

For continuous fuzzing, run the launcher with `--duration-seconds 0 --max-seeds 0`
and run `watcher.php` in a second shell against the same output directory.

Stop an indefinite run gracefully (each lane finishes its current batch, the
watcher performs a final scan, and the codex orchestrator drains its running
jobs):

```sh
php tools/html-api-fuzz/stop.php --run-dir artifacts/html-api-fuzz/run-...
```

Without `--run-dir` the most recently active *unfinished* run under
`artifacts/html-api-fuzz` is targeted. Finished and stale runs are not
preferred; if nothing live is found, the most recent stopped-looking run is
targeted with a warning. The script creates the stop file advertised by the
run state and also `RUN_DIR/STOP` when a run directory is known, so watchers
and orchestrators see the stop request. For a standalone runner with custom
`--stop-file PATH`, both files are written. Relative custom stop files are
resolved with the runner cwd recorded in new runner state; for older state,
pass only `--stop-file PATH` to write a known stop file directly if needed.
With `--run-dir --stop-file PATH`, the explicit path is added to the run-state
and `RUN_DIR/STOP` targets. `touch` works just as well. The launcher and runner refuse to start while a stop file already
exists — remove `STOP` (or the custom stop file) before reusing a run
directory. (A stop requested in the sub-second window between the launcher's
startup check and a lane's own makes that lane refuse rather than stop
gracefully; the run still ends.)
If state cannot be read or old state lacks enough context to locate a relative
custom stop file, the tool still writes `RUN_DIR/STOP` but exits `2` with
`ok: false` and warnings because a standalone custom stop file may be unknown.

The watcher exits after a final scan once every runner under the run
directory reports a stop reason. A runner whose state has gone silent is
presumed dead after `--stop-stale-seconds` (default 120); per lane that
threshold is floored at twice the lane's advertised batch budget
(`timeout-ms × batch-size`), so long batches are not mistaken for crashes.
The stop tool uses the same default stale threshold when auto-selecting the
latest unfinished run.

Replay a failure from a retained seed directory, or from the lane's SQLite
store when the seed directory was pruned (see "Artifact Retention"):

```sh
php tools/html-api-fuzz/replay.php --replay artifacts/html-api-fuzz/run-.../seed-.../primary/replay.json
php tools/html-api-fuzz/replay.php --store artifacts/html-api-fuzz/run-.../lane-00/results.sqlite --seed 12345
```

Minimize a failure while preserving the same signature:

```sh
php tools/html-api-fuzz/minimize.php --replay artifacts/html-api-fuzz/run-.../seed-.../primary/replay.json
```

By default (`--probe-mode auto`) the minimizer evaluates candidates in worker
subprocesses so `--timeout-ms` can kill pathological candidates and each probe
starts with fresh PHP state. Use `--probe-mode in-process` for faster
exact-signature minimization when that isolation is not needed; in-process
probes write only the final minimized artifacts unless
`--keep-candidate-artifacts` is also passed. Use `--probe-mode process` to
force subprocess probes explicitly.

Watch an existing run directory and minimize new distinct signatures:

```sh
php tools/html-api-fuzz/watcher.php --run-dir artifacts/html-api-fuzz/run-... --once
```

Configured ceilings are reported as `failureClass: "resource-limit"` and remain
in the watcher/minimizer triage path. This bucket includes tag/tree token
ceilings (`tag-token-limit-exceeded`, `mutation-token-limit-exceeded`,
`wordpress-token-limit-exceeded`) and oracle node ceilings
(`node-limit-exceeded`, recorded as `dom-node-limit-exceeded` in historical
signature facts). Process timeouts, PHP fatal errors, and memory failures are
separate failures and are also in scope for triage.

## Execution Model

The runner batches consecutive seeds into one worker process
(`worker.php --batch-count N`, default `--batch-size 25` on the runner) so the
WordPress bootstrap and process spawn are paid once per batch rather than once
per seed. Each seed still writes its own `seed-N/primary` artifacts. If a batch
process dies or times out mid-way, seeds left without a `result.json` are
re-run individually in isolation, so a crash on one input cannot take
neighboring seeds' results with it.

## Input Stages

Seeds are deterministically split between two input stages:

- **Generated** (default ~80%): the structural grammar described under
  “Generator Profiles”.
- **Corpus-mutated** (default ~20%, `--corpus-mutate-percent N` on
  `worker.php`/`runner.php`): a case from the web platform tests
  tree-construction corpus
  (`tests/phpunit/data/web-platform-tests/html_syntax_parsing_resources`),
  passed through 1–4 deterministic mutations. Most edit whole tokens: insert,
  duplicate, move, drop, or wrap them, close an open element, swap a tag name,
  add an attribute, or splice tokens from another case. The rest edit bytes.
  About 5% of these seeds use the case unmutated. The stage, corpus file, line, entry
  index, and operations are recorded in result metadata, and the mutated
  input itself is in the replay manifest, so replays are standalone. Inputs
  report `inputSource: "corpus-mutated"` and `profile: "corpus-mutated"`.

  The case decides the mode for about 85% of these seeds: a case without a
  `#document-fragment` section is a full document. `create_fragment()`
  supports only `<body>`, so a case for any other context runs behind the
  tags that open that context, such as `<table><tbody><tr>` for `tr`.

  A run stops at startup when the corpus has no cases, unless
  `--corpus-mutate-percent 0` turns this stage off.

Both stages derive entirely from the seed, so seed N always produces the same
input for the same fuzzer version, corpus and WordPress parser.

### Input Repair

The oracle comparison needs a complete WordPress tree, so one unsupported token,
or an incomplete token at the end such as an unclosed `<title>`, excludes the
whole input from it. By default 85% of seeds from both stages are repaired:
WordPress parses the input, and the token it stops at is removed until it reaches
the end. An incomplete token loses only its `<`, which makes it text. After 12
removals, or at the first stop for 30% of the repaired seeds, the input is cut
before the token instead. The other 15% of seeds keep their input, which tests
the unsupported and incomplete paths. Markup is no longer removed once WordPress
supports it.

`--repair-percent N` on `worker.php`, `runner.php` and `launcher.php` sets the
share; `0` turns repair off. `generator.repair` in result metadata records the
strategy, the number of tokens removed, whether the input was cut, its original
length and the unsupported reasons. Replayed inputs are never repaired.

## Artifact Layout

The runner writes:

- `results.sqlite`: one row per attempted seed (table `attempts`, WAL mode).
  Passing attempts store summary columns only — every attempt is regenerable
  from its seed. Failure rows additionally store the summary, result, and
  replay JSON documents; the replay embeds the input as base64, so a pruned
  failure can be reproduced with `replay.php --store results.sqlite --seed N`.
  `signature_hash` and `family_key` are indexed columns for grouping
  failures without `json_extract`. `oracle_kind`, `oracle_version`,
  `oracle_commit`, and `oracle_binary` record which oracle generated the
  summary, including for passing rows whose JSON payloads are pruned. The
  watcher tails these stores
  incrementally by row id. (`summary.ndjson` files from older runs are still
  scanned.) Durability is `synchronous=NORMAL`: an OS crash (not a process
  crash) can lose the last moments of a run.
- `events.ndjson`: runner lifecycle events, including batch boundaries.
- `logs/batch-N.log`: output of a batch worker process, kept only when the
  batch contained a retained failure or a seed that needed an isolated
  re-run — over-cap repeats of a known signature do not accumulate batch
  logs.
- `state.json`: aggregate counters, stop reason, and compact Git metadata.
  Oracle losses are counted per class: `oracleParseErrors` (inputs the
  selected oracle rejects receive no differential coverage) and
  `oracleUnsupported` (tree shapes the oracle cannot represent).
  `oracleTolerated` remains in the state schema for compatibility with older
  runs; current trunk comparisons do not apply the old scalar tolerance.
- `seed-N/primary/input.bin`: raw generated bytes.
- `seed-N/primary/replay.json`: base64 replay manifest, including the commit
  hash, tracked-file dirty state, selected oracle, and fragment context needed
  to interpret a standalone replay.
- `seed-N/primary/result.json`: full worker result.
- `seed-N/primary/wordpress-tree.txt` and `dom-tree.txt`: rendered trees when available.

### Artifact Retention

Seed directories are working space, not the archive. After each seed is
recorded in `results.sqlite`, its `seed-N` directory is deleted unless the
attempt failed *and* the failure's signature has fewer than
`--max-keep-per-signature` (default 5, minimum 1) exemplar directories still
on disk in this lane. The cap counts directories, not rows, so restarting a
runner against the same output directory neither double-counts re-recorded
seeds nor deletes a previously retained exemplar. The first exemplar of every
new signature is always retained, so the watcher's minimization path keeps a
replay file to work from; subsequent repeats of a known signature add a
database row and nothing else. A failure whose replay document is missing
(worker killed before writing it) always keeps its directory — the files are
the only reproduction. Disk growth is therefore proportional to *new
distinct failures*, not to seeds executed.

The cap applies per lane: the launcher passes the same value to every lane,
so a signature that appears in all lanes keeps up to `N × lanes` directories
across the run. Use `--keep-all-artifacts` (runner or launcher) to keep every
seed directory for debugging.

The run-level Git metadata intentionally stays compact: full and short commit
hash, current branch when available, commit date, and a dirty flag for
tracked-file changes. The dirty flag is tri-state: `true`, `false`, or `null`
when Git is unavailable or dirty detection fails. Full `git status` or diff
output is not recorded because it is noisy, can expose local edits, and grows
indefinitely in long runs. Launcher and runner processes collect this metadata
once and pass it to workers so long runs do not invoke Git for every seed.
Replayed and minimized manifests keep current checkout metadata at the top level
and preserve discovery provenance in `sourceReplay`.

The watcher writes triage state under `.triage-watcher` by default, or under
`--state-dir` when provided. Each signature gets a stable directory containing
`failure.json`, minimizer logs, and minimized replay/result artifacts. Failed
minimizations are retried on later scans, up to `--max-minimize-retries`
(default 3) attempts per signature.

## Modes and Fragment Contexts

- `fragment-body`: parse as a contextual fragment using the selected engine's
  native mechanism: `lxb_html_parse_fragment_by_tag_id()` for Lexbor,
  `parse_fragment()` for html5ever, or `Range.createContextualFragment()` for
  Chrome. This is not a document-wrapping approximation.
- `full-document`: parse as a full HTML document.
- `auto`: weighted choice.

In fragment mode a context element is selected per seed
(`--fragment-context TAG` on `worker.php` for replays). `<body>` dominates;
the other contexts (`div`, `p`, `td`, `tr`, `table`, `caption`, `colgroup`,
`select`, `option`, `template`, `title`, `textarea`, `script`, `style`,
`svg`, `math`) receive a small probe weight. `WP_HTML_Processor::create_fragment()`
currently supports only `<body>`, so non-body contexts are recorded as
`status: "unsupported"` today; when create_fragment() gains context support
the fuzzer picks up the new coverage with no changes. The selected oracle already
parses every context correctly.

Unsupported `WP_HTML_Processor` cases are expected by default and are recorded
as successful attempts with `status: "unsupported"`. Use `--fail-unsupported`
when you want unsupported cases to become failures.

## Invariants

Each seed checks, in order, stopping at the first failing class:

1. **Tag Processor invariants** (`tag-invariant-failed`): token loop
   termination under the token ceiling; non-null token type/name/tag;
   attribute getters and `class_list()` iteration do not throw;
   `get_updated_html()` with no queued edits returns the input unchanged; a
   simple `set_attribute()` mutation is visible to a re-scan;
   **modifiable text**: a seed-chosen `set_modifiable_text()` call on a text
   node, HTML comment, processing instruction or special element (including
   its closing tag) that returns true must change only that token's text
   (`modifiable-text-token-count-changed`,
   `modifiable-text-other-token-changed`, `modifiable-text-target-changed`,
   `modifiable-text-not-read-back`); and
   **seek consistency** — a bookmark set at a seed-chosen token, after
   scanning to the end and seeking back, must reproduce the identical token
   stream (`seek-token-stream-mismatch`).
2. **Differential tree comparison** (`tree-mismatch` / `encoding-mismatch`):
   the WordPress tree must equal the selected oracle tree (see “Tree Comparison”).
3. **Breadcrumb consistency** (`breadcrumb-mismatch`): at every tag token,
   `get_breadcrumbs()` must agree with the element stack derived from token
   order and `expects_closer()`.
4. **Mutation differential** (`mutation-tree-mismatch` /
   `mutation-delta-mismatch`), only on a clean baseline: after setting
   `data-fuzz="1"` on the first tag, the mutated document must parse
   identically in WordPress and the selected oracle, and the WordPress tree must
   change by exactly the one attribute line (unless formatting-element
   reconstruction clones the attribute, or tree construction legitimately
   drops the mutated element, in which case the differential comparison alone
   applies).
5. **Normalize tree preservation** (`normalize-tree-changed`), only on a
   clean baseline: parsing `normalize()` output must produce the same tree as
   the original input, modulo the documented scalar substitutions. This is
   stricter than idempotence, which a consistently wrong serializer can pass.
6. **Normalize idempotence** (`normalize-invariant-failed`):
   `normalize()` / `serialize()` run twice must be a fixed point, with no
   PHP native errors or throwables. Full documents use
   `create_full_parser()->serialize()`; non-body fragment contexts use
   `create_fragment(<context>)->serialize()`.
7. **Edit sequences** (`edit-sequence-failed`), when everything above passes
   or the input is unsupported: four short sequences of attribute, class and
   text edits, moves, bookmarks, seeks and `get_updated_html()` calls run on
   the input with the Tag Processor, and with the HTML Processor when it
   supports the input. Every return value, every read and the re-parsed result
   must match a model built from the unedited tokens. Each sequence also runs
   with all getters called after every operation, and with
   `get_updated_html()` called after every operation. The operations depend
   only on the seed, so replay and minimization run the same ones. A direct
   input given without `--seed` skips this stage. The result
   includes the operations reduced to the ones that fail. The signature names
   the broken relation and the kinds of edit. See `lib/EditSequence.php`.

### Invariant oracle notes

- The simple `set_attribute()` mutation oracle selects the verified tag with
  `next_tag()`, the same call the mutator uses. It must: `next_tag()` skips a
  `</br>` in the source while `next_token()` reports the BR synthesized from
  it as a start tag, so a verifier scanning with `next_token()` checked the
  wrong tag and reported `mutation-attribute-missing` for every input that
  begins with `</br>`. `tests/mutation-verifier-smoke.php` covers it.
- The modifiable-text check skips SCRIPT and STYLE when comparing the
  re-read text, because `set_modifiable_text()` escapes their contents. Its
  replacements never start with a newline, which PRE, LISTING and TEXTAREA
  drop on re-read. `tests/modifiable-text-mutation-smoke.php` covers it.

## Generator Profiles

The generator uses a structural HTML grammar with weighted profiles. Every
profile except `text-fragment`, `deep-nesting` and `resource-stress` generates
40% of its inputs from shallower trees with fewer attributes and less text,
recorded as `generator:compact`.


- `balanced`
- `full-document` (head metadata, `noscript` in the head, tokens between the
  head and body, nested framesets with tokens after `</frameset>` and
  `</html>`, ignored RAWTEXT and RCDATA elements in framesets, quirks-mode
  doctypes, and content after `</html>`)
- `body-fragment`
- `tables` (captions, column groups, sections and rows in and out of order,
  implied rows, mismatched and stray end tags, and the tags a table accepts
  between its parts)
- `template` (some templates start with `<col>` and a RAWTEXT or RCDATA
  element, which "in column group" ignores, or with table parts, which select
  the other table insertion modes)
- `select` (option/optgroup nesting, select-ending elements such as `input`,
  `textarea` and `button`, nested selects, select-in-table)
- `foreign-content` (MathML/SVG integration points, HTML breakout tags,
  `<font>` with and without breakout attributes, `annotation-xml` encoding
  variants, CDATA sections in foreign content, case-mangled `foreignObject`,
  `mglyph` and `malignmark`, self-closing tags, `script` and `style` in foreign
  content, and names whose case the parser adjusts)
- `rawtext-rcdata` (script/style/iframe/noembed/noframes/xmp/noscript,
  title/textarea, occasional `plaintext`)
- `text-fragment` (standalone terminal payloads, biased toward exact
  0-10 byte inputs plus medium syntax-heavy text unless `stress-long` is
  selected explicitly)
- `formatting-adoption` (random formatting elements plus explicit
  adoption-agency shapes: misnested closers, block-boundary formatting,
  reconstruction across siblings, nested anchors, Noah's Ark overflow,
  repeated closers, and four-plus active-formatting reconstruction clusters
  covering same tag/no attributes, same tag/distinct attributes, same
  tag/matching attributes, mixed interleavings, and table-cell marker
  isolation/clearing)
- `attributes-entities`
- `comments-doctype-bogus`
- `deep-nesting`
- `resource-stress`
- `incomplete-malformed` (includes spec-special closers such as `</br>` and
  `</p>`, stray closers, and `<image>`)

All profiles can emit duplicate attribute names (first-wins coverage),
auto-closing chains (`li`, `dd`/`dt`, headings, `p`), and named character
references with longest-prefix-match ambiguity (`&notit;`, `&copyright;`,
`&ngE`, ...).

They can also open an element inside each kind of scope boundary and then send
tags that search for it (`scope-walk`), end tags with a solidus, whitespace or
attributes, text that starts like the end tag of a RAWTEXT or RCDATA element,
SCRIPT escape sequences, leading newlines in `pre`, `listing` and `textarea`,
and every SVG name whose case the parser adjusts. Full documents also try each
quirks-mode public identifier with a TABLE inside a P, and a FRAMESET after a
few tokens.

Terminal payloads are selected by a separate policy:

- `valid-utf8`: structural cases with ASCII, Unicode, controls, and
  entity references, including NUL byte coverage, but no raw invalid bytes.
- `mostly-valid`: default-biased structural cases with valid UTF-8 Unicode,
  controls, NUL bytes, and entity references.
- `ascii-structural`: ASCII-only terminal text and attributes for tokenizer and
  tree-construction coverage, including NUL byte coverage.
- `stress-long`: long valid UTF-8 terminal payloads for deliberate
  resource-stress runs.
- `auto`: weighted choice. Normal structural profiles favor valid UTF-8 and
  mostly-valid payloads; `resource-stress` favors `stress-long`.

Use `--payload-policy POLICY` on `worker.php`, `runner.php`, or `launcher.php`.
Use `--max-input-bytes N` to apply a post-generation byte cap before the worker
records replay metadata. The cap preserves UTF-8 byte boundaries, but it is not
grammar-aware and may cut through HTML tokens. Replay manifests and minimization
summaries preserve the original payload policy when it was recorded; old or
hand-supplied inputs leave `payloadPolicy` null unless an explicit policy label
is provided. Historical `invalid-byte-heavy` labels are accepted only as replay
metadata for direct inputs and are not selectable for generated runs.
Replayed and minimized manifests keep immediate `inputSource` metadata separate
from `originalGenerator` metadata.

## Seeded Defects

`seeded-defects.php` measures which parser defects the inputs catch. It copies
the HTML API once for each entry in `seeded-defects/defects.php`, changes one
condition in the copy, and runs the same seeds against all copies. `src/` is
never changed.

```bash
php tools/html-api-fuzz/seeded-defects.php --seeds 1200 --jobs 4 --output-dir /tmp/html-api-seeded-defects
```

The report lists the catches per 1,000 seeds and the first seed that catches
each defect. `corpus changed` counts the web platform test inputs whose result
changes, and `and complete` those the changed parser still accepts. A defect
that only makes the parser reject more input cannot be caught by comparing
trees, because rejected input is not compared.

Use new seeds after changing the generator, and add defects the change was not
written for. Otherwise the result only shows that the change fits the list.

## Tree Comparison

The tree renderer follows the html5lib test style used by
`tests/phpunit/tests/html-api/wpHtmlProcessorHtml5lib.php`:

- attributes sorted by their spec-scrubbed names (so a raw-NUL name on the
  WordPress side and its U+FFFD substitution on the oracle side sort identically),
  rendered raw
- boolean attributes rendered as `=""`
- namespace-qualified element and attribute names
- template `content` marker
- only the narrow auto-generated `html/head/body` wrapper tolerance

Trees are rendered without comparison-time scalar normalization. Current
trunk applies HTML input preprocessing at its read interfaces, so NUL is
exposed as U+FFFD and CR/CRLF as LF just as it is in the independent oracles.
A raw-byte difference is therefore reported as a finding; the older fuzz
branch's NUL/CR scalar tolerance is intentionally not carried forward.

Invalid bytes are never normalized away. If WordPress and the selected oracle
surface different byte sequences, the first-difference record includes bounded
line previews, byte lengths, line hashes, the first differing byte offset, and
hex previews, including a diff-window hex preview around the differing byte, so
the mismatch remains inspectable even when JSON display substitutes replacement
characters. Full comparison lines are kept out of `result.json` to avoid large
artifacts from stress inputs.

### Known divergence

- **CDATA at SVG/MathML integration points is a real WordPress divergence
  the fuzzer will keep reporting.** For
  `<svg><foreignObject><![CDATA[a\0b]]>` (likewise `<svg><desc>`,
  `<math><mtext>`, HTML-encoded `annotation-xml`), WordPress substitutes
  NUL with U+FFFD in CDATA text while the spec routes those characters
  through the HTML insertion mode, which drops NUL — WordPress handles
  plain text at integration points correctly; only the CDATA path diverges
  (a known `@todo` in `WP_HTML_Tag_Processor`'s CDATA handling). The shape
  is U+FFFD-versus-removed, which no tolerance covers in either direction,
  so these report as genuine `tree-mismatch` findings. This is distinct
  from older upstream parser integration-point reparenting bugs.

- **A CDATA section does not start a new text node.** The tokenizer's CDATA
  section state emits character tokens, so `<svg><g>a<![CDATA[b]]>c` holds one
  DOM text node and one tree line. `WP_HTML_Tag_Processor` reports the runs as
  `#text`, `#cdata-section`, `#text`, and the renderer merges them.
  `tests/cdata-text-merge-smoke.php` covers it.

- **Processing instructions divide the oracles.** The HTML standard's
  processing instruction states (`<?target data>`) are implemented by
  `WP_HTML_Processor` (`#processing-instruction` tokens), by the pinned Lexbor
  build, and by the pinned Chrome build; html5ever 0.39.0 still produces the
  older bogus comment, so `<?a>` renders as `<!-- ?a -->` under
  `--dom-oracle html5ever-source` and as `<?a ?>` everywhere else. Chrome
  150.0.7871.114 differs from the corpus in two further details: it
  ASCII-lowercases the target (`<?UPPERCASE>` renders `<?uppercase ?>`) and it
  rejects `_` anywhere in a target, producing a bogus comment instead
  (`<?user_name>`). `tests/processing-instruction-smoke.php` asserts all three
  behaviors against
  `tests/phpunit/data/web-platform-tests/html_syntax_parsing_resources/processing-instructions.dat`,
  so a pin move fails that test rather than flooding a campaign with tree
  mismatches.

## Minimization

`minimize.php` reduces in three phases under a shared attempt budget
(`--max-attempts`, default 600): markup-aligned segment deletion, binary
byte-chunk deletion, then per-byte deletion and canonicalization (replacements
never grow the input). Every accepted candidate re-runs the worker and must
reproduce the original signature hash (or any failure with `--any-failure`).
