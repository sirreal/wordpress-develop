# CSS declaration-list fuzzer findings

## Generated names, values and edits

Date: 2026-12-23

Seeds in the sections below replay at the commit their run records. From
`b17b5d7455` a seed generates a different case.

To find weak inputs, 1,550 copies of the five CSS API classes each received one
small fault, such as `<` in place of `<=` or a deleted assignment. The table
counts the faults reported, with the CPU time per copy no higher after the
change: 1,500 seeds before and 640 after, both from 1600000001.

| class | faults | before | after |
|---|---|---|---|
| `WP_HTML_Style_Attribute_Processor` | 537 | 364 | 439 |
| `WP_CSS_Token_Processor` | 755 | 634 | 681 |
| `WP_CSS_Token_Serializer` | 83 | 65 | 76 |
| `WP_CSS_Builder` | 127 | 67 | 117 |
| `WP_CSS_Token` | 48 | 45 | 46 |
| total | 1,550 | 1,175 | 1,359 |

Seven faults reported before are not reported in 640 seeds. All seven are
reported within 2,811.

Many of the 191 faults left do not change behavior: they are in redundant checks,
in initial values that are always overwritten, or in the branch for a non-ASCII
delim, which the 2021 identifier rule makes unreachable. They were read, not
proven equivalent.

No WordPress defect appeared. The final generator ran 42,000 seeds from
1604000001 and 20,000 from 1605000001 with no failures or crashes.

After merging `css-token-style-attr-processor` at `dde6745bb2`, which has the
serializer from #130, 100,000 seeds had no failures or crashes: 25,000 each from
1606000001, 1606100001, 1606200001 and 1606300001. The `css-api` and `html-api`
PHPUnit groups pass.

## Declarations compared with Lexbor

Date: 2026-12-23

Comparing declarations with Lexbor `fe15d889ca` found one WordPress defect: seed
1204022184 has a value of two `{}` blocks, which the style attribute processor
read and CSS drops. The fix is #143, merged here. No other check reported the
seed.

With the fix, seeds 1410000001, 1420000001, 1430000001 and 1440000001, 40,000
from each, finished with no failures or crashes: 421,596 declarations matched and
7,141 were dropped by `is_dropped()`. A harness built with the address and
undefined behavior sanitizers read 20,000 styles without a report.

Three faults injected into copies of the processor were each reported within
5,000 seeds: a missed `!important`, a value range that includes `!important`, and
a semicolon that ends a declaration inside a block.

## Tokenizer and serializer update

Date: 2026-12-18

Code base: merges of `css-api/style-ident-builder` `ed849c7848`,
`css-api/token-flags` `4a27e5aa1b`, `css-api/serializer-builder` `f32ef6c349`,
`css-api/comment-token` `b07eb64790`, `css-api/function-case-tests`
`2c92c67582` and `css-api/tokenizer-corpus-140` `70bcf14cac`. Fuzzer at
`d895fd8296`.

PHP: 8.6.1

A smoke run of seeds 1 to 60,000 finished in 90 seconds with zero invariant
failures, crashes, or timeouts: 27,214 structured, 11,810 mutated, 4,813
eof-repair, 4,128 raw-bytes and 12,035 token-stream cases. Every token type was
reached; 9,276 inputs ended in an incomplete token. Seeds 100,000,001 to
100,002,000 were also clean.

To show the new checks detect faults, two bugs were injected into `src/` for
one 1,000-seed run and then reverted: the serializer writing no comment
between a marked pair, and `WP_CSS_Builder::string()` not escaping `"`. The
run reported `serialize-roundtrip-mismatch`, `serialize-not-idempotent`,
`serialized-token-incomplete`, `builder-string-mismatch`,
`builder-url-mismatch` and the `builder-declaration-*` signatures.

phpdbg line coverage over 1,000 seeds: `WP_CSS_Token` 47/48, token processor
476/515, serializer 65/67, builder 64/64, style attribute processor 358/404;
1,010/1,098 lines (92.0%) in total.

Seeds before this update select different inputs: the bucket weights changed
when `token-stream` was added.


## Audited baseline run

Date: 2026-08-26

API base: `css-token-style-attr-processor` at `0f7d2823b1`

PHP: 8.5.9

The baseline process-isolated run completed 20,000 deterministic seeds with zero
invariant failures, crashes, or timeouts.

Bucket distribution:

| bucket | cases |
|---|---:|
| structured | 11,005 |
| mutated | 5,019 |
| eof-repair | 2,038 |
| raw-bytes | 1,938 |

Mutation outcomes included 17,420 successful value updates, 17,420 successful
direct removals, 17,420 successful empty-value removals, 17,081 successful
priority changes, 17,677 successful appends through each of the normal and
exhausted-cursor paths, and 2,323 safe append refusals on malformed input through
each path. All 11,005 structured cases also completed a mixed set, priority,
append, replace, remove, and advance sequence. Repeated-update supersession was
checked on 8,659 string tokens and 2,864 URL tokens. Every tokenizer token kind
was reached, including bad-string and bad-url tokens.

phpdbg line coverage over 2,000 seeds is 486/567 executable tokenizer lines
(85.7%) and 551/609 executable style-processor lines (90.5%), for 88.2% across
the declaration target. This excludes `WP_CSS_Builder`; the fuzzer exercises
its `string()` serializer as a supporting invariant but does not claim general
builder coverage.

## Core finding

The audit found that two successful `set_token_value()` calls on one URL or
string token queued overlapping replacements instead of superseding the first.
For example, updating `url(old.png)` to `one.png` and then `two.png` produced
`url("one.png""two.png")`. Foundation commit `76de39dd0c` makes updates to the
same source range replace one another and adds URL/string regression coverage.

The post-fix 20,000-case run found no additional invariant failure. This is a
baseline, not evidence of full correctness: see the oracle limitations in
`README.md`.

## Run run-20261218-184302 (2026-12-18, 2 lanes × 7,200 s, head 0ffe6c4a63)

8,792,200 seeds (lane 1: 1 to 4,398,000; lane 2: 100,000,001 to 104,394,200). 0 crashes. 13 failures, all `serialize-declaration-roundtrip-mismatch`, one cause.

`serialize_declaration()` is not idempotent when a value has a `\` delim followed by whitespace and then a block that the end of input closes:

| Input | `get_value()` | Pass 1 | Pass 2 |
|---|---|---|---|
| `color:{\` LF `}` | `{\` LF ` }` | `color: {\` LF ` };` | same |
| `color:{\` LF | `{\` LF `}` | `color: {\` LF `};` | `color: {\` LF ` };` |

With the explicit closer, the whitespace token after `\` is kept and serialized as LF then a space. Closed at end of input, the whitespace is trimmed before the added closer, and the serializer writes LF after the `\` so it stays a delim. Reading that output back turns the LF into a whitespace token, which pass 2 writes as an added space. Pass 2 is stable. Only whitespace differs. Also reproduced with `(` and with an unclosed comment after the LF. Seeds: 603704, 696168, 1066285, 1390570, 1950208, 2046964, 3631124, 3838357, 102104864, 102296745, 102476038, 102916540, 103593412.

The token round trip, builder and mutation checks reported nothing.

## Fix for run-20261218-184302 (2026-12-19, head 57397959e4)

`css-api/serializer-delim-whitespace` at 854cbd4089 (https://github.com/sirreal/wordpress-develop/pull/136) writes no space for whitespace after a `\` delim: the newline written with the delim is the whitespace. Both `color:{\` LF `}` and `color:{\` LF now serialize to `color: {\` LF `};`, which reads back the same.

All 13 seeds above replay with no failures; seed 603704 still fails with the serializer from before the merge. `tests/self-check.php` passes. A 270 s run on 2 lanes (seeds 200,000,001 to 200,200,400 and 300,000,001 to 300,200,200; 400,600 cases) found 0 failures and 0 crashes. The css-api and html-api PHPUnit groups pass on this branch.

## Run run-20261222-204144 (2026-12-22, 4 lanes × 18,000 s, head 605cc3a219)

53,919,900 seeds from 400,000,001, 500,000,001, 600,000,001 and 700,000,001. 0 failures, 0 crashes. This run had no Lexbor comparison.

## Lexbor oracle (2026-12-23)

Built from Lexbor master `fe15d889cabeb574eda7ebb3047c3a0532324e14`. A sweep of 319,100 seeds in 8 ranges from 841,000,001 to 848,000,001 made 2,871,900 comparisons with 0 failures and 0 crashes. The four known differences in `README.md` account for every disagreement: 10,809 `nonAsciiIdent`, 2,656 `stringEndsInBackslash`, 1,105 `urlAtEnd` and 235 `hyphenInvalidByte`.

To show what the comparison adds, a copy of the tokenizer decoded the escape `\31` as `2`. Over seeds 1 to 20,000 the earlier checks reported 22 failures in two round-trip signatures. The Lexbor checks reported 289 more, and the minimizer reduced the first to `\31`.

`tests/self-check.php` collected failures into a copied array, so its token round trip and builder assertions could not fail. They now can, and they pass.
