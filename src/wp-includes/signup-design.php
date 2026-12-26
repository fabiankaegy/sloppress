<?php
/**
 * The page around the forms of `wp-signup.php` and `wp-activate.php`.
 *
 * Both are pages of the site, with the header and the footer of the theme. A block theme has none in PHP, so it gets the
 * page of the login. Other themes keep theirs, because their styles were made for it.
 *
 * @package WordPress
 * @subpackage Login
 * @since 7.3.0
 */

/**
 * Checks if a page has the design of the login.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $name 'wp-signup' or 'wp-activate'.
 * @return bool Whether it has.
 */
function _wp_has_signup_design( $name ) {
	static $results = array();

	if ( ! isset( $results[ $name ] ) ) {
		$is_default = wp_is_block_theme() && '' === locate_template( array( "header-$name.php", "footer-$name.php" ) );

		/**
		 * Filters whether the pages for a new account and its activation have the design of the login.
		 *
		 * @since 7.3.0
		 *
		 * @param bool   $use_design Whether they do. Default true for a block theme without a header or footer for them.
		 * @param string $name       'wp-signup' or 'wp-activate'.
		 */
		$results[ $name ] = (bool) apply_filters( 'use_signup_design', $is_default, $name );
	}
	return $results[ $name ];
}

/**
 * Prints everything before the form. All hooks of a page of the site run, because plugins add a captcha with them.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $name 'wp-signup' or 'wp-activate'.
 */
function _wp_signup_header( $name ) {
	if ( ! _wp_has_signup_design( $name ) ) {
		get_header( $name );
		return;
	}

	require_once __DIR__ . '/login-design.php';
	$logo    = _wp_get_login_site_logo();
	$classes = array_filter( array( 'login', 'wp-signup-page', $logo ? 'login-site-logo' : '', $logo && $logo['is_light'] ? 'login-light-logo' : '' ) );

	remove_action( 'wp_head', 'wpmu_signup_stylesheet' );
	remove_action( 'wp_head', 'wpmu_activate_stylesheet' );
	// After the styles of the theme.
	add_action( 'wp_enqueue_scripts', static fn() => wp_enqueue_style( 'signup-design' ), 100 );

	// The theme prints the title with its templates, and none of them is used here.
	remove_action( 'wp_head', '_wp_render_title_tag', 1 );
	remove_action( 'wp_head', '_block_template_render_title_tag', 1 );

	/** This action is documented in wp-includes/general-template.php */
	do_action( 'get_header', $name, array() );
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
	<title><?php echo wp_get_document_title(); ?></title>
	<?php wp_head(); ?>
</head>
<body <?php body_class( $classes ); ?>>
	<?php wp_body_open(); ?>
	<div id="login">
		<?php
		/** This filter is documented in wp-login.php */
		$url = apply_filters( 'login_headerurl', $logo ? home_url( '/' ) : __( 'https://wordpress.org/' ) );
		/** This filter is documented in wp-login.php */
		$text = apply_filters( 'login_headertext', $logo ? get_bloginfo( 'name', 'display' ) : __( 'Powered by WordPress' ) );
		if ( $logo ) {
			$text = str_replace( '%s', esc_attr( wp_strip_all_tags( $text ) ), $logo['html'] );
		}
		?>
		<p class="wp-login-logo"><a href="<?php echo esc_url( $url ); ?>"><?php echo $text; ?></a></p>
	<?php
}

/**
 * Prints everything after the form.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $name 'wp-signup' or 'wp-activate'.
 */
function _wp_signup_footer( $name ) {
	if ( ! _wp_has_signup_design( $name ) ) {
		get_footer( $name );
		return;
	}

	/** This action is documented in wp-includes/general-template.php */
	do_action( 'get_footer', $name, array() );
	?>
		<p id="backtoblog">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>">
				<?php
				/* translators: %s: Site title. */
				printf( _x( '&larr; Go to %s', 'site' ), get_bloginfo( 'title', 'display' ) );
				?>
			</a>
		</p>
		<?php the_privacy_policy_link( '<div class="privacy-policy-page-link">', '</div>' ); ?>
	</div>
	<?php wp_footer(); ?>
</body>
</html>
	<?php
}
