<?php
/**
 * Admin app: what the Tools screen shows that is not in the markup.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Returns the screens of the Tools menu that the current user can open.
 *
 * @global array[] $submenu The items of the admin menu, keyed by their parent.
 *
 * @return array[] {
 *     The tools, keyed by their slug.
 *
 *     @type string $title       The name of the tool.
 *     @type string $description What it is for. Empty for the ones of plugins.
 *     @type string $url         The URL of the screen.
 * }
 */
function wp_admin_app_get_tool_items() {
	global $submenu;

	$descriptions = array(
		'import.php'               => __( 'Bring in posts, pages and comments from another site or platform.' ),
		'export.php'               => __( 'Download your content as a file, to move it to another site or to keep a copy.' ),
		'site-health.php'          => __( 'Check how the site is set up and what to improve, and see the details that support asks for.' ),
		'export-personal-data.php' => __( 'Send someone the personal data that your site has about them.' ),
		'erase-personal-data.php'  => __( 'Remove the personal data that your site has about someone.' ),
		'theme-editor.php'         => __( 'Edit the files of your themes.' ),
		'plugin-editor.php'        => __( 'Edit the files of your plugins.' ),
		'ms-delete-site.php'       => __( 'Remove this site from the network.' ),
		'network.php'              => __( 'Run more than one site from this installation of WordPress.' ),
	);

	$items = array();
	foreach ( $submenu['tools.php'] ?? array() as $item ) {
		list( $title, $capability, $slug ) = $item;
		if ( 'tools.php' === $slug || ! current_user_can( $capability ) ) {
			continue;
		}
		// The page of a plugin has a slug without a file.
		$url            = menu_page_url( $slug, false );
		$items[ $slug ] = array(
			// Without the number of issues.
			'title'       => wp_admin_app_get_plain_text( preg_replace( '#<span.*</span>#s', '', $title ) ),
			'description' => $descriptions[ $slug ] ?? '',
			'url'         => $url ? html_entity_decode( $url, ENT_QUOTES, 'UTF-8' ) : admin_url( $slug ),
		);
	}
	return $items;
}
