#!/usr/bin/env bash
#
# Runs the tests of Gutenberg that a pull request can change: changed-tests.sh <base> [options of Vitest]
#
# Vitest finds the tests that import a changed file, also through other files. It does not see when a test reads a file
# from the disk, so those tests always run. When something else changes, such as a setting or a dependency, all tests
# run. They also do on `trunk`.

set -euo pipefail
cd "$( git rev-parse --show-toplevel )/gutenberg"
base="$1"
shift

run_all() {
	printf 'All tests, because of:\n%s\n' "$1"
	npm run test:unit -- "${options[@]}"
	exit
}
options=( "$@" )

# What Vitest can follow, and what no unit test uses.
known='^gutenberg/(packages|routes)/.*(\.([jt]sx?|s?css|mdx?|svg|php)|/block\.json)$'
known+='|^gutenberg/test/integration/.*\.(html|json|[jt]sx?)$'
known+='|^gutenberg/(docs|lib|storybook|test/e2e|tools/eslint|tools/stylelint)/'
known+='|^gutenberg/[^/]*\.md$'
other="$( git diff --name-only --no-renames "$base" HEAD -- . | grep -vE "$known" || true )"
# What still imports a deleted file has no tests that Vitest can find.
other+="$( git diff --name-only --no-renames --diff-filter=D "$base" HEAD -- packages routes | grep -vE '/test/' || true )"
[ -z "$other" ] || run_all "$other"

# Tests that read files, by themselves or with a helper next to them.
readers="$( git grep -lE "readFile|readdir|existsSync|[gG]lob(Sync)?\(|import\.meta\.glob|spawn|execFile" -- '*.test.*' '*/test/*.[jt]s' '*/test/*.tsx' ||
	true )"

list() {
	npm exec --workspace @wordpress/unit-tests -- vitest list --config vitest.config.mjs --filesOnly "$@"
}
projects=()
shard=1/1
for option in "${options[@]}"; do
	case "$option" in
		--project=*) projects+=( "$option" ) ;;
		--shard=*) shard="${option#*=}" ;;
	esac
done
changed="$( list "--changed=$base" --passWithNoTests "${projects[@]}" )"
known_tests="$( list "${projects[@]}" | sed -n 's/^\[.*\] //p' | sort -u )"
files="$( { sed -n 's/^\[.*\] //p' <<< "$changed"; echo "$readers"; } | sort -u | comm -12 - <( echo "$known_tests" ) )"
count="$( grep -c . <<< "$files" || true )"
echo "$count of $( wc -l <<< "$known_tests" ) test files"

# Vitest needs a file for each shard.
if [ "$count" -lt "${shard#*/}" ]; then
	[ "${shard%/*}" = 1 ] && [ "$count" -gt 0 ] || exit 0
	options=( "${projects[@]}" )
fi
# shellcheck disable=SC2086 # One argument for each file.
npm run test:unit -- "${options[@]}" $files
