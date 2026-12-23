#!/usr/bin/env bash
#
# Lists the core pull requests that Gutenberg trunk needs and core trunk does not
# have yet, with their state in the fork's ledger. Run sync.sh first.

set -euo pipefail
cd "$(git rev-parse --show-toplevel)"

version="$(sed -nE "s/^\\\$wp_version = '([0-9]+\.[0-9]+).*/\1/p" src/wp-includes/version.php)"

for file in gutenberg/backport-changelog/"$version"/*.md; do
	number="$(basename "$file" .md)"
	if [ -n "$(git log core/trunk -1 --format=%h -E --grep="wordpress-develop/pull/$number([^0-9]|\$)")" ]; then
		state='in core'
	elif grep -qE "^\| $number \|" FORK.md; then
		state='in the ledger'
	else
		state='new'
	fi
	echo "$number: $state"
done
