#!/usr/bin/env bash
#
# Starts a site with everything on the integration branch, and content to try it with.
#
#   tools/slopfork/everything/start.sh [port]
#
# It needs a finished `npm run build:dev`. The site is new every time, in a copy of `src/`.

set -euo pipefail

root=$( cd "$( dirname "$0" )/../../.." && pwd )
port=${1:-9520}
site=$( mktemp -d "${TMPDIR:-/tmp}/sloppress-everything.XXXXXX" )
demo=$root/tests/react/demo
trap 'rm -rf "$site"' EXIT

cp -Rc "$root/src/" "$site" 2>/dev/null || cp -R "$root/src/." "$site"
rm -f "$site/wp-config.php"
mkdir -p "$site/wp-content/mu-plugins" "$site/wp-content/plugins"
rm -rf "$site/wp-content/plugins/react-demo"
cp -R "$demo" "$site/wp-content/plugins/react-demo"
rm -rf "$site/wp-content/plugins/react-demo/build"
for app in blocks:blocks journal:journal/app.jsx poll:poll/app.jsx; do
	node "$root/tools/slopfork/react/build.js" "$demo/src/${app#*:}" --out "$site/wp-content/plugins/react-demo/build/${app%%:*}" --name "react-demo/${app%%:*}"
done
cp "$root/tools/slopfork/everything/demo.php" "$root/tests/e2e/assets/review-workflow.php" \
	"$root/tests/e2e/assets/query-featured-image.php" "$site/wp-content/mu-plugins/"

npx --yes @wp-playground/cli@latest server --port="$port" --php=8.4 --mount-before-install="$site:/wordpress" --login
