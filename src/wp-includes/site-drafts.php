<?php
/**
 * Site drafts: changes to several live things that are published together.
 *
 * @package WordPress
 * @since 7.3.0
 */

add_action( 'init', '_wp_register_site_draft_post_types', 0 );
add_action( 'post_updated', array( 'WP_Site_Draft', 'follow_live_change' ) );
add_action( 'wp_publish_site_draft', '_wp_publish_scheduled_site_draft' );
add_action( 'wp_head', '_wp_print_site_draft_tab_script', 0 );
add_action( 'admin_head', '_wp_print_site_draft_tab_script', 0 );
add_action( 'wp_footer', '_wp_print_site_draft_bar', 100 );
add_filter( 'show_admin_bar', static fn( $show ) => $show && ! isset( $_GET['site-draft-review'] ) );
add_action( 'admin_bar_menu', '_wp_add_site_draft_to_toolbar', 85 );
add_action( 'wp_site_draft_not_published', '_wp_notify_about_site_draft', 10, 2 );
add_action( 'wp_site_draft_published', '_wp_remove_site_draft_notice' );
add_action( 'before_delete_post', '_wp_remove_site_draft_notice' );
add_action( 'transition_post_status', '_wp_notify_about_suggestion', 10, 3 );
add_filter( 'rest_comment_query', '_wp_filter_site_draft_notes', 10, 2 );
add_filter( 'wp_register_ability_args', array( 'WP_Abilities_Site_Drafts', 'extend_input' ), 10, 2 );
add_filter( 'wp_pre_execute_ability', array( 'WP_Abilities_Site_Drafts', 'run_in_site_draft' ), 10, 4 );
add_filter( 'map_meta_cap', '_wp_map_site_draft_caps', 10, 4 );
add_filter( 'post_row_actions', '_wp_add_suggest_action', 10, 2 );
add_filter( 'page_row_actions', '_wp_add_suggest_action', 10, 2 );
add_action( 'admin_action_suggest_changes', '_wp_start_suggestion' );
add_filter( 'display_post_states', '_wp_add_site_draft_state', 10, 2 );
add_filter( 'block_editor_rest_api_preload_paths', '_wp_skip_preload_for_site_draft' );
add_action( 'enqueue_block_editor_assets', '_wp_open_site_draft_in_editor' );

/**
 * Registers the post types of site drafts and their changes.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_register_site_draft_post_types(): void {
	$args = array(
		'public'     => false,
		'rewrite'    => false,
		'query_var'  => false,
		'can_export' => false,
		'supports'   => array( 'title', 'author' ),
	);
	register_post_type( WP_Site_Draft::POST_TYPE, array( 'label' => __( 'Site drafts' ) ) + $args );
	register_post_type( WP_Site_Draft::CHANGE_TYPE, array( 'label' => __( 'Changes of site drafts' ) ) + $args );
	/*
	 * A new template waits with this status. Core also reads templates that are drafts, and would show their
	 * content instead of the file of the theme.
	 */
	register_post_status(
		'site-draft',
		array(
			'label'    => __( 'In a site draft' ),
			'internal' => true,
		)
	);
	// This would publish the post alone, without its changes.
	remove_action( 'future_' . WP_Site_Draft::POST_TYPE, '_future_post_hook', 5 );
}

/**
 * Publishes a site draft at its time.
 *
 * If something does not fit to the live site anymore, it goes back to being a draft.
 *
 * @since 7.3.0
 * @access private
 *
 * @param int $id ID of the site draft.
 */
function _wp_publish_scheduled_site_draft( $id ): void {
	if ( 'future' !== get_post_status( $id ) ) {
		return;
	}
	$result = ( new WP_Site_Draft( (int) $id ) )->publish();
	if ( is_wp_error( $result ) ) {
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'draft',
			)
		);
		update_post_meta( $id, '_wp_site_draft_problem', wp_slash( $result->get_error_message() ) );

		/**
		 * Fires when a site draft could not be published at its time.
		 *
		 * @since 7.3.0
		 *
		 * @param WP_Site_Draft $draft Site draft. It is a draft again.
		 * @param WP_Error      $error Why it was not published.
		 */
		do_action( 'wp_site_draft_not_published', new WP_Site_Draft( (int) $id ), $result );
	}
}

/**
 * Returns whether the current user can do something with a site draft.
 *
 * @since 7.3.0
 *
 * @param WP_Site_Draft $draft  Site draft.
 * @param string        $action `read` or `publish`.
 * @return bool Whether they can.
 */
function wp_can_use_site_draft( WP_Site_Draft $draft, string $action ): bool {
	$post = get_post( $draft->id );
	if ( ! $post || WP_Site_Draft::POST_TYPE !== $post->post_type || ! current_user_can( 'edit_posts' ) ) {
		return false;
	}
	if ( 'read' === $action ) {
		return get_current_user_id() === (int) $post->post_author || current_user_can( 'edit_others_posts' );
	}
	if ( ! current_user_can( 'publish_posts' ) && ! current_user_can( 'publish_pages' ) ) {
		return false;
	}
	// Someone who publishes needs the permission for each thing in it.
	foreach ( $draft->get_changes() as $post_id => $change ) {
		$type = get_post_type_object( (string) get_post_type( $post_id ) );
		if ( ! $type || ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( $type->cap->publish_posts ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Describes the changes of a site draft for people.
 *
 * @since 7.3.0
 *
 * @param WP_Site_Draft $draft Site draft.
 * @return array[] For each thing that changes, its `id`, `title`, `type`, `link`, and `changes`, the names of what is
 *                 different.
 */
function wp_describe_site_draft( WP_Site_Draft $draft ): array {
	$names = array(
		'post_title'    => __( 'Title' ),
		'post_content'  => __( 'Content' ),
		'post_excerpt'  => __( 'Excerpt' ),
		'post_name'     => __( 'Address' ),
		'post_status'   => __( 'Status' ),
		'post_date'     => __( 'Date' ),
		'post_author'   => __( 'Author' ),
		'_thumbnail_id' => __( 'Featured image' ),
	);
	$items = array();
	foreach ( $draft->get_changes() as $post_id => $change ) {
		$post   = get_post( $post_id );
		$type   = $post ? get_post_type_object( $post->post_type ) : null;
		$status = $change['fields']['post_status'] ?? null;
		if ( $status && ! WP_Site_Draft::is_live_status( $status['from'] ) ) {
			// The first change to a template creates its post, but for people it is not new.
			$changes = array( 'site-draft' === $status['from'] ? __( 'Content' ) : __( 'New' ) );
		} elseif ( $status && 'trash' === $status['to'] ) {
			$changes = array( __( 'Removed' ) );
		} else {
			$changes = array();
			foreach ( array_merge( ...array_values( array_map( 'array_keys', $change ) ) ) as $name ) {
				$taxonomy = get_taxonomy( $name );
				$is_known = isset( $names[ $name ] ) || ( $taxonomy && isset( $change['terms'][ $name ] ) );
				if ( ! str_ends_with( $name, '_gmt' ) ) {
					$changes[] = $is_known ? $names[ $name ] ?? $taxonomy->label : __( 'Settings' );
				}
			}
		}
		$items[] = array(
			'id'      => $post_id,
			'title'   => $post ? html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ) : '',
			'type'    => $type ? $type->labels->singular_name : '',
			'link'    => $post && is_post_type_viewable( $post->post_type ) ? get_permalink( $post ) : null,
			'changes' => array_values( array_unique( $changes ) ),
		);
	}
	return $items;
}

/**
 * Prints the script that keeps a site draft open in one tab of the browser.
 *
 * It adds the site draft to the links that someone follows. If one got lost, for example after a redirect, it
 * goes back to the site draft. Only browsers with the key of a site draft get it.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_print_site_draft_tab_script(): void {
	$known = WP_Site_Draft_Preview::get_known_ids();
	// The review shows the page in a frame, and must not change what the tab around it does.
	if ( ! $known || class_exists( 'WP_Site_Draft_Review', false ) ) {
		return;
	}
	$data   = array(
		'name'  => WP_Site_Draft_Preview::PARAMETER,
		'known' => $known,
		'open'  => array_values( array_intersect( array( WP_Site_Draft_Preview::get_requested_id() ), $known ) )[0] ?? 0,
	);
	$script = <<<'JS'
( ( { name, known, open } ) => {
	const key = 'wp-' + name;
	const url = new URL( location.href );
	if ( ! open ) {
		const lost = Number( sessionStorage.getItem( key ) );
		if ( known.includes( lost ) ) {
			url.searchParams.set( name, lost );
			location.replace( url );
		} else {
			sessionStorage.removeItem( key );
		}
		return;
	}
	sessionStorage.setItem( key, open );
	const addTo = ( { target } ) => {
		const link = sessionStorage.getItem( key ) && target.closest?.( 'a[href]' );
		if ( ! link || link.origin !== location.origin || link.getAttribute( 'href' ).startsWith( '#' ) ) {
			return;
		}
		const address = new URL( link.href );
		address.searchParams.set( name, open );
		link.href = address;
	};
	for ( const type of [ 'pointerdown', 'focusin', 'click' ] ) {
		addEventListener( type, addTo, true );
	}
	addEventListener( 'submit', ( { target } ) => {
		if ( target.method === 'get' && new URL( target.action ).origin === location.origin && ! target.elements[ name ] ) {
			const input = document.createElement( 'input' );
			Object.assign( input, { type: 'hidden', name, value: open } );
			target.append( input );
		}
	}, true );
} )( %s );
JS;
	wp_print_inline_script_tag( str_replace( '%s', wp_json_encode( $data ), $script ) );
}

/**
 * Tells the editor about site drafts: the one of the tab, and those that it can save to.
 *
 * The interface is in `gutenberg/packages/editor/src/components/site-draft/`.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_open_site_draft_in_editor(): void {
	$post = get_post();
	if ( $post && ! WP_Site_Draft::supports( $post ) ) {
		return;
	}
	$id     = WP_Site_Draft_Preview::get_requested_id();
	$open   = $id && in_array( $id, WP_Site_Draft_Preview::get_known_ids(), true ) ? get_post( $id ) : null;
	$drafts = array();
	foreach ( get_posts(
		array(
			'post_type'   => WP_Site_Draft::POST_TYPE,
			'post_status' => WP_Site_Draft::OPEN,
			'numberposts' => 10,
			'orderby'     => 'modified',
		)
	) as $item ) {
		if ( wp_can_use_site_draft( new WP_Site_Draft( $item->ID ), 'read' ) ) {
			$drafts[] = array(
				'title' => $item->post_title,
				'value' => $item->ID . '-' . $item->post_password,
			);
		}
	}
	$json = wp_json_encode(
		array(
			'open'      => $open ? (string) $id : '',
			'parameter' => WP_Site_Draft_Preview::PARAMETER,
			'drafts'    => $drafts,
			'title'     => $open ? $open->post_title : '',
			'posts'     => $open ? array_keys( ( new WP_Site_Draft( $id ) )->get_changes() ) : array(),
			'url'       => $open ? admin_url( "index.php?page=site-drafts&draft=$id" ) : '',
			'notSaved'  => __( 'A plugin changed something in a way that site drafts do not support. This part was not saved.' ),
		),
		JSON_HEX_TAG
	);
	// Before the first request of the editor.
	wp_add_inline_script(
		'wp-api-fetch',
		"window._wpSiteDraft = $json;
		wp.apiFetch.use( ( options, next ) => {
			const { open } = window._wpSiteDraft;
			return next( open ? { ...options, headers: { ...options.headers, 'X-WP-Site-Draft': open } } : options );
		} );
		( ( { fetch } ) => {
			window.fetch = async ( ...args ) => {
				const response = await fetch( ...args );
				if ( response.headers.has( 'X-WP-Site-Draft-Not-Saved' ) ) {
					wp.data?.dispatch( 'core/notices' ).createWarningNotice( window._wpSiteDraft.notSaved, { id: 'site-draft-not-saved' } );
				}
				return response;
			};
		} )( window );"
	);
	if ( $open ) {
		wp_add_inline_script(
			'wp-editor',
			"wp.domReady( () => {
				const { open, parameter } = window._wpSiteDraft;
				if ( window._wpMetaBoxUrl ) {
					window._wpMetaBoxUrl += '&' + parameter + '=' + open;
				}
			} );"
		);
	}
}

/**
 * Leaves out content that the editor would load with the page, because the page has the live site.
 *
 * The editor then asks for it, and gets the site draft.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array $paths REST paths.
 * @return array REST paths.
 */
function _wp_skip_preload_for_site_draft( $paths ) {
	if ( ! WP_Site_Draft_Preview::get_requested_id() ) {
		return $paths;
	}
	$bases = WP_Site_Draft::get_rest_bases();
	return array_values(
		array_filter(
			$paths,
			static fn( $path ): bool => ! in_array( strtok( explode( '/', is_array( $path ) ? $path[0] : $path )[3] ?? '', '?' ), $bases, true )
		)
	);
}

/**
 * Prints the styles of the bar.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_print_site_draft_styles(): void {
	?>
	<style>
		.wp-site-draft{position:fixed;z-index:99998;inset:auto 0 16px;margin:auto;width:max-content;max-width:calc(100vw - 32px);font:13px/20px -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;color:#1e1e1e;background:#fff;border-radius:8px;box-shadow:0 0 0 1px rgba(0,0,0,.1),0 4px 16px rgba(0,0,0,.12)}
		.wp-site-draft *{box-sizing:border-box;margin:0}
		.wp-site-draft__row{display:flex;align-items:center;gap:4px;padding:6px}
		.wp-site-draft :is(button,summary){font:inherit;font-weight:500;color:inherit;background:none;border:0;border-radius:4px;padding:6px 10px;min-height:32px;cursor:pointer;white-space:nowrap}
		.wp-site-draft :is(button,summary):hover{background:#f0f0f0}
		.wp-site-draft :is(button,summary,a):focus-visible{outline:2px solid #3858e9;outline-offset:1px}
		.wp-site-draft button.is-primary{color:#fff;background:#3858e9}
		.wp-site-draft button.is-primary:hover{background:#2145e6}
		.wp-site-draft button:disabled{opacity:.5;cursor:default}
		.wp-site-draft summary{list-style:none;display:flex;align-items:center;gap:8px}
		.wp-site-draft summary::-webkit-details-marker{display:none}
		.wp-site-draft summary::after{content:"";width:6px;height:6px;border:solid;border-width:1.5px 0 0 1.5px;transform:translateY(2px) rotate(45deg)}
		.wp-site-draft details[open]>summary::after{transform:translateY(-1px) rotate(225deg)}
		.wp-site-draft__list{position:absolute;inset:auto 0 calc(100% + 8px);max-height:50vh;overflow:auto;padding:16px;background:#fff;border-radius:8px;box-shadow:0 0 0 1px rgba(0,0,0,.1),0 4px 16px rgba(0,0,0,.12)}
		.wp-site-draft h2{font-family:inherit;font-size:13px;font-weight:600;line-height:20px;letter-spacing:0;color:inherit}
		.wp-site-draft__list ul{list-style:none;padding:0}
		.wp-site-draft__list li{display:flex;justify-content:space-between;gap:24px;padding-top:12px}
		.wp-site-draft__list li>span:first-child{overflow-wrap:anywhere}
		.wp-site-draft__list a{color:inherit;text-decoration:underline;text-underline-offset:2px}
		.wp-site-draft__more{color:#6c6c6c;text-align:end}
		.wp-site-draft__list .is-conflict{color:#8a2424}
		@media (max-width:480px){.wp-site-draft{width:auto;margin:0 16px}.wp-site-draft__row{justify-content:space-between}}
	</style>
	<?php
}

/**
 * Shows the site draft of the tab in the toolbar.
 *
 * On screens of the admin, it also says that they show the live site.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Admin_Bar $wp_admin_bar Toolbar.
 */
function _wp_add_site_draft_to_toolbar( $wp_admin_bar ): void {
	$id = WP_Site_Draft_Preview::get_requested_id();
	if ( ! $id || ! in_array( $id, WP_Site_Draft_Preview::get_known_ids(), true ) || ! wp_can_use_site_draft( new WP_Site_Draft( $id ), 'read' ) ) {
		return;
	}
	$count  = count( ( new WP_Site_Draft( $id ) )->get_changes() );
	$screen = is_admin() ? get_current_screen() : null;
	if ( $screen && str_ends_with( $screen->id, '_page_site-drafts' ) ) {
		return;
	}
	$label = $screen && ! $screen->is_block_editor()
		? __( 'This screen is live' )
		/* translators: %d: Number of changes. */
		: sprintf( _n( '%d change, not published', '%d changes, not published', $count ), $count );
	$wp_admin_bar->add_node(
		array(
			'id'    => 'site-draft',
			'icon'  => 'core/drafts',
			'title' => '<span class="ab-label">' . esc_html( $label ) . '</span>',
			'href'  => admin_url( "index.php?page=site-drafts&draft=$id" ),
			/* translators: %s: Name of a site draft. */
			'meta'  => array( 'menu_title' => sprintf( __( 'Site draft: %s' ), get_post( $id )->post_title ) ),
		)
	);
}

/**
 * Returns which open site drafts change something, for the lists of the admin. The lists show the live site.
 *
 * @since 7.3.0
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 *
 * @return array<int|string, string> The text, by the post ID, and for templates by an ID such as `theme//header`.
 */
function wp_get_site_draft_marks(): array {
	global $wpdb;
	static $marks = null;
	if ( null !== $marks ) {
		return $marks;
	}
	$rows  = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT c.menu_order, d.post_title, d.post_author, p.post_name, p.post_type FROM $wpdb->posts d
			JOIN $wpdb->posts c ON c.post_parent = d.ID AND c.post_type = %s
			JOIN $wpdb->posts p ON p.ID = c.menu_order
			WHERE d.post_type = %s AND d.post_status IN ('draft', 'pending', 'future')",
			WP_Site_Draft::CHANGE_TYPE,
			WP_Site_Draft::POST_TYPE
		)
	);
	$names = array();
	foreach ( $rows as $row ) {
		if ( get_current_user_id() !== (int) $row->post_author && ! current_user_can( 'edit_others_posts' ) ) {
			continue;
		}
		$names[ (int) $row->menu_order ][] = $row->post_title;
		if ( str_starts_with( $row->post_type, 'wp_template' ) ) {
			// Its post may not be there yet for the live site.
			$names[ get_stylesheet() . '//' . $row->post_name ][] = $row->post_title;
		}
	}
	/* translators: %s: Names of site drafts. */
	$marks = array_map( static fn( array $titles ): string => sprintf( __( 'Changed in %s' ), implode( ', ', $titles ) ), $names );
	return $marks;
}

/**
 * Marks posts in a list that a site draft changes.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string[] $states States of the post.
 * @param WP_Post  $post   Post.
 * @return string[] States of the post.
 */
function _wp_add_site_draft_state( $states, $post ) {
	$mark = wp_get_site_draft_marks()[ $post->ID ] ?? null;
	return $mark ? $states + array( 'site_draft' => esc_html( $mark ) ) : $states;
}

/**
 * Tells people that a site draft waits, because something also changed on the live site.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Site_Draft $draft Site draft.
 * @param WP_Error      $error Why it was not published.
 */
function _wp_notify_about_site_draft( $draft, $error ): void {
	wp_create_notice(
		'warning',
		/* translators: %s: Name of a site draft. */
		sprintf( __( '“%s” was not published' ), get_post( $draft->id )->post_title ),
		array(
			'id'         => "core/site-draft/$draft->id",
			'details'    => $error->get_error_message(),
			'capability' => array( 'edit_post', $draft->id ),
			'actions'    => array(
				array(
					'label' => __( 'Review' ),
					'url'   => admin_url( "index.php?page=site-drafts&draft=$draft->id" ),
				),
			),
		)
	);
}

/**
 * Tells people about a suggestion: once those who can publish it, and its author when it comes back.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string  $new_status New status.
 * @param string  $old_status Old status.
 * @param WP_Post $post       Post.
 */
function _wp_notify_about_suggestion( $new_status, $old_status, $post ): void {
	if ( WP_Site_Draft::POST_TYPE !== $post->post_type || $new_status === $old_status ) {
		return;
	}
	$actions = array(
		array(
			'label' => __( 'Review' ),
			'url'   => admin_url( "index.php?page=site-drafts&draft=$post->ID" ),
		),
	);
	if ( 'pending' === $new_status ) {
		wp_remove_notice( "core/site-draft-back/$post->ID", (int) $post->post_author );
		wp_create_notice(
			'info',
			/* translators: 1: Name of a person, or of an app and a person. 2: Name of a site draft. */
			sprintf( __( '%1$s suggests “%2$s”' ), wp_get_site_draft_author( new WP_Site_Draft( $post->ID ) ), $post->post_title ),
			array(
				'id'         => "core/site-draft-suggestion/$post->ID",
				'capability' => 'edit_others_pages',
				'actions'    => $actions,
			)
		);
	} elseif ( 'pending' === $old_status ) {
		wp_remove_notice( "core/site-draft-suggestion/$post->ID" );
		if ( 'draft' === $new_status && get_current_user_id() !== (int) $post->post_author ) {
			wp_create_notice(
				'info',
				/* translators: %s: Name of a site draft. */
				sprintf( __( '“%s” came back to you' ), $post->post_title ),
				array(
					'id'      => "core/site-draft-back/$post->ID",
					'details' => __( 'Look at the reasons, change it, and suggest it again.' ),
					'user'    => (int) $post->post_author,
					'actions' => $actions,
				)
			);
		}
	}
}

/**
 * Lets people change their own published posts in a site draft, also if they may not edit them on the live site.
 *
 * What they save only goes to the site draft, and someone else publishes it. It is only for their own posts, because the
 * editor also shows what visitors do not see, such as custom fields.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string[] $caps    Primitive capabilities that the user needs.
 * @param string   $cap     Capability.
 * @param int      $user_id User ID.
 * @param array    $args    Arguments, with the ID of the post.
 * @return string[] Primitive capabilities that the user needs.
 */
function _wp_map_site_draft_caps( $caps, $cap, $user_id, $args ) {
	if ( 'edit_post' !== $cap || empty( $args[0] ) ) {
		return $caps;
	}
	$id = WP_Site_Draft_Preview::get_draft()->id ?? 0;
	if ( ! $id && is_admin() && 'GET' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && 'edit' === ( $_GET['action'] ?? '' ) ) {
		// The page of the editor shows the live site, but only to start it.
		$id = WP_Site_Draft_Preview::get_requested_id();
	}
	$post  = $id ? get_post( $args[0] ) : null;
	$draft = $id ? get_post( $id ) : null;
	if ( ! $post || ! $draft || 'publish' !== $post->post_status || (int) $post->post_author !== (int) $user_id || (int) $draft->post_author !== (int) $user_id
		|| WP_Site_Draft::POST_TYPE !== $draft->post_type || ! in_array( $draft->post_status, WP_Site_Draft::OPEN, true ) || ! WP_Site_Draft::supports( $post ) ) {
		return $caps;
	}
	return array( get_post_type_object( $post->post_type )->cap->edit_posts );
}

/**
 * Adds "Suggest changes" to published posts that their author may not edit.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string[] $actions Links.
 * @param WP_Post  $post    Post.
 * @return string[] Links.
 */
function _wp_add_suggest_action( $actions, $post ) {
	if ( _wp_can_only_suggest( $post ) ) {
		$url = add_query_arg(
			array(
				'action'   => 'suggest_changes',
				'post'     => $post->ID,
				'_wpnonce' => wp_create_nonce( "suggest-changes-$post->ID" ),
			),
			admin_url( 'admin.php' )
		);

		$actions['suggest_changes'] = sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Suggest changes' ) );
	}
	return $actions;
}

/**
 * Returns whether someone can suggest changes to a post, but not make them.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Post $post Post.
 * @return bool Whether it is like that.
 */
function _wp_can_only_suggest( $post ): bool {
	return 'publish' === $post->post_status && get_current_user_id() === (int) $post->post_author && WP_Site_Draft::supports( $post )
		&& ! current_user_can( 'edit_post', $post->ID ) && current_user_can( get_post_type_object( $post->post_type )->cap->edit_posts );
}

/**
 * Opens the editor with a site draft for someone who can only suggest changes.
 *
 * It is the one that the person already works on, or a new one.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_start_suggestion(): void {
	$post = get_post( absint( $_GET['post'] ?? 0 ) );
	if ( ! $post || ! wp_verify_nonce( $_GET['_wpnonce'] ?? '', "suggest-changes-$post->ID" ) || ! _wp_can_only_suggest( $post ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.' ), '', array( 'response' => 403 ) );
	}
	$open  = get_posts(
		array(
			'post_type'   => WP_Site_Draft::POST_TYPE,
			'post_status' => array( 'draft', 'pending' ),
			'author'      => get_current_user_id(),
			'numberposts' => 1,
		)
	);
	$draft = $open ? new WP_Site_Draft( $open[0]->ID ) : WP_Site_Draft::create( $post->post_title );
	if ( is_wp_error( $draft ) ) {
		wp_die( esc_html( $draft->get_error_message() ) );
	}
	wp_safe_redirect(
		add_query_arg(
			array(
				'post'                           => $post->ID,
				'action'                         => 'edit',
				WP_Site_Draft_Preview::PARAMETER => $draft->id,
			),
			admin_url( 'post.php' )
		)
	);
	exit;
}

/**
 * Returns who made a site draft.
 *
 * @since 7.3.0
 *
 * @param WP_Site_Draft $draft Site draft.
 * @return string The name of the person. If an app did it in their name, such as an agent, also its name.
 */
function wp_get_site_draft_author( WP_Site_Draft $draft ): string {
	$name   = get_the_author_meta( 'display_name', (int) get_post( $draft->id )->post_author );
	$client = get_post_meta( $draft->id, '_wp_site_draft_client', true );
	/* translators: 1: Name of an app. 2: Name of a person. */
	return $client ? sprintf( __( '%1$s, for %2$s' ), $client, $name ) : $name;
}

/**
 * Leaves out the notes of site drafts in the editor of the live site.
 *
 * @since 7.3.0
 * @access private
 *
 * @param array           $args    Arguments of the query.
 * @param WP_REST_Request $request Request.
 * @return array Arguments of the query.
 */
function _wp_filter_site_draft_notes( $args, $request ) {
	if ( 'note' !== $request['type'] ) {
		return $args;
	}
	$draft = WP_Site_Draft_Preview::get_draft();
	$query = array(
		array(
			'key'     => '_wp_site_draft',
			'compare' => 'NOT EXISTS',
		),
	);
	if ( $draft ) {
		$query = array(
			'relation' => 'OR',
			$query[0],
			array(
				'key'   => '_wp_site_draft',
				'value' => $draft->id,
			),
		);
	}
	$args['meta_query'] = isset( $args['meta_query'] ) ? array( $args['meta_query'], $query ) : $query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The query is for the notes of one post.
	return $args;
}

/**
 * Removes the notice about a site draft, when it is published or deleted.
 *
 * @since 7.3.0
 * @access private
 *
 * @param WP_Site_Draft|int $draft Site draft, or the ID of any post.
 */
function _wp_remove_site_draft_notice( $draft ): void {
	$id = $draft instanceof WP_Site_Draft ? $draft->id : (int) $draft;
	if ( WP_Site_Draft::POST_TYPE === get_post_type( $id ) ) {
		wp_remove_notice( "core/site-draft/$id" );
	}
}

/**
 * Prints the bar that says that a page has changes that are not published.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_print_site_draft_bar(): void {
	$draft = WP_Site_Draft_Preview::get_draft();
	if ( ! $draft || class_exists( 'WP_Site_Draft_Review', false ) ) {
		return;
	}
	$items       = wp_describe_site_draft( $draft );
	$count       = count( $items );
	$can_publish = $items && wp_can_use_site_draft( $draft, 'publish' );
	$conflicts   = array_unique( array_column( $draft->get_conflicts(), 'post' ) );
	$data        = array(
		'url'     => rest_url( 'wp/v2/site-drafts/' ),
		'id'      => $draft->id,
		'name'    => WP_Site_Draft_Preview::PARAMETER,
		'nonce'   => wp_create_nonce( 'wp_rest' ),
		'link'    => $draft->get_link(),
		'copied'  => __( 'Link copied' ),
		/* translators: %d: Number of changes. */
		'done'    => sprintf( _n( '%d change published', '%d changes published', $count ), $count ),
		'undone'  => __( 'Undone. The site is as it was before.' ),
		'failure' => __( 'That did not work. Try again.' ),
	);
	_wp_print_site_draft_styles();
	?>
	<div class="wp-site-draft" role="region" aria-label="<?php esc_attr_e( 'Site draft' ); ?>">
		<div class="wp-site-draft__row">
			<span role="status" hidden></span>
			<details>
				<summary>
					<?php
					/* translators: %d: Number of changes. */
					echo esc_html( sprintf( _n( '%d change, not published', '%d changes, not published', $count ), $count ) );
					?>
				</summary>
				<div class="wp-site-draft__list">
					<h2><?php echo esc_html( get_post( $draft->id )->post_title ); ?></h2>
					<ul>
						<?php foreach ( $items as $item ) : ?>
							<li>
								<span>
									<?php if ( $item['link'] ) : ?>
										<a href="<?php echo esc_url( $item['link'] ); ?>"><?php echo esc_html( $item['title'] ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $item['title'] ); ?>
									<?php endif; ?>
									<?php if ( in_array( $item['id'], $conflicts, true ) ) : ?>
										<br><span class="is-conflict"><?php esc_html_e( 'Also changed on the live site' ); ?></span>
									<?php endif; ?>
								</span>
								<span class="wp-site-draft__more"><?php echo esc_html( $item['type'] . ' · ' . implode( ', ', $item['changes'] ) ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			</details>
			<?php if ( $can_publish ) : ?>
				<button type="button" data-action="copy"><?php esc_html_e( 'Copy link' ); ?></button>
			<?php endif; ?>
			<button type="button" data-action="close"><?php esc_html_e( 'Leave' ); ?></button>
			<?php if ( $can_publish ) : ?>
				<button type="button" class="is-primary" data-action="publish" <?php disabled( (bool) $conflicts ); ?>><?php esc_html_e( 'Publish' ); ?></button>
			<?php endif; ?>
			<button type="button" data-action="undo" hidden><?php esc_html_e( 'Undo' ); ?></button>
		</div>
	</div>
	<?php
	$script = <<<'JS'
( ( data ) => {
	const bar = document.querySelector( '.wp-site-draft' );
	const status = bar.querySelector( '[role=status]' );
	const send = async ( path ) => {
		const response = await fetch( data.url + path, { method: 'POST', headers: { 'X-WP-Nonce': data.nonce } } );
		const result = await response.json();
		if ( ! response.ok ) {
			throw new Error( result.message );
		}
		return result;
	};
	const say = ( text, visible ) => {
		for ( const element of bar.querySelectorAll( 'details, button' ) ) {
			element.hidden = ! visible.includes( element.dataset.action ?? 'list' );
		}
		status.style.padding = '6px 10px';
		status.hidden = false;
		status.textContent = text;
	};
	const actions = {
		async copy( button ) {
			await navigator.clipboard.writeText( data.link );
			button.textContent = data.copied;
		},
		close() {
			sessionStorage.removeItem( 'wp-' + data.name );
			const url = new URL( location.href );
			url.searchParams.delete( data.name );
			location.assign( url );
		},
		async publish() {
			await send( data.id + '/publish' );
			say( data.done, [ 'undo', 'close' ] );
		},
		async undo() {
			await send( data.id + '/undo' );
			say( data.undone, [ 'close' ] );
		},
	};
	bar.addEventListener( 'click', async ( { target } ) => {
		const action = target.dataset.action;
		if ( ! action ) {
			return;
		}
		target.disabled = true;
		try {
			await actions[ action ]( target );
		} catch ( error ) {
			say( error.message || data.failure, [ 'list', 'close' ] );
		}
		target.disabled = false;
	} );
} )( %s );
JS;
	wp_print_inline_script_tag( str_replace( '%s', wp_json_encode( $data, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ), $script ) );
}
