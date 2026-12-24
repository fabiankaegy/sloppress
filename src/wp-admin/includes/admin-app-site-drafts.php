<?php
/**
 * Admin app: the site drafts.
 *
 * The screen is at `index.php?page=site-drafts`. It is below the dashboard, because a site draft can have pages, templates
 * and menus at once. The menu only has it when there is a site draft. See `gutenberg/routes/admin-screen/site-drafts/`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Adds the screen to the admin menu.
 */
function wp_admin_app_add_site_drafts_page() {
	if ( wp_admin_app_get_site_drafts( 1 ) ) {
		wp_register_admin_app_page(
			'site-drafts',
			array(
				'parent'     => 'index.php',
				'title'      => __( 'Site drafts' ),
				'capability' => 'edit_posts',
				'data'       => 'wp_admin_app_get_site_drafts_screen',
			)
		);
	}
}
add_action( 'admin_menu', 'wp_admin_app_add_site_drafts_page' );

/**
 * Returns the site drafts that the user can see: first those that are not published, then the last ones that are.
 *
 * @param int $count How many.
 * @return WP_Post[] The site drafts.
 */
function wp_admin_app_get_site_drafts( $count = 20 ) {
	$args = array(
		'post_type'   => WP_Site_Draft::POST_TYPE,
		'post_status' => WP_Site_Draft::OPEN,
		'numberposts' => $count,
		'orderby'     => 'modified',
	);
	if ( ! current_user_can( 'edit_others_posts' ) ) {
		$args['author'] = get_current_user_id();
	}
	// Undoing one publishes the opposite, which belongs to the first one.
	$args  += array( 'post_parent' => 0 );
	$drafts = get_posts( $args );
	return array_slice( array_merge( $drafts, get_posts( array( 'post_status' => 'publish' ) + $args ) ), 0, $count );
}

/**
 * Returns the URL of a site draft.
 *
 * @param int      $id   ID of the site draft.
 * @param int|null $item Optional. ID of a post in it.
 * @return string URL.
 */
function wp_admin_app_get_site_draft_url( $id, $item = null ) {
	return add_query_arg(
		array_filter(
			array(
				'page'  => 'site-drafts',
				'draft' => $id,
				'item'  => $item,
			)
		),
		admin_url( 'index.php' )
	);
}

/**
 * Returns the data for the screen.
 *
 * @return array The `draft` that is open, with its `items` and `conflicts`, all `drafts` for the menu, and a `nonce`.
 */
function wp_admin_app_get_site_drafts_screen() {
	$posts = wp_admin_app_get_site_drafts();
	$id    = absint( $_GET['draft'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks what to show.
	$post  = $id ? get_post( $id ) : ( $posts[0] ?? null );
	if ( ! $post || ! wp_can_use_site_draft( new WP_Site_Draft( $post->ID ), 'read' ) ) {
		$post = $posts[0] ?? null;
	}
	return array(
		'nonce'  => wp_create_nonce( 'site-drafts' ),
		'draft'  => $post ? wp_admin_app_get_site_draft( $post ) : null,
		'drafts' => array_map(
			static function ( $item ) {
				return array(
					'id'     => $item->ID,
					'title'  => $item->post_title,
					'url'    => wp_admin_app_get_site_draft_url( $item->ID ),
					'isOpen' => in_array( $item->post_status, WP_Site_Draft::OPEN, true ),
					'state'  => wp_admin_app_get_site_draft_state( $item ),
				);
			},
			$posts
		),
	);
}

/**
 * Returns everything about a site draft.
 *
 * @param WP_Post $post Post of the site draft.
 * @return array Data.
 */
function wp_admin_app_get_site_draft( $post ) {
	$draft     = new WP_Site_Draft( $post->ID );
	$is_open   = in_array( $post->post_status, WP_Site_Draft::OPEN, true );
	$conflicts = $is_open ? $draft->get_conflicts() : array();
	$review    = static function ( $url, $view ) use ( $post ) {
		return add_query_arg(
			array(
				WP_Site_Draft_Preview::PARAMETER => $post->ID,
				'site-draft-review'              => $view,
			),
			$url
		);
	};
	$items     = array();
	$changes   = $draft->get_changes();
	foreach ( wp_describe_site_draft( $draft ) as $item ) {
		$url     = $item['link'] ?? wp_admin_app_get_page_with( $item['id'] );
		$edit    = get_edit_post_link( $item['id'], 'url' );
		$title   = $changes[ $item['id'] ]['fields']['post_title'] ?? null;
		$reach   = wp_admin_app_get_reach( $item['id'] );
		$items[] = array(
			'title'    => $is_open && $title ? html_entity_decode( $title['to'], ENT_QUOTES, 'UTF-8' ) : $item['title'],
			'oldTitle' => $is_open && $title ? $item['title'] : null,
			'type'     => $reach ?? $item['type'],
			'before'   => $is_open ? $review( $url, 'before:' . $item['id'] ) : null,
			'after'    => $is_open ? $review( $url, 'after:' . $item['id'] ) : add_query_arg( 'site-draft-review', 'live', $url ),
			'editUrl'  => $is_open && $edit ? add_query_arg( WP_Site_Draft_Preview::PARAMETER, $post->ID, $edit ) : null,
		) + $item;
	}
	return array(
		'id'          => $post->ID,
		'title'       => $post->post_title,
		'status'      => $post->post_status,
		'isOpen'      => $is_open,
		'isScheduled' => 'future' === $post->post_status,
		'state'       => wp_admin_app_get_site_draft_state( $post ),
		'canUndo'     => ! $is_open && ! $draft->is_undone(),
		'siteUrl'     => home_url( '/' ),
		'link'        => $is_open ? $draft->get_link() : null,
		'canPublish'  => wp_can_use_site_draft( $draft, 'publish' ),
		'items'       => $items,
		'conflicts'   => array_map(
			static function ( $conflict ) use ( $review ) {
				$is_content = 'post_content' === $conflict['name'] && $conflict['id'];
				return array(
					'id'     => $conflict['id'],
					'postId' => $conflict['post'],
					// Blocks show as they look on the site, and everything else as text.
					'ours'   => $is_content ? $review( home_url( '/' ), 'ours:' . $conflict['id'] ) : wp_admin_app_get_plain_value( $conflict['ours'] ),
					'live'   => $is_content ? $review( home_url( '/' ), 'live:' . $conflict['id'] ) : wp_admin_app_get_plain_value( $conflict['live'] ),
					'isPage' => $is_content,
					'text'   => wp_admin_app_get_conflict_text( $conflict ),
				);
			},
			$conflicts
		),
	);
}

/**
 * Says in words where a site draft is on its way.
 *
 * @param WP_Post $post Post of the site draft.
 * @return string|null Text, or null when it is not published and has no date.
 */
function wp_admin_app_get_site_draft_state( $post ) {
	if ( 'future' === $post->post_status ) {
		/* translators: 1: Date. 2: Time. */
		return sprintf( __( 'Will be published on %1$s at %2$s' ), get_the_date( '', $post ), get_the_time( '', $post ) );
	}
	if ( 'publish' !== $post->post_status ) {
		return null;
	}
	return ( new WP_Site_Draft( $post->ID ) )->is_undone()
		? __( 'Published and undone' )
		/* translators: 1: Date. 2: Time. */
		: sprintf( __( 'Published on %1$s at %2$s' ), get_the_modified_date( '', $post ), get_the_modified_time( '', $post ) );
}

/**
 * Says where something shows that is not a page itself.
 *
 * @param int $post_id Post ID.
 * @return string|null Text such as "On all pages", or null for a page.
 */
function wp_admin_app_get_reach( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post || ! in_array( $post->post_type, array( 'wp_template_part', 'wp_block', 'wp_navigation', 'wp_global_styles' ), true ) ) {
		return null;
	}
	if ( 'wp_global_styles' === $post->post_type ) {
		return __( 'On all pages' );
	}
	$uses = wp_get_uses( $post->post_type, 'wp_template_part' === $post->post_type ? get_stylesheet() . "//$post->post_name" : $post_id );
	if ( is_wp_error( $uses ) || ! $uses['total'] ) {
		return null;
	}
	$templates = $uses['counts']['wp_template'] ?? 0;
	if ( $templates && count( get_block_templates() ) <= $templates ) {
		return __( 'On all pages' );
	}
	/* translators: %d: Number of pages, templates, and others. */
	return sprintf( _n( 'In %d place', 'In %d places', $uses['total'] ), $uses['total'] );
}

/**
 * Returns the text of our version of a conflict, when it is one text that someone can write again in place.
 *
 * @param array $conflict Conflict, from WP_Site_Draft::get_conflicts().
 * @return string|null HTML with formatting only, or null for everything else.
 */
function wp_admin_app_get_conflict_text( $conflict ) {
	if ( ! $conflict['id'] || ! is_string( $conflict['ours'] ) ) {
		return null;
	}
	if ( 'post_title' === $conflict['name'] || 'post_excerpt' === $conflict['name'] ) {
		return esc_html( $conflict['ours'] );
	}
	$parts = 'post_content' === $conflict['name'] ? wp_admin_app_split_text_block( $conflict['ours'] ) : null;
	return $parts ? $parts[1] : null;
}

/**
 * Splits a block that is one text, such as a paragraph or a heading.
 *
 * @param string $markup Block markup.
 * @return string[]|null What is before the text, the text, and what is after it.
 */
function wp_admin_app_split_text_block( $markup ) {
	if ( ! preg_match( '#^(<!-- wp:[^\n]*? -->\s*<(p|h[1-6])\b[^>]*>)(.*)(</\2>\s*<!-- /wp:[\w/-]+ -->)$#s', $markup, $matches )
		|| preg_match( '#<!-- |</?(?:p|h[1-6]|div|ul|ol|li|figure|table)\b#', $matches[3] ) ) {
		return null;
	}
	return array( $matches[1], $matches[3], $matches[4] );
}

/**
 * Returns a value of a post or a custom field as text.
 *
 * @param mixed $value Value.
 * @return string Text.
 */
function wp_admin_app_get_plain_value( $value ) {
	return is_array( $value ) ? implode( ', ', array_map( 'strval', $value ) ) : wp_strip_all_tags( (string) $value );
}

/**
 * Returns a page that has a template part, a pattern, or a menu on it.
 *
 * @param int $post_id Post ID.
 * @return string URL. The home page, when nothing better is known.
 */
function wp_admin_app_get_page_with( $post_id ) {
	$post = get_post( $post_id );
	$uses = $post && in_array( $post->post_type, array( 'wp_block', 'wp_navigation' ), true ) ? wp_get_uses( $post->post_type, $post_id ) : null;
	foreach ( is_array( $uses ) ? $uses['items'] : array() as $use ) {
		if ( is_numeric( $use['id'] ) && is_post_publicly_viewable( (int) $use['id'] ) ) {
			return get_permalink( (int) $use['id'] );
		}
	}
	return home_url( '/' );
}

/**
 * Changes a site draft for the screen.
 *
 * @param string $nonce  The nonce of the screen.
 * @param int    $id     ID of the site draft.
 * @param string $action `publish`, `undo`, `schedule`, `unschedule`, `resolve`, `remove`, `rename`, or `delete`.
 * @param array  $args   Optional. What the action needs.
 * @return array A `message` or an `error`.
 */
function wp_admin_app_run_site_draft_action( $nonce, $id, $action, $args = array() ) {
	$draft  = new WP_Site_Draft( (int) $id );
	$needed = in_array( $action, array( 'publish', 'undo', 'schedule', 'unschedule' ), true ) ? 'publish' : 'read';
	if ( ! wp_verify_nonce( $nonce, 'site-drafts' ) || ! wp_can_use_site_draft( $draft, $needed ) ) {
		return array( 'error' => __( 'Sorry, you are not allowed to do that.' ) );
	}
	$message = '';
	$result  = null;
	switch ( $action ) {
		case 'publish':
			$count  = count( $draft->get_changes() );
			$result = $draft->publish();
			/* translators: %d: Number of changes. */
			$message = sprintf( _n( '%d change published.', '%d changes published.', $count ), $count );
			break;
		case 'undo':
			$result  = $draft->undo();
			$message = __( 'Undone. The site is as it was before.' );
			break;
		case 'schedule':
			// The time is the one of the site, without a time zone.
			$date    = date_create_immutable( (string) ( $args['date'] ?? '' ), wp_timezone() );
			$result  = $draft->schedule( $date ? $date->getTimestamp() : 0 );
			$message = __( 'Scheduled.' );
			break;
		case 'unschedule':
			wp_clear_scheduled_hook( 'wp_publish_site_draft', array( $draft->id ) );
			$result  = wp_update_post(
				array(
					'ID'          => $draft->id,
					'post_status' => 'draft',
				),
				true
			);
			$message = __( 'It is not scheduled anymore.' );
			break;
		case 'resolve':
			$version = 'live' === $args['version'] ? 'live' : 'ours';
			if ( isset( $args['text'] ) ) {
				$conflict = current( wp_list_filter( $draft->get_conflicts(), array( 'id' => $args['conflictId'] ) ) );
				$parts    = $conflict && 'post_content' === $conflict['name'] ? wp_admin_app_split_text_block( $conflict['ours'] ) : null;
				$text     = $parts ? wp_kses_post( $args['text'] ) : sanitize_text_field( $args['text'] );
				$markup   = $parts ? $parts[0] . $text . $parts[2] : $text;
				if ( ! $conflict || ( $parts && ! wp_admin_app_split_text_block( $markup ) ) ) {
					return array( 'error' => __( 'This text can not be saved here. Use the editor for it.' ) );
				}
				$version = "new:$markup";
			}
			$draft->resolve( (int) $args['postId'], (string) $args['conflictId'], $version );
			break;
		case 'remove':
			$draft->remove( (int) $args['postId'] );
			$message = __( 'Taken out of the site draft.' );
			break;
		case 'rename':
			$result = wp_update_post(
				array(
					'ID'         => $draft->id,
					'post_title' => wp_slash( sanitize_text_field( $args['title'] ) ),
				),
				true
			);
			break;
		case 'delete':
			$draft->delete();
			$message = __( 'Site draft deleted. The site is the same.' );
			break;
	}
	return is_wp_error( $result ) ? array( 'error' => $result->get_error_message() ) : array( 'message' => $message );
}
