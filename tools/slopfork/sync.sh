#!/usr/bin/env bash
#
# Merges core trunk and Gutenberg trunk into a sync branch.
#
# Exits with 2 when a merge needs a decision. Resolve it, run `git commit`, and
# run this script again on the same branch to continue.
#
# Upstream arrives as one snapshot commit per sync, without its history. Its
# commit messages link to upstream pull requests, and GitHub would add a
# "referenced" entry to each of those when we push them.

set -euo pipefail
cd "$(git rev-parse --show-toplevel)"

remote() {
	git remote get-url "$1" > /dev/null 2>&1 || git remote add "$1" "$2"
	git fetch --quiet --no-tags "$1" "+refs/heads/trunk:refs/remotes/$1/trunk"
}

sync() {
	local name="$1"
	shift

	# The last snapshot of this upstream, and the upstream commit it was made from.
	local base from to count snapshot
	to="$(git rev-parse "$name/trunk")"
	base="$(git log -1 --topo-order --format=%H --grep="^Upstream-$name: ")"
	from="$(git log -1 --format="%(trailers:key=Upstream-$name,valueonly,separator=)" "$base")"

	if [ "$from" = "$to" ]; then
		echo "$name: up to date"
		return
	fi

	count="$(git rev-list --count "$from..$to")"
	snapshot="$(
		export GIT_AUTHOR_NAME='WordPress contributors' GIT_AUTHOR_EMAIL='contributors@wordpress.invalid'
		git commit-tree "$to^{tree}" -p "$base" -m "Snapshot of $name trunk ($count commits)" -m "Upstream-$name: $to"
	)"
	git -c merge.renameLimit=20000 -c merge.directoryRenames=false \
		merge --quiet --no-ff --no-commit "$@" "$snapshot" > /dev/null || true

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

	git commit --quiet -m "Sync $name trunk ($count commits, up to ${to:0:11})"
	echo "$name: merged $count commits"
}

if [ -n "$(git status --porcelain)" ] || git rev-parse --quiet --verify MERGE_HEAD > /dev/null; then
	echo "Commit or stash your changes first." >&2
	exit 1
fi

# Refuses pushes that link to upstream. Git runs it from the top of each worktree.
git config core.hooksPath tools/slopfork/hooks

remote core https://github.com/WordPress/wordpress-develop.git
remote gutenberg https://github.com/WordPress/gutenberg.git

case "$(git branch --show-current)" in
	sync/*) ;;
	*) git switch --quiet --create "sync/$(date -u +%Y-%m-%d-%H%M)" ;;
esac

# Without `no-renames`, git pairs the generated files we do not track with their
# source in gutenberg/, and merges core's generated output into that source.
sync core -X no-renames
sync gutenberg -X subtree=gutenberg

# A new classic screen does not stop the sync, but someone has to convert it.
php tools/slopfork/admin/classic-code.php --update
if [ -n "$(git status --porcelain tools/slopfork/admin)" ]; then
	git add tools/slopfork/admin
	git commit --quiet -m "List the classic screens of this sync"
fi
