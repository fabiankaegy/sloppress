<?php
/**
 * Activates the project and what the toolbar of Storybook chose, without saving it.
 *
 * It runs before WordPress, which allows filters as soon as `plugin.php` is there.
 */

require_once ABSPATH . 'wp-includes/plugin.php';

$globals = ( $story['globals'] ?? json_decode( $_SERVER['HTTP_X_STORY_GLOBALS'] ?? '', true ) ?? array() ) + array(
	'theme'     => $config['theme'],
	'variation' => '',
	'locale'    => '',
	'direction' => '',
);

// Themes stay where they are. The first folder with a theme wins, and that of the project comes first.
$find_theme = static function ( string $slug ) use ( $config ): string {
	foreach ( $config['themes'] as $root ) {
		if ( is_file( "$root/$slug/style.css" ) ) {
			return $root;
		}
	}
	return $config['themes'][0];
};
$stylesheet = is_file( $find_theme( $globals['theme'] ) . "/{$globals['theme']}/style.css" ) ? $globals['theme'] : $config['theme'];
preg_match( '/^[ \t\/*#@]*Template:(.*)$/mi', (string) file_get_contents( $find_theme( $stylesheet ) . "/$stylesheet/style.css", false, null, 0, 8192 ), $matches );
$template = trim( $matches[1] ?? '' ) ?: $stylesheet;

add_filter( 'pre_option_stylesheet', static fn () => $stylesheet );
add_filter( 'pre_option_template', static fn () => $template );
add_filter( 'pre_option_stylesheet_root', static fn () => $find_theme( $stylesheet ) );
add_filter( 'pre_option_template_root', static fn () => $find_theme( $template ) );
$wp_theme_directories = $config['themes'];
add_filter( 'theme_root_uri', static fn () => WP_CONTENT_URL . '/themes' );
add_filter( 'pre_option_active_plugins', static fn () => $config['plugins'] );
add_filter( 'show_admin_bar', '__return_false' );
// Images of the web, such as avatars, would make pictures of stories different each time.
add_filter( 'pre_option_show_avatars', static fn () => '0' );

// WordPress only knows this from its own translations, which may not be there.
if ( ! $globals['direction'] && preg_match( '/^(ar|ary|arq|azb|ckb|dv|fa|haz|he|ps|skr|snd|ug|ur|yi)(_|$)/', $globals['locale'] ) ) {
	$globals['direction'] = 'rtl';
}
if ( $globals['locale'] ) {
	add_filter( 'pre_option_WPLANG', static fn () => $globals['locale'] );
}
if ( $globals['direction'] ) {
	add_action(
		'after_setup_theme',
		static function () use ( $globals ): void {
			$GLOBALS['wp_locale']->text_direction = $globals['direction'];
			wp_styles()->text_direction           = $globals['direction'];
		},
		0
	);
}
if ( $globals['variation'] ) {
	// A style variation is what the user of a site would choose in the Styles panel.
	add_filter(
		'wp_theme_json_data_user',
		static function ( $data ) use ( $globals ) {
			$variation = WP_Storybook\get_variations()[ $globals['variation'] ] ?? array();
			return $data->update_with( array_intersect_key( $variation, array_flip( array( 'version', 'settings', 'styles' ) ) ) );
		}
	);
	// The editor reads them from the post that they would be in.
	add_filter(
		'rest_request_after_callbacks',
		static function ( $response, $handler, $request ) use ( $globals ) {
			if ( $response instanceof WP_REST_Response && preg_match( '#^/wp/v2/global-styles/\d+$#', $request->get_route() ) && 'GET' === $request->get_method() ) {
				$variation = WP_Storybook\get_variations()[ $globals['variation'] ] ?? array();
				$response->set_data( array_intersect_key( $variation, array_flip( array( 'settings', 'styles' ) ) ) + $response->get_data() );
			}
			return $response;
		},
		10,
		3
	);
}
// Stories open no other pages, and look the same in all browsers.
add_filter( 'wp_speculation_rules_configuration', '__return_null' );
add_action(
	'init',
	static function (): void {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		// Stories have the names that go with the files. Another version of WordPress has the same stories then.
		remove_filter( 'default_template_types', 'wp_name_block_template_types', 1 );
	}
);
// The editor belongs to an administrator. Everything on this server is only for the person who started it.
if ( ( isset( $view ) && 'editor' === $view ) || str_starts_with( $path, '/wp-json/' ) || isset( $_GET['rest_route'] ) ) {
	add_filter( 'determine_current_user', static fn () => 1, 100 );
}
