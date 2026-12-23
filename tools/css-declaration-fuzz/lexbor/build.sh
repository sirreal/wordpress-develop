#!/bin/sh
#
# Builds the Lexbor CSS tokenizer harness from the current tip of Lexbor's
# master branch on GitHub. Needs network access, git, cmake and a C compiler.
#
# Usage: sh tools/css-declaration-fuzz/lexbor/build.sh
#
# Each commit builds in its own .cache/css-lexbor/<commit>/ directory, and
# lexbor/harness links to the newest one, so a rebuild does not replace a
# binary that a running fuzzer uses.

set -eu

here="$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)"
repo_root="$(CDPATH= cd -- "$here/../../.." && pwd)"
cache="$repo_root/.cache/css-lexbor"
source_dir="$cache/source"

if [ ! -d "$source_dir/.git" ]; then
	mkdir -p "$cache"
	git clone --quiet https://github.com/lexbor/lexbor.git "$source_dir"
fi
git -C "$source_dir" fetch --quiet origin master
commit="$(git -C "$source_dir" rev-parse FETCH_HEAD)"
git -C "$source_dir" checkout --quiet --detach "$commit"
if [ -n "$(git -C "$source_dir" status --porcelain)" ]; then
	printf '%s\n' "$source_dir has local changes; refusing to build." >&2
	exit 1
fi

out="$cache/$commit"
library="$out/build/liblexbor_static.a"
if [ ! -f "$out/build.ok" ]; then
	cmake -S "$source_dir" -B "$out/build" \
		-DCMAKE_BUILD_TYPE=Release \
		-DLEXBOR_BUILD_SHARED=OFF \
		-DLEXBOR_BUILD_STATIC=ON \
		-DLEXBOR_BUILD_SEPARATELY=OFF \
		-DLEXBOR_BUILD_EXAMPLES=OFF \
		-DLEXBOR_BUILD_TESTS=OFF \
		-DLEXBOR_BUILD_UTILS=OFF > "$out.log" 2>&1 || { cat "$out.log" >&2; exit 1; }
	cmake --build "$out/build" --target lexbor_static --parallel 8 >> "$out.log" 2>&1 || { tail -40 "$out.log" >&2; exit 1; }
	touch "$out/build.ok"
fi

cc -std=c99 -O2 -Wall -Wextra -Werror \
	-I"$source_dir/source" \
	-DLEXBOR_COMMIT="\"$commit\"" \
	"$here/harness.c" "$library" -lm \
	-o "$out/harness.new"
mv -f "$out/harness.new" "$out/harness"
ln -sfn "$out/harness" "$here/harness"

printf 'Built %s\nLexbor master %s (%s)\n' \
	"$here/harness" "$commit" "$(git -C "$source_dir" log -1 --format=%cI)"
