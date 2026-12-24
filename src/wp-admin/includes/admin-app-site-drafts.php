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
			// Before someone suggests it again, only what is left to do.
			'parts'    => $is_open ? array_map( 'wp_admin_app_describe_site_draft_part', array_values( 'pending' === $post->post_status ? $draft->get_parts( $item['id'] ) : wp_list_filter( $draft->get_parts( $item['id'] ), array( 'state' => 'rejected' ) ) ) ) : array(),
			'editUrl'  => $is_open && $edit ? add_query_arg( WP_Site_Draft_Preview::PARAMETER, $post->ID, $edit ) : null,
		) + $item;
	}
	return array(
		'id'          => $post->ID,
		'title'       => $post->post_title,
		'status'      => $post->post_status,
		'isOpen'      => $is_open,
		'isPending'   => 'pending' === $post->post_status,
		'author'      => wp_get_site_draft_author( $draft ),
		'isMine'      => get_current_user_id() === (int) $post->post_author,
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
 * Describes one part of a change for the review, so that most of them can be decided without looking at the page.
 *
 * @param array $part Part, from WP_Site_Draft::get_parts().
 * @return array {
 *     The part.
 *
 *     @type string      $id       ID.
 *     @type string      $mark     The mark on the page.
 *     @type string      $kind     `added`, `changed`, or `removed`.
 *     @type string      $label    What it is, such as "Paragraph".
 *     @type array[]     $words    The text, as pieces with a `text` and a `kind`: `same`, `new`, or `gone`.
 *     @type array[]     $settings What is different apart from the text, each with a `name`, and the values `from` and `to`.
 *     @type array|null  $images   The URLs of the pictures `from` and `to`, if they are different.
 *     @type string|null $state    What someone decided.
 *     @type string|null $reason   Why it is rejected.
 * }
 */
function wp_admin_app_describe_site_draft_part( $part ) {
	$words    = array();
	$settings = array();
	$images   = null;
	if ( 'post_content' === $part['name'] ) {
		$blocks = array_map(
			static function ( $markup ) {
				return parse_blocks( $markup )[0] ?? null;
			},
			array(
				'from' => $part['from'],
				'to'   => $part['to'],
			)
		);
		$block  = $blocks['to'] ?? $blocks['from'];
		$type   = $block ? WP_Block_Type_Registry::get_instance()->get_registered( (string) $block['blockName'] ) : null;
		$label  = $type ? $type->title : __( 'Text' );
		$html   = array_map(
			static function ( $markup ) {
				return '' === $markup ? '' : do_blocks( $markup );
			},
			array(
				'from' => $part['from'],
				'to'   => $part['to'],
			)
		);
		$words  = wp_admin_app_compare_words( wp_strip_all_tags( $html['from'], true ), wp_strip_all_tags( $html['to'], true ) );
		$images = wp_admin_app_compare_images( wp_admin_app_get_first_image( $html['from'] ), wp_admin_app_get_first_image( $html['to'] ) );
		if ( 'changed' === $part['kind'] ) {
			$settings = wp_admin_app_compare_attributes( $blocks['from']['attrs'] ?? array(), $blocks['to']['attrs'] ?? array(), $type );
		}
	} elseif ( 'post_status' === $part['name'] ) {
		$label = 'added' === $part['kind'] ? __( 'New' ) : __( 'Move to Trash' );
	} elseif ( '_thumbnail_id' === $part['name'] ) {
		$label  = __( 'Featured image' );
		$images = wp_admin_app_compare_images(
			wp_get_attachment_image_url( (int) ( $part['from'][0] ?? 0 ), 'thumbnail' ),
			wp_get_attachment_image_url( (int) ( $part['to'][0] ?? 0 ), 'thumbnail' )
		);
	} elseif ( 'post_title' === $part['name'] || 'post_excerpt' === $part['name'] ) {
		$label = 'post_title' === $part['name'] ? __( 'Title' ) : __( 'Excerpt' );
		$words = wp_admin_app_compare_words( $part['from'], $part['to'] );
	} else {
		$names    = array(
			'post_name'      => __( 'Address' ),
			'post_date'      => __( 'Date' ),
			'post_author'    => __( 'Author' ),
			'comment_status' => __( 'Discussion' ),
			'post_parent'    => __( 'Parent' ),
			'menu_order'     => __( 'Order' ),
		);
		$taxonomy = 'terms' === $part['group'] ? get_taxonomy( $part['name'] ) : null;
		$label    = $taxonomy ? $taxonomy->label : $names[ $part['name'] ] ?? wp_admin_app_get_setting_name( $part['name'] );
		$get_text = static function ( $value ) use ( $part ) {
			if ( 'terms' === $part['group'] ) {
				return implode(
					', ',
					array_map(
						static function ( $id ) {
							$term = get_term_by( 'term_taxonomy_id', $id );
							return $term ? $term->name : $id;
						},
						$value
					)
				);
			}
			return 'post_author' === $part['name'] ? get_the_author_meta( 'display_name', (int) $value ) : wp_admin_app_get_plain_value( $value );
		};
		$settings = array(
			array(
				'name' => null,
				'from' => wp_html_excerpt( $get_text( $part['from'] ), 80, '…' ),
				'to'   => wp_html_excerpt( $get_text( $part['to'] ), 80, '…' ),
			),
		);
	}
	$note = isset( $part['note'] ) ? get_comment( $part['note'] ) : null;
	return array(
		'id'       => $part['id'],
		// The page has the title as one mark.
		'mark'     => 'post_title' === $part['name'] ? 'post_title' : $part['id'],
		'kind'     => $part['kind'],
		'label'    => $label,
		'words'    => $words,
		'settings' => $settings,
		'images'   => $images,
		'state'    => $part['state'] ?? null,
		'reason'   => $note ? $note->comment_content : null,
	);
}

/**
 * Compares two texts word by word.
 *
 * @param string $from Text.
 * @param string $to   Text.
 * @return array[] Pieces with a `text` and a `kind`: `same`, `new`, or `gone`. Long parts that are the same are shorter.
 */
function wp_admin_app_compare_words( $from, $to ) {
	if ( ! class_exists( 'Text_Diff', false ) ) {
		require ABSPATH . WPINC . '/wp-diff.php';
	}
	$split  = static function ( $text ) {
		return preg_split( '/\s+/u', trim( html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) ), -1, PREG_SPLIT_NO_EMPTY );
	};
	$pieces = array();
	$add    = static function ( $kind, $words ) use ( &$pieces ) {
		if ( $words ) {
			$pieces[] = array(
				'kind'  => $kind,
				'words' => $words,
			);
		}
	};
	$diff   = new Text_Diff( 'auto', array( $split( $from ), $split( $to ) ) );
	foreach ( $diff->getDiff() as $operation ) {
		if ( $operation instanceof Text_Diff_Op_copy ) {
			$add( 'same', $operation->orig );
		} else {
			$add( 'gone', $operation->orig );
			$add( 'new', $operation->final );
		}
	}
	// A few words around a change say where it is.
	$last = count( $pieces ) - 1;
	foreach ( $pieces as $index => $piece ) {
		$words = $piece['words'];
		$count = count( $words );
		if ( 'same' === $piece['kind'] && $last > 0 ) {
			if ( 0 === $index && $count > 4 ) {
				$words = array( '…', ...array_slice( $words, -3 ) );
			} elseif ( $index === $last && $count > 4 ) {
				$words = array( ...array_slice( $words, 0, 3 ), '…' );
			} elseif ( $count > 8 ) {
				$words = array( ...array_slice( $words, 0, 3 ), '…', ...array_slice( $words, -3 ) );
			}
		} elseif ( $count > 40 ) {
			$words = array( ...array_slice( $words, 0, 40 ), '…' );
		}
		$pieces[ $index ] = array(
			'kind' => $piece['kind'],
			'text' => implode( ' ', $words ),
		);
	}
	return $pieces;
}

/**
 * Compares the settings of two versions of a block.
 *
 * @param array              $from Attributes.
 * @param array              $to   Attributes.
 * @param WP_Block_Type|null $type Block type.
 * @return array[] Each with a `name`, and the values `from` and `to` as text.
 */
function wp_admin_app_compare_attributes( $from, $to, $type ) {
	$flatten = static function ( $values, $prefix = '' ) use ( &$flatten ) {
		$flat = array();
		foreach ( $values as $name => $value ) {
			// The IDs of notes are no setting, and `style` is only a container.
			if ( 'noteId' === $name ) {
				continue;
			}
			if ( is_array( $value ) && $value && ! array_is_list( $value ) ) {
				$flat += $flatten( $value, "$prefix$name." );
			} else {
				$flat[ $prefix . $name ] = is_array( $value ) ? wp_json_encode( $value ) : $value;
			}
		}
		return $flat;
	};
	$from    = $flatten( $from );
	$to      = $flatten( $to );
	$result  = array();
	$text    = static function ( $value ) {
		if ( is_bool( $value ) ) {
			return $value ? __( 'On' ) : __( 'Off' );
		}
		// Presets are saved like `var:preset|spacing|30`.
		return wp_html_excerpt( preg_replace( '/^var:preset\|[\w-]+\|/', '', (string) $value ), 60, '…' );
	};
	foreach ( array_keys( $from + $to ) as $name ) {
		if ( ( $from[ $name ] ?? null ) === ( $to[ $name ] ?? null ) ) {
			continue;
		}
		$default  = $type->attributes[ $name ]['default'] ?? null;
		$result[] = array(
			'name' => wp_admin_app_get_setting_name( $name ),
			'from' => $text( $from[ $name ] ?? $default ),
			'to'   => $text( $to[ $name ] ?? $default ),
		);
	}
	return array_slice( $result, 0, 6 );
}

/**
 * Returns the name of a setting for people, from its name in code.
 *
 * @param string $name Such as `style.spacing.blockGap`.
 * @return string Such as "Block gap".
 */
function wp_admin_app_get_setting_name( $name ) {
	$parts = explode( '.', $name );
	$last  = array_pop( $parts );
	if ( in_array( $last, array( 'top', 'right', 'bottom', 'left' ), true ) && $parts ) {
		$last = array_pop( $parts ) . ' ' . $last;
	}
	return ucfirst( strtolower( trim( preg_replace( array( '/([a-z])([A-Z])/', '/[_-]+/' ), array( '$1 $2', ' ' ), $last ) ) ) );
}

/**
 * Returns the URL of the first image in HTML.
 *
 * @param string $html HTML.
 * @return string|null URL.
 */
function wp_admin_app_get_first_image( $html ) {
	$tags = new WP_HTML_Tag_Processor( $html );
	return $tags->next_tag( 'img' ) ? $tags->get_attribute( 'src' ) : null;
}

/**
 * Compares two images.
 *
 * @param string|null|false $from URL.
 * @param string|null|false $to   URL.
 * @return array|null Both URLs, or null if they are the same.
 */
function wp_admin_app_compare_images( $from, $to ) {
	return (string) $from === (string) $to ? null : array(
		'from' => $from ? $from : null,
		'to'   => $to ? $to : null,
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
 * @param string $action `publish`, `publish-accepted`, `decide`, `suggest`, `send-back`, `undo`, `schedule`, `unschedule`, `resolve`, `remove`, `rename`, or `delete`.
 * @param array  $args   Optional. What the action needs.
 * @return array A `message` or an `error`.
 */
function wp_admin_app_run_site_draft_action( $nonce, $id, $action, $args = array() ) {
	$draft  = new WP_Site_Draft( (int) $id );
	$needed = in_array( $action, array( 'publish', 'publish-accepted', 'decide', 'send-back', 'undo', 'schedule', 'unschedule' ), true ) ? 'publish' : 'read';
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
		case 'publish-accepted':
			$result  = $draft->publish_accepted();
			$message = __( 'What you accepted is published.' );
			break;
		case 'decide':
			$ids = isset( $args['partId'] ) ? array( (string) $args['partId'] ) : array_column( $draft->get_parts( (int) $args['postId'] ), 'id' );
			foreach ( $ids as $part_id ) {
				$result = $draft->decide( (int) $args['postId'], $part_id, in_array( $args['state'], array( 'accepted', 'rejected' ), true ) ? $args['state'] : '', sanitize_textarea_field( $args['reason'] ?? '' ) );
				if ( is_wp_error( $result ) ) {
					break;
				}
			}
			break;
		case 'suggest':
			$result  = $draft->suggest();
			$message = __( 'Suggested. The people who can publish it get a notification.' );
			break;
		case 'send-back':
			$result = $draft->send_back();
			/* translators: %s: Name of a person. */
			$message = sprintf( __( 'Sent back to %s.' ), wp_get_site_draft_author( $draft ) );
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
