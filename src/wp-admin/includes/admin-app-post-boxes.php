<?php
/**
 * Admin app: what plugins add to the classic screen of a post, in the form of the post.
 *
 * Their meta boxes, and what they print on the hooks of that screen, are below the fields.
 * React only adds the markup, so scripts and what someone typed stay. Saving sends it to
 * `post.php`, after the fields, like the block editor does.
 *
 * @package WordPress
 * @subpackage Administration
 */

use Dom\HTMLDocument;

/**
 * Returns the callbacks of the meta boxes that the form of a post has fields for.
 *
 * @access private
 *
 * @return string[] The callbacks.
 */
function _wp_get_replaced_post_boxes() {
	return array(
		'page_attributes_meta_box',
		'post_author_meta_box',
		'post_categories_meta_box',
		'post_comment_meta_box',
		'post_comment_status_meta_box',
		'post_custom_meta_box',
		'post_excerpt_meta_box',
		'post_format_meta_box',
		'post_revisions_meta_box',
		'post_slug_meta_box',
		'post_submit_meta_box',
		'post_tags_meta_box',
		'post_thumbnail_meta_box',
		'post_trackback_meta_box',
	);
}

/**
 * Registers the meta boxes of a post, before the header of its screen, so that the screen
 * options have them, and scripts can load.
 *
 * @param WP_Post $post The post.
 */
function wp_admin_app_add_post_boxes( $post ) {
	require_once ABSPATH . 'wp-admin/includes/meta-boxes.php';
	register_and_do_post_meta_boxes( $post );

	$has_boxes = false;
	foreach ( $GLOBALS['wp_meta_boxes'][ $post->post_type ] ?? array() as $context => $priorities ) {
		foreach ( $priorities as $priority => $boxes ) {
			foreach ( $boxes as $id => $box ) {
				if ( $box && in_array( $box['callback'], _wp_get_replaced_post_boxes(), true ) ) {
					unset( $GLOBALS['wp_meta_boxes'][ $post->post_type ][ $context ][ $priority ][ $id ] );
				} elseif ( $box ) {
					$has_boxes = true;
					$GLOBALS['wp_meta_boxes'][ $post->post_type ][ $context ][ $priority ][ $id ]['callback'] = static fn( ...$args ) => _wp_print_post_box( $box['callback'], $args );
				}
			}
		}
	}
	if ( $has_boxes ) {
		wp_enqueue_script( 'postbox' );
		$script = <<<'JS'
			jQuery( ( $ ) => {
				postboxes.add_postbox_toggles( %s );
				// The boxes scroll in the app, so what contains them on the classic screen is not as high as they are.
				$( '.meta-box-sortables' ).sortable( 'option', 'containment', false );
			} );
			JS;
		wp_add_inline_script( 'postbox', sprintf( $script, wp_json_encode( $post->post_type ) ) );
		// Many boxes expect them, because the classic screen has them.
		add_thickbox();
		wp_enqueue_media( array( 'post' => $post ) );
	}
}

/**
 * Returns the meta boxes of a post, and what plugins print on the hooks of its classic screen.
 *
 * @param WP_Post $post The post.
 * @return array|null The markup by its place: `hidden`, `top`, `main` and `side`, and the `url` that saves it. Null when
 *                    nobody would see anything.
 */
function wp_admin_app_get_post_boxes( $post ) {
	$is_page    = 'page' === $post->post_type;
	$is_visible = false;
	$run        = static function ( $action ) use ( $post, &$is_visible ) {
		/** These actions are documented in wp-admin/edit-form-advanced.php */
		$html = trim( (string) _wp_get_post_box_output( 'do_action', array( $action, $post ) ) );
		// The same rule decides whether a list can show the form.
		$is_visible = $is_visible || _wp_is_visible_output( $html, ! str_starts_with( $action, 'post_submitbox_' ) );
		return $html;
	};
	$print      = static function ( $context ) use ( $post, &$is_visible ) {
		ob_start();
		// It also counts the boxes that the user has hidden. The screen options can show them.
		$count      = do_meta_boxes( $post->post_type, $context, $post );
		$is_visible = $is_visible || $count > 0;
		return ob_get_clean();
	};

	// In the order of the classic screen.
	$top     = $run( 'edit_form_top' );
	$fields  = $run( 'edit_form_before_permalink' ) . $run( 'edit_form_after_title' ) . $run( 'edit_form_after_editor' );
	$side    = $run( $is_page ? 'submitpage_box' : 'submitpost_box' );
	$side   .= _wp_get_publish_box_additions( $run( 'post_submitbox_minor_actions' ), $run( 'post_submitbox_misc_actions' ), $run( 'post_submitbox_start' ) );
	$side   .= $print( 'side' );
	$normal  = $print( 'normal' ) . $run( $is_page ? 'edit_page_form' : 'edit_form_advanced' );
	$normal .= $print( 'advanced' ) . $run( 'dbx_post_sidebar' );

	if ( ! $is_visible ) {
		return null;
	}

	ob_start();
	_wp_print_post_box_inputs( $post );
	return array(
		'hidden' => ob_get_clean(),
		'top'    => _wp_balance_html( $top ),
		'main'   => _wp_balance_html( $fields . $normal ),
		'side'   => _wp_balance_html( $side ),
		'url'    => add_query_arg(
			array(
				'post'                  => $post->ID,
				'action'                => 'edit',
				'meta-box-loader'       => 1,
				'meta-box-loader-nonce' => wp_create_nonce( 'meta-box-loader' ),
				'admin-app'             => 1,
			),
			admin_url( 'post.php' )
		),
	);
}

/**
 * Answers the request that saves the boxes with the URL that the classic screen would lead to.
 *
 * Plugins add their messages to that URL, and often show them only once. So the browser has to
 * open it, and not the request.
 *
 * @access private
 *
 * @param string $location The URL.
 * @return string The URL, for other requests.
 */
function _wp_answer_post_boxes_request( $location ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WordPress has checked it and saved the post.
	if ( isset( $_GET['admin-app'] ) ) {
		echo wp_json_encode( array( 'savedUrl' => $location ) );
		exit;
	}
	return $location;
}
add_filter( 'redirect_post_location', '_wp_answer_post_boxes_request', PHP_INT_MAX );

/**
 * Prints the content of a meta box. An error or an open element in it does not change what is around it.
 *
 * @access private
 *
 * @param callable $callback The callback of the meta box.
 * @param array    $args     The post, and the meta box.
 */
function _wp_print_post_box( $callback, $args ) {
	$html = _wp_get_post_box_output( $callback, $args ) ?? '<p>' . esc_html__( 'This box does not work right now.' ) . '</p>';
	echo _wp_balance_html( $html ); // phpcs:ignore WordPress.Security.EscapeOutput -- The classic screen prints it as it is.
}

/**
 * Returns what a plugin prints.
 *
 * @access private
 *
 * @param callable $callback The callback of the plugin.
 * @param array    $args     Its arguments.
 * @return string|null The markup, or null when there is an error.
 */
function _wp_get_post_box_output( $callback, $args ) {
	$level = ob_get_level();
	ob_start();
	try {
		call_user_func_array( $callback, $args );
		return ob_get_clean();
	} catch ( Throwable $error ) {
		error_log( "A plugin can not add to the form of a post. $error" );
		while ( ob_get_level() > $level ) {
			ob_end_clean();
		}
		return null;
	}
}

/**
 * Returns what plugins add to the box with the publish button, in a box of its own.
 *
 * @access private
 *
 * @param string $minor_actions What they print next to the preview button.
 * @param string $misc_actions  What they print below the date.
 * @param string $start         What they print above the publish button.
 * @return string The markup.
 */
function _wp_get_publish_box_additions( $minor_actions, $misc_actions, $start ) {
	$html = "<div id=\"minor-publishing-actions\">$minor_actions</div><div id=\"misc-publishing-actions\">$misc_actions</div><div id=\"major-publishing-actions\">$start</div>";
	if ( ! _wp_is_visible_output( $minor_actions . $misc_actions . $start, false ) ) {
		// Scripts can still look for it, such as the one of Advanced Custom Fields for the buttons of the form.
		return "<div id=\"submitdiv\" hidden><div class=\"submitbox\" id=\"submitpost\">$html</div></div>";
	}
	return '<div id="submitdiv" class="postbox"><div class="postbox-header"><h2>' . esc_html__( 'Publish' ) . "</h2></div><div class=\"inside\"><div class=\"submitbox\" id=\"submitpost\">$html</div></div></div>";
}

/**
 * Prints the hidden inputs of the classic screen of a post. Its request needs some of them,
 * and scripts read the others.
 *
 * @access private
 *
 * @param WP_Post $post The post.
 */
function _wp_print_post_box_inputs( $post ) {
	wp_nonce_field( "update-post_$post->ID" );
	wp_nonce_field( 'meta-box-order', 'meta-box-order-nonce', false );
	wp_nonce_field( 'closedpostboxes', 'closedpostboxesnonce', false );
	$inputs = array(
		'user-id'              => array( 'user_ID', get_current_user_id() ),
		'hiddenaction'         => array( 'action', 'editpost' ),
		'originalaction'       => array( 'originalaction', 'editpost' ),
		'post_type'            => array( 'post_type', $post->post_type ),
		'original_post_status' => array( 'original_post_status', $post->post_status ),
		'referredby'           => array( 'referredby', (string) wp_get_referer() ),
		'post_ID'              => array( 'post_ID', $post->ID ),
	);
	foreach ( $inputs as $id => list( $name, $value ) ) {
		printf( '<input type="hidden" id="%s" name="%s" value="%s">', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
	}
}

/**
 * Closes the elements that markup of a plugin leaves open, so that they do not contain the rest of the page.
 *
 * @access private
 *
 * @param string $html The markup.
 * @return string The markup, or an empty string when there is nothing in it.
 */
function _wp_balance_html( $html ) {
	return '' === trim( $html ) ? '' : trim( HTMLDocument::createFromString( "<!DOCTYPE html><meta charset=\"utf-8\"><body>$html", LIBXML_NOERROR )->body->innerHTML ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The name of the DOM.
}
