#!/usr/bin/env bash
#
# Creates a new site for Gutenberg's end-to-end tests and serves it: site.sh <folder> <port>
#
# The same as `gutenberg/.wp-env.test.json`, but with the build in `src/` instead of the plugin, and with SQLite.

set -euo pipefail

tools="$( cd "$( dirname "$0" )" && pwd )"
root="$( cd "$tools/../../.." && pwd )"
gutenberg="$root/gutenberg"
folder="$1"
port="$2"
site="$folder/site-$port"
content="$site/wp-content"
read -ra php <<< "${PHP:-php}"

"$tools/require-free-ports.sh" "$port"

# Prints the folder of a plugin or a theme from WordPress.org.
download() {
	local target="$folder/downloads/$2"
	if [[ ! -d "$target" ]]; then
		local new
		new="$( mktemp -d "$folder/downloads.XXXXXX" )"
		curl --fail --silent --show-error --location --retry 3 --output "$new/file.zip" "https://downloads.wordpress.org/$1/$2.zip"
		unzip -q "$new/file.zip" -d "$new/files"
		mkdir -p "$folder/downloads"
		# Another site can be faster.
		mv "$new/files" "$target" 2> /dev/null || true
		rm -rf "$new"
	fi
	echo "$target"
}

mkdir -p "$folder"
rm -rf "$site"
cp -R "$root/src" "$site"
echo "$E2E_RUN" > "$site/e2e-run.txt"
mkdir -p "$content/mu-plugins" "$content/plugins" "$content/themes" "$content/uploads"
cp -R "$gutenberg/packages/e2e-tests/mu-plugins/." "$tools"/*.php "$content/mu-plugins/"
cp -R "$gutenberg/packages/e2e-tests/plugins" "$content/plugins/gutenberg-test-plugins"
cp -R "$gutenberg/test/gutenberg-test-themes" "$content/themes/gutenberg-test-themes"
cp -R "$gutenberg/test/emptytheme" "$content/themes/emptytheme"
for theme in twentytwentyone.2.1 twentytwentythree.1.3 twentytwentyfour.1.0; do
	files="$( download theme "$theme" )"
	cp -R "$files/." "$content/themes/gutenberg-test-themes/"
done
sqlite="$( download plugin sqlite-database-integration.3.2.1 )"
cp -R "$sqlite/." "$content/mu-plugins/"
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
define( 'WP_SITEURL', 'http://localhost:$port' );
define( 'WP_ENVIRONMENT_TYPE', 'local' );
define( 'WP_DEBUG', false );
define( 'FS_METHOD', 'direct' );
// Without these, the keys are random options, and the "All Settings" screen trims them: a space at the end of one
// logs the user out as soon as a test saves that screen.
foreach ( array( 'AUTH', 'SECURE_AUTH', 'LOGGED_IN', 'NONCE' ) as \$name ) {
	define( \$name . '_KEY', \$name . '-key-for-tests' );
	define( \$name . '_SALT', \$name . '-salt-for-tests' );
}
\$table_prefix = 'wp_';
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once ABSPATH . 'wp-settings.php';
PHP

cd "$site"
"${php[@]}" -r '
	define( "WP_INSTALLING", true );
	require $argv[1] . "/wp-load.php";
	require ABSPATH . "wp-admin/includes/upgrade.php";
	wp_install( "gutenberg", "admin", "wordpress@example.com", true, "", "password" );
	$wp_rewrite->set_permalink_structure( "/%year%/%monthnum%/%day%/%postname%/" );
	$wp_rewrite->flush_rules();
' "$site"

# Requests of the editor wait for each other without workers. A few tests kill
# the process that answers them, so the server has to start again, without the
# workers that are left.
export PHP_CLI_SERVER_WORKERS=4
while true; do
	"${php[@]}" -d upload_max_filesize=1G -d post_max_size=1G -d memory_limit=512M -d output_buffering=0 -d display_errors=0 -d log_errors=0 \
		-S "127.0.0.1:$port" -t "$site" >> "$site.log" 2>&1 || true
	pkill -f -- "-S 127.0.0.1:$port" || true
done
