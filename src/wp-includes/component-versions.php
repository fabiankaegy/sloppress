<?php
/**
 * All versions of a component: a synced pattern in each screen size, state and choice.
 *
 * The editor has a view for this. Here, agents and WP-CLI get the same list, and find out if a
 * version is broken. That needs a browser, because only a browser lays out a page. So there is a
 * page of the site that checks all versions with the script that the editor uses, and a browser
 * without a window can open it.
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * Returns the versions of a pattern.
 *
 * It is one thing at a time: each screen size, each state of a block and each choice of an
 * option, with the default of everything else. A state has another version for a size only when
 * someone designed it there. The editor has the same rule, in `get-versions.ts`.
 *
 * @since 7.3.0
 *
 * @param string $name The name of the pattern. For one that a user created, that is `core/block/<ID>`.
 * @return array[]|WP_Error {
 *     The versions.
 *
 *     @type string     $label   Name for people.
 *     @type string     $group   What it is about, such as "Sizes", or the name of the option.
 *     @type int        $width   Width of the screen in pixels.
 *     @type array|null $state   The `block` type that is in a state, its `index` among the blocks of that type, the
 *                               `name` of the state, and its `selector`.
 *     @type array      $options The choices, by the name of the option.
 *     @type string     $url     Address of a page that only shows the pattern. The state is not in it, because
 *                               the browser puts the block in it.
 * }
 */
function wp_get_component_versions( $name ) {
	$pattern = _wp_get_component_pattern( $name );
	if ( ! $pattern ) {
		return new WP_Error( 'pattern_not_found', __( 'The pattern does not exist.' ), array( 'status' => 404 ) );
	}
	$get_url = static function ( $options = array() ) use ( $name ) {
		$url = wp_get_pattern_preview_url( $name );
		return $options ? add_query_arg( array( 'options' => array_map( 'rawurlencode', $options ) ), $url ) : $url;
	};
	$sizes   = array_reverse( _wp_get_component_sizes() );
	$desktop = array(
		'width'   => $sizes['desktop']['width'],
		'state'   => null,
		'options' => array(),
		'url'     => $get_url(),
	);

	$versions = array();
	foreach ( $sizes as $size ) {
		$versions[] = array(
			'label' => $size['label'],
			'group' => __( 'Sizes' ),
			'width' => $size['width'],
		) + $desktop;
	}

	$blocks = _wp_get_component_blocks( parse_blocks( $pattern->post_content ) );
	$states = array();
	$counts = array();
	foreach ( $blocks as $block ) {
		$type  = $block['blockName'];
		$index = $counts[ $type ] ?? 0;

		$counts[ $type ] = $index + 1;
		foreach ( wp_get_block_custom_states( WP_Block_Type_Registry::get_instance()->get_registered( $type ) ) as $state_name => $state ) {
			$key = "$type $state_name";
			// Several blocks have the same states, so one of them shows it: the first that someone designed.
			if ( isset( $states[ $key ] ) && ( $states[ $key ]['is_designed'] || ! isset( $block['attrs']['style'][ $state_name ] ) ) ) {
				continue;
			}
			$states[ $key ] = array(
				'is_designed' => isset( $block['attrs']['style'][ $state_name ] ),
				'style'       => $block['attrs']['style'] ?? array(),
				'label'       => $state['label'],
				'state'       => array(
					'block'    => $type,
					'index'    => $index,
					'name'     => $state_name,
					'selector' => $state['selector'],
				),
			);
		}
	}
	foreach ( $states as $state ) {
		$version    = array(
			'label' => $state['label'],
			'group' => __( 'States' ),
			'state' => $state['state'],
		);
		$versions[] = $version + $desktop;
		foreach ( $sizes as $size_name => $size ) {
			if ( isset( $state['style'][ "@$size_name" ][ $state['state']['name'] ] ) ) {
				$versions[] = array(
					/* translators: 1: Name of a state, such as "Open". 2: Name of a screen size, such as "Tablet". */
					'label' => sprintf( __( '%1$s, %2$s' ), $state['label'], $size['label'] ),
					'width' => $size['width'],
				) + $version + $desktop;
			}
		}
	}

	$options = array();
	foreach ( $blocks as $block ) {
		$options += _wp_get_block_pattern_options( $block );
	}
	foreach ( $options as $option_name => $option ) {
		$choices = array_values( $option['choices'] );
		$default = $option['default'] ?? $choices[0]['value'];
		foreach ( $choices as $choice ) {
			// The default is what the sizes show.
			if ( $choice['value'] === $default ) {
				continue;
			}
			$chosen     = array( $option_name => (string) $choice['value'] );
			$versions[] = array(
				'label'   => $choice['label'] ?? (string) $choice['value'],
				'group'   => $option['label'] ?? $option_name,
				'options' => $chosen,
				'url'     => $get_url( $chosen ),
			) + $desktop;
		}
	}

	return $versions;
}

/**
 * Finds a pattern by its name.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $name The name of the pattern, or `core/block/<ID>`.
 * @return WP_Post|null The pattern.
 */
function _wp_get_component_pattern( $name ) {
	if ( preg_match( '#^core/block/(\d+)$#D', $name, $matches ) ) {
		$pattern = get_post( (int) $matches[1] );
		return $pattern && 'wp_block' === $pattern->post_type && 'trash' !== $pattern->post_status ? $pattern : null;
	}
	return wp_get_synced_pattern( $name );
}

/**
 * Returns the blocks that belong to a pattern itself. Those in another pattern belong to that one.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array[] $blocks Parsed blocks.
 * @return array[] All of them, without nesting.
 */
function _wp_get_component_blocks( $blocks ) {
	$own = array();
	foreach ( $blocks as $block ) {
		if ( null === $block['blockName'] ) {
			continue;
		}
		$own[] = $block;
		if ( 'core/block' !== $block['blockName'] ) {
			array_push( $own, ..._wp_get_component_blocks( $block['innerBlocks'] ) );
		}
	}
	return $own;
}

/**
 * Returns the screen sizes of the theme, with a width that shows each of them.
 *
 * @since 7.3.0
 * @access private
 *
 * @return array<string, array{ label: string, width: int }> The sizes by name, from small to large.
 */
function _wp_get_component_sizes() {
	$sizes = array();
	foreach ( WP_Viewport_Sizes::get_all( wp_get_global_settings( array( 'viewport' ) ) ) as $name => $size ) {
		preg_match( '/([\d.]+[a-z]+) <=? width|width >=? ([\d.]+[a-z]+)/', $size['media_query'], $min );
		preg_match( '/width <=? ([\d.]+[a-z]+)/', $size['media_query'], $max );
		$to_pixels = static fn( $value ) => WP_Theme_JSON_Sanitizer::get_viewport_breakpoint_value_in_pixels( $value );
		$min       = $min ? $to_pixels( end( $min ) ) : 0;
		$max       = $max ? $to_pixels( $max[1] ) : null;
		if ( 'desktop' === $name ) {
			// A normal window on a laptop.
			$width = max( $min + 1, min( 1280, $max ? $max - 1 : 1280 ) );
		} else {
			$width = $max && $min < 1280 ? $max - 1 : $min + 1;
		}
		$sizes[ $name ] = array(
			'label' => $size['label'],
			'width' => (int) $width,
		);
	}
	return $sizes;
}

/**
 * Returns the address of the page that checks all versions of a pattern in the browser.
 *
 * It works for ten minutes, also for a browser where nobody is logged in, such as one that an agent
 * or WP-CLI starts. The page and the previews in it only show this one pattern.
 *
 * @since 7.3.0
 *
 * @param string $name The name of the pattern. For one that a user created, that is `core/block/<ID>`.
 * @return string The URL.
 */
function wp_get_component_check_url( $name ) {
	$expires = time() + 10 * MINUTE_IN_SECONDS;
	return add_query_arg(
		array(
			'wp-component-check' => rawurlencode( $name ),
			'expires'            => $expires,
			'token'              => _wp_get_component_check_token( $name, $expires ),
		),
		home_url( '/' )
	);
}

/**
 * Returns the token for a request to look at a pattern.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $name    The name of the pattern.
 * @param int    $expires When the token expires.
 * @return string The token.
 */
function _wp_get_component_check_token( $name, $expires ) {
	return wp_hash( "component-check|$expires|$name", 'nonce' );
}

/**
 * Checks if the request has a token for a pattern.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $name The name of the pattern.
 * @return bool Whether the request may show it.
 */
function _wp_has_component_check_token( $name ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- This is the check.
	$token   = $_GET['token'] ?? '';
	$expires = (int) ( is_string( $_GET['expires'] ?? '' ) ? $_GET['expires'] ?? 0 : 0 );
	// phpcs:enable
	return is_string( $token ) && $expires > time() && hash_equals( _wp_get_component_check_token( $name, $expires ), $token );
}

/**
 * Shows the page that checks a pattern.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $query_vars The query variables of the request.
 * @return array The query variables.
 */
function _wp_show_component_check( $query_vars ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- It only reads.
	if ( ! isset( $_GET['wp-component-check'] ) || is_admin() ) {
		return $query_vars;
	}
	$name = wp_unslash( $_GET['wp-component-check'] );
	if ( ! is_string( $name ) || ! _wp_has_component_check_token( $name ) ) {
		wp_die( __( 'The link you followed has expired.' ), '', array( 'response' => 403 ) );
	}
	$versions = wp_get_component_versions( $name );
	if ( is_wp_error( $versions ) ) {
		wp_die( $versions, '', array( 'response' => 404 ) );
	}
	$access = array(
		'expires' => (int) $_GET['expires'],
		'token'   => rawurlencode( wp_unslash( $_GET['token'] ) ),
	);
	// phpcs:enable
	foreach ( $versions as &$version ) {
		$version['url'] = add_query_arg( $access, $version['url'] );
	}
	unset( $version );

	$registered = WP_Block_Patterns_Registry::get_instance()->get_registered( $name );
	$data       = array(
		'versions' => $versions,
		// A card is not as wide as the screen.
		'maxWidth' => ( $registered['viewportWidth'] ?? 0 ) < 1000 ? ( $registered['viewportWidth'] ?? null ) : null,
	);
	nocache_headers();
	header( 'X-Robots-Tag: noindex' );
	$title = _wp_get_component_pattern( $name )->post_title;
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width" />
	<title><?php echo esc_html( $title ); ?></title>
	<style>
		body { margin: 24px; font: 16px/1.5 system-ui, sans-serif; }
		iframe { position: absolute; left: 0; top: 0; border: 0; visibility: hidden; }
	</style>
</head>
<body>
	<h1><?php echo esc_html( $title ); ?></h1>
	<div id="wp-component-check"></div>
	<?php
	wp_print_scripts( array( 'wp-layout-checks' ) );
	wp_print_inline_script_tag( 'wp.layoutChecks.checkVersions( ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ' );' );
	?>
</body>
</html>
	<?php
	exit;
}
add_filter( 'request', '_wp_show_component_check', PHP_INT_MAX );

/**
 * Adds the name of each block to its element, so that a check can say which one it is about.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $content The HTML of the block.
 * @param array  $block   The block.
 * @return string The HTML.
 */
function _wp_mark_block_for_check( $content, $block ) {
	$processor = new WP_HTML_Tag_Processor( $content );
	if ( $block['blockName'] && $processor->next_tag() && null === $processor->get_attribute( 'data-wp-block-type' ) ) {
		$processor->set_attribute( 'data-wp-block-type', $block['blockName'] );
		$name = $block['attrs']['metadata']['name'] ?? '';
		if ( is_string( $name ) && $name ) {
			$processor->set_attribute( 'data-wp-block-label', $name );
		}
		return $processor->get_updated_html();
	}
	return $content;
}

/**
 * Checks all versions of a pattern in a browser that is on this server.
 *
 * @since 7.3.0
 *
 * @param string $name    The name of the pattern. For one that a user created, that is `core/block/<ID>`.
 * @param string $browser Optional. Path to Chrome, Chromium or Edge. Default is the constant
 *                        `WP_BROWSER_PATH`, or with WP-CLI, one that is installed.
 * @return array|WP_Error {
 *     The result.
 *
 *     @type array[] $versions The checked versions, with a `label` and a `group`.
 *     @type array[] $problems What is broken. Each has a `type`, a `message`, the `block` and its `name`, and the
 *                             `versions` that have it.
 * }
 */
function wp_check_component( $name, $browser = '' ) {
	$versions = wp_get_component_versions( $name );
	if ( is_wp_error( $versions ) ) {
		return $versions;
	}
	$browser = $browser ? $browser : _wp_find_browser();
	if ( ! $browser || ! function_exists( 'proc_open' ) ) {
		return new WP_Error( 'no_browser', __( 'The checks need Chrome, Chromium or Edge. Install one of them, or open the address of the check in a browser.' ) );
	}

	$profile = get_temp_dir() . 'wp-component-check-' . wp_generate_password( 12, false );
	$process = proc_open(
		array(
			$browser,
			'--headless=new',
			'--disable-gpu',
			'--hide-scrollbars',
			'--no-first-run',
			"--user-data-dir=$profile",
			// The page is done long before that. Time in it only passes while something loads.
			'--virtual-time-budget=60000',
			'--timeout=60000',
			'--dump-dom',
			wp_get_component_check_url( $name ),
		),
		array(
			1 => array( 'pipe', 'w' ),
			2 => array( 'file', '/dev/null', 'w' ),
		),
		$pipes
	);
	if ( ! $process ) {
		return new WP_Error( 'no_browser', __( 'The browser did not start.' ) );
	}
	$html = stream_get_contents( $pipes[1] );
	fclose( $pipes[1] );
	proc_close( $process );
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
	( new WP_Filesystem_Direct( null ) )->delete( $profile, true );

	$processor = new WP_HTML_Tag_Processor( (string) $html );
	while ( $processor->next_tag( 'SCRIPT' ) ) {
		if ( 'wp-component-check-result' === $processor->get_attribute( 'id' ) ) {
			$result = json_decode( $processor->get_modifiable_text(), true );
			if ( is_array( $result ) ) {
				return $result;
			}
		}
	}
	return new WP_Error( 'check_failed', __( 'The browser could not open the page with the checks.' ) );
}

/**
 * Finds a browser that can run without a window.
 *
 * A request of a visitor should never start one on its own, so that only happens with WP-CLI, or
 * when the site says which one.
 *
 * @since 7.3.0
 * @access private
 *
 * @return string The path, or an empty string.
 */
function _wp_find_browser() {
	if ( defined( 'WP_BROWSER_PATH' ) ) {
		return WP_BROWSER_PATH;
	}
	if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
		return '';
	}
	$candidates = array(
		'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		'/Applications/Chromium.app/Contents/MacOS/Chromium',
		'/Applications/Microsoft Edge.app/Contents/MacOS/Microsoft Edge',
	);
	foreach ( explode( PATH_SEPARATOR, (string) getenv( 'PATH' ) ) as $folder ) {
		foreach ( array( 'google-chrome', 'google-chrome-stable', 'chromium', 'chromium-browser', 'microsoft-edge' ) as $file ) {
			$candidates[] = "$folder/$file";
		}
	}
	foreach ( $candidates as $candidate ) {
		if ( @is_executable( $candidate ) ) {
			return $candidate;
		}
	}
	return '';
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once __DIR__ . '/class-wp-cli-component-command.php';
	WP_CLI::add_command( 'component', 'WP_CLI_Component_Command' );
}
