#!/usr/bin/env bash
#
# Starts a site with everything on the integration branch, and content to try it with.
#
#   tools/slopfork/everything/start.sh [port]
#
# It needs a finished `npm run build:dev`, and PHP 8.4 with SQLite. It is not WordPress
# Playground, where React on the server cannot stream. The site is new every time, in a copy of
# `src/`, and everybody who can open it is logged in as an administrator.

set -euo pipefail

root=$( cd "$( dirname "$0" )/../../.." && pwd )
port=${1:-9520}
demo=$root/tests/react/demo

php -r 'exit( PHP_VERSION_ID >= 80400 && extension_loaded( "pdo_sqlite" ) && extension_loaded( "intl" ) ? 0 : 1 );' || {
	echo 'This needs PHP 8.4 or later with the extensions pdo_sqlite and intl.' >&2
	exit 1
}

site=$( mktemp -d "${TMPDIR:-/tmp}/sloppress-everything.XXXXXX" )
trap 'rm -rf "$site"' EXIT

cp -Rc "$root/src/" "$site" 2>/dev/null || cp -R "$root/src/." "$site"
content=$site/wp-content
mkdir -p "$content/mu-plugins" "$content/plugins"
rm -rf "$content/plugins/react-demo" "$site/wp-config.php"
cp -R "$demo" "$content/plugins/react-demo"
rm -rf "$content/plugins/react-demo/build"
cp -R "$root/tools/slopfork/components-demo" "$content/themes/"
for app in blocks:blocks core:core journal:journal/app.jsx poll:poll/app.jsx; do
	node "$root/tools/slopfork/react/build.js" "$demo/src/${app#*:}" --out "$content/plugins/react-demo/build/${app%%:*}" --name "react-demo/${app%%:*}"
done
cp "$root/tools/slopfork/everything/demo.php" \
	"$root"/tests/e2e/assets/{review-workflow,query-featured-image,suggest-fields,editor-header-tools,long-sentences,review-lock}.php \
	"$content/mu-plugins/"

curl -fsSL https://downloads.wordpress.org/plugin/sqlite-database-integration.zip -o "$site/sqlite.zip"
unzip -q "$site/sqlite.zip" -d "$content/mu-plugins"
rm "$site/sqlite.zip"
sed "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$content/mu-plugins/sqlite-database-integration#; s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
	"$content/mu-plugins/sqlite-database-integration/db.copy" > "$content/db.php"

cat > "$site/wp-config.php" <<PHP
<?php
define( 'DB_NAME', 'wordpress' );
define( 'DB_USER', '' );
define( 'DB_PASSWORD', '' );
define( 'DB_HOST', '' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
define( 'WP_HOME', 'http://localhost:$port' );
define( 'WP_SITEURL', WP_HOME );
define( 'WP_ENVIRONMENT_TYPE', 'local' );
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'DISABLE_WP_CRON', true );
define( 'EVERYTHING_DEMO', true );
\$table_prefix = 'wp_';
defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/' );
require_once ABSPATH . 'wp-settings.php';
PHP

php -r '
	define( "WP_INSTALLING", true );
	require $argv[1] . "/wp-load.php";
	require ABSPATH . "wp-admin/includes/upgrade.php";
	wp_install( "SlopPress", "admin", "admin@example.org", true, "", "password" );
	$wp_rewrite->set_permalink_structure( "/%postname%/" );
	$wp_rewrite->flush_rules();
' "$site"

echo "SlopPress with everything: http://localhost:$port/wp-admin/ (admin, password)"
cd "$site"
PHP_CLI_SERVER_WORKERS=6 php -d upload_max_filesize=64M -d post_max_size=64M -S "127.0.0.1:$port" 2>/dev/null
