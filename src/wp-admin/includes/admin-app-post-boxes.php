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
	// Like on the classic screen, whose boxes print texts as they are. A new post has what plugins want to be in it.
	$post            = 'auto-draft' === $post->post_status ? $post : get_post( $post->ID, OBJECT, 'edit' );
	$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- See above.
	if ( (int) get_option( 'page_for_posts' ) === $post->ID && '' === $post->post_content ) {
		// Like on the classic screen, because nobody would see the content.
		add_action( 'edit_form_after_title', '_wp_posts_page_notice' );
		remove_post_type_support( $post->post_type, 'editor' );
	}
	register_and_do_post_meta_boxes( $post );
	$plugin_boxes                     = _wp_find_plugin_post_boxes( $post );
	$GLOBALS['_wp_plugin_post_boxes'] = $plugin_boxes;

	$replaced = _wp_get_replaced_post_boxes();
	if ( post_type_supports( $post->post_type, 'editor' ) ) {
		// These need the script of the classic screen. Like for posts there, someone has to ask for them first.
		$replaced = array_diff( $replaced, array( 'post_custom_meta_box', 'post_trackback_meta_box' ) );
		add_filter( 'default_hidden_meta_boxes', static fn( $hidden ) => array_merge( $hidden, array( 'postcustom', 'trackbacksdiv' ) ), 1 );
	}

	$has_boxes = false;
	foreach ( $GLOBALS['wp_meta_boxes'][ $post->post_type ] ?? array() as $context => $priorities ) {
		foreach ( $priorities as $priority => $boxes ) {
			foreach ( $boxes as $id => $box ) {
				if ( $box && in_array( $box['callback'], $replaced, true ) && ! in_array( $id, $plugin_boxes, true ) ) {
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
	if ( post_type_supports( $post->post_type, 'editor' ) ) {
		// What the classic screen has for the content: the number of words, autosaves, and a backup in the browser.
		wp_enqueue_script( 'post' );
		add_thickbox();
		wp_enqueue_media( array( 'post' => $post ) );
		if ( ! wp_check_post_lock( $post->ID ) ) {
			wp_enqueue_script( 'autosave' );
		}
		add_action( 'admin_footer', '_local_storage_notice' );
		add_action( 'admin_notices', static fn() => _wp_print_autosave_notice( $post ) );
	}
	if ( _wp_has_own_post_buttons() ) {
		// The box of a plugin can have the parts of the classic one that open, such as the one for the date.
		wp_enqueue_script( 'post' );
	}
}

/**
 * Checks whether a plugin removed or replaced the box with the publish button. It has its own way to save then.
 *
 * @access private
 *
 * @return bool Whether it did.
 */
function _wp_has_own_post_buttons() {
	return in_array( 'submitdiv', $GLOBALS['_wp_plugin_post_boxes'] ?? array(), true );
}

/**
 * Returns the IDs of the meta boxes of core that a plugin removed, replaced with its own, or adds something to.
 *
 * @access private
 *
 * @param WP_Post $post The post.
 * @return string[] The IDs.
 */
function _wp_find_plugin_post_boxes( $post ) {
	$is_core = array();
	foreach ( $GLOBALS['wp_meta_boxes'][ $post->post_type ] ?? array() as $priorities ) {
		foreach ( $priorities as $boxes ) {
			foreach ( $boxes as $id => $box ) {
				// A removed box is false. It can be back in another place.
				$is_core[ $id ] = ! empty( $is_core[ $id ] ) || $box && in_array( $box['callback'], _wp_get_replaced_post_boxes(), true ) && ! _wp_is_post_box_extended( $id, $post );
			}
		}
	}
	return array_keys( array_filter( $is_core, static fn( $value ) => ! $value ) );
}

/**
 * Checks whether a plugin adds something to a meta box of core.
 *
 * @access private
 *
 * @param string  $id   The ID of the box.
 * @param WP_Post $post The post.
 * @return bool Whether it does.
 */
function _wp_is_post_box_extended( $id, $post ) {
	if ( 'postimagediv' === $id ) {
		/** This filter is documented in wp-admin/includes/post.php */
		return '' !== trim( (string) apply_filters( 'admin_post_thumbnail_html', '', $post->ID, (int) get_post_thumbnail_id( $post ) ) );
	}
	$actions = array(
		'commentstatusdiv' => array( 'post_comment_status_meta_box-options' => array( $post ) ),
		'pageparentdiv'    => array(
			'page_attributes_meta_box_template' => array( $post->page_template ? $post->page_template : false, $post ),
			'page_attributes_misc_attributes'   => array( $post ),
		),
	);
	foreach ( $actions[ $id ] ?? array() as $action => $args ) {
		if ( array_filter( _wp_get_plugin_output( $action, $args ), '_wp_is_visible_output' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Returns the fields that the form of a post does not have, because a plugin removed or changed their meta box.
 *
 * @access private
 *
 * @return string[] The IDs of the fields.
 */
function _wp_get_fields_of_plugin_boxes() {
	$fields = array(
		'authordiv'        => array( 'author' ),
		'commentsdiv'      => array( 'comments' ),
		'commentstatusdiv' => array( 'comment_status', 'ping_status' ),
		'formatdiv'        => array( 'format' ),
		'pageparentdiv'    => array( 'menu_order', 'parent', 'template' ),
		'postexcerpt'      => array( 'excerpt' ),
		'postimagediv'     => array( 'featured_media' ),
		'revisionsdiv'     => array( 'revisions' ),
		'submitdiv'        => array( 'status', 'date', 'password', 'sticky' ),
	);
	foreach ( get_taxonomies( array(), 'objects' ) as $taxonomy ) {
		$id                                    = $taxonomy->rest_base ? $taxonomy->rest_base : $taxonomy->name;
		$fields[ "{$taxonomy->name}div" ]      = array( $id );
		$fields[ "tagsdiv-{$taxonomy->name}" ] = array( $id );
	}
	return array_merge( array(), ...array_values( array_intersect_key( $fields, array_flip( $GLOBALS['_wp_plugin_post_boxes'] ?? array() ) ) ) );
}

/**
 * Prints the notice of the classic screen about an autosave that is newer than the post.
 *
 * @access private
 *
 * @param WP_Post $post The post.
 */
function _wp_print_autosave_notice( $post ) {
	$autosave = 'auto-draft' === $post->post_status ? false : wp_get_post_autosave( $post->ID );
	if ( ! $autosave || $autosave->post_modified_gmt <= $post->post_modified_gmt ) {
		return;
	}
	foreach ( array_keys( _wp_post_revision_fields( $post ) ) as $field ) {
		if ( normalize_whitespace( $autosave->$field ) !== normalize_whitespace( $post->$field ) ) {
			wp_admin_notice(
				sprintf(
					/* translators: %s: URL to view the autosave. */
					__( 'There is an autosave of this post that is more recent than the version below. <a href="%s">View the autosave</a>' ),
					get_edit_post_link( $autosave->ID )
				),
				array(
					'type' => 'warning',
					'id'   => 'has-newer-autosave',
				)
			);
			return;
		}
	}
}

/**
 * Returns the meta boxes of a post, and what plugins print on the hooks of its classic screen.
 *
 * @param WP_Post $post The post.
 * @return array|null The markup by its place: `hidden`, `top`, `content`, `main` and `side`. The `url` that saves it, and
 *                    the `pluginFields` that are in a box instead of the form, and whether it `hasOwnButtons` to save. Null when
 *                    nobody would see anything.
 */
function wp_admin_app_get_post_boxes( $post ) {
	$is_page         = 'page' === $post->post_type;
	$has_editor      = post_type_supports( $post->post_type, 'editor' );
	$has_own_buttons = _wp_has_own_post_buttons();
	$is_visible      = $has_editor || $has_own_buttons;
	$run             = static function ( $action ) use ( $post, &$is_visible ) {
		/** These actions are documented in wp-admin/edit-form-advanced.php */
		$html = trim( (string) _wp_get_post_box_output( 'do_action', array( $action, $post ) ) );
		// The same rule decides whether a list can show the form.
		$is_visible = $is_visible || _wp_is_visible_output( $html, ! str_starts_with( $action, 'post_submitbox_' ) );
		return $html;
	};
	$print           = static function ( $context ) use ( $post, &$is_visible ) {
		ob_start();
		// It also counts the boxes that the user has hidden. The screen options can show them.
		$count      = do_meta_boxes( $post->post_type, $context, $post );
		$is_visible = $is_visible || $count > 0;
		return ob_get_clean();
	};

	// In the order of the classic screen.
	$top     = $run( 'edit_form_top' );
	$content = $run( 'edit_form_before_permalink' ) . $run( 'edit_form_after_title' );
	if ( $has_editor ) {
		$content .= _wp_get_content_editor( $post );
	}
	$content .= $run( 'edit_form_after_editor' );
	$side     = $run( $is_page ? 'submitpage_box' : 'submitpost_box' );
	if ( ! $has_own_buttons ) {
		$side .= _wp_get_publish_box_additions( $run( 'post_submitbox_minor_actions' ), $run( 'post_submitbox_misc_actions' ), $run( 'post_submitbox_start' ) );
	}
	$side   .= $print( 'side' );
	$normal  = $print( 'normal' ) . $run( $is_page ? 'edit_page_form' : 'edit_form_advanced' );
	$normal .= $print( 'advanced' ) . $run( 'dbx_post_sidebar' );

	if ( ! $is_visible ) {
		return null;
	}

	ob_start();
	_wp_print_post_box_inputs( $post );
	return array(
		'hidden'        => ob_get_clean(),
		'top'           => _wp_balance_html( $top ),
		'content'       => $has_editor ? _wp_balance_html( $content ) : '',
		'main'          => _wp_balance_html( ( $has_editor ? '' : $content ) . $normal ),
		'side'          => _wp_balance_html( $side ),
		'pluginFields'  => _wp_get_fields_of_plugin_boxes(),
		'hasOwnButtons' => $has_own_buttons,
		'url'           => add_query_arg(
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
if ( isset( $_POST['wp-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
	// The one for the preview has no filter of its own.
	add_filter( 'wp_redirect', '_wp_answer_post_boxes_request', PHP_INT_MAX );
}

/**
 * Returns the content editor of the classic screen.
 *
 * @access private
 *
 * @param WP_Post $post The post.
 * @return string The markup.
 */
function _wp_get_content_editor( $post ) {
	ob_start();
	wp_editor(
		$post->post_content,
		'content',
		array(
			'drag_drop_upload' => true,
			'editor_height'    => 400,
			// The app asks before changes are lost.
			'tinymce'          => array( 'add_unload_trigger' => false ),
		)
	);
	return '<div id="postdivrich" class="postarea">' . ob_get_clean()
		. '<div id="post-status-info"><span id="wp-word-count">'
		/* translators: %s: Number of words. */
		. sprintf( esc_html__( 'Word count: %s' ), '<span class="word-count">0</span>' )
		. '</span><span class="autosave-message"></span></div></div>';
}

/**
 * Returns the meta boxes of a post after they were saved, with the notices of plugins.
 *
 * It does what the screen of the post does before it prints its boxes, and prints nothing else.
 *
 * @param string $post_type The post type.
 * @param string $nonce     The nonce of the screen.
 * @param int    $id        The ID of the post.
 * @param string $url       The URL that WordPress leads to after the save.
 * @return array What the server has for the post in `saved`, its `boxes`, the `notices`, and the `message` of a plugin.
 * @throws RuntimeException When the user can not edit the post.
 */
function wp_admin_app_get_saved_post_boxes( $post_type, $nonce, $id, $url ) {
	$post            = wp_admin_app_check_post_form_request( $post_type, $nonce, $id );
	$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The screen has it.

	// Plugins find in there what they want to say.
	wp_parse_str( (string) wp_parse_url( (string) $url, PHP_URL_QUERY ), $args );
	$_GET     = wp_slash( $args );
	$_REQUEST = array_merge( $_REQUEST, $_GET );

	ob_start();
	wp_admin_app_add_post_boxes( $post );
	/** This action is documented in wp-admin/admin-header.php */
	do_action( 'admin_enqueue_scripts', $GLOBALS['hook_suffix'] );
	ob_clean();
	/** This action is documented in wp-admin/admin-header.php */
	do_action( 'admin_notices' );
	/** This action is documented in wp-admin/admin-header.php */
	do_action( 'all_admin_notices' );
	$notices = ob_get_clean();

	// Before the REST API sets another version of the post.
	$boxes   = wp_admin_app_get_post_boxes( $GLOBALS['post'] );
	$message = (int) ( $args['message'] ?? 0 );
	return array(
		'saved'   => wp_admin_app_get_saved_post( $post ),
		'boxes'   => $boxes,
		'notices' => _wp_balance_html( $notices ),
		// Without the names of the buttons, WordPress always has number 4. Another one is from a plugin.
		'message' => ! $message || 4 === $message ? null : _wp_get_post_updated_message( $post, $message, _wp_has_own_post_buttons() ),
	);
}

/**
 * Prints the content of a meta box. An error or an open element in it does not change what is around it.
 *
 * @access private
 *
 * @param callable $callback The callback of the meta box.
 * @param array    $args     The post, and the meta box.
 */
function _wp_print_post_box( $callback, $args ) {
	if ( 'post_custom_meta_box' === $callback ) {
		// A key with a field would be in the form twice, and the old value would win.
		$fields    = _wp_get_post_field_meta( $args[0]->post_type );
		$is_hidden = static fn( $is_protected, $key ) => $is_protected || isset( $fields[ $key ] );
		add_filter( 'is_protected_meta', $is_hidden, 10, 2 );
	}
	$html = _wp_get_post_box_output( $callback, $args ) ?? '<p>' . esc_html__( 'This box does not work right now.' ) . '</p>';
	if ( isset( $is_hidden ) ) {
		remove_filter( 'is_protected_meta', $is_hidden );
	}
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
		// Scripts of plugins can still look for it.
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
