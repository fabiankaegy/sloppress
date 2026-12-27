#!/usr/bin/env bash
#
# Runs the tests of one job in CI, in one of its copies: core-tests.sh <name of the job>
#
# `in-copies.sh` starts it, with the number of the copy in $COPY.

set -euo pipefail
cd "$( dirname "$0" )/../.."

# The end of the titles of tests that start another browser. Only one job has these browsers, so a test without it fails
# in the others.
other_browsers=' in (firefox|webkit)$'

# The job has the browsers that it needs. Without this, each copy also downloads Firefox and WebKit, 215 MB.
export PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=true

run_e2e() {
	npm run test:e2e -- "$@" --grep-invert="$other_browsers"
}

# `env:start` also runs Composer. Only PHPUnit needs that, and the job did it once for all copies.
node tools/local-env/scripts/docker.js up --quiet-pull --detach wordpress-develop cli
npm run env:install

case "$1" in
	PHP)
		node tools/slopfork/phpunit-shard.js "$COPY/4"
		npm run test:php
		;;
	# For a draft: the tests that it changes, and those that find most mistakes in other places.
	'e2e a few')
		files="$( {
			printf '%s\n' admin-app-{changes,layout-shift,screens,tools}.test.js admin-{budget,navigation}.test.js front-end-budget.test.js toolbar-design.test.js
			git diff --name-only --diff-filter=d HEAD^1 HEAD -- 'tests/e2e/specs/*.test.js' | sed 's#^tests/e2e/specs/##'
		} | sort -u )"
		files="$( node tools/slopfork/e2e-part.js core "$COPY/3" $files )"
		run_e2e $files
		;;
	# The first ones of all 30 parts have the slowest files, so each job gets one of these.
	e2e\ */10)
		part="${1#e2e }"
		files="$( node tools/slopfork/e2e-part.js core "$(( ( COPY - 1 ) * 10 + ${part%/10} ))/30" )"
		run_e2e $files
		;;
	# WebKit needs 200 MB of packages, which took more than 10 minutes on some days. So only one job has it. Some
	# screens only exist in a network, so the site is then installed again as one. The theme of the tests has to be
	# allowed there. A test that fails in another browser does not hide what fails in the network.
	#
	# The second copy runs the unit tests in a network. The rights of people are different there, for example only
	# super admins may save any HTML.
	'e2e in other browsers and in a network')
		if [[ "$COPY" == 2 ]]; then
			npm run test:php -- -c tools/slopfork/phpunit-network.xml
			exit
		fi
		PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD= npm exec --no -- playwright install --with-deps firefox webkit
		status=0
		npm run test:e2e -- --grep="$other_browsers" || status=$?
		export LOCAL_MULTISITE=true
		npm run env:install
		npm run env:cli -- theme enable twentytwentyone --network
		npm run test:e2e -- admin-app-network admin-app-sites signup
		exit "$status"
		;;
	*)
		echo "There is no job \"$1\"." >&2
		exit 1
		;;
esac
