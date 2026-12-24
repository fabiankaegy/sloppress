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
add_action( 'admin_footer', '_wp_print_site_draft_live_bar', 100 );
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
	if ( ! $known ) {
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
 * Lets the editor work with the site draft of the tab, and says so above the content.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_open_site_draft_in_editor(): void {
	$id = WP_Site_Draft_Preview::get_requested_id();
	if ( ! $id || ! in_array( $id, WP_Site_Draft_Preview::get_known_ids(), true ) ) {
		return;
	}
	$data = array(
		'id'       => $id,
		'header'   => 'X-WP-Site-Draft',
		'name'     => WP_Site_Draft_Preview::PARAMETER,
		/* translators: %s: Name of a site draft. */
		'notice'   => sprintf( __( 'You are editing the site draft “%s”. Nothing is live until you publish it.' ), get_post( $id )->post_title ),
		'notSaved' => __( 'A plugin changed something in a way that site drafts do not support. This part was not saved.' ),
	);
	$json = wp_json_encode( $data, JSON_HEX_TAG );
	wp_add_inline_script(
		'wp-api-fetch',
		"( ( data ) => {
			wp.apiFetch.use( ( options, next ) => next( { ...options, headers: { ...options.headers, [ data.header ]: String( data.id ) } } ) );
			const { fetch } = window;
			window.fetch = async ( ...args ) => {
				const response = await fetch( ...args );
				if ( response.headers.has( data.header + '-Not-Saved' ) ) {
					wp.data?.dispatch( 'core/notices' ).createWarningNotice( data.notSaved, { id: 'site-draft-not-saved' } );
				}
				return response;
			};
		} )( $json );"
	);
	wp_add_inline_script(
		'wp-editor',
		"( ( data ) => {
			wp.domReady( () => {
				if ( window._wpMetaBoxUrl ) {
					window._wpMetaBoxUrl += '&' + data.name + '=' + data.id;
				}
				wp.data.dispatch( 'core/notices' ).createInfoNotice( data.notice, { id: 'site-draft', isDismissible: false } );
			} );
		} )( $json );"
	);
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
		.wp-site-draft__text{padding:6px 10px}
		.wp-site-draft .wp-site-draft__link{padding:6px 10px;font-weight:500;color:#3858e9;text-decoration:none;white-space:nowrap}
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
 * Says on screens of the admin that they show the live site, while a site draft is open in the same tab.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_print_site_draft_live_bar(): void {
	$id = WP_Site_Draft_Preview::get_requested_id();
	if ( ! $id || get_current_screen()->is_block_editor() || ! in_array( $id, WP_Site_Draft_Preview::get_known_ids(), true ) ) {
		return;
	}
	_wp_print_site_draft_styles();
	?>
	<div class="wp-site-draft" role="region" aria-label="<?php esc_attr_e( 'Site draft' ); ?>">
		<div class="wp-site-draft__row">
			<span class="wp-site-draft__text"><?php esc_html_e( 'This screen shows and changes the live site' ); ?></span>
			<a class="wp-site-draft__link" href="<?php echo esc_url( add_query_arg( WP_Site_Draft_Preview::PARAMETER, $id, home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Back to the site draft' ); ?></a>
		</div>
	</div>
	<?php
}

/**
 * Prints the bar that says that a page has changes that are not published.
 *
 * @since 7.3.0
 * @access private
 */
function _wp_print_site_draft_bar(): void {
	$draft = WP_Site_Draft_Preview::get_draft();
	if ( ! $draft ) {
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
