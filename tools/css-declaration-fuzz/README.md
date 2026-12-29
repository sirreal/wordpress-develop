# CSS declaration-list fuzzer

This is personal development tooling for the proposed CSS APIs. It is not part
of the WordPress Core proposal and is intentionally kept in a tooling-only
branch.

The fuzzer drives the proposed CSS API: `WP_CSS_Token_Processor`,
`WP_CSS_Token`, `WP_CSS_Token_Serializer`, `WP_CSS_Builder` and
`WP_HTML_Style_Attribute_Processor`. `lib/Bootstrap.php` loads those files and
their UTF-8 helpers directly, so no database or `wp-tests-config.php` is needed.

## Code base

This branch adds only `tools/css-declaration-fuzz/` on top of merges of these
heads (sirreal/wordpress-develop PRs):

| branch | PR | head |
|---|---|---|
| `css-api/style-ident-builder` (style attribute processor, on `css-token-style-attr-processor` `f3d202843a` and `css-api/css-token-processor-foundations` `b36731547a`) | #127 | `ed849c7848` |
| `css-api/token-flags` | #125 | `4a27e5aa1b` |
| `css-api/serializer-builder` | #130 | `f32ef6c349` |
| `css-api/comment-token` | #126 | `b07eb64790` |
| `css-api/function-case-tests` | #133 | `2c92c67582` |
| `css-api/tokenizer-corpus-140` | #124 | `70bcf14cac` |
| `css-api/style-two-blocks` | #143 | `7c1bd44efd` |

Every path outside `tools/css-declaration-fuzz/` matches a clean merge of those
seven heads. `state.json` records the branch and SHA of each run.

## Inputs

Each deterministic seed selects one of six buckets:

- `structured` (35%): valid generated declaration lists with an independent
  expected sequence of property names and priorities. Names have random
  escapes, values nest blocks and functions, and ignored items, including
  at-rules with `{}` blocks, come between declarations;
- `mutated` (17%): structured input damaged by truncation, deletion,
  duplication, control bytes, invalid UTF-8, or syntax insertion;
- `eof-repair` (10%): one declaration with blocks, strings, URLs, comments or
  escapes left open at EOF;
- `raw-bytes` (5%): arbitrary bounded byte strings biased toward CSS syntax;
- `token-stream` (15%): concatenated CSS fragments that reach escapes, NUL,
  invalid UTF-8, CR/LF/FF, non-ASCII names, mixed-case `url(`, every token
  type, and strings, URLs, comments, escapes and blocks left open at EOF. In
  30% of them a comment separates every fragment;
- `token-declarations` (18%): declarations whose values are those fragments,
  with usual and malformed priorities.

`lib/ValueGenerator.php` generates the names and values. Its `valid()` values
are valid by construction; `any()` values and `any_name()` names may not be.
Edits use both kinds.

Builder checks take a separate value per seed (`CaseGenerator::builder_value()`)
built from quotes, `\`, CSS punctuation, controls, NUL, invalid UTF-8 and
the non-ASCII code points at both sides of every boundary of the CSS ident
ranges.

## What is checked

Every case, on the generated style:

- `token-*`: token offsets from `get_token()` and the processor agree and
  partition the input with no gaps or overlaps; only the last token may be
  incomplete, and `is_complete_token()` is false exactly when appending `;` to
  the input extends the last token;
- `serialize-*`: `WP_CSS_Token_Serializer::serialize()` output is valid UTF-8
  without NUL, re-tokenizes to the same token types, values, units and flags as
  the parser sees the input (comments dropped, each whitespace run as one token,
  open blocks closed), contains only complete tokens, and does not change when
  serialized again;
- `get-value-*`, `serialize-declaration-*`: for every declaration,
  `get_value()` equals the serialized value tokens, and
  `serialize_declaration()` reparses to one declaration with the same name,
  priority, value and serialization;
- declaration traversal terminates, is deterministic, and leaves the style
  unchanged without edits;
- structured declarations match the generated property/priority model;
- filtered traversal agrees with unfiltered traversal, including custom-property
  case sensitivity;
- successful value and priority changes preserve declaration-list structure
  after reparsing and are idempotent; `set_important()` succeeds on every
  declaration;
- mixed set, priority, append, replace, remove, and advance sequences preserve
  the logical cursor and declaration order;
- failed mutations are atomic and leave the cursor in place;
- removal deletes exactly one logical declaration;
- append creates exactly one declaration at the end, and the cursor does not
  visit it;
- unsafe property names, top-level semicolons, top-level `!important`, bad
  strings, and unclosed mutation values are rejected;
- `edits-*`: up to 12 random calls (advance, find by name, set a value or
  priority, remove, append, read the output, clone) give the same results as a
  model of the declaration list. The model decides which generated names and
  values an edit accepts, and compares the name, priority and value tokens of
  every declaration, not only the edited one. A value that was not set keeps
  its source text. `failures.ndjson` has the calls in `detail.trace`;
- `nesting-limit-*` (one seed in 250): a style and a value nested to one block
  below, at and above `MAX_NESTING_DEPTH` are read, edited and written as
  documented;
- `range-*`: `create_range_processor()` between two token boundaries reads the
  tokens between them, and refuses a range outside its parent;
- `preprocess-range-*`, `decode-range-*`: decoding text gives the same result as
  decoding it after the standard's input preprocessing;
- `builder-*`: `WP_CSS_Builder::string()`, `url()`, `ident()` (as an ident,
  function name, at-keyword and id hash) and `escape_name()` (as a hash)
  re-tokenize to exactly the intended tokens with the intended decoded value
  (invalid UTF-8 scrubbed, NUL as U+FFFD), and string and URL values appended
  to a declaration read back through `get_value_tokens()`. Identifiers escape
  each non-ASCII character that the CSS Syntax draft excludes, and no other.

- `lexbor-*`: Lexbor reads the same tokens as `WP_CSS_Token_Processor` from the
  generated style, the serializer output and every builder output. See below.
- `lexbor-declarations-*`, `declarations-*`: Lexbor reads the same declarations
  from the generated style as `WP_HTML_Style_Attribute_Processor`. See below.

The oracle compares tokens, declaration names, priorities and serialized values,
not property-specific value semantics. Tokenizing and declaration traversal have
an independent oracle. The edit checks have only the model, which reads tokens
with `WP_CSS_Token_Processor`.

## Lexbor oracle

`lexbor/harness.c` reads CSS with [Lexbor](https://github.com/lexbor/lexbor).
Every tool here requires it. Build it from the current tip of Lexbor's `master`:

```sh
sh tools/css-declaration-fuzz/lexbor/build.sh
```

Run the script before each campaign: it fetches `master` and rebuilds when the
commit changed. The runner resolves the binary once and passes it to every
worker, so a rebuild does not affect a run in progress. `state.json` records the
Lexbor commit. The runner exits before it creates any output when the harness is
missing.

### Tokens

The comparison covers token type, byte offset, byte length, decoded value, unit,
numeric value (to a relative 1e-12), number sign and the integer or number flag.
Lexbor does not report the `id` flag of a hash. Signatures are
`lexbor-<what>-<field>-mismatch`, and `lexbor-<what>-harness-died` when Lexbor
crashes or takes over five seconds.

Four differences are known. They are counted in `state.json` under
`operations`, and the rest of the input is still compared:

| counter | input | Lexbor | WordPress |
|---|---|---|---|
| `lexborKnown.nonAsciiIdent` | a character that the [CSS Syntax draft](https://drafts.csswg.org/css-syntax-3/#non-ascii-ident-code-point) excludes from identifiers, such as `§` | a delim | part of an identifier, as in the [2021 rule](https://www.w3.org/TR/2021/CRD-css-syntax-3-20211224/#ident-start-code-point) |
| `lexborKnown.stringEndsInBackslash` | a string open at the end of input, ending in `\` | adds U+FFFD to the value | adds nothing, as the standard says |
| `lexborKnown.urlAtEnd` | `url(` and any whitespace at the end of input | a function token | a URL token, as the standard says |
| `lexborKnown.hyphenInvalidByte` | `-` and then some invalid UTF-8 | does not start an identifier | starts one, because the bytes decode to U+FFFD |

The first is allowed only in generated styles. The serializer and the builder
escape those characters, so one in their output is a failure
(`lexbor-<what>-excluded-character`).

For the first and last, the input is compared again with those characters
replaced by permitted ones of the same byte length. WordPress must read the same
token boundaries before and after. If the tokenizer adopts the draft's rule,
that check fails, and `replace_excluded_characters()` is no longer needed.

### Declarations

The comparison covers each declaration's name, priority and value range, on the
generated style only. Lexbor's declaration parser misreads four kinds of input,
so it reads an equivalent style with the same byte offsets:

| input | Lexbor | equivalent style |
|---|---|---|
| a comment before `:`, or around `!important` | drops the declaration or its priority | spaces |
| whitespace or an escape in the priority, such as `! important` | misses the priority | whitespace before the `!`, no escape |
| `!important` in a block left open | makes the declaration important | `&important` |
| an at-rule that ends in a `{}` block | skips to the next `;` | `;` in place of the block |

WordPress must read the same declarations from both styles
(`declarations-equivalent-style-mismatch`). The characters in the first and last
rows of the token table are replaced too, and only names may change
(`declarations-replaced-characters-mismatch`).

Lexbor leaves some rules to the grammar of each property: bad strings and URLs,
closers that match no open block, a `!` outside the priority, and a `{}` block
that is not the whole value. `LexborDeclarationOracle::is_dropped()` applies them
to Lexbor's declarations and is the oracle for them. `lexborDeclarations.dropped`
counts the declarations it removes. A difference is
`lexbor-declarations-mismatch`.

## Usage

Build Lexbor, then run the deterministic self-check:

```sh
sh tools/css-declaration-fuzz/lexbor/build.sh
php tools/css-declaration-fuzz/tests/self-check.php
```

Run bounded, process-isolated fuzzing:

```sh
php tools/css-declaration-fuzz/runner.php \
    --max-seeds 10000 \
    --duration-seconds 120
```

Runner flags: `--start-seed N` (default 1), `--max-seeds N` (default 1000,
must be positive), `--duration-seconds N` (default 120; 0 means no time limit),
`--chunk-size N` (seeds per worker process, default 100), `--timeout-ms N` (per
chunk), `--output-dir DIR` and `--stop-on-failure`. The run stops at whichever
of `--max-seeds` and `--duration-seconds` comes first. The runner has no lane
option: run one runner per lane with disjoint seed ranges, each with its own
output directory. One lane runs about 300 seeds per second on an Apple Silicon
Mac, so a 7200-second lane uses under 3,000,000 seeds:

```sh
sh tools/css-declaration-fuzz/lexbor/build.sh
run_id=run-$(date -u +%Y%m%d-%H%M%S)
mkdir -p artifacts/css-declaration-fuzz/$run_id
for lane in 1 2; do
    php tools/css-declaration-fuzz/runner.php \
        --start-seed $(( (lane - 1) * 100000000 + 1 )) \
        --max-seeds 100000000 \
        --duration-seconds 7200 \
        --output-dir artifacts/css-declaration-fuzz/$run_id/lane-$lane \
        > artifacts/css-declaration-fuzz/$run_id/lane-$lane.log 2>&1 &
done
wait
```

Artifacts are written under `artifacts/css-declaration-fuzz/`:

- `state.json` records the exact branch/SHA, Lexbor commit, counters, token types, operation
  outcomes, and next seed;
- `failures.ndjson` stores replayable failures with the style bytes base64
  encoded.

Replay a generated seed or exact saved input:

```sh
php tools/css-declaration-fuzz/replay.php --seed 123
php tools/css-declaration-fuzz/replay.php \
    --seed 123 \
    --style-base64 '<value from failures.ndjson>'
```

Minimize a self-contained failure signature:

```sh
php tools/css-declaration-fuzz/minimize.php \
    --seed 123 \
    --signature append-reparse-mismatch
```

Measure target line coverage:

```sh
phpdbg -qrr tools/css-declaration-fuzz/coverage.php --seeds 2000
```

The runner never runs unbounded: `--max-seeds` must be positive. Worker chunks
are isolated so fatal errors and timeouts can be attributed to individual
seeds. `replay.php --style-base64` and `minimize.php` replace only the style;
builder failures record the builder value in `detail.valueBase64`.
