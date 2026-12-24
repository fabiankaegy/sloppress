<?php
/**
 * Admin app: the dashboard.
 *
 * @package WordPress
 * @subpackage Administration
 */

use Dom\HTMLDocument;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The names of the DOM.

/**
 * Collects the widgets of a dashboard while its file prints them.
 *
 * The widgets are the meta boxes of the classic dashboard, so what plugins register, remove
 * and replace works as it is, and the layout is in the same options of the user. The app has
 * its own components for the widgets of WordPress, unless a plugin replaced their callback.
 * The other widgets keep the markup that their callback prints.
 *
 * @see gutenberg/routes/admin-screen/dashboard/
 */
class WP_Admin_App_Dashboard {

	/** The columns of the dashboard, which are the contexts of its meta boxes. */
	const CONTEXTS = array( 'normal', 'side', 'column3', 'column4' );

	/** The widgets that the app has a component for, with the callback of WordPress, and the method with their data. */
	const COMPONENTS = array(
		'dashboard_site_health'       => array( 'wp_dashboard_site_health', 'get_site_health' ),
		'dashboard_right_now'         => array( 'wp_dashboard_right_now', 'get_glance' ),
		'dashboard_activity'          => array( 'wp_dashboard_site_activity', 'get_activity' ),
		'dashboard_quick_press'       => array( 'wp_dashboard_quick_press', 'get_quick_draft' ),
		'dashboard_primary'           => array( 'wp_dashboard_events_news', 'get_events_and_news' ),
		'dashboard_php_nag'           => array( 'wp_dashboard_php_nag', 'get_nag' ),
		'dashboard_browser_nag'       => array( 'wp_dashboard_browser_nag', 'get_nag' ),
		'network_dashboard_right_now' => array( 'wp_network_dashboard_right_now', 'get_network' ),
	);

	/** The row actions of a comment that the app has buttons for. */
	const COMMENT_ACTIONS = array( 'approve', 'unapprove', 'reply', 'edit', 'spam', 'trash', 'delete', 'view' );

	/** The transient with the widgets that took long the last time, and with how many milliseconds. */
	const SLOW_WIDGETS = 'admin_app_slow_widgets';

	/** From how many milliseconds on the rest of the page does not wait for a widget. */
	const SLOW_TIME = 200;

	/** The number of comments that show. */
	const COMMENTS = 5;

	/**
	 * The ID of the screen, such as `dashboard-network`.
	 *
	 * @var string
	 */
	private $page;

	/**
	 * The meta boxes, by ID, with the callbacks that they had.
	 *
	 * @var array[]
	 */
	private $boxes = array();

	/**
	 * What the widgets of plugins printed, by ID.
	 *
	 * @var string[]
	 */
	private $html = array();

	/**
	 * How many milliseconds slow widgets took the last time, by ID.
	 *
	 * @var int[]
	 */
	private $slow = array();

	/**
	 * The same, before this request.
	 *
	 * @var int[]
	 */
	private $known_slow = array();

	/**
	 * Whether the browser gets the slow widgets later.
	 *
	 * @var bool
	 */
	private $can_wait;

	/**
	 * The widget whose settings are open.
	 *
	 * @var string
	 */
	private $configured = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Picks what to show.
		if ( isset( $_GET['edit'] ) && is_string( $_GET['edit'] ) ) {
			// Otherwise the settings replace the content of the widget. The app has both.
			$this->configured = wp_unslash( $_GET['edit'] );
			unset( $_GET['edit'] );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$this->can_wait = 'complete' !== ( $_SERVER['HTTP_X_WP_REACT_ROWS'] ?? '' );
	}

	/**
	 * Takes the place of all callbacks, right before the file prints the widgets.
	 *
	 * @global array $wp_meta_boxes The meta boxes.
	 */
	public function start() {
		global $wp_meta_boxes;

		$this->page = get_current_screen()->id;
		$slow       = get_transient( self::SLOW_WIDGETS );
		$this->slow = is_array( $slow ) ? $slow : array();

		$this->known_slow = $this->slow;
		foreach ( $wp_meta_boxes[ $this->page ] ?? array() as $context => $priorities ) {
			foreach ( $priorities as $priority => $boxes ) {
				foreach ( $boxes as $id => $box ) {
					if ( $box && isset( $box['callback'] ) ) {
						$this->boxes[ $id ] = $box;
						$wp_meta_boxes[ $this->page ][ $context ][ $priority ][ $id ]['callback'] = array( $this, 'print_widget' );
					}
				}
			}
		}
	}

	/**
	 * Keeps what a widget prints, and prints a comment in its place.
	 *
	 * @param mixed $data_object What the callback gets.
	 * @param array $box         The meta box.
	 */
	public function print_widget( $data_object, $box ) {
		$id = $box['id'];
		// It does not have what `do_meta_boxes()` keeps for itself.
		$this->boxes[ $id ]['args'] = $box['args'];
		if ( ! $this->has_component( $id ) && ! $this->is_late( $id ) ) {
			$this->html[ $id ] = $this->capture_widget( $id );
		}
		echo "<!-- admin-app-widget $id -->"; // phpcs:ignore WordPress.Security.EscapeOutput -- The classic screen prints it as it is.
	}

	/**
	 * Returns the content of the screen as the classic file would have printed it.
	 *
	 * @param string $content What the file printed.
	 * @return string The content with the widgets.
	 */
	public function restore( $content ) {
		foreach ( $this->boxes as $id => $box ) {
			$comment = "<!-- admin-app-widget $id -->";
			if ( str_contains( $content, $comment ) ) {
				$content = str_replace( $comment, $this->html[ $id ] ?? $this->capture_widget( $id ), $content );
			}
		}
		return $content;
	}

	/**
	 * Determines whether the app has a component for a widget.
	 *
	 * @param string $id The ID of the widget.
	 * @return bool Whether it has one, and the callback is still the one of WordPress.
	 */
	private function has_component( $id ) {
		return isset( self::COMPONENTS[ $id ] ) && self::COMPONENTS[ $id ][0] === $this->boxes[ $id ]['callback'];
	}

	/**
	 * Determines whether the page does not wait for a widget, because it took long the last time.
	 *
	 * @param string $id The ID of the widget.
	 * @return bool Whether it comes later.
	 */
	private function is_late( $id ) {
		return $this->can_wait && isset( $this->slow[ $id ] );
	}

	/**
	 * Runs the callback of a widget, and remembers when it is slow.
	 *
	 * @param string $id The ID of the widget.
	 * @return string What it printed.
	 */
	private function capture_widget( $id ) {
		$box  = $this->boxes[ $id ];
		$time = hrtime( true );
		$html = self::capture( $box['callback'], '', $box );
		$time = (int) ( ( hrtime( true ) - $time ) / 1e6 );
		// One that is almost as slow stays in the list, so that it does not change with each request.
		if ( $time >= ( isset( $this->slow[ $id ] ) ? self::SLOW_TIME / 2 : self::SLOW_TIME ) ) {
			$this->slow[ $id ] = $time;
		} else {
			unset( $this->slow[ $id ] );
		}
		return $html;
	}

	/**
	 * Returns what a function prints. An error in the code of a plugin does not stop the rest.
	 *
	 * @param callable $callback The function.
	 * @param mixed    ...$args  Its arguments.
	 * @return string What it printed.
	 */
	private static function capture( $callback, ...$args ) {
		$level = ob_get_level();
		ob_start();
		try {
			call_user_func_array( $callback, $args );
		} catch ( Throwable $error ) {
			error_log( "A widget of the dashboard does not work. $error" );
			while ( ob_get_level() > $level + 1 ) {
				ob_end_clean();
			}
			ob_clean();
			echo '<p>', esc_html__( 'This widget does not work right now.' ), '</p>';
		}
		return (string) ob_get_clean();
	}

	/**
	 * Closes the elements that markup of a plugin leaves open, so that they do not contain the rest of the page.
	 *
	 * @param string $html The markup.
	 * @return string The markup, or an empty string when there is nothing in it.
	 */
	private static function balance( $html ) {
		return '' === trim( $html ) ? '' : trim( HTMLDocument::createFromString( "<!DOCTYPE html><meta charset=\"utf-8\"><body>$html", LIBXML_NOERROR )->body->innerHTML );
	}

	/**
	 * Returns the markup that the app shows as it is, by the ID of the widget.
	 *
	 * The settings of a widget have its ID and `-control`. The welcome panel of a plugin has `welcome-panel`.
	 *
	 * @param Dom\Element|null $welcome_panel The welcome panel, as the file printed it.
	 * @return string[] The markup.
	 */
	public function get_parts( $welcome_panel ) {
		$parts = array();
		foreach ( $this->boxes as $id => $box ) {
			if ( isset( $this->html[ $id ] ) ) {
				$parts[ $id ] = self::balance( $this->html[ $id ] );
			} elseif ( ! $this->has_component( $id ) ) {
				$parts[ $id ] = '<p class="admin-app__loading">' . esc_html__( 'Loading&hellip;' ) . '</p>';
			} elseif ( 'dashboard_right_now' === $id ) {
				$parts[ $id ] = self::balance( self::capture( 'do_action', 'rightnow_end' ) . self::capture( 'do_action', 'activity_box_end' ) );
			} elseif ( 'network_dashboard_right_now' === $id ) {
				$parts[ $id ] = self::balance( self::capture( 'do_action', 'wpmuadminresult' ) . self::capture( 'do_action', 'mu_rightnow_end' ) . self::capture( 'do_action', 'mu_activity_box_end' ) );
			}
		}
		foreach ( array_keys( (array) ( $GLOBALS['wp_dashboard_control_callbacks'] ?? array() ) ) as $id ) {
			if ( isset( $this->boxes[ $id ] ) ) {
				$parts[ "$id-control" ] = self::balance( self::capture( '_wp_dashboard_control_callback', '', array( 'id' => $id ) ) );
			}
		}
		if ( $welcome_panel && ! $this->is_core_welcome_panel() ) {
			foreach ( iterator_to_array( $welcome_panel->querySelectorAll( '.welcome-panel-close, #welcomepanelnonce' ) ) as $element ) {
				$element->remove();
			}
			$parts['welcome-panel'] = $welcome_panel->innerHTML;
		}
		return array_filter( $parts );
	}

	/**
	 * Returns what the app shows.
	 *
	 * @param Dom\Element|null $welcome_panel The welcome panel, as the file printed it.
	 * @return array The data. See `Dashboard` in gutenberg/routes/admin-screen/dashboard/types.ts.
	 */
	public function get_data( $welcome_panel ) {
		global $wp_meta_boxes, $wp_dashboard_control_callbacks;

		$columns = array_fill_keys( self::CONTEXTS, array() );
		$widgets = array();
		$hidden  = get_hidden_meta_boxes( get_current_screen() );
		$closed  = array();
		foreach ( self::CONTEXTS as $context ) {
			foreach ( array( 'high', 'sorted', 'core', 'default', 'low' ) as $priority ) {
				foreach ( $wp_meta_boxes[ $this->page ][ $context ][ $priority ] ?? array() as $id => $box ) {
					if ( ! $box || ! $box['title'] || ! isset( $this->boxes[ $id ] ) || isset( $widgets[ $id ] ) ) {
						continue;
					}
					$classes = explode( ' ', postbox_classes( $id, $this->page ) );
					if ( in_array( 'closed', $classes, true ) ) {
						$closed[] = (string) $id;
					}
					$columns[ $context ][] = (string) $id;
					$widgets[ $id ]        = array(
						'id'           => (string) $id,
						'title'        => self::get_title( $box ),
						'classes'      => implode( ' ', array_diff( $classes, array( 'closed' ) ) ),
						'hasComponent' => $this->has_component( $id ),
						'hasControl'   => isset( $wp_dashboard_control_callbacks[ $id ] ),
						'canMove'      => 'dashboard_browser_nag' !== $id,
						'data'         => $this->has_component( $id ) ? $this->{self::COMPONENTS[ $id ][1]}( $id ) : null,
					);
				}
			}
		}

		return array(
			'page'       => $this->page,
			// The dashboard of a user is in a folder of its own, but leads to the site.
			'adminUrl'   => admin_url( '', 'relative' ),
			'columns'    => array_values( $columns ),
			'closed'     => $closed,
			'hidden'     => array_values( array_intersect( $hidden, array_keys( $widgets ) ) ),
			'widgets'    => (object) $widgets,
			'configured' => $this->configured,
			'welcome'    => $welcome_panel ? array(
				'isShown' => ! $welcome_panel->matches( '.hidden' ),
				'panel'   => $this->is_core_welcome_panel() ? self::get_welcome_panel() : null,
			) : null,
			'nonces'     => array(
				'boxes'   => wp_create_nonce( 'closedpostboxes' ),
				'order'   => wp_create_nonce( 'meta-box-order' ),
				'welcome' => wp_create_nonce( 'welcome-panel-nonce' ),
				'reply'   => wp_create_nonce( 'replyto-comment' ),
				'events'  => wp_create_nonce( 'community_events' ),
			),
		);
	}

	/**
	 * Returns the widgets that the page does not wait for.
	 *
	 * @return string[] Their IDs.
	 */
	private function get_late_widgets() {
		return array_filter(
			array_keys( $this->boxes ),
			function ( $id ) {
				return ! isset( $this->html[ $id ] ) && ! $this->has_component( $id );
			}
		);
	}

	/**
	 * Keeps room for what the widgets load later, with the heights that this browser remembers.
	 *
	 * It is before the widgets, so that they never show without that. `widget-heights.ts` has the rest.
	 */
	public function print_widget_heights() {
		if ( isset( $_SERVER['HTTP_X_WP_REACT_ROWS'] ) ) {
			return;
		}
		wp_print_inline_script_tag(
			<<<'JS'
			try {
				const { width, heights } = JSON.parse( localStorage.getItem( 'wpAdminAppWidgetHeights' ) );
				if ( width === innerWidth ) {
					const style = document.createElement( 'style' );
					style.id = 'admin-app-widget-heights';
					style.textContent = Object.entries( heights ).map( ( [ id, height ] ) => `#${ CSS.escape( id ) } .inside{min-height:${ height }px}` ).join( '' );
					document.head.append( style );
				}
			} catch {}
			JS
		);
	}

	/**
	 * Prints the slow widgets, after the browser got the rest of the content, and moves them to their place.
	 *
	 * The scripts of the page are after this, so they find the widgets. When the app opens the dashboard without
	 * a page load, it only gets to know that there are more, and asks for the complete version of the screen.
	 */
	public function print_late_widgets() {
		$widgets = $this->get_late_widgets();
		if ( $widgets && isset( $_SERVER['HTTP_X_WP_REACT_ROWS'] ) ) {
			echo '<div hidden id="wp-admin-app-partial"></div>';
		} else {
			foreach ( $widgets as $id ) {
				if ( ob_get_level() ) {
					ob_flush();
				}
				flush();
				echo '<div hidden>', self::balance( $this->capture_widget( $id ) ), '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- The classic screen prints it as it is.
				wp_print_inline_script_tag(
					sprintf(
						'( ( late, id ) => { document.querySelector( `[data-part="${ CSS.escape( id ) }"]` )?.replaceChildren( ...late.childNodes ); late.remove(); } )( document.currentScript.previousElementSibling, %s );',
						wp_json_encode( $id, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES )
					)
				);
			}
		}
		if ( array_keys( $this->known_slow ) !== array_keys( $this->slow ) ) {
			set_transient( self::SLOW_WIDGETS, $this->slow, WEEK_IN_SECONDS );
		}
	}

	/**
	 * Returns the title of a widget, without the links that WordPress adds to it.
	 *
	 * @param array $box The meta box.
	 * @return string The title.
	 */
	private static function get_title( $box ) {
		$title = is_array( $box['args'] ) && isset( $box['args']['__widget_basename'] ) ? $box['args']['__widget_basename'] : $box['title'];
		// Such as the title that the list of drafts has without JavaScript.
		$title = preg_replace( '~<(span|a) class=["\'](?:hide-if-js|postbox-title-action|edit-box open-box)["\'].*?</\1>~s', '', $title );
		return wp_admin_app_get_label( self::decode( wp_strip_all_tags( $title ) ) );
	}

	/**
	 * Returns text without entities, because React escapes it.
	 *
	 * @param string $text The text.
	 * @return string The text without entities.
	 */
	private static function decode( $text ) {
		return trim( html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * Determines whether only WordPress prints the welcome panel.
	 *
	 * @global WP_Hook[] $wp_filter The hooks.
	 *
	 * @return bool Whether the app can show its own.
	 */
	private function is_core_welcome_panel() {
		global $wp_filter;

		$callbacks = array_merge( array(), ...array_values( $wp_filter['welcome_panel']->callbacks ?? array() ) );
		return 1 === count( $callbacks ) && false !== has_action( 'welcome_panel', 'wp_welcome_panel' );
	}

	/**
	 * Returns what the welcome panel leads to.
	 *
	 * @see wp_welcome_panel()
	 *
	 * @return array The version, the background, and the URLs.
	 */
	private static function get_welcome_panel() {
		$is_block_theme = wp_is_block_theme();
		return array(
			'version'      => explode( '-', wp_get_wp_version() )[0],
			'background'   => (string) file_get_contents( ABSPATH . 'wp-admin/images/dashboard-background.svg' ),
			'isBlockTheme' => $is_block_theme,
			'customizeUrl' => ! $is_block_theme && current_user_can( 'customize' ) ? wp_customize_url() : null,
		);
	}

	/**
	 * Returns the result of the last checks of the site.
	 *
	 * @see wp_dashboard_site_health()
	 *
	 * @return array The number of checks by their result.
	 */
	private function get_site_health() {
		return WP_Site_Health::get_site_status_counts();
	}

	/**
	 * Returns what is on the site.
	 *
	 * @see wp_dashboard_right_now()
	 *
	 * @return array The numbers, and what plugins add.
	 */
	private function get_glance() {
		$items = array();
		foreach ( array( 'post', 'page' ) as $name ) {
			$type  = get_post_type_object( $name );
			$count = (int) ( wp_count_posts( $name )->publish ?? 0 );
			if ( $type && $count ) {
				$items[] = array(
					'type'  => $name,
					'count' => $count,
					'label' => self::decode( $type->labels->name ),
					'href'  => current_user_can( $type->cap->edit_posts ) ? "edit.php?post_status=publish&post_type=$name" : null,
				);
			}
		}

		$comments = wp_count_comments();
		$privacy  = null;
		if ( current_user_can( 'manage_options' ) && ! get_option( 'blog_public' ) ) {
			$privacy = array(
				/** This filter is documented in wp-admin/includes/dashboard.php */
				'title' => self::decode( wp_strip_all_tags( apply_filters( 'privacy_on_link_title', '' ) ) ),
				/** This filter is documented in wp-admin/includes/dashboard.php */
				'text'  => self::decode( wp_strip_all_tags( apply_filters( 'privacy_on_link_text', __( 'Search engines discouraged' ) ) ) ),
			);
		}

		return array(
			'items'    => $items,
			'comments' => $comments->approved || $comments->moderated ? array(
				'approved'  => (int) $comments->approved,
				'moderated' => (int) $comments->moderated,
			) : null,
			/** This filter is documented in wp-admin/includes/dashboard.php */
			'extra'    => array_values( array_filter( array_map( array( __CLASS__, 'balance' ), array_map( 'strval', (array) apply_filters( 'dashboard_glance_items', array() ) ) ) ) ),
			'version'  => self::balance( self::capture( 'update_right_now_message' ) ),
			'privacy'  => $privacy,
		);
	}

	/**
	 * Returns the last posts and comments.
	 *
	 * @see wp_dashboard_site_activity()
	 *
	 * @return array The posts, the comments, and the number of comments.
	 */
	private function get_activity() {
		$counts = wp_count_comments();
		return array(
			'future'       => self::get_activity_posts( 'future', 'ASC' ),
			'published'    => self::get_activity_posts( 'publish', 'DESC' ),
			// The ones that do not show yet take the place of those that someone removes.
			'comments'     => self::get_comments( 2 * self::COMMENTS ),
			'commentCount' => self::COMMENTS,
			'user'         => array(
				'author' => wp_get_current_user()->display_name,
				'avatar' => get_option( 'show_avatars' ) ? get_avatar_url( get_current_user_id(), array( 'size' => 64 ) ) : null,
			),
			'counts'       => ! current_user_can( 'edit_posts' ) ? null : array(
				'all'       => (int) $counts->all,
				'moderated' => (int) $counts->moderated,
				'approved'  => (int) $counts->approved,
				'spam'      => (int) $counts->spam,
				'trash'     => (int) $counts->trash,
			),
		);
	}

	/**
	 * Returns posts for the activity.
	 *
	 * @see wp_dashboard_recent_posts()
	 *
	 * @param string $status The status.
	 * @param string $order  The order of the dates.
	 * @return array[] The posts.
	 */
	private static function get_activity_posts( $status, $order ) {
		/** This filter is documented in wp-admin/includes/dashboard.php */
		$args = apply_filters(
			'dashboard_recent_posts_query_args',
			array(
				'post_type'      => 'post',
				'post_status'    => $status,
				'orderby'        => 'date',
				'order'          => $order,
				'posts_per_page' => 5,
				'no_found_rows'  => true,
				'cache_results'  => true,
				'perm'           => 'future' === $status ? 'editable' : 'readable',
			)
		);

		$posts = array();
		foreach ( ( new WP_Query( $args ) )->posts as $post ) {
			$post    = get_post( $post );
			$posts[] = array(
				'id'    => $post->ID,
				'title' => self::decode( _draft_or_post_title( $post ) ),
				'href'  => current_user_can( 'edit_post', $post->ID ) ? get_edit_post_link( $post, 'raw' ) : get_permalink( $post ),
				'date'  => get_post_time( DATE_ATOM, true, $post ),
			);
		}
		return $posts;
	}

	/**
	 * Returns the last comments that the user can see.
	 *
	 * @see wp_dashboard_recent_comments()
	 *
	 * @param int $number How many.
	 * @return array[] The comments.
	 */
	private static function get_comments( $number ) {
		$comments = array();
		$args     = array(
			'number' => $number * 3,
			'offset' => 0,
		);
		if ( ! current_user_can( 'edit_posts' ) ) {
			$args['status'] = 'approve';
		}

		do {
			$possible = get_comments( $args );
			foreach ( $possible as $comment ) {
				$post_id = $comment->comment_post_ID;
				if ( current_user_can( 'edit_post', $post_id ) || ( ! post_password_required( $post_id ) && current_user_can( 'read_post', $post_id ) ) ) {
					$comments[] = self::get_comment( $comment );
					if ( count( $comments ) === $number ) {
						break 2;
					}
				}
			}
			$args['offset'] += $args['number'];
		} while ( count( $possible ) === $args['number'] );

		return $comments;
	}

	/**
	 * Returns a comment, and what the user can do with it.
	 *
	 * @see _wp_dashboard_recent_comments_row()
	 *
	 * @param WP_Comment $comment The comment.
	 * @return array The comment.
	 */
	private static function get_comment( $comment ) {
		$id      = (int) $comment->comment_ID;
		$post    = get_post( $comment->comment_post_ID );
		$links   = array();
		$nonces  = null;
		$to_post = $post ? get_permalink( $post ) : '';
		if ( current_user_can( 'edit_comment', $id ) ) {
			$nonces = array(
				'approve' => wp_create_nonce( "approve-comment_$id" ),
				'delete'  => wp_create_nonce( "delete-comment_$id" ),
			);
			$labels = array(
				'approve'   => __( 'Approve' ),
				'unapprove' => __( 'Unapprove' ),
				'reply'     => _x( 'Reply', 'verb' ),
				'edit'      => __( 'Edit' ),
				'spam'      => _x( 'Spam', 'verb' ),
				'trash'     => _x( 'Trash', 'verb' ),
				'delete'    => __( 'Delete Permanently' ),
				'view'      => __( 'View' ),
			);
			unset( $labels[ EMPTY_TRASH_DAYS ? 'delete' : 'trash' ] );
			foreach ( $labels as $name => $label ) {
				$url            = 'view' === $name ? get_comment_link( $comment ) : "comment.php?action=editcomment&c=$id";
				$links[ $name ] = sprintf( '<a href="%s">%s</a>', esc_url( $url ), $label );
			}
			/** This filter is documented in wp-admin/includes/class-wp-comments-list-table.php */
			$links = array_filter( array_map( 'strval', (array) apply_filters( 'comment_row_actions', $links, $comment ) ) );
		}

		return array(
			'id'           => $id,
			'type'         => $comment->comment_type,
			'status'       => wp_get_comment_status( $comment ),
			'author'       => self::decode( get_comment_author( $comment ) ),
			'avatar'       => get_option( 'show_avatars' ) ? get_avatar_url( $comment, array( 'size' => 64 ) ) : null,
			'excerpt'      => self::decode( wp_strip_all_tags( get_comment_excerpt( $comment ) ) ),
			'date'         => gmdate( DATE_ATOM, (int) strtotime( $comment->comment_date_gmt . ' UTC' ) ),
			'post'         => $post ? array(
				'id'    => $post->ID,
				'title' => self::decode( _draft_or_post_title( $post ) ),
				'href'  => $to_post,
			) : null,
			'href'         => get_comment_link( $comment ),
			'nonces'       => $nonces,
			// A plugin can remove one of these.
			'actions'      => array_values( array_intersect( self::COMMENT_ACTIONS, array_keys( $links ) ) ),
			'extraActions' => array_values( array_map( array( __CLASS__, 'balance' ), array_diff_key( $links, array_flip( self::COMMENT_ACTIONS ) ) ) ),
		);
	}

	/**
	 * Returns the last drafts of the user.
	 *
	 * @see wp_dashboard_recent_drafts()
	 *
	 * @return array The drafts.
	 */
	private function get_quick_draft() {
		/** This filter is documented in wp-admin/includes/dashboard.php */
		$args = apply_filters(
			'dashboard_recent_drafts_query_args',
			array(
				'post_type'      => 'post',
				'post_status'    => 'draft',
				'author'         => get_current_user_id(),
				'posts_per_page' => 4,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);

		$drafts = array();
		foreach ( get_posts( $args ) as $post ) {
			$drafts[] = array(
				'id'      => $post->ID,
				'title'   => self::decode( _draft_or_post_title( $post ) ),
				'href'    => get_edit_post_link( $post, 'raw' ),
				'date'    => get_post_datetime( $post, 'modified' )->format( DATE_ATOM ),
				/* translators: Maximum number of words used in a preview of a draft on the dashboard. */
				'excerpt' => self::decode( wp_trim_words( $post->post_content, (int) _x( '10', 'draft_length' ) ) ),
			);
		}
		return array( 'drafts' => $drafts );
	}

	/**
	 * Returns the events near the user, and the news, when they are there already. The browser asks for them otherwise.
	 *
	 * @see wp_dashboard_events_news()
	 *
	 * @return array The events and the news.
	 */
	private function get_events_and_news() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-community-events.php';
		$location = get_user_option( 'community-events-location' );
		$events   = ( new WP_Community_Events( get_current_user_id(), $location ) )->get_cached_events();
		$news     = self::capture( 'wp_dashboard_primary' );
		return array(
			'events'  => $events && isset( $events['location'], $events['events'] ) ? $events : null,
			'news'    => str_contains( $news, 'widget-loading' ) ? null : self::balance( $news ),
			'newsUrl' => _x( 'https://wordpress.org/news/', 'Events and News dashboard widget' ),
		);
	}

	/**
	 * Returns a warning about old software.
	 *
	 * @param string $id The ID of the widget.
	 * @return array The `text`, and the `links` with a `label` and a `url`.
	 */
	private function get_nag( $id ) {
		$body  = HTMLDocument::createFromString( '<!DOCTYPE html><meta charset="utf-8"><body>' . self::capture( $this->boxes[ $id ]['callback'] ), LIBXML_NOERROR )->body;
		$texts = array();
		$links = array();
		foreach ( iterator_to_array( $body->querySelectorAll( 'p' ) ) as $paragraph ) {
			$link = $paragraph->querySelector( 'a[href]:not([href=""])' );
			$text = WP_Admin_App_Screen::get_text( $paragraph );
			if ( $link && WP_Admin_App_Screen::get_text( $link ) === $text ) {
				$links[] = array(
					'label' => $text,
					'url'   => $link->getAttribute( 'href' ),
				);
			} elseif ( '' !== $text && ! $paragraph->querySelector( '.dismiss' ) ) {
				$texts[] = $paragraph->innerHTML;
			}
		}
		return array(
			'texts' => $texts,
			'links' => $links,
		);
	}

	/**
	 * Returns what is in the network.
	 *
	 * @see wp_network_dashboard_right_now()
	 *
	 * @return array The numbers, and what the user can create.
	 */
	private function get_network() {
		return array(
			'sites'          => (int) get_blog_count(),
			'users'          => (int) get_user_count(),
			'canCreateSites' => current_user_can( 'create_sites' ),
			'canCreateUsers' => current_user_can( 'create_users' ),
		);
	}
}
