<?php
/**
 * Admin app: a screen that is made from what its file prints.
 *
 * @package WordPress
 * @subpackage Administration
 */

use Dom\Element;
use Dom\HTMLDocument;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The names of the DOM.

/**
 * Keeps what the file of a screen prints, and shows it with React.
 *
 * @see wp_get_admin_app_screens()
 */
class WP_Admin_App_Screen {

	/** The notices that WordPress moves below the title. */
	const NOTICES = '.notice, .updated, .error, .settings-error';

	/** The scripts of the classic lists. The app has its own code for what they do. */
	const LIST_SCRIPTS = array( 'admin-comments', 'admin-tags', 'inline-edit-tax' );

	/** The scripts of other classic screens that the app replaces, by file. */
	const SCREEN_SCRIPTS = array(
		'themes.php'        => array( 'theme' ),
		'theme-install.php' => array( 'theme' ),
		'upload.php'        => array( 'media' ),
		'media-new.php'     => array( 'plupload-handlers', 'media-new-upload' ),
		'post.php'          => array( 'image-edit' ),
	);

	/** The scripts of the classic dashboard. The app has its own widgets, and moves them itself. */
	const DASHBOARD_SCRIPTS = array( 'dashboard', 'site-health' );

	/** What `themes.php` prints for its script. */
	const THEME_PARTS = '.search-form, .theme-browser, .theme-overlay, .no-themes, [id^="tmpl-"]';

	/**
	 * The name of the file.
	 *
	 * @var string
	 */
	private $file;

	/**
	 * The path of the file, because the network admin has files with the same names.
	 *
	 * @var string
	 */
	private $path;

	/**
	 * What the hooks for notices printed. Null when they did not run.
	 *
	 * @var string|null
	 */
	private $notices;

	/**
	 * What the app shows.
	 *
	 * @var array
	 */
	private $data = array();

	/**
	 * The widgets, on a dashboard.
	 *
	 * @var WP_Admin_App_Dashboard|null
	 */
	private $dashboard;

	/**
	 * The scripts that the app removed from the page.
	 *
	 * @var string[]
	 */
	private $removed_scripts = array();

	/**
	 * The addresses of scripts that do nothing in the app, by their handle. Scripts of plugins can
	 * depend on them, so they are still there.
	 *
	 * @var string[]
	 */
	private $emptied_scripts = array();

	/**
	 * The hook for the notices of the current admin.
	 *
	 * @var string
	 */
	private $notices_hook = 'admin_notices';

	/**
	 * Whether a script of a plugin sorts the rows of the list.
	 *
	 * @var bool
	 */
	private $has_sortable_rows = false;

	/**
	 * Constructor.
	 *
	 * @param string $file The name of the file, such as `users.php`.
	 */
	public function __construct( $file ) {
		$this->file = $file;
		$this->path = wp_admin_app_get_file_path( $file );
		if ( is_network_admin() ) {
			$this->notices_hook = 'network_admin_notices';
		} elseif ( is_user_admin() ) {
			$this->notices_hook = 'user_admin_notices';
		}
		if ( 'index.php' === $file ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-dashboard.php';
			$this->dashboard = new WP_Admin_App_Dashboard();
		}
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), PHP_INT_MAX );
		add_action( 'in_admin_header', 'wp_admin_app_print_start_script', PHP_INT_MIN );
		add_action( $this->notices_hook, 'ob_start', PHP_INT_MIN, 0 );
		add_action( 'all_admin_notices', array( $this, 'capture_notices' ), PHP_INT_MAX );
		add_action( 'admin_content_end', array( $this, 'print_screen' ) );
		add_filter( 'wp_comment_reply', array( __CLASS__, 'skip_comment_reply' ) );
		if ( 'edit-comments.php' === $file ) {
			add_filter( 'wp_list_table_class_name', 'wp_admin_app_use_list_table', PHP_INT_MAX );
		}
		wp_admin_app_give_lists_a_fixed_order();
	}

	/**
	 * Does not show the screen, because of an error. It has not printed anything yet.
	 */
	public function stop() {
		remove_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), PHP_INT_MAX );
		remove_action( 'in_admin_header', 'wp_admin_app_print_start_script', PHP_INT_MIN );
		remove_action( $this->notices_hook, 'ob_start', PHP_INT_MIN );
		remove_action( 'all_admin_notices', array( $this, 'capture_notices' ), PHP_INT_MAX );
		remove_action( 'admin_content_end', array( $this, 'print_screen' ) );
	}

	/**
	 * Skips the form that replies to a comment, and the editor in it. The app has a dialog.
	 *
	 * @param string $content What a plugin shows in place of the form.
	 * @return string What to show.
	 */
	public static function skip_comment_reply( $content ) {
		return $content ? $content : '<!-- -->';
	}

	/**
	 * Enqueues what the app needs.
	 */
	public function enqueue() {
		$sorting                 = isset( $GLOBALS['wp_list_table'] ) ? wp_admin_app_get_row_sorting() : '';
		$this->has_sortable_rows = 'jquery' === $sorting;
		if ( 'other' === $sorting ) {
			// Without this, the classic screen shows. See capture_notices().
			remove_action( $this->notices_hook, 'ob_start', PHP_INT_MIN );
			remove_action( 'in_admin_header', 'wp_admin_app_print_start_script', PHP_INT_MIN );
			remove_filter( 'wp_comment_reply', array( __CLASS__, 'skip_comment_reply' ) );
			return;
		}
		wp_admin_app_enqueue();
		$this->removed_scripts = array_filter(
			array(
				...self::LIST_SCRIPTS,
				...( self::SCREEN_SCRIPTS[ $this->path ] ?? array() ),
				...( $this->dashboard ? self::DASHBOARD_SCRIPTS : array() ),
				...wp_admin_app_get_tool_scripts( $this->path ),
			),
			'wp_script_is'
		);
		wp_dequeue_script( $this->removed_scripts );
		// Scripts of plugins can depend on these.
		$emptied = match ( $this->file ) {
			'authorize-application.php' => 'auth-app',
			'widgets.php' => 'admin-widgets',
			default => null,
		};
		if ( $emptied ) {
			$script                            = wp_scripts()->registered[ $emptied ];
			$this->emptied_scripts[ $emptied ] = $script->src;
			$script->src                       = false;
		}
	}

	/**
	 * Keeps the notices, and starts to keep the content.
	 */
	public function capture_notices() {
		// A plugin can remove all functions from the hook, and then the classic screen shows.
		if ( did_action( $this->notices_hook ) && has_action( $this->notices_hook, 'ob_start' ) ) {
			$this->notices = ob_get_clean();
			$this->dashboard?->start();
			ob_start();
			// The scripts that sort need the rows.
			$list_table = self::get_list_table();
			if ( $list_table && ! $this->has_sortable_rows ) {
				$list_table->prints_rows = false;
			}
		}
	}

	/**
	 * Returns the list table of the screen when it can hand its rows to the app.
	 *
	 * @return WP_List_Table|null The table. See WP_Admin_App_List_Rows.
	 */
	private static function get_list_table() {
		$list_table = $GLOBALS['wp_list_table'] ?? null;
		// The magic methods of WP_List_Table warn about a property that a table does not have.
		return $list_table && property_exists( $list_table, 'app_rows' ) ? $list_table : null;
	}

	/**
	 * Prints the screen: the app, or else what the file printed.
	 */
	public function print_screen() {
		if ( null === $this->notices ) {
			return;
		}
		$content = ob_get_clean();
		$js_vars = array( $GLOBALS['wp_list_table'] ?? null, '_js_vars' );
		// It is for the scripts that are not on the page.
		$has_vars = remove_action( 'admin_footer', $js_vars );

		try {
			$this->read( $content );
			$rest = wp_admin_app_open( array( 'screen' => $this->file ), $this->data['classicUrl'], $this->data['kind'], '' !== $this->data['html'] || ! empty( $this->data['parts'] ) );
		} catch ( Throwable $error ) {
			error_log( "The admin app can not show {$this->file}. $error" );
			array_map( 'wp_enqueue_script', $this->removed_scripts );
			foreach ( $this->emptied_scripts as $handle => $src ) {
				wp_scripts()->registered[ $handle ]->src = $src;
			}
			if ( $has_vars ) {
				add_action( 'admin_footer', $js_vars );
			}
			wp_admin_app_print_classic_script();
			$list_table = self::get_list_table();
			if ( isset( $list_table->app_rows ) ) {
				$content = $list_table->restore_rows( $content );
			}
			echo $this->notices, $this->dashboard ? $this->dashboard->restore( $content ) : $content; // phpcs:ignore WordPress.Security.EscapeOutput -- What the file printed.
			if ( 'edit-comments.php' === $this->file ) {
				remove_filter( 'wp_comment_reply', array( __CLASS__, 'skip_comment_reply' ) );
				wp_comment_reply( '-1', true, 'detail' );
			}
			return;
		}

		$forms = '';
		if ( isset( $this->data['tool']['formId'] ) ) {
			list( $this->notices, $forms ) = wp_admin_app_take_forms( $this->notices );
		}
		$this->dashboard?->print_widget_heights();
		// `common.js` moves the notices of plugins after this element.
		echo '<div class="admin-app__classic-start"><hr class="wp-header-end">', $this->notices, '</div>', $rest, $forms; // phpcs:ignore WordPress.Security.EscapeOutput -- What the file printed, and React escapes.
		$this->dashboard?->print_late_widgets();
	}

	/**
	 * Returns what the app shows.
	 *
	 * @return array {
	 *     The data, on top of wp_admin_app_get_screen().
	 *
	 *     @type string     $file        The name of the file.
	 *     @type string     $kind        How the app shows it. See wp_admin_app_open().
	 *     @type array[]    $links       The links next to the title, with a `label` and a `url`.
	 *     @type array[]    $tabs        The views of a list, or the parts of a screen, with a `label`, a `href`, a `count` or null, and `isCurrent`.
	 *     @type object     $args        The query arguments of the URL.
	 *     @type array|null $description What the screen is for, with a `text` and a `link`.
	 *     @type array|null $list        The list. See wp_admin_app_read_list().
	 *     @type array|null $themes      The installed themes. See wp_admin_app_get_themes().
	 *     @type array|null $media       What a screen for files has. See wp_admin_app_read_media().
	 *     @type array|null $dashboard   The dashboard. See WP_Admin_App_Dashboard::get_data().
	 *     @type array|null $request     The request of an application. See wp_admin_app_read_authorization().
	 *     @type array|null $options     All options. See wp_admin_app_read_all_settings().
	 *     @type array|null $directory   The plugins or themes that the user can install. See wp_admin_app_read_plugin_directory().
	 *     @type array|null $tool        A screen with its own component, such as those of the Tools menu. See wp_admin_app_read_tool().
	 *     @type string[]   $parts       The markup of plugins in a screen that the app draws, by name.
	 *     @type string     $html        The content of a screen without a list, or what is next to the list.
	 *     @type string     $htmlTitle   The title of what is next to the list.
	 * }
	 */
	public function get_data() {
		return $this->data;
	}

	/**
	 * Returns where the app shows the result that a message of WordPress is about. Such a message is only read out.
	 *
	 * A message that says more is not one of these, such as one with a link, or with what a plugin did, too.
	 *
	 * @global string $status The view of the list of plugins.
	 *
	 * @return string[] `button` for the button that says "Saved", or `row` for the row of a list, by the message.
	 */
	private static function get_places_of_results() {
		global $status;

		$places = array(
			__( 'Settings saved.' )              => 'button',
			__( 'Permalink structure updated.' ) => 'button',
			__( 'Profile updated.' )             => 'button',
			__( 'User updated.' )                => 'button',
		);
		// In another view, the row can be gone.
		if ( 'plugins' === ( get_current_screen()->base ?? '' ) && 'all' === $status ) {
			$places[ __( 'Plugin activated.' ) ]   = 'row';
			$places[ __( 'Plugin deactivated.' ) ] = 'row';
			if ( ! in_array( 'auto-updates', get_hidden_columns( get_current_screen() ), true ) ) {
				$places[ __( 'Plugin will be auto-updated.' ) ]           = 'row';
				$places[ __( 'Plugin will no longer be auto-updated.' ) ] = 'row';
			}
		}
		return $places;
	}

	/**
	 * Reads what the file printed.
	 *
	 * @global string $title The title of the current screen.
	 *
	 * @param string $content The HTML.
	 */
	private function read( $content ) {
		global $title;

		$body = HTMLDocument::createFromString( "<!DOCTYPE html><meta charset=\"utf-8\"><body>$content", LIBXML_NOERROR )->body;
		wp_admin_app_change_labels( $body );
		foreach ( array( ...self::get_children( $body ), ...$body->querySelectorAll( 'body > :is(.wrap, .health-check-header) > *, body > form > .wrap > *' ) ) as $element ) {
			if ( $element->matches( self::NOTICES ) && ! $element->matches( '.inline' ) ) {
				$place = self::get_places_of_results()[ self::get_text( $element ) ] ?? '';
				if ( $place ) {
					$element->setAttribute( 'data-result-in', $place );
				}
				$this->notices .= self::take( $element );
			}
		}

		$heading = $body->querySelector( '.wrap > h1, [class*="-title-section"] h1, .about__header-title h1' );
		$name    = '';
		if ( $heading ) {
			// `cloneNode()` keeps the links, which are next to the title or in it.
			$copy = $heading->cloneNode( true );
			foreach ( iterator_to_array( $copy->querySelectorAll( '.page-title-action, .subtitle, .count, .title-count, .hidden' ) ) as $element ) {
				$element->remove();
			}
			$name = wp_admin_app_get_settings_title( $this->path ) ?? self::get_text( $copy );
			// The name of the user is after it.
			$name = preg_replace( '/^Edit User /', 'Edit user ', $name );
		}

		$links = array();
		foreach ( iterator_to_array( $body->querySelectorAll( '.page-title-action' ) ) as $link ) {
			// "Upload Plugin" also has the text for the way back.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
			$label   = $link->querySelector( 'upload' === ( $_GET['tab'] ?? '' ) ? '.browse' : '.upload' ) ?? $link;
			$links[] = array(
				'label' => self::get_text( $label ),
				'url'   => $link->getAttribute( 'href' ),
			);
			if ( $link->hasAttribute( 'href' ) ) {
				$link->remove();
			}
		}
		foreach ( iterator_to_array( $body->querySelectorAll( '.wrap > :is(h1, .subtitle, .wp-header-end)' ) ) as $element ) {
			$element->remove();
		}

		// Those of a site in the network admin.
		$site_links = array();
		foreach ( $body->querySelectorAll( '.wrap > .edit-site-actions a[href]' ) as $link ) {
			$site_links[] = array(
				'label' => self::get_text( $link ),
				'url'   => $link->getAttribute( 'href' ),
			);
		}
		$body->querySelector( '.wrap > .edit-site-actions' )?->remove();

		$config = wp_admin_app_get_list_config( $this->path );
		$media  = wp_admin_app_read_media( $this->file, $body );
		$tabs   = $this->read_tabs( $body, isset( $config['views'] ) );
		// The header of these screens only has the title and the tabs.
		$heading?->closest( '.privacy-settings-header, .health-check-header' )?->remove();
		$tool       = wp_admin_app_read_tool( $this->path, $body );
		$layout     = wp_get_admin_app_form_layout( $this->path );
		$list       = $media && 'library' !== $media['kind'] ? null : wp_admin_app_read_list( $this->path, $body, $this->has_sortable_rows, self::get_list_table() );
		$side       = '';
		$side_title = '';
		$dashboard  = null;
		$parts      = array();
		$intro      = $layout['description'] ?? $config['description'] ?? wp_admin_app_read_introduction( $body );
		$request    = 'authorize-application.php' === $this->file ? wp_admin_app_read_authorization( $body ) : null;
		$options    = in_array( $this->path, array( 'options.php', 'network/site-settings.php' ), true ) ? wp_admin_app_read_all_settings( $body ) : null;
		$directory  = match ( $this->file ) {
			'plugin-install.php' => wp_admin_app_read_plugin_directory( $body ),
			'theme-install.php' => wp_admin_app_read_theme_directory( $body ),
			default => null,
		};
		if ( $directory ) {
			$parts = array_filter( array( 'intro' => $directory['intro'] ) );
			$side  = $body->innerHTML;
			$links = array_values( array_filter( $links, static fn( $link ) => $link['url'] && ! str_contains( $link['url'], 'tab=upload' ) ) );
			$tabs  = $directory['tabs'] ?? $tabs;
			unset( $directory['intro'], $directory['tabs'] );
		} elseif ( $request ) {
			$parts = $request['parts'];
			unset( $request['parts'] );
		} elseif ( $options ) {
			$parts = $options['parts'];
			unset( $options['parts'] );
		} elseif ( $list && $list['html'] ) {
			$side = $list['html'];
			unset( $list['html'] );
			$list['isKept'] = true;
		} elseif ( $tool ) {
			$parts = $tool['parts'];
			unset( $tool['parts'] );
		} elseif ( $this->dashboard ) {
			$welcome_panel = $body->querySelector( '#welcome-panel' );
			$dashboard     = $this->dashboard->get_data( $welcome_panel );
			$parts         = $this->dashboard->get_parts( $welcome_panel );
		} elseif ( 'themes.php' === $this->path ) {
			foreach ( iterator_to_array( $body->querySelectorAll( self::THEME_PARTS ) ) as $element ) {
				$element->remove();
			}
			// Such as the broken themes.
			$side = '' === self::get_text( $body ) ? '' : $body->innerHTML;
		} elseif ( $list ) {
			$form_parts = iterator_to_array( $body->querySelectorAll( '#col-left .col-wrap > *, .edit-term-notes' ) );
			$form       = $body->querySelector( '#col-left .form-wrap > h2' );
			if ( $form ) {
				$side_title = self::get_text( $form );
				$form->remove();
				$form_parts = wp_admin_app_arrange_side_form( $form_parts );
			}
			$side = implode( '', array_map( array( __CLASS__, 'take' ), $form_parts ) );
			if ( isset( $config['side'] ) ) {
				$side_title = $config['sideTitle'];
				$side       = '<div class="admin-app__section-fields">' . implode( '', array_map( array( __CLASS__, 'take' ), iterator_to_array( $body->querySelectorAll( $config['side'] ) ) ) ) . '</div>';
			}
		} else {
			if ( in_array( $this->file, array( 'custom-background.php', 'custom-header.php' ), true ) ) {
				wp_admin_app_prepare_theme_image( $body );
			}
			foreach ( iterator_to_array( $body->querySelectorAll( 'form' ) ) as $form ) {
				wp_admin_app_arrange_form( $form, $layout );
			}
			if ( 'options-privacy.php' === $this->file ) {
				wp_admin_app_arrange_privacy_settings( $body, $layout );
			}
			$side = $body->innerHTML;
		}

		if ( isset( $list['tableHtml'] ) ) {
			$parts['table'] = $list['tableHtml'];
			unset( $list['tableHtml'] );
		}
		$joined = wp_admin_app_get_joined_tool( $this->path );
		if ( $joined ) {
			$name = $joined['title'];
			foreach ( $joined['tabs'] as $file => $label ) {
				$tabs[] = array(
					'label'     => $label,
					'href'      => admin_url( $file ),
					'count'     => null,
					'isCurrent' => $file === $this->path,
				);
			}
		}

		$themes     = 'themes.php' === $this->path ? wp_admin_app_get_themes() : null;
		$action     = $list || $themes ? array_shift( $links ) : null;
		$links      = array( ...$links, ...$site_links );
		$url        = remove_query_arg( wp_removable_query_args() );
		$this->data = array(
			'file'              => $this->file,
			'kind'              => $tool['kind'] ?? ( $themes || $options || $directory || ( ( $dashboard || $request || $tool ) && ! $parts ) || ( $list && empty( $list['isKept'] ) && ! $parts ) ? 'list' : ( $layout || $media ? 'form' : 'page' ) ),
			'title'             => '' !== $name ? $name : wp_admin_app_get_label( html_entity_decode( wp_strip_all_tags( (string) $title ), ENT_QUOTES, 'UTF-8' ) ),
			'classicUrl'        => add_query_arg( 'edit.php' === $this->file ? 'posts_list' : 'admin_screen', 'classic', $url ),
			'classicLabel'      => __( 'Switch to the classic screen' ),
			// The library has a button that uploads files right there.
			'primaryAction'     => $media ? null : $action,
			'links'             => $links,
			'tabs'              => $tabs,
			'args'              => wp_admin_app_get_args(),
			'description'       => $tool['description'] ?? ( ! $intro ? null : array(
				'text' => $intro,
				'link' => $layout['link'] ?? null,
			) ),
			'list'              => $list,
			'themes'            => $themes,
			'media'             => $media,
			'dashboard'         => $dashboard,
			'request'           => $request,
			'options'           => $options,
			'directory'         => $directory,
			'tool'              => $tool,
			'parts'             => $parts ? (object) $parts : null,
			'html'              => $side,
			'htmlTitle'         => $side_title,
			// The app has controls for the columns and the number of rows.
			'hasScreenSettings' => ( ! $list && ! $themes && ! $dashboard && ! $tool && ( ! $media || ! empty( $media['hasMore'] ) ) ) || has_filter( 'screen_settings' ),
		) + wp_admin_app_get_screen();
	}

	/**
	 * Reads the views of a list, or the tabs of a screen.
	 *
	 * @param Element $body      The content of the screen.
	 * @param bool    $is_filter Whether the views of the list are a filter, next to the tabs.
	 * @return array[] The `label` and `href` of each, its `count` of items if it has one, and whether it `isCurrent`.
	 */
	private function read_tabs( $body, $is_filter ) {
		// Not those in a widget of the dashboard, such as the ones for its comments.
		$selector = ':is(' . ( $is_filter ? '' : '.subsubsub, ' ) . 'nav:is(.nav-tab-wrapper, [class*="-tabs-wrapper"])):not(.postbox *)';
		// The script of the plugin directory looks for its tabs, so these stay, and are hidden.
		$directory = $body->querySelector( '.wp-filter .filter-links:has(a[href*="tab="])' );
		$elements  = $directory ? array( $directory ) : iterator_to_array( $body->querySelectorAll( $selector ) );
		$tabs      = array();
		foreach ( $elements as $element ) {
			foreach ( iterator_to_array( $element->querySelectorAll( 'a[href]' ) ) as $link ) {
				$count  = $link->querySelector( '.count' );
				$number = wp_admin_app_read_number( $count );
				// Without a number, it is a part of the label.
				if ( null !== $number && ! $directory ) {
					$count->remove();
				}
				$tabs[] = array(
					'label'     => self::get_text( $link ),
					'href'      => $link->getAttribute( 'href' ),
					'count'     => $directory ? null : $number,
					'isCurrent' => $link->matches( '.current, .active, .nav-tab-active, [aria-current]' ),
				);
			}
			if ( ! $directory ) {
				$element->remove();
			}
		}
		return $tabs;
	}

	/**
	 * Returns the elements in an element. PHP 8.4 does not have `$children`.
	 *
	 * @param Dom\ParentNode $element The element.
	 * @return Element[] Its children.
	 */
	public static function get_children( $element ) {
		$children = array();
		for ( $child = $element->firstElementChild; $child; $child = $child->nextElementSibling ) {
			$children[] = $child;
		}
		return $children;
	}

	/**
	 * Determines whether an element has a child that matches a selector.
	 *
	 * @param Element $element  The element.
	 * @param string  $selector The selector.
	 * @return bool Whether it has one.
	 */
	public static function has_child( $element, $selector ) {
		foreach ( self::get_children( $element ) as $child ) {
			if ( $child->matches( $selector ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Returns the text of an element, without the one for screen readers.
	 *
	 * @param Element|null $element The element.
	 * @return string The text.
	 */
	public static function get_text( $element ) {
		if ( ! $element ) {
			return '';
		}
		if ( $element->querySelector( '.screen-reader-text, script, style' ) ) {
			$element = $element->cloneNode( true );
			foreach ( iterator_to_array( $element->querySelectorAll( '.screen-reader-text, script, style' ) ) as $hidden ) {
				$hidden->remove();
			}
		}
		return trim( preg_replace( '/\s+/u', ' ', $element->textContent ) );
	}

	/**
	 * Removes an element, and returns its HTML.
	 *
	 * @param Element $element The element.
	 * @return string The HTML.
	 */
	public static function take( $element ) {
		$html = $element->ownerDocument->saveHtml( $element );
		$element->remove();
		return $html;
	}
}
