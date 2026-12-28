<?php
/**
 * Decides which notices of plugins and themes are in the tray, and prints it.
 *
 * @package WordPress
 */

/**
 * The notifications of one screen.
 */
final class WP_Admin_Notifications {

	/**
	 * The user option with the notices that were in the tray, by key: `new`, `seen`, or the time when
	 * the user closed it.
	 *
	 * The data of a user is there on each request already, so this needs no query of its own.
	 */
	const OPTION = 'admin_notifications';

	/** The cookie that says that the last request changed something. */
	const ANSWER_COOKIE = 'wp-admin-answer';

	/** The elements in a notice that are not in the middle of a sentence. `admin-notifications.js` has the same. */
	const OWN_LINE = 'p, div, h1, h2, h3, h4, h5, h6, li, br, tr, button, .button';

	/** How long a closed notice stays closed, in seconds. The same problem can come back later. */
	const CLOSED_TIME = 30 * DAY_IN_SECONDS;

	/** How many notices to remember for a user. */
	const MAX_STATES = 200;

	/**
	 * What is in the tray, by key.
	 *
	 * @var array[]
	 */
	private $items = array();

	/**
	 * The states from the user option.
	 *
	 * @var (string|int)[]
	 */
	private $states;

	/**
	 * Whether this screen is the answer to something that the user did.
	 *
	 * @var bool
	 */
	private $is_answer;

	/**
	 * The plugin that this screen is from. Empty for the screens of WordPress.
	 *
	 * @var string
	 */
	private $screen_source;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->states        = self::get_states();
		$this->screen_source = self::get_screen_source();
		$this->is_answer     = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' )
			|| isset( $_COOKIE[ self::ANSWER_COOKIE ] )
			// phpcs:ignore WordPress.Security.NonceVerification -- Only looks whether they are there.
			|| array_intersect_key( $_GET, array_flip( wp_removable_query_args() ) );
		if ( isset( $_COOKIE[ self::ANSWER_COOKIE ] ) && ! headers_sent() ) {
			self::set_answer_cookie( 1 );
		}
	}

	/**
	 * Sets the cookie that says that a request changed something.
	 *
	 * @param int $expires When it expires. In the past to remove it.
	 */
	public static function set_answer_cookie( $expires ) {
		setcookie(
			self::ANSWER_COOKIE,
			'1',
			array(
				'expires'  => $expires,
				'path'     => ADMIN_COOKIE_PATH,
				'domain'   => (string) COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Returns what the current user has seen. A notice that was closed long ago is not in there anymore.
	 *
	 * @return (string|int)[] The states, by key. See OPTION.
	 */
	private static function get_states() {
		$states = get_user_option( self::OPTION );
		return array_filter( is_array( $states ) ? $states : array(), static fn( $state ) => ! is_int( $state ) || $state > time() - self::CLOSED_TIME );
	}

	/**
	 * Saves that the current user has seen or closed notices. One that is seen does not open again.
	 *
	 * @param string[] $keys  The keys. Those that were never in the tray are ignored.
	 * @param string   $state `seen`, `closed`, or `open` for one that was closed.
	 */
	public static function update_states( $keys, $state ) {
		$states = self::get_states();
		$new    = $states;
		foreach ( $keys as $key ) {
			if ( isset( $new[ $key ] ) && ( 'open' === $state || ! is_int( $new[ $key ] ) ) ) {
				$new[ $key ] = 'closed' === $state ? time() : 'seen';
			}
		}
		if ( $new !== $states ) {
			update_user_option( get_current_user_id(), self::OPTION, $new );
		}
	}

	/**
	 * Returns the plugin or theme that a callback is from.
	 *
	 * @param callable $callback The callback.
	 * @return string The path of its file or folder, such as `plugins/my-plugin`. Empty for one of WordPress.
	 */
	private static function get_source( $callback ) {
		try {
			if ( is_string( $callback ) && str_contains( $callback, '::' ) ) {
				$callback = explode( '::', $callback );
			}
			if ( is_array( $callback ) ) {
				// A class can also have the method only through `__call()`.
				$reflection = method_exists( $callback[0], $callback[1] ) ? new ReflectionMethod( $callback[0], $callback[1] ) : new ReflectionClass( $callback[0] );
			} elseif ( is_object( $callback ) && ! $callback instanceof Closure ) {
				$reflection = new ReflectionClass( $callback );
			} else {
				$reflection = new ReflectionFunction( $callback );
			}
		} catch ( ReflectionException $error ) {
			return '';
		}

		// The path with symbolic links in the folder of plugins, not the one that they lead to.
		$file = plugin_basename( (string) $reflection->getFileName() );
		$path = wp_normalize_path( (string) $reflection->getFileName() );
		foreach (
			array(
				'plugins'    => WP_PLUGIN_DIR,
				'mu-plugins' => WPMU_PLUGIN_DIR,
				'themes'     => get_theme_root(),
			) as $type => $folder
		) {
			$folder = wp_normalize_path( $folder ) . '/';
			if ( str_starts_with( $path, $folder ) ) {
				return "$type/" . strtok( substr( $path, strlen( $folder ) ), '/' );
			}
		}
		// For a plugin behind a symbolic link, `plugin_basename()` has found its folder.
		return str_contains( $file, '/' ) && is_dir( WP_PLUGIN_DIR . '/' . strtok( $file, '/' ) ) ? 'plugins/' . strtok( $file, '/' ) : '';
	}

	/**
	 * Returns the plugin that prints the current screen.
	 *
	 * @global string    $plugin_page The slug of the page, for one of a plugin.
	 * @global string    $hook_suffix The hook that prints it.
	 * @global WP_Hook[] $wp_filter   All hooks.
	 *
	 * @return string The source. See get_source().
	 */
	private static function get_screen_source() {
		global $plugin_page, $hook_suffix;

		return empty( $plugin_page ) ? '' : self::get_page_source( $hook_suffix );
	}

	/**
	 * Returns the plugin that prints a page.
	 *
	 * @global WP_Hook[] $wp_filter All hooks.
	 *
	 * @param string $hook The hook of the page.
	 * @return string The source. See get_source().
	 */
	private static function get_page_source( $hook ) {
		global $wp_filter;

		foreach ( $wp_filter[ $hook ]->callbacks ?? array() as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$source = self::get_source( $callback['function'] );
				if ( $source ) {
					return $source;
				}
			}
		}
		return '';
	}

	/**
	 * Returns the name of the plugin that prints a page.
	 *
	 * @param string $hook The hook of the page. See get_plugin_page_hookname().
	 * @return string The name. Empty for a page of WordPress.
	 */
	public static function get_page_plugin_name( $hook ) {
		$source = self::get_page_source( $hook );
		return $source ? self::get_name( $source ) : '';
	}

	/**
	 * Returns the icons that plugins have in the admin menu.
	 *
	 * @global array[] $menu The admin menu. It is not there in a request without a page.
	 *
	 * @return string[] The icons as `add_menu_page()` gets them, by source.
	 */
	private static function get_menu_icons() {
		global $menu;

		$icons = array();
		foreach ( $menu ?? array() as $item ) {
			if ( empty( $item[6] ) ) {
				continue;
			}
			// A plugin can have several items. The main one often has the name of its folder.
			$icons[ 'plugins/' . $item[2] ] = $item[6];
			$source                         = self::get_page_source( get_plugin_page_hookname( $item[2], '' ) );
			if ( $source ) {
				$icons[ $source ] ??= $item[6];
			}
		}
		return $icons;
	}

	/**
	 * Returns an icon for the tray, in the color of the text. A picture that has its own colors is not one.
	 *
	 * @param string $icon The icon from the menu, or an empty string.
	 * @return string The HTML.
	 */
	private static function get_icon( $icon ) {
		$name = WP_Icons_Registry::get_instance()->get_admin_icon_name_for_dashicon( $icon ) ?? $icon;
		if ( str_starts_with( $icon, 'data:image/svg+xml;base64,' ) ) {
			return sprintf( '<span class="wp-admin-notifications__icon is-mask" style="--icon:url(\'%s\')"></span>', esc_attr( $icon ) );
		}
		if ( $name === $icon && str_starts_with( $icon, 'dashicons-' ) ) {
			return sprintf( '<span class="wp-admin-notifications__icon dashicons %s" aria-hidden="true"></span>', sanitize_html_class( $icon ) );
		}
		$svg = wp_is_valid_icon_name( $name ) && WP_Icons_Registry::get_instance()->is_registered( $name ) ? wp_get_icon( $name ) : '';
		return '<span class="wp-admin-notifications__icon">' . ( $svg ? $svg : wp_get_icon( 'core-admin/plugins' ) ) . '</span>';
	}

	/**
	 * Returns the name of a plugin or theme, for people.
	 *
	 * @param string $source The source. See get_source().
	 * @return string The name, without what many plugins add to it.
	 */
	private static function get_name( $source ) {
		if ( 'plugins/core' === $source ) {
			return 'WordPress';
		}
		list( $type, $slug ) = explode( '/', $source, 2 );
		$name                = '';
		if ( 'themes' === $type ) {
			$name = wp_get_theme( $slug )->get( 'Name' );
		} elseif ( 'mu-plugins' === $type ) {
			$file = WPMU_PLUGIN_DIR . "/$slug";
			$name = is_file( $file ) ? get_plugin_data( $file, false )['Name'] : '';
		} else {
			$files = (array) get_option( 'active_plugins', array() );
			if ( is_multisite() ) {
				$files = array_merge( $files, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
			}
			foreach ( $files as $file ) {
				if ( strtok( $file, '/' ) === $slug && is_file( WP_PLUGIN_DIR . "/$file" ) ) {
					$name = get_plugin_data( WP_PLUGIN_DIR . "/$file", false )['Name'];
					break;
				}
			}
		}
		// Such as in "Name – what it does".
		$name = preg_split( '/\s+[–—|-]\s+|:\s/u', html_entity_decode( (string) $name, ENT_QUOTES ) )[0];
		return '' !== $name ? $name : $slug;
	}

	/**
	 * Looks at what each callback of the current hook prints. It runs before all of them.
	 *
	 * @global WP_Hook[] $wp_filter All hooks.
	 */
	public function sort_hook() {
		global $wp_filter;

		$hook = $wp_filter[ current_filter() ];
		foreach ( $hook->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $id => $callback ) {
				$source = self::get_source( $callback['function'] );
				if ( ! $source ) {
					continue;
				}
				// With the same ID, so `remove_action()` and `has_action()` still find it.
				$hook->callbacks[ $priority ][ $id ]['function'] = function ( ...$args ) use ( $callback, $source ) {
					ob_start();
					try {
						call_user_func_array( $callback['function'], $args );
					} finally {
						$html = ob_get_clean();
					}
					echo $this->sort( $html, $source ); // phpcs:ignore WordPress.Security.EscapeOutput -- What the plugin printed.
				};
			}
		}
	}

	/**
	 * Moves notices to the tray.
	 *
	 * @param string $html   What a callback printed.
	 * @param string $source Where the callback is from.
	 * @return string What stays on the page.
	 */
	public function sort( $html, $source ) {
		if ( '' === trim( $html ) ) {
			return $html;
		}

		$document = Dom\HTMLDocument::createFromString( "<!DOCTYPE html><meta charset=\"utf-8\"><body>$html", LIBXML_NOERROR );
		$moved    = array();
		$others   = array();
		foreach ( iterator_to_array( $document->body->childNodes ) as $node ) {
			$notice = $this->read_notice( $node, $source );
			if ( $notice && 'tray' === $this->get_place( $notice ) ) {
				$moved[] = $notice + array( 'html' => $document->saveHtml( $node ) );
			} else {
				$others[] = $node;
			}
		}
		if ( ! $moved ) {
			// As it is, because an element can end in the next callback.
			return $html;
		}

		// Scripts and styles look for their notice right away, so they go with it.
		$is_rest = array_all( $others, static fn( $node ) => ! $node instanceof Dom\Element || $node->matches( 'script, style, link' ) );
		$rest    = implode( '', array_map( array( $document, 'saveHtml' ), $others ) );
		foreach ( $moved as $notice ) {
			if ( ! is_int( $this->states[ $notice['key'] ] ?? '' ) ) {
				$this->items[ $notice['key'] ] = $notice;
				$last                          = $notice['key'];
			}
		}
		if ( ! $is_rest ) {
			return $rest;
		}
		if ( isset( $last ) ) {
			$this->items[ $last ]['html'] .= $rest;
		}
		return '';
	}

	/**
	 * Reads a notice.
	 *
	 * @param Dom\Node $node   A node that a callback printed.
	 * @param string   $source Where the callback is from.
	 * @return array|null The notice with its `key`, `source`, `id`, `text` and `status`. Null for anything else.
	 */
	private function read_notice( $node, $source ) {
		if ( ! $node instanceof Dom\Element || $node->matches( 'script, style, link, template, dialog' ) ) {
			return null;
		}
		// A script shows such a notice when something happens, such as a lost connection.
		if ( $node->matches( '[hidden], .hidden, .hide-if-js' ) || preg_match( '/display\s*:\s*none/i', (string) $node->getAttribute( 'style' ) ) ) {
			return null;
		}

		$copy = $node->cloneNode( true );
		foreach ( iterator_to_array( $copy->querySelectorAll( 'script, style, .screen-reader-text' ) ) as $element ) {
			$element->remove();
		}
		$text = trim( preg_replace( '/\s+/u', ' ', $copy->textContent ) );
		if ( '' === $text ) {
			return null;
		}
		$key = substr( md5( $source . preg_replace( '/\d+/', '0', $text ) ), 0, 16 );

		// For one line: without the button that closes it, and with a space where the page has a new line.
		foreach ( iterator_to_array( $copy->querySelectorAll( '.notice-dismiss' ) ) as $element ) {
			$element->remove();
		}
		foreach ( $copy->querySelectorAll( self::OWN_LINE ) as $element ) {
			$element->before( ' ' );
			$element->after( ' ' );
		}
		$line = trim( preg_replace( '/\s+/u', ' ', $copy->textContent ) );

		$status = 'info';
		if ( $node->matches( '.notice-error, .error' ) ) {
			$status = 'error';
		} elseif ( $node->matches( '.notice-warning' ) ) {
			$status = 'warning';
		} elseif ( $node->matches( '.notice-success, .updated' ) ) {
			$status = 'success';
		}
		return array(
			// The same notice can have another number the next time, such as "3 orders".
			'key'    => $key,
			'source' => $source,
			'id'     => $node->id,
			'text'   => '' === $line ? $text : $line,
			'status' => $status,
		);
	}

	/**
	 * Returns where a notice belongs.
	 *
	 * @param array $notice The notice. See read_notice().
	 * @return string `page` or `tray`.
	 */
	private function get_place( $notice ) {
		$is_new = ! isset( $this->states[ $notice['key'] ] );
		$place  = $notice['source'] === $this->screen_source || ( $this->is_answer && $is_new ) ? 'page' : 'tray';

		/**
		 * Filters where a notice of a plugin or theme shows.
		 *
		 * @param string $place  `page` for the screen, or `tray` for the notifications in the toolbar.
		 * @param array  $notice {
		 *     The notice.
		 *
		 *     @type string $source The folder or file of the plugin or theme, such as `plugins/my-plugin`.
		 *     @type string $id     The ID of its element, or an empty string.
		 *     @type string $text   The text.
		 *     @type string $status `error`, `warning`, `success` or `info`.
		 * }
		 */
		return 'page' === apply_filters( 'admin_notice_place', $place, array_diff_key( $notice, array( 'key' => 0 ) ) ) ? 'page' : 'tray';
	}

	/**
	 * Checks whether the user has not seen a notice in the tray.
	 *
	 * @param array $item The item.
	 * @return bool Whether it is new.
	 */
	private function is_unseen( $item ) {
		return 'seen' !== ( $this->states[ $item['key'] ] ?? '' );
	}

	/**
	 * Adds the notices that stay until they are solved. See wp_create_notice().
	 */
	private function add_stored_notices() {
		$items = array();
		// One with a kind is a notification.
		foreach ( array_diff_key( wp_get_notices(), _wp_get_notices_of_kinds() ) as $id => $notice ) {
			// With the date, so that the same problem is new again when it comes back after it was solved.
			$key = substr( md5( "$id {$notice['date']}" ), 0, 16 );
			if ( is_int( $this->states[ $key ] ?? '' ) ) {
				continue;
			}
			$html = '<p><strong>' . esc_html( $notice['content'] ) . '</strong></p>';
			if ( $notice['details'] ) {
				$html .= '<p>' . esc_html( $notice['details'] ) . '</p>';
			}
			foreach ( array_filter( $notice['actions'], static fn( $action ) => isset( $action['url'] ) ) as $action ) {
				$html .= sprintf( '<a class="button" href="%s">%s</a>', esc_url( $action['url'] ), esc_html( $action['label'] ) );
			}
			$items[ $key ] = array(
				'key'    => $key,
				'source' => 'plugins/' . strtok( $id, '/' ),
				'text'   => $notice['content'],
				'stored' => true,
				'status' => $notice['status'],
				// `common.js` adds the button that closes it.
				'html'   => sprintf( '<div class="notice%s">%s</div>', $notice['isDismissible'] ? ' is-dismissible' : '', $html ),
			);
		}
		$this->items = $items + $this->items;
	}

	/**
	 * Prints one line on the page for a problem that the user has not seen, so that an error is never only in the tray.
	 */
	public function print_problem() {
		$this->add_stored_notices();
		$problems = array_values( array_filter( $this->items, fn( $item ) => 'error' === $item['status'] && $this->is_unseen( $item ) ) );
		if ( ! $problems ) {
			return;
		}
		$count = count( $problems );
		/* translators: %s: Number of problems. */
		$more = sprintf( _n( 'View %s problem', 'View %s problems', $count ), number_format_i18n( $count ) );
		printf(
			'<div class="notice notice-error wp-admin-notifications-problem" data-key="%s"><strong>%s</strong> <span>%s</span> <button type="button" class="button-link" popovertarget="wp-admin-notifications">%s</button></div>',
			esc_attr( $problems[0]['key'] ),
			esc_html( self::get_name( $problems[0]['source'] ) ),
			esc_html( $problems[0]['text'] ),
			1 === $count ? esc_html__( 'View' ) : esc_html( $more )
		);
	}

	/**
	 * Prints the tray, and remembers what is new in it.
	 *
	 * `admin-notifications.js` adds the notifications of the user, and a line that leads to the notices.
	 */
	public function print_tray() {
		$this->save_new_items();
		// Not a `.wrap`, because `common.js` moves the notices of a page after the first heading in one.
		?>
		<div id="wp-admin-notifications" popover autofocus tabindex="-1" role="dialog" aria-label="<?php esc_attr_e( 'Notifications' ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'admin-notifications' ) ); ?>">
			<div class="wp-admin-notifications__sheet">
				<div class="wp-admin-notifications__deck">
					<div class="wp-admin-notifications__header"><h2><?php _e( 'Notifications' ); ?></h2></div>
				</div>
				<div id="wp-admin-notifications-plugins">
					<div class="wp-admin-notifications__header">
						<button type="button" class="wp-admin-notifications__back hide-if-no-js" aria-label="<?php esc_attr_e( 'Back' ); ?>">
							<?php echo wp_get_icon( is_rtl() ? 'core-admin/chevron-right' : 'core-admin/chevron-left' ); // phpcs:ignore WordPress.Security.EscapeOutput -- An icon of WordPress. ?>
						</button>
						<h2><?php _e( 'From plugins' ); ?></h2>
					</div>
					<div class="wp-admin-notifications__content">
						<ul class="wp-admin-notifications__sources">
							<?php $this->print_items(); ?>
						</ul>
						<p class="wp-admin-notifications__empty"<?php echo $this->items ? ' hidden' : ''; ?>><?php _e( 'Plugins have no messages for you.' ); ?></p>
					</div>
				</div>
				<button type="button" class="wp-admin-notifications__foot" hidden>
					<?php echo wp_get_icon( 'core-admin/plugins' ); // phpcs:ignore WordPress.Security.EscapeOutput -- An icon of WordPress. ?>
					<span></span>
					<?php echo wp_get_icon( is_rtl() ? 'core-admin/chevron-left' : 'core-admin/chevron-right' ); // phpcs:ignore WordPress.Security.EscapeOutput -- An icon of WordPress. ?>
				</button>
			</div>
		</div>
		<?php
	}

	/**
	 * Prints the notices that stay until they are solved, for a page that is open.
	 */
	public function print_stored_items() {
		$this->add_stored_notices();
		$this->print_items();
		$this->save_new_items();
	}

	/**
	 * Remembers what is new in the tray, so that the user can have seen it.
	 */
	private function save_new_items() {
		$new = array_diff_key( $this->items, $this->states );
		if ( $new ) {
			// Not with `array_merge()`, because a key can have only digits.
			$states = $this->states + array_fill_keys( array_keys( $new ), 'new' );
			update_user_option( get_current_user_id(), self::OPTION, array_slice( $states, -self::MAX_STATES, null, true ) );
		}
	}

	/**
	 * Prints the notices in the tray, below the plugin that they are from. Those with a problem come first.
	 */
	private function print_items() {
		$sources = array();
		foreach ( $this->items as $item ) {
			$sources[ $item['source'] ][] = $item;
		}
		$has_problem = static fn( $items ) => array_any( $items, static fn( $item ) => 'error' === $item['status'] );
		uasort( $sources, static fn( $a, $b ) => $has_problem( $b ) <=> $has_problem( $a ) );
		$icons       = $sources ? self::get_menu_icons() : array();
		foreach ( $sources as $source => $items ) {
			printf(
				'<li class="wp-admin-notifications__plugin" data-source="%s"><details><summary>%s<strong>%s</strong><span class="wp-admin-notifications__first">%s</span><span class="wp-admin-notifications__number" aria-hidden="true">%s</span></summary><ul>',
				esc_attr( $source ),
				self::get_icon( $icons[ $source ] ?? '' ), // phpcs:ignore WordPress.Security.EscapeOutput -- Is HTML already.
				esc_html( self::get_name( $source ) ),
				esc_html( $items[0]['text'] ),
				count( $items ) > 1 ? esc_html( number_format_i18n( count( $items ) ) ) : ''
			);
			foreach ( $items as $item ) {
				printf(
					'<li class="wp-admin-notifications__item is-%s%s%s" data-key="%s"><div class="wp-admin-notifications__notice">%s</div></li>',
					esc_attr( $item['status'] ),
					$this->is_unseen( $item ) ? ' is-new' : '',
					isset( $item['stored'] ) ? ' is-stored' : '',
					esc_attr( $item['key'] ),
					$item['html'] // phpcs:ignore WordPress.Security.EscapeOutput -- What the plugin printed.
				);
			}
			// The notices stay for the same time when the plugin does not say that they are closed.
			printf( '</ul><button type="button" class="wp-admin-notifications__hide hide-if-no-js">%s</button></details></li>', esc_html__( 'Hide for 30 days' ) );
		}
	}
}
