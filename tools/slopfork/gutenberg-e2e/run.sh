#!/usr/bin/env bash
#
# Runs Gutenberg's own end-to-end tests on the build in `src/`, without Docker.
#
#   npm run test:e2e:gutenberg -- specs/editor/blocks/image.spec.js   One file.
#   npm run test:e2e:gutenberg -- --project=firefox                   One browser.
#   KNOWN_FAILURES=only npm run test:e2e:gutenberg                    What `known-failures.json` leaves out.
#
# SITES is the number of tests that run at the same time, each on its own site.
# PORT is the port of the first one, and all of them have to be free. PHP is the command for PHP, 8.4 or later.

set -euo pipefail

root="$( cd "$( dirname "$0" )/../../.." && pwd )"
port="${PORT:-9800}"
urls=()
ports=()
for (( i = 0; i < ${SITES:-2}; i++ )); do
	urls+=( "http://localhost:$(( port + i ))" )
	ports+=( "$(( port + i ))" )
done
"$root/tools/slopfork/gutenberg-e2e/require-free-ports.sh" "${ports[@]}"

# Every site has this in `e2e-run.txt`, so that the tests know that it is theirs.
export E2E_RUN="$$-$RANDOM$RANDOM"

# Upstream's configuration reads these.
export WP_BASE_URLS="$( IFS=,; echo "${urls[*]}" )"
export WP_BASE_URL="${urls[0]}"
export WP_ARTIFACTS_PATH="${WP_ARTIFACTS_PATH:-$root/artifacts/gutenberg-e2e}"

cd "$root/gutenberg/test/e2e"
exec npm exec --no -- playwright test --config "$root/tools/slopfork/gutenberg-e2e/playwright.config.ts" "$@"
