#!/usr/bin/env bash
#
# Lets a real agent do requests on a test site: run.sh [names of the requests, with commas]
#
# See README.md.

set -euo pipefail

tools="$( cd "$( dirname "$0" )" && pwd )"
root="$( cd "$tools/../../.." && pwd )"
folder="$root/artifacts/agent-tasks"
site="$folder/site"
export PORT="${PORT:-9800}"
export PHP="${PHP:-php}"
export AGENT_TASKS_FOLDER="$folder"
# Without it, nobody can run an ability on the site.
export AGENT_TASKS_SECRET="$$-$RANDOM$RANDOM$RANDOM"
sqlite=sqlite-database-integration

"$root/tools/slopfork/gutenberg-e2e/require-free-ports.sh" "$PORT"

if [[ ! -f "$root/src/wp-includes/blocks/save.php" ]]; then
	echo 'There is no build in src/. Run `npm run build:dev` first.' >&2
	exit 1
fi

mkdir -p "$folder"
if [[ ! -d "$folder/$sqlite" ]]; then
	curl --fail --silent --show-error --location --retry 3 --output "$folder/sqlite.zip" "https://downloads.wordpress.org/plugin/$sqlite.3.2.1.zip"
	unzip -q "$folder/sqlite.zip" -d "$folder"
	rm "$folder/sqlite.zip"
fi

rm -rf "$site" "$folder/databases"
mkdir -p "$folder/databases"
cp -R "$root/src" "$site"
cp -R "$root/tools/slopfork/components-demo" "$site/wp-content/themes/"
mkdir -p "$site/wp-content/mu-plugins"
cp "$tools/abilities-endpoint.php" "$site/wp-content/mu-plugins/"
cp -R "$root/tools/slopfork/documents-demo" "$site/wp-content/mu-plugins/"
echo "<?php require __DIR__ . '/documents-demo/documents-demo.php';" > "$site/wp-content/mu-plugins/documents.php"
if [[ -n "${WITH_PLUGIN:-}" ]]; then
	cp -R "$root/tools/slopfork/document-drafts" "$site/wp-content/mu-plugins/"
	echo "require __DIR__ . '/document-drafts/document-drafts.php';" >> "$site/wp-content/mu-plugins/documents.php"
fi
# Not with this name in the repository, because Git ignores it.
cp "$tools/site-config.php" "$site/wp-config.php"
sed "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$folder/$sqlite#; s#{SQLITE_PLUGIN}#$sqlite/load.php#" "$folder/$sqlite/db.copy" > "$site/wp-content/db.php"

"$PHP" -d memory_limit=512M "$tools/install.php"
"$PHP" -d memory_limit=512M "$tools/content.php"

node "$root/tools/slopfork/gutenberg-e2e/serve.js" "$PORT" "$site" "$folder/server.log" "$PHP" -d memory_limit=512M -d display_errors=0 &
server=$!
trap 'kill $server' EXIT

node "$tools/run.mjs" "$@"
