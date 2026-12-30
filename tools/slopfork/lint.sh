#!/usr/bin/env bash
#
# Runs the linters of core and Gutenberg on what the fork changed.
#
# Upstream already checks its own files. So the slow linters only get the files
# that differ from the last snapshots of upstream, which sync.sh commits. New
# files count when Git knows them (`git add`).
#
# `lint:published-deps` is not here, because it needs a build. CI runs it with the
# tests of core.
#
# Needs `npm ci` here and in gutenberg/, and `composer install` in gutenberg/.

set -uo pipefail
cd "$(git rev-parse --show-toplevel)" || exit 1

# Prints the last snapshot of an upstream.
snapshot() {
	git log -1 --topo-order --format=%H --grep="^Upstream-$1: " | grep . || {
		echo "There is no snapshot of $1 in the history. Is this a shallow clone?" >&2
		return 1
	}
}

core="$(snapshot core)" || exit 1
gutenberg="$(snapshot gutenberg)" || exit 1

# The files as they are now, with changes that are not committed.
now="$(git stash create)"
now="${now:-HEAD}"

# Git reads patterns relative to the current folder, but a snapshot of Gutenberg
# has its files at the root. So these always run from the top.
top="$PWD"
changed_core() {
	git -C "$top" diff -z --name-only --no-renames --diff-filter=d "$core" "$now" -- "$@"
}
changed_gutenberg() {
	git -C "$top" diff -z --name-only --no-renames --diff-filter=d "$gutenberg" "$now:gutenberg" -- "$@"
}

slow_css() {
	{
		changed_core 'src/wp-admin/css/admin-*.css' 'src/wp-admin/css/editor-design.css' 'src/wp-includes/css/admin-bar-design.css' ':!src/wp-admin/css/admin-menu.css'
		changed_gutenberg 'routes/admin-*.css' 'packages/components/*.scss' 'packages/dataviews/*.scss' 'packages/ui/*.css' | xargs -0 -I {} printf 'gutenberg/%s\0' {}
	} | xargs -0 node tools/slopfork/slow-css.js
}

# All linters run at the same time. What each one says is printed together, in the order below.
logs="$(mktemp -d)"
trap 'rm -rf "$logs"' EXIT
names=()
pids=()
lint() {
	names+=("$1")
	shift
	# Without `<&0`, a command in the background gets an empty list of files, and finds nothing.
	"$@" <&0 > "$logs/${#names[@]}" 2>&1 &
	pids+=("$!")
}

phpcs="$top/gutenberg/vendor/bin/phpcs"

# A rule such as `body:has(.app) .menu` makes browsers calculate the styles of the whole
# page again for every element that something adds. A class does not. The package `boot`
# has such rules from upstream.
page_rules() {
	local pattern='(^|[[:space:],(])(html|body|:root)[^[:space:],>+~{(]*:has\(' found
	found="$(
		changed_core 'src/*.css' | xargs -0 grep -nHE "$pattern"
		cd gutenberg && changed_gutenberg '*.css' '*.scss' ':!packages/boot' | xargs -0 grep -nHE "$pattern"
	)"
	[ -z "$found" ] && return
	echo "$found"
	echo 'Set a class instead of body:has(). See "Admin design" in FORK.md.'
	return 1
}

# Upstream allows warnings in PHP, but not in tests.
lint 'Core PHP' xargs -0 "$phpcs" -n < <(changed_core '*.php' ':!gutenberg')
lint 'Core PHP tests' xargs -0 "$phpcs" < <(changed_core 'tests/*.php')
lint 'CSS rules for the whole page' page_rules
lint 'Core JavaScript' npm run --silent grunt -- jshint:corejs
lint 'Slow CSS' slow_css
lint 'Core CSS minifier' node --test --test-reporter=dot tools/slopfork/minify-css.test.js

cd gutenberg || exit 1
lint 'Gutenberg PHP' xargs -0 "$phpcs" < <(changed_gutenberg '*.php')
lint 'Gutenberg JavaScript' xargs -0 npm run --silent lint:js -- --quiet --no-warn-ignored \
	< <(changed_gutenberg '*.js' '*.jsx' '*.ts' '*.tsx' '*.cjs' '*.mjs' '*.cts' '*.mts')
lint 'Gutenberg CSS' npm run --silent lint:css
lint 'Gutenberg TypeScript config' npm run --silent lint:tsconfig

failed=()
for i in "${!names[@]}"; do
	wait "${pids[i]}" || failed+=("${names[i]}")
	printf '\n== %s\n' "${names[i]}"
	cat "$logs/$((i + 1))"
done

echo
if [ "${#failed[@]}" -gt 0 ]; then
	printf 'Failed: %s\n' "${failed[@]}"
	exit 1
fi
echo 'No errors.'
