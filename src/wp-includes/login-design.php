<?php
/**
 * The design of the login screens.
 *
 * The screens have a stylesheet of their own, with the values of the components of the design system. A site that changed
 * how the login looks keeps the stylesheets that its changes were made for.
 *
 * @package WordPress
 * @subpackage Login
 */

/**
 * Where the stylesheets go in the head of the login screen.
 *
 * @since 7.3.0
 * @access private
 */
const WP_LOGIN_STYLES_PLACE = '<!-- login styles -->';

/**
 * Runs the hooks for the head of the login screen, and returns what they print.
 *
 * What plugins print is only known after their hooks ran, so the place of the stylesheets is empty until then.
 *
 * @since 7.3.0
 * @access private
 *
 * @return string The markup, with a placeholder for the stylesheets.
 */
function _wp_get_login_head() {
	$place = static function () {
		echo WP_LOGIN_STYLES_PLACE;
	};

	$has_place = remove_action( 'login_head', 'print_admin_styles', 9 );
	if ( $has_place ) {
		add_action( 'login_head', $place, 9 );
	}

	ob_start();
	/**
	 * Enqueues scripts and styles for the login page.
	 *
	 * @since 3.1.0
	 */
	do_action( 'login_enqueue_scripts' );

	/**
	 * Fires in the login page header after scripts are enqueued.
	 *
	 * @since 2.1.0
	 */
	do_action( 'login_head' );
	$head = ob_get_clean();

	if ( $has_place ) {
		remove_action( 'login_head', $place, 9 );
		add_action( 'login_head', 'print_admin_styles', 9 );
	}
	return $head;
}

/**
 * Prints the head of the login screen, with the stylesheets that fit to how the site changed it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string   $head         What `_wp_get_login_head()` returned.
 * @param string[] $body_classes The classes of the body.
 * @return string 'default' for the design of WordPress, 'logo' for the same with a logo of the site, or 'custom'.
 */
function _wp_print_login_head( $head, $body_classes ) {
	if ( ! str_contains( $head, WP_LOGIN_STYLES_PLACE ) ) {
		// The site prints its stylesheets on its own.
		echo $head;
		return 'custom';
	}

	$look = _wp_get_login_look( $head, $body_classes );
	if ( 'custom' !== $look ) {
		// `login` is now only a name for the new stylesheet, so that what plugins add to it is still there.
		wp_styles()->registered['login']->src  = false;
		wp_styles()->registered['login']->deps = array( 'login-design' );
		// See `_wp_can_login_change_in_place()`.
		wp_style_add_data( 'login-design', 'has_scripts', str_contains( $head, '<script' ) );
	}

	ob_start();
	print_admin_styles();
	echo str_replace( WP_LOGIN_STYLES_PLACE, ob_get_clean(), $head );

	return $look;
}

/**
 * Finds out how much a site changed the look of the login screen, from the CSS that it has there.
 *
 * Its CSS was made for the stylesheets of before. So it only gets the new design when that CSS is about something else:
 * the logo, or what a plugin adds, such as a captcha. When that is not certain, it keeps what it has.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string   $head         What the hooks printed into the head.
 * @param string[] $body_classes The classes of the body.
 * @return string 'default', 'logo' or 'custom'.
 */
function _wp_get_login_look( $head, $body_classes ) {
	$styles = wp_styles();
	$login  = $styles->registered['login'] ?? null;
	$css    = null;

	// A plugin can replace the stylesheet, or take it away.
	if ( $login && in_array( 'login', $styles->queue, true ) && str_starts_with( (string) $login->src, '/wp-admin/css/login' ) ) {
		$css = _wp_get_login_css( $head );
	}

	$changes = null === $css
		? array(
			'design' => true,
			'logo'   => false,
		)
		: _wp_get_login_css_changes( $css, $body_classes );

	/**
	 * Filters whether the login screens have the design of WordPress.
	 *
	 * By default, they do when the CSS of the site and its plugins changes nothing about the page or its forms. A logo or
	 * the styles of a field that a plugin adds do not count. Without the design, the stylesheets are the ones from before.
	 *
	 * @since 7.3.0
	 *
	 * @param bool $use_design Whether to use the design of WordPress.
	 */
	if ( ! apply_filters( 'use_login_design', ! $changes['design'] ) ) {
		return 'custom';
	}
	return $changes['logo'] ? 'logo' : 'default';
}

/**
 * Collects the CSS that a site and its plugins have on the login screen.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $head What the hooks printed into the head.
 * @return string|null The CSS, or null when something in it can not be read.
 */
function _wp_get_login_css( $head ) {
	$styles = wp_styles();
	$css    = '';
	$urls   = array();

	$handles = $styles->queue;
	$seen    = array();
	while ( $handles ) {
		$handle = array_shift( $handles );
		if ( isset( $seen[ $handle ] ) || ! isset( $styles->registered[ $handle ] ) ) {
			continue;
		}
		$seen[ $handle ] = true;
		$style           = $styles->registered[ $handle ];
		$handles         = array_merge( $handles, $style->deps );
		$css            .= implode( "\n", (array) ( $style->extra['after'] ?? array() ) ) . "\n";
		if ( $style->src && 'print' !== $style->args ) {
			$urls[] = $style->src;
		}
	}

	$tags = new WP_HTML_Tag_Processor( $head );
	while ( $tags->next_tag() ) {
		if ( 'STYLE' === $tags->get_tag() ) {
			$css .= $tags->get_modifiable_text() . "\n";
		} elseif ( 'LINK' === $tags->get_tag()
			&& in_array( 'stylesheet', preg_split( '/\s+/', strtolower( (string) $tags->get_attribute( 'rel' ) ) ), true )
			&& 'print' !== $tags->get_attribute( 'media' )
		) {
			$urls[] = (string) $tags->get_attribute( 'href' );
		}
	}

	foreach ( $urls as $url ) {
		$file = _wp_get_login_css_file( $url );
		if ( null === $file ) {
			return null;
		}
		$css .= $file . "\n";
	}
	return $css;
}

/**
 * Reads a stylesheet of the login screen.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $url The address.
 * @return string|null The CSS, nothing for the stylesheets of WordPress and for fonts, or null when it can not be read.
 */
function _wp_get_login_css_file( $url ) {
	// These only have the files of a font.
	if ( preg_match( '#^(https?:)?//(fonts\.googleapis\.com|fonts\.bunny\.net|use\.typekit\.net)/#', $url ) ) {
		return '';
	}

	$url = preg_replace( '/[?#].*$/', '', $url );
	if ( str_starts_with( $url, '//' ) || ! str_starts_with( $url, '/' ) ) {
		$url     = preg_replace( '#^(https?:)?//#', '', $url );
		$folders = array(
			WP_PLUGIN_DIR  => plugins_url(),
			WP_CONTENT_DIR => content_url(),
			ABSPATH        => site_url(),
		);
	} else {
		// Without a host, it is the path of a file of WordPress, or a path on this site.
		$folders = array(
			WP_CONTENT_DIR => (string) parse_url( content_url(), PHP_URL_PATH ),
			ABSPATH        => str_starts_with( $url, '/wp-' ) ? '' : (string) parse_url( site_url(), PHP_URL_PATH ),
		);
	}

	foreach ( $folders as $folder => $folder_url ) {
		$folder_url = trailingslashit( preg_replace( '#^(https?:)?//#', '', $folder_url ) );
		if ( ! str_starts_with( $url, $folder_url ) ) {
			continue;
		}
		$folder = realpath( $folder );
		$file   = $folder ? realpath( $folder . '/' . rawurldecode( substr( $url, strlen( $folder_url ) ) ) ) : false;
		if ( ! $file || ! str_ends_with( $file, '.css' ) ) {
			return null;
		}
		foreach ( array( ABSPATH . 'wp-admin', ABSPATH . WPINC ) as $core ) {
			if ( str_starts_with( $file, realpath( $core ) . DIRECTORY_SEPARATOR ) ) {
				return '';
			}
		}
		// What is this large is not only for a field.
		return filesize( $file ) < 200 * KB_IN_BYTES ? (string) file_get_contents( $file ) : null;
	}
	return null;
}

/**
 * Checks what CSS changes on the login screen.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string   $css          The CSS.
 * @param string[] $body_classes The classes of the body.
 * @return bool[] Whether it changes the `design` of the page or its forms, and the `logo`.
 */
function _wp_get_login_css_changes( $css, $body_classes ) {
	$changes = array(
		'design' => false,
		'logo'   => false,
	);

	$css = preg_replace( '#/\*.*?\*/#s', '', $css );
	// Another file. Only those with fonts are not about the design.
	if ( preg_match( '#@import(?!\s*(url\()?\s*["\']?(https?:)?//(fonts\.googleapis\.com|fonts\.bunny\.net|use\.typekit\.net)/)#i', $css ) ) {
		$changes['design'] = true;
	}
	// Texts and addresses can have any character.
	$css = preg_replace( array( '/"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'/s', '/url\([^)]*\)/i' ), array( '""', 'url()' ), $css );
	$css = preg_replace( '/@(?:import|charset|namespace|layer)[^;{}]*;/i', '', $css );
	$css = preg_replace( '/@(?:-\w+-)?(?:keyframes|font-face|property|counter-style|page)[^{}]*(\{(?:[^{}]++|(?1))*\})/i', '', (string) $css );

	// From the innermost rules to the ones around them. What is in a rule after its rules are gone is nested CSS.
	do {
		$css = preg_replace_callback(
			'/([^{}]*)\{([^{}]*)\}/',
			static function ( $matches ) use ( &$changes, $body_classes ) {
				$selectors = trim( $matches[1], " \t\r\n\f\0" );
				$content   = trim( $matches[2], " \t\r\n\f" );
				$has_rules = str_contains( $content, "\0" );
				if ( str_starts_with( $selectors, '@' ) ) {
					$changes['design'] = $changes['design'] || '' !== trim( $content, "\0 \t\r\n\f" );
				} elseif ( $has_rules || str_contains( $selectors, ';' ) || str_contains( $selectors, '&' ) ) {
					$changes['design'] = true;
				} else {
					foreach ( _wp_get_login_rule_changes( $selectors, $content, $body_classes ) as $change ) {
						$changes[ $change ] = true;
					}
				}
				return "\0";
			},
			(string) $css,
			-1,
			$count
		);
	} while ( $count && ! $changes['design'] );

	return $changes;
}

/**
 * Checks what one rule changes on the login screen.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string   $selectors    The selectors.
 * @param string   $declarations The declarations.
 * @param string[] $body_classes The classes of the body.
 * @return string[] What it changes: 'design' or 'logo'.
 */
function _wp_get_login_rule_changes( $selectors, $declarations, $body_classes ) {
	preg_match_all( '/(?:^|;)\s*([a-z-]+)\s*:/i', $declarations, $properties );
	$properties = array_filter( array_map( 'strtolower', $properties[1] ), static fn( $property ) => ! str_starts_with( $property, '--' ) );
	if ( ! $properties ) {
		return array();
	}
	$has_look = (bool) preg_grep( '/^(-webkit-)?(appearance|background|border|box-shadow|color$|font|opacity|text-shadow)/', $properties );

	$form_ids     = array( 'loginform', 'lostpasswordform', 'registerform', 'resetpassform', 'language-switcher', 'user_login', 'user_pass', 'user_email', 'pass1', 'pass2', 'rememberme', 'wp-submit' );
	$form_classes = array( 'input', 'password-input', 'button', 'button-primary', 'button-secondary', 'button-large' );
	// What is only around something else, so it says nothing about whose part it is.
	$places  = array( 'user-pass-wrap', 'wp-pwd', 'forgetmenot', 'submit', 'user-pass1-wrap', 'user-pass2-wrap', 'wp-core-ui' );
	$changes = array();

	array_push( $body_classes, 'js', 'no-js' );

	preg_match_all( '/(?:[^,()]|(\((?:[^()]++|(?1))*\)))+/', $selectors, $list );
	foreach ( $list[0] as $selector ) {
		if ( preg_match( '/:(is|where|matches|-webkit-any|-moz-any)\(/i', $selector ) ) {
			// Nobody writes this for a logo, so it is not worth to find out what it matches.
			$changes[] = 'design';
			continue;
		}
		// The rest of the functions, the states and the attributes do not decide about whose part it is.
		$selector = preg_replace( array( '/(\((?:[^()]++|(?1))*\))/', '/::?[a-z-]+/i', '/\[[^\]]*\]/' ), '', $selector );
		$parts    = preg_split( '/[\s>+~]+/', trim( $selector, " \t\r\n\f>+~" ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! $parts ) {
			// Only something like `:root`.
			$changes[] = 'design';
			continue;
		}

		$is_foreign = false;
		foreach ( $parts as $index => $part ) {
			$is_subject = count( $parts ) - 1 === $index;
			preg_match( '/^[a-z][a-z0-9-]*/i', $part, $element );
			preg_match_all( '/#([\w-]+)/', $part, $ids );
			preg_match_all( '/\.([\w-]+)/', $part, $classes );
			$element = strtolower( $element[0] ?? '' );
			$names   = array_diff( array_merge( $ids[1], $classes[1] ), array( 'login' ), $body_classes );

			$is_page = in_array( $element, array( 'html', 'body' ), true ) || in_array( 'login', $ids[1], true ) || ( ! $names && $classes[1] ) || ( '*' === $part && ! $is_foreign );
			if ( $is_page ) {
				if ( $is_subject ) {
					$changes[] = 'design';
				}
				continue;
			}

			if ( 'h1' === $element || in_array( 'wp-login-logo', $names, true ) ) {
				// The title is an `h1` too, so only what is in it can be the logo.
				$changes[] = $is_subject && ! in_array( 'wp-login-logo', $names, true ) ? 'design' : 'logo';
				break;
			}

			if ( ! $is_subject ) {
				$is_foreign = $is_foreign || array_diff( $names, $form_ids, $form_classes, $places );
				continue;
			}

			$is_form_part = array_intersect( $names, $form_ids )
				|| ( ! $is_foreign
					&& ! array_diff( $names, $form_classes )
					&& ( $names || in_array( $element, array( 'form', 'label', 'input', 'select', 'textarea', 'button' ), true ) )
				);
			if ( $is_form_part && $has_look ) {
				$changes[] = 'design';
			}
		}
	}
	return $changes;
}

/**
 * Checks if the login screen has the design of WordPress. This is known when the head is printed.
 *
 * @since 7.3.0
 * @access private
 *
 * @return bool Whether it does.
 */
function _wp_has_login_design() {
	return wp_style_is( 'login-design', 'done' );
}

/**
 * Returns the button that shows a password.
 *
 * `user-profile.js` changes the class of the element in it, which decides about the icon.
 *
 * @since 7.3.0
 * @access private
 *
 * @param bool $is_shown Whether the password is visible at first.
 * @return string The button.
 */
function _wp_get_login_password_toggle( $is_shown = false ) {
	return sprintf(
		'<button type="button" class="button button-secondary wp-hide-pw hide-if-no-js" data-toggle="0" aria-label="%s"><span class="dashicons %s" aria-hidden="true">%s</span></button>',
		$is_shown ? esc_attr__( 'Hide password' ) : esc_attr__( 'Show password' ),
		$is_shown ? 'dashicons-hidden' : 'dashicons-visibility',
		_wp_has_login_design()
			? wp_get_icon( 'core-admin/seen', array( 'class' => 'login-icon-show' ) ) . wp_get_icon( 'core-admin/unseen', array( 'class' => 'login-icon-hide' ) )
			: ''
	);
}

/**
 * Returns the button that explains a field of the login screen.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $content The explanation.
 * @param string $id      The ID of the explanation.
 * @return string The button with the explanation.
 */
function _wp_get_login_toggletip( $content, $id ) {
	$toggletip = wp_get_toggletip(
		$content,
		array(
			'id'    => $id,
			'label' => __( 'Help' ),
		)
	);
	if ( ! _wp_has_login_design() ) {
		return $toggletip;
	}
	return preg_replace_callback(
		'/<span[^>]* class="dashicons [^>]*>/',
		static fn( $matches ) => $matches[0] . wp_get_icon( str_contains( $matches[0], 'dashicons-no-alt' ) ? 'core-admin/close' : 'core-admin/help' ),
		$toggletip
	);
}

/**
 * Prints a message of the login screen.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $message The message, with its paragraphs.
 * @param array  $args    The arguments of wp_admin_notice().
 */
function _wp_print_login_notice( $message, $args ) {
	$has_icon = _wp_has_login_design() && ! in_array( 'login-instructions', $args['additional_classes'] ?? array(), true );

	ob_start();
	wp_admin_notice(
		$has_icon ? '<div class="login-notice-text">' . $message . '</div>' : $message,
		$args
	);
	$notice = ob_get_clean();

	if ( $has_icon ) {
		// It does not go through `wp_admin_notice()`, which removes every SVG.
		$icons  = array(
			'error'   => 'core/error',
			'warning' => 'core/caution',
			'success' => 'core/published',
		);
		$icon   = wp_get_icon( $icons[ $args['type'] ] ?? 'core/info' );
		$notice = str_replace( '<div class="login-notice-text">', $icon . '<div class="login-notice-text">', $notice );
	}
	echo $notice;
}

/**
 * Returns what is between two links below a form. The design has space there, and no line.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $separator The value of the filter `login_link_separator`.
 * @return string The separator.
 */
function _wp_get_login_link_separator( $separator ) {
	return ' | ' === $separator && _wp_has_login_design() ? '' : $separator;
}

/**
 * Returns the text of the link that leads from another form to the login.
 *
 * "Log in" alone reads like the button of the form.
 *
 * @since 7.3.0
 * @access private
 *
 * @return string The text.
 */
function _wp_get_back_to_login_text() {
	$text = __( 'Back to log in' );
	// Without a translation, the short text is better than one in English.
	$is_known = 'Back to log in' !== $text || str_starts_with( determine_locale(), 'en' );
	return $is_known && _wp_has_login_design() ? $text : __( 'Log in' );
}

/**
 * Tells `login-page.js` where a redirect leads. Browsers do not tell a script that, they only follow it.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $location The address.
 * @return false Nothing redirects.
 */
function _wp_send_login_redirect( $location ) {
	if ( $location ) {
		header( 'X-WP-Login-Redirect: ' . wp_sanitize_redirect( $location ) );
	}
	return false;
}

/**
 * Checks if `login-page.js` can show an error, or the other form, without a new page.
 *
 * A plugin can have a captcha in a form that is only good for one attempt, or a script that expects a new page. So this
 * is only for a page where nothing has something of its own.
 *
 * @since 7.3.0
 * @access private
 *
 * @global string    $action    The action that brought the visitor to the login page.
 * @global WP_Hook[] $wp_filter The hooks.
 *
 * @return bool Whether it can.
 */
function _wp_can_login_change_in_place() {
	global $action, $wp_filter;

	if ( ! in_array( $action, array( 'login', 'lostpassword', 'retrievepassword' ), true )
		|| has_action( 'login_form' )
		|| has_action( 'lostpassword_form' )
		|| has_action( 'login_header' )
		|| ! empty( wp_styles()->registered['login-design']->extra['has_scripts'] )
		|| array_diff( wp_scripts()->queue, array( 'login-page', 'user-profile', 'wp-tooltip' ) )
	) {
		return false;
	}
	foreach ( $wp_filter['login_footer']->callbacks ?? array() as $callbacks ) {
		foreach ( $callbacks as $callback ) {
			if ( ! in_array( $callback['function'], array( 'wp_print_footer_scripts', 'wp_prefetch_admin_assets', 'wp_shake_js' ), true ) ) {
				return false;
			}
		}
	}
	return true;
}

/**
 * Returns the logo or the icon of the site for the login screen.
 *
 * @since 7.3.0
 * @access private
 *
 * @return array|null {
 *     The picture, or null when the site has none.
 *
 *     @type string $html     The image. Its alternative text is `%s`.
 *     @type bool   $is_light Whether it is only visible on something dark.
 *     @type bool   $is_icon  Whether it is the icon.
 * }
 */
function _wp_get_login_site_logo() {
	/**
	 * Filters whether the login screen shows the logo of the site, or its icon when it has no logo.
	 *
	 * A site that has a logo there with its own CSS, or another design, never gets this one.
	 *
	 * @since 7.3.0
	 *
	 * @param bool $use_logo Whether to show it. Default true.
	 */
	if ( ! apply_filters( 'use_site_logo_on_login', true ) ) {
		return null;
	}

	foreach ( array( (int) get_theme_mod( 'custom_logo' ), (int) get_option( 'site_icon' ) ) as $index => $id ) {
		$image = $id ? wp_get_attachment_image_src( $id, 'full' ) : false;
		if ( ! $image ) {
			continue;
		}

		$is_icon    = 1 === $index;
		$attributes = array(
			'alt'     => '%s',
			'loading' => 'eager',
		);
		list( , $width, $height ) = $image;
		// An SVG often has no size. The stylesheet has one for it.
		if ( $width > 1 && $height > 1 ) {
			$scale                = min( 1, ( $is_icon ? 48 : 240 ) / $width, ( $is_icon ? 48 : 64 ) / $height );
			$attributes['width']  = max( 1, (int) round( $width * $scale ) );
			$attributes['height'] = max( 1, (int) round( $height * $scale ) );
			$attributes['sizes']  = $attributes['width'] . 'px';
		}

		return array(
			'html'     => wp_get_attachment_image( $id, 'full', false, $attributes ),
			'is_light' => ! $is_icon && _wp_is_light_logo( $id ),
			'is_icon'  => $is_icon,
		);
	}
	return null;
}

/**
 * Checks if nobody could see a logo on the light page, because it was made for something dark.
 *
 * It looks into the file once, and again when the logo has another file.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int $id The attachment.
 * @return bool Whether it is nearly white.
 */
function _wp_is_light_logo( $id ) {
	$file  = (string) get_attached_file( $id );
	$known = get_post_meta( $id, '_wp_is_light_logo', true );
	if ( is_array( $known ) && ( $known['file'] ?? '' ) === wp_basename( $file ) ) {
		return $known['is_light'];
	}

	$is_light = false;
	if ( str_ends_with( strtolower( $file ), '.svg' ) ) {
		$svg = is_readable( $file ) && filesize( $file ) < 200 * KB_IN_BYTES ? file_get_contents( $file ) : '';
		// All colors that it names are white.
		$is_light = preg_match_all( '/(?<=[\s"\':;])(?:#[0-9a-f]{3,8}|white|black|rgba?\([^)]*\))(?=["\';\s!}])/i', $svg, $colors )
			&& ! array_diff( array_map( 'strtolower', $colors[0] ), array( '#fff', '#ffffff', 'white' ) );
	} elseif ( is_readable( $file ) ) {
		$editor = wp_get_image_editor( $file );
		if ( ! is_wp_error( $editor ) && ! is_wp_error( $editor->resize( 32, 32 ) ) ) {
			$size    = $editor->get_size();
			$visible = 0;
			$light   = 0;
			for ( $x = 0; $x < $size['width']; $x++ ) {
				for ( $y = 0; $y < $size['height']; $y++ ) {
					$color = $editor->get_pixel_color( $x, $y );
					if ( is_wp_error( $color ) || $color['alpha'] < 0.5 ) {
						continue;
					}
					++$visible;
					$light += min( $color['red'], $color['green'], $color['blue'] ) > 215 ? 1 : 0;
				}
			}
			// A photo or a logo with a background of its own has no transparent pixels.
			$is_light = $visible && $visible < 0.95 * $size['width'] * $size['height'] && $light > 0.9 * $visible;
		}
	}

	update_post_meta(
		$id,
		'_wp_is_light_logo',
		array(
			'file'     => wp_basename( $file ),
			'is_light' => $is_light,
		)
	);
	return $is_light;
}
