#!/usr/bin/env bash
#
# Runs a command in several copies of the checkout at the same time: in-copies.sh <copies> <command>
#
# Each copy has its own files, its own port, and so its own WordPress with its own database. The command gets the number
# of its copy as $COPY, from 1. Made for CI: it needs Linux, and `sudo` for a mount.
#
# A copy takes no time, because it shares all files with the checkout until one of them changes.

set -euo pipefail

copies="$1"
command="$2"
root="$( git rev-parse --show-toplevel )"
folder="$( mktemp -d "${RUNNER_TEMP:-/tmp}/copies.XXXXXX" )"

pids=()
for (( copy = 1; copy <= copies; copy++ )); do
	# Docker names the containers after the folder.
	target="$folder/copy-$copy"
	mkdir "$target" "$target-changes" "$target-work"
	sudo mount -t overlay overlay -o "lowerdir=$root,upperdir=$target-changes,workdir=$target-work" "$target"
	(
		cd "$target"
		export COPY="$copy" LOCAL_PORT="$(( 8888 + copy ))"
		export WP_BASE_URL="http://localhost:$LOCAL_PORT"
		# The end-to-end tests keep their login there.
		export GITHUB_WORKSPACE="$target"
		exec bash -euo pipefail -c "$command"
	) > "$target.log" 2>&1 &
	pids+=( $! )
done

failed=()
for (( copy = 1; copy <= copies; copy++ )); do
	status=0
	wait "${pids[copy - 1]}" || status=$?
	echo "::group::Copy $copy of $copies, after $SECONDS seconds"
	cat "$folder/copy-$copy.log"
	echo '::endgroup::'
	if [[ "$status" != 0 ]]; then
		failed+=( "$copy" )
		# A test only says that a page is not right. These say why.
		echo "::group::Errors of the server in copy $copy"
		docker logs "copy-$copy-php-1" 2>&1 | grep -vE '" [23][0-9][0-9]$|NOTICE: (fpm|ready)' | tail -40 || true
		docker logs "copy-$copy-wordpress-develop-1" 2>&1 | grep -E '\[(error|crit|alert)\]|" 5[0-9][0-9] ' | tail -40 || true
		sudo tail -n 40 "$folder/copy-$copy/src/wp-content/debug.log" || true
		echo '::endgroup::'
	fi
done

if (( ${#failed[@]} )); then
	echo "Failed in copy ${failed[*]} of $copies."
	exit 1
fi
