<?php
/**
 * The design of the admin app: its stylesheets, and its colors.
 *
 * The toolbar, the admin menu and the backdrop of a screen have one color, which comes
 * from the color scheme of the user. That includes the schemes that plugins register.
 *
 * @package WordPress
 */

/**
 * Registers the color schemes with a light frame, and gives the default one the dark gray
 * of the block editor for its frame.
 *
 * @global stdClass[] $_wp_admin_css_colors The color schemes.
 */
function wp_admin_design_register_color_schemes() {
	global $_wp_admin_css_colors;

	if ( isset( $_wp_admin_css_colors['modern'] ) ) {
		$_wp_admin_css_colors['modern']->colors[0] = '#1e1e1e';
	}

	$suffix = ( is_rtl() ? '-rtl' : '' ) . ( SCRIPT_DEBUG ? '' : '.min' );
	// The content of a screen has the same colors as with the Modern scheme.
	$url   = admin_url( "css/colors/modern/colors$suffix.css" );
	$icons = array(
		'base'    => '#5a5a5a',
		'focus'   => '#1e1e1e',
		'current' => '#1e1e1e',
	);

	wp_admin_css_color( 'paper', _x( 'Paper', 'admin color scheme' ), $url, array( '#ebebeb', '#3858e9', '#b8b8b8', '#1e1e1e' ), $icons );
	wp_admin_css_color( 'stone', _x( 'Stone', 'admin color scheme' ), $url, array( '#d4d4d2', '#3858e9', '#a6a6a5', '#1e1e1e' ), $icons );
}
add_action( 'admin_init', 'wp_admin_design_register_color_schemes', 2 );

/**
 * Returns the colors of the frame for a color scheme.
 *
 * @param stdClass $scheme The color scheme, with its `colors`. The first is the background of the menu.
 * @return string Declarations of the custom properties in `admin-bar-design.css`.
 */
function wp_admin_design_get_scheme_styles( $scheme ) {
	$background = $scheme->colors[0] ?? '';
	if ( ! preg_match( '/^#[0-9a-f]{6}$/i', $background ) ) {
		$background = '#1e1e1e';
	}
	list( $red, $green, $blue ) = sscanf( $background, '#%02x%02x%02x' );

	$styles = array(
		'bg'     => $background,
		'accent' => sprintf( 'var(--wp-admin-theme-color, %s)', sanitize_hex_color( $scheme->colors[1] ?? '' ) ?? '#3858e9' ),
	);

	// The weights are how bright each color looks.
	if ( 0.299 * $red + 0.587 * $green + 0.114 * $blue > 150 ) {
		$styles['fg']             = '#1e1e1e';
		$styles['current-bg']     = "color-mix(in srgb, $background 20%, #fff)";
		$styles['current-fg']     = '#1e1e1e';
		$styles['current-shadow'] = '0 1px 2px rgb(0 0 0 / 0.08), 0 0 0 1px rgb(0 0 0 / 0.04)';
	}

	$css = '';
	foreach ( $styles as $name => $value ) {
		$css .= "--wp-admin-chrome-$name:$value;";
	}
	return $css;
}

/**
 * Returns the colors of the frame.
 *
 * In the admin, that is a rule for each color scheme, because the profile shows a
 * scheme as soon as the user picks it.
 *
 * @global stdClass[] $_wp_admin_css_colors The color schemes.
 *
 * @return string The CSS.
 */
function wp_admin_design_get_styles() {
	global $_wp_admin_css_colors;

	if ( ! is_admin() ) {
		$registered = $_wp_admin_css_colors;
		register_admin_color_schemes();
		wp_admin_design_register_color_schemes();
		$scheme = $_wp_admin_css_colors[ get_user_option( 'admin_color' ) ] ?? $_wp_admin_css_colors['modern'];
		// The site itself has no schemes.
		$_wp_admin_css_colors = $registered;
		return 'body{' . wp_admin_design_get_scheme_styles( $scheme ) . '}';
	}

	$css = '';
	foreach ( (array) $_wp_admin_css_colors as $name => $scheme ) {
		$css .= sprintf( 'body.admin-color-%s{%s}', sanitize_html_class( $name ), wp_admin_design_get_scheme_styles( $scheme ) );
	}
	return $css;
}

/**
 * Enqueues the stylesheet of the toolbar, and in the admin also the one of the menu
 * and the screens. A site without a toolbar has neither.
 */
function wp_admin_design_enqueue_styles() {
	if ( ! is_admin() && ! wp_style_is( 'admin-bar' ) ) {
		return;
	}

	$suffix = SCRIPT_DEBUG ? '' : '.min';
	$styles = array( 'admin-bar-design' => "/wp-includes/css/admin-bar-design$suffix.css" );
	if ( is_admin() ) {
		$styles['admin-design'] = "/wp-admin/css/admin-design$suffix.css";
		if ( wp_style_is( 'deprecated-media' ) ) {
			$styles['deprecated-media-design'] = "/wp-admin/css/deprecated-media-design$suffix.css";
		}
	}

	$dependencies = array( 'admin-bar', 'wp-theme' );
	foreach ( $styles as $handle => $path ) {
		// They work in both directions, so the build makes no other version for right-to-left languages.
		wp_enqueue_style( $handle, $path, $dependencies );
		$dependencies = array( 'admin-bar-design' );
	}
	wp_add_inline_style( 'admin-bar-design', wp_admin_design_get_styles() );
}
add_action( 'admin_enqueue_scripts', 'wp_admin_design_enqueue_styles' );
add_action( 'wp_enqueue_scripts', 'wp_admin_design_enqueue_styles' );

/**
 * Enqueues the stylesheet that gives the classes of core the values of the design system.
 *
 * The stylesheets of core are enqueued before the action, and those of plugins in it. So
 * this one is between them, and what a plugin changes still wins.
 */
function wp_admin_design_enqueue_core_classes() {
	$suffix = SCRIPT_DEBUG ? '' : '.min';
	// It works in both directions, like the ones above.
	wp_enqueue_style( 'admin-classes', "/wp-admin/css/admin-classes$suffix.css", array( 'colors', 'wp-theme' ) );
}
add_action( 'admin_enqueue_scripts', 'wp_admin_design_enqueue_core_classes', PHP_INT_MIN );

/**
 * Prints the script that keeps the toolbar in one line. The items of plugins that have no space are in a menu "More".
 *
 * It is right after the toolbar and not a file, so that nothing moves after the first paint. Without JavaScript, the
 * toolbar has more lines instead.
 */
function wp_admin_design_print_toolbar_script() {
	$settings = array(
		// The others are of plugins.
		'core'  => array( 'menu-toggle', 'wp-logo', 'my-sites', 'site-name', 'site-editor', 'customize', 'updates', 'command-palette', 'comments', 'new-content', 'preview', 'edit', 'view', 'archive', 'my-account', 'notifications', 'recovery-mode', 'search' ),
		'label' => _x( 'More', 'toolbar menu' ),
		'icon'  => _wp_admin_bar_icon( 'core-admin/more-horizontal' ),
	);
	$script   = (string) file_get_contents( ABSPATH . WPINC . '/js/admin-bar-more' . wp_scripts_get_suffix() . '.js' );
	wp_print_inline_script_tag( $script . "\nwpAdminBarMore( " . wp_json_encode( $settings, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . " );\n//# sourceURL=" . rawurlencode( __FUNCTION__ ) );
}
add_action( 'wp_after_admin_bar_render', 'wp_admin_design_print_toolbar_script' );
