#!/usr/bin/env bash
#
# Merges core trunk and Gutenberg trunk into a sync branch.
#
# Exits with 2 when a merge needs a decision. Resolve it, run `git commit`, and
# run this script again on the same branch to continue.

set -euo pipefail
cd "$(git rev-parse --show-toplevel)"

remote() {
	git remote get-url "$1" > /dev/null 2>&1 || git remote add "$1" "$2"
	git fetch --quiet --no-tags "$1" "+refs/heads/trunk:refs/remotes/$1/trunk"
}

sync() {
	local name="$1"
	shift

	if git merge-base --is-ancestor "$name/trunk" HEAD; then
		echo "$name: up to date"
		return
	fi

	local count
	count="$(git rev-list --count "HEAD..$name/trunk")"
	git -c merge.renameLimit=20000 -c merge.directoryRenames=false \
		merge --quiet --no-ff --no-commit "$@" "$name/trunk" > /dev/null || true

	if ! git rev-parse --quiet --verify MERGE_HEAD > /dev/null; then
		echo "$name: the merge did not start" >&2
		exit 1
	fi

	# Upstream still tracks these. The build generates them here.
	git rm -rfq --ignore-unmatch --pathspec-from-file=tools/slopfork/untracked-paths.txt

	if [ -n "$(git ls-files --unmerged)" ]; then
		echo "$name: $count commits, conflicts in:"
		git diff --name-only --diff-filter=U
		exit 2
	fi

	git commit --quiet -m "Sync $name trunk ($count commits, $(git rev-parse --short "$name/trunk"))"
	echo "$name: merged $count commits"
}

if [ -n "$(git status --porcelain)" ] || git rev-parse --quiet --verify MERGE_HEAD > /dev/null; then
	echo "Commit or stash your changes first." >&2
	exit 1
fi

remote core https://github.com/WordPress/wordpress-develop.git
remote gutenberg https://github.com/WordPress/gutenberg.git

case "$(git branch --show-current)" in
	sync/*) ;;
	*) git switch --quiet --create "sync/$(date -u +%Y-%m-%d)" ;;
esac

# Without `no-renames`, git pairs the generated files we do not track with their
# source in gutenberg/, and merges core's generated output into that source.
sync core -X no-renames
sync gutenberg -X subtree=gutenberg
