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
 * Returns the design-system brand color tokens (`--wpds-color-*` and legacy accent variables)
 * for a color scheme, precomputed from `@wordpress/theme`'s `buildAccentRamp()` so the
 * admin app matches every scheme without loading `@wordpress/theme` in JavaScript.
 *
 * @since 7.3.0
 *
 * @param string $name The color scheme key, such as `sunrise`.
 * @return string CSS custom property declarations.
 */
function wp_admin_design_get_brand_styles( $name ) {
	$ramps = array(
		'modern'    => array( '#3858e9', '56, 88, 233', '#2145e6', '33, 69, 230', '#183ad6', '24, 58, 214', '#ebeffa', '#e4e9f7', '#3858e9', '#2d48d9', '#eff0f2', '#3858e9', '#0b0070', '#b0bcdb', '#3858e9', '#2336c7' ),
		'fresh'     => array( '#006daa', '0, 109, 170', '#005d91', '0, 93, 144', '#004c77', '0, 76, 119', '#e4f1fd', '#daebfa', '#006daa', '#005e9a', '#eef0f2', '#006daa', '#001f44', '#a0c1dd', '#006daa', '#004e89' ),
		'midnight'  => array( '#bf332b', '191, 51, 43', '#aa2d26', '170, 45, 38', '#952822', '149, 40, 34', '#fbebe9', '#f8e4e1', '#bf332b', '#ae201c', '#f2efef', '#bf332b', '#470000', '#deb2ab', '#bf332b', '#9c0007' ),
		'coffee'    => array( '#916745', '145, 103, 69', '#805b3d', '128, 91, 61', '#6e4e35', '110, 78, 53', '#fbece1', '#f7e6d8', '#916745', '#825937', '#f8f6f5', '#8c6241', '#361300', '#dcbca3', '#8c6241', '#6e4625' ),
		'ocean'     => array( '#567958', '86, 121, 88', '#4b6a4d', '75, 106, 77', '#415b42', '65, 91, 66', '#dcf7dd', '#cff3d0', '#567958', '#486b4b', '#f6f9f6', '#527454', '#042609', '#a1cea3', '#527454', '#365838' ),
		'blue'      => array( '#437aa8', '67, 122, 168', '#3c6d96', '60, 109, 150', '#346084', '52, 96, 132', '#e7f1fa', '#deebf6', '#437aa8', '#356c99', '#fff', '#39709d', '#001f46', '#aec5da', '#39709d', '#1a537e' ),
		'ectoplasm' => array( '#606e00', '96, 110, 0', '#4a5400', '74, 85, 0', '#333b00', '51, 59, 0', '#e4f989', '#def385', '#606e00', '#536000', '#eef3df', '#606e00', '#1b2200', '#b5c381', '#606e00', '#455100' ),
		'sunrise'   => array( '#ad631e', '173, 99, 30', '#97571a', '151, 87, 26', '#824a16', '130, 74, 22', '#fdebde', '#fbe4d3', '#ad631e', '#9d5504', '#fff', '#a1580c', '#371100', '#e2b99b', '#a1580c', '#813b00' ),
		'light'     => array( '#007cba', '0, 124, 186', '#006ba0', '0, 107, 161', '#005a87', '0, 90, 135', '#e3f2fd', '#d9ecfa', '#007cba', '#006ca9', '#fff', '#0071ae', '#002041', '#a5c7e1', '#0071ae', '#00528b' ),
	);

	// Paper and Stone reuse Modern's brand accent.
	if ( 'paper' === $name || 'stone' === $name ) {
		$name = 'modern';
	}

	if ( isset( $ramps[ $name ] ) ) {
		list(
			$primary, $rgb, $d10, $d10_rgb, $d20, $d20_rgb,
			$surface1, $surface4, $bg_fill1, $bg_fill2, $fg_fill,
			$fg_surface3, $fg_surface4, $stroke1, $stroke3, $stroke4
		) = $ramps[ $name ];

		return "--wp-admin-theme-color:$primary;"
			. "--wp-admin-theme-color--rgb:$rgb;"
			. "--wp-admin-theme-color-darker-10:$d10;"
			. "--wp-admin-theme-color-darker-10--rgb:$d10_rgb;"
			. "--wp-admin-theme-color-darker-20:$d20;"
			. "--wp-admin-theme-color-darker-20--rgb:$d20_rgb;"
			. '--wp-components-color-accent:var(--wp-admin-theme-color);'
			. '--wp-components-color-accent-darker-10:var(--wp-admin-theme-color-darker-10);'
			. '--wp-components-color-accent-darker-20:var(--wp-admin-theme-color-darker-20);'
			. '--wp-components-color-accent-inverted:var(--wpds-color-foreground-interactive-brand-strong);'
			. "--wpds-color-background-surface-brand:$surface1;"
			. "--wpds-color-background-interactive-brand-weak-active:$surface4;"
			. "--wpds-color-background-interactive-brand-strong:$bg_fill1;"
			. "--wpds-color-background-interactive-brand-strong-active:$bg_fill2;"
			. "--wpds-color-background-thumb-brand-strong:$fg_fill;"
			. "--wpds-color-foreground-interactive-brand-strong:$fg_fill;"
			. "--wpds-color-foreground-interactive-brand-strong-active:$fg_fill;"
			. "--wpds-color-foreground-interactive-brand:$fg_surface3;"
			. "--wpds-color-foreground-interactive-brand-active:$fg_surface4;"
			. "--wpds-color-background-indicator-brand:$stroke3;"
			. "--wpds-color-background-thumb-brand:$stroke3;"
			. "--wpds-color-background-thumb-brand-active:$stroke3;"
			. "--wpds-color-stroke-focus:$stroke3;"
			. "--wpds-color-stroke-interactive-brand:$stroke3;"
			. "--wpds-color-stroke-surface-brand-strong:$stroke3;"
			. "--wpds-color-stroke-surface-brand:$stroke1;"
			. "--wpds-color-stroke-interactive-brand-active:$stroke4;";
	}

	/*
	 * Custom plugin color scheme: do not guess `--wp-admin-theme-color` from `$scheme->colors`,
	 * where index 1 is a menu color in 4-color schemes. Derive the design-system tokens from
	 * whatever `--wp-admin-theme-color` the plugin sets, falling back to Modern blue.
	 */
	$accent = 'var(--wp-admin-theme-color,#3858e9)';
	return "--wp-components-color-accent:$accent;"
		. "--wp-components-color-accent-darker-10:var(--wp-admin-theme-color-darker-10,color-mix(in srgb,$accent 88%,#000));"
		. "--wp-components-color-accent-darker-20:var(--wp-admin-theme-color-darker-20,color-mix(in srgb,$accent 76%,#000));"
		. "--wpds-color-background-interactive-brand-strong:$accent;"
		. "--wpds-color-background-interactive-brand-strong-active:color-mix(in srgb,$accent 88%,#000);"
		. "--wpds-color-foreground-interactive-brand:$accent;"
		. "--wpds-color-foreground-interactive-brand-active:color-mix(in srgb,$accent 72%,#000);"
		. "--wpds-color-background-indicator-brand:$accent;"
		. "--wpds-color-background-thumb-brand:$accent;"
		. "--wpds-color-background-thumb-brand-active:$accent;"
		. "--wpds-color-stroke-focus:$accent;"
		. "--wpds-color-stroke-interactive-brand:$accent;"
		. "--wpds-color-stroke-surface-brand-strong:$accent;"
		. "--wpds-color-stroke-interactive-brand-active:color-mix(in srgb,$accent 84%,#000);"
		. "--wpds-color-stroke-surface-brand:color-mix(in srgb,$accent 35%,#fff);"
		. "--wpds-color-background-surface-brand:color-mix(in srgb,$accent 10%,#fff);"
		. "--wpds-color-background-interactive-brand-weak-active:color-mix(in srgb,$accent 15%,#fff);";
}

/**
 * Returns the colors of the frame for a color scheme.
 *
 * @param stdClass $scheme The color scheme, with its `colors`. The first is the background of the menu.
 * @param string   $name   Optional. The color scheme key. Default empty string.
 * @return string Declarations of the custom properties in `admin-bar-design.css`.
 */
function wp_admin_design_get_scheme_styles( $scheme, $name = '' ) {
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
	foreach ( $styles as $prop => $value ) {
		$css .= "--wp-admin-chrome-$prop:$value;";
	}
	if ( '' !== $name ) {
		$css .= wp_admin_design_get_brand_styles( $name );
	}
	return $css;
}

/**
 * Returns the colors of the frame.
 *
 * On Profile, that is a rule for each color scheme, because the profile shows a
 * scheme as soon as the user picks it. Other admin screens only need the user's
 * current scheme.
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

	$screen     = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	$is_profile = $screen && in_array( $screen->base, array( 'profile', 'profile-network' ), true );
	if ( ! $is_profile ) {
		$name = sanitize_html_class( get_user_option( 'admin_color' ), 'modern' );
		if ( ! isset( $_wp_admin_css_colors[ $name ] ) ) {
			$name = isset( $_wp_admin_css_colors['modern'] ) ? 'modern' : '';
		}
		if ( '' === $name ) {
			return '';
		}
		return sprintf(
			'body.admin-color-%s{%s}',
			sanitize_html_class( $name ),
			wp_admin_design_get_scheme_styles( $_wp_admin_css_colors[ $name ], $name )
		);
	}

	$css = '';
	foreach ( (array) $_wp_admin_css_colors as $name => $scheme ) {
		$css .= sprintf( 'body.admin-color-%s{%s}', sanitize_html_class( $name ), wp_admin_design_get_scheme_styles( $scheme, $name ) );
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
		if ( function_exists( 'get_current_screen' ) && get_current_screen()?->is_block_editor() ) {
			$styles['editor-design'] = "/wp-admin/css/editor-design$suffix.css";
		}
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
 * Prints the script that keeps the toolbar in one line. The items of plugins that have no space are in a menu "More".
 *
 * It is right after the toolbar and not a file, so that nothing moves after the first paint. Without JavaScript, the
 * toolbar has more lines instead.
 */
function wp_admin_design_print_toolbar_script() {
	$settings = array(
		// These always stay. The others are those of plugins, and the links `view`, `preview` and `archive`,
		// such as "View Post", which have no icon, so a phone has no space for them.
		'core'  => array( 'menu-toggle', 'wp-logo', 'my-sites', 'site-name', 'site-editor', 'customize', 'updates', 'command-palette', 'comments', 'new-content', 'edit', 'my-account', 'notifications', 'recovery-mode', 'search' ),
		'label' => _x( 'More', 'toolbar menu' ),
	);
	echo '<template id="wp-admin-bar-more-icon">' . _wp_admin_bar_icon( 'core-admin/more-horizontal' ) . '</template>';
	$script = (string) file_get_contents( ABSPATH . WPINC . '/js/admin-bar-more' . wp_scripts_get_suffix() . '.js' );
	wp_print_inline_script_tag(
		$script . "\nwpAdminBarMore( " . wp_json_encode( $settings, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . " );\n//# sourceURL=" . rawurlencode( __FUNCTION__ ),
		// The app does not run a script with such an ID again when it opens another screen.
		array( 'id' => 'wp-admin-app-toolbar' )
	);
}
add_action( 'wp_after_admin_bar_render', 'wp_admin_design_print_toolbar_script' );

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
