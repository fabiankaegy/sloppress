<?php
/**
 * Admin app: the page around its screens, and the lists of posts, pages and other post types.
 *
 * WordPress prints the frame, the title, the notices, and what the screen shows as JSON. React draws
 * the screen from that, in `gutenberg/routes/`. It has the URL of the classic screen, runs the same main
 * query, and is inside the classic admin. So the hooks of the screen and of the query work, as do the
 * admin menu, the toolbar and admin notices.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Determines whether the browser asks for the classic version of the current screen, because it
 * has no JavaScript.
 *
 * @return bool Whether it does.
 */
function wp_is_admin_app_off() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Picks what to show.
	return isset( $_GET['admin_app'] ) && 'off' === $_GET['admin_app'];
}

/**
 * Determines whether the app has the records of a post type for the current user.
 *
 * It gets them from the usual endpoint in the REST API. That one leaves out the posts that
 * the user cannot edit, which the classic list shows.
 *
 * The app shows the other lists from what their classic table prints.
 *
 * @param string $post_type The post type.
 * @return bool Whether the app has the records.
 */
function wp_admin_app_has_post_records( $post_type ) {
	$post_type_object = get_post_type_object( $post_type );
	// The records of patterns and navigation menus are made for the site editor.
	return $post_type_object
		&& ( ! $post_type_object->_builtin || in_array( $post_type, array( 'post', 'page' ), true ) )
		&& $post_type_object->get_rest_controller() instanceof WP_REST_Posts_Controller
		&& current_user_can( $post_type_object->cap->edit_others_posts );
}

/**
 * Determines whether the app can list the posts of a post type for the current user.
 *
 * That is the case for every post type with a screen in the admin. Files have the media library.
 *
 * @param string $post_type The post type.
 * @return bool Whether the app can list the posts.
 */
function wp_admin_app_supports_post_type( $post_type ) {
	$post_type_object = get_post_type_object( $post_type );
	return $post_type_object
		&& $post_type_object->show_ui
		&& 'attachment' !== $post_type
		// Without the screen for patterns, only the classic list can import one.
		&& ( 'wp_block' !== $post_type || wp_get_admin_app_screens() )
		&& current_user_can( $post_type_object->cap->edit_posts );
}

/**
 * Determines whether the app lists the posts of a post type for the current user.
 *
 * @param string $post_type The post type.
 * @return bool Whether the app lists the posts.
 */
function wp_is_admin_app_post_type( $post_type ) {
	if ( ! wp_admin_app_supports_post_type( $post_type ) ) {
		return false;
	}

	$use = 'classic' !== get_user_setting( 'posts_list' ) && ! wp_is_admin_app_off();

	/**
	 * Filters whether the admin app lists the posts of a post type.
	 *
	 * Return false to keep the classic list table. The screens for the terms of the post type
	 * use the app too, unless all of the post types of the taxonomy keep theirs.
	 *
	 * A list whose rows a plugin sorts by dragging stays classic without this filter.
	 *
	 * @param bool   $use       Whether to use the app. Default true, unless the user
	 *                          chose the classic list.
	 * @param string $post_type The post type.
	 */
	return (bool) apply_filters( 'use_admin_app_for_post_type', $use, $post_type );
}

/**
 * Returns the list table that finds what plugins add to the current screen.
 *
 * It is the same one for the whole request, because it runs their hooks.
 *
 * @global WP_Admin_App_Posts_List_Table $wp_admin_app_posts_list_table The list table.
 *
 * @return WP_Admin_App_Posts_List_Table The list table.
 */
function wp_admin_app_get_posts_list_table() {
	require_once ABSPATH . 'wp-admin/includes/class-wp-posts-list-table.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-posts-list-table.php';

	global $wp_admin_app_posts_list_table;
	return $wp_admin_app_posts_list_table ??= new WP_Admin_App_Posts_List_Table( array( 'screen' => get_current_screen() ) );
}

/**
 * Determines whether the app shows the current request of the posts list.
 *
 * Otherwise, it shows what the classic table prints, unless wp_is_admin_app_post_type()
 * says no. See wp_admin_app_show_posts_table().
 *
 * It also saves the choice between the app and the classic list, which the
 * `posts_list` query argument makes.
 *
 * @global WP $wp Current WordPress environment instance.
 *
 * @param string        $post_type     The post type.
 * @param WP_List_Table $wp_list_table The classic list table of the screen.
 * @return bool Whether the app shows the request.
 */
function wp_use_admin_app_post_list( $post_type, $wp_list_table ) {
	global $wp;

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Picks what to show, like the `mode` argument of the classic list.
	if ( isset( $_GET['posts_list'] ) && in_array( $_GET['posts_list'], array( 'app', 'classic' ), true ) ) {
		set_user_setting( 'posts_list', $_GET['posts_list'] );
	}

	if ( ! wp_is_admin_app_post_type( $post_type ) || ! wp_admin_app_has_post_records( $post_type ) ) {
		return false;
	}

	/*
	 * A plugin can make the table its own: it replaces the class, or takes out the title
	 * column. Its filters, its order and quick edit can depend on its own columns then.
	 */
	$screen_id = get_current_screen()->id;
	/** This filter is documented in wp-admin/includes/screen.php */
	$columns = apply_filters( "manage_{$screen_id}_columns", array() );
	if ( 'WP_Posts_List_Table' !== get_class( $wp_list_table ) || ! isset( $columns['title'] ) ) {
		return false;
	}

	/*
	 * The classic list filters by the public query variables, such as a category,
	 * a month or the taxonomy of a plugin. The app has these filters, but does
	 * not read them from the URL yet. The filters of plugins can have any name, but
	 * the form that has them also sends the name of its button.
	 */
	$unsupported = array_diff( $wp->public_query_vars, array( 'post_type', 's', 'paged', 'author' ) );
	$unsupported = array_merge( $unsupported, array( 'show_sticky', 'filter_action' ) );
	if ( array_filter( array_intersect_key( $_GET, array_flip( $unsupported ) ) ) ) {
		return false;
	}

	return empty( $_GET['author'] ) || get_current_user_id() === (int) $_GET['author'];
	// phpcs:enable
}

/**
 * Shows the classic table of the current posts list in the app.
 *
 * @global WP_Admin_App_Screen $wp_admin_app_screen The screen.
 */
function wp_admin_app_show_posts_table() {
	require_once ABSPATH . 'wp-admin/includes/class-wp-admin-app-screen.php';
	$GLOBALS['wp_admin_app_screen'] = new WP_Admin_App_Screen( 'edit.php' );
}

/**
 * Finds out whether a script of a plugin sorts the rows of the list table by dragging.
 *
 * What the script does decides, and not that there is one, because many plugins have scripts
 * on every list. It is one that makes the table sortable, with jQuery UI or SortableJS.
 *
 * Plugins enqueue their scripts in `admin_enqueue_scripts`, or when the main query runs, so
 * this only knows them after that.
 *
 * @return string An empty string when there is none. 'jquery' when jQuery UI tells the script
 *                about each move, which the app can do as well. 'other' when only the classic
 *                table works.
 */
function wp_admin_app_get_row_sorting() {
	$scripts        = clone wp_scripts();
	$scripts->done  = array();
	$scripts->to_do = array();
	$scripts->all_deps( $scripts->queue );

	$folders = array(
		plugins_url()   => WP_PLUGIN_DIR,
		content_url()   => WP_CONTENT_DIR,
		WPMU_PLUGIN_URL => WPMU_PLUGIN_DIR,
	);
	$sorting = '';
	foreach ( $scripts->to_do as $handle ) {
		$url = set_url_scheme( explode( '?', (string) $scripts->registered[ $handle ]->src )[0] );
		foreach ( $folders as $folder_url => $folder ) {
			$folder_url = set_url_scheme( $folder_url );
			$file       = $folder . substr( $url, strlen( $folder_url ) );
			if ( ! str_starts_with( $url, "$folder_url/" ) || ! is_readable( $file ) ) {
				continue;
			}
			$code = file_get_contents( $file );
			// A selector for the table or its body, and not for something in a row.
			if ( preg_match( '/(#the-list|\.wp-list-table|\.widefat)(\s+(tbody|#the-list))?["\'`]/', $code ) ) {
				if ( preg_match( '/\bSortable\.(create|get)\(|\bnew Sortable\(/', $code ) ) {
					return 'other';
				}
				if ( preg_match( '/\.sortable\(/', $code ) ) {
					// Without this callback, the user saves the order with a button in the classic list.
					if ( ! preg_match( '/\bupdate["\']?\s*[:(]/', $code ) ) {
						return 'other';
					}
					$sorting = 'jquery';
				}
			}
			break;
		}
	}
	return $sorting;
}

/**
 * Enqueues what every screen of the app needs.
 */
function wp_admin_app_enqueue() {
	if ( has_action( 'admin_footer', 'wp_admin_app_print_prefetch_script' ) ) {
		return;
	}
	wp_admin_app_enqueue_style( 'wp-admin-app' );
	wp_admin_app_enqueue_header_actions();
	// Shows a post right after the click, while the page of the editor loads.
	wp_enqueue_script( 'editor-first-frame' );
	remove_action( 'admin_head', 'wp_prefetch_admin_assets' );
	add_action( 'admin_footer', 'wp_admin_app_print_prefetch_script' );
	// Before the toolbar, because someone can use the palette while the rest of the page is still on its way. And
	// before the styles, because the browser would wait for them until it runs the script and reads on.
	add_action( 'admin_print_styles', 'wp_print_command_palette_loader', 0 );
	add_action( 'admin_print_styles', 'wp_admin_app_replace_transition', 0 );
	// Scripts of the admin expect that everything they listen to is gone on the next screen.
	wp_add_inline_script( 'jquery-core', (string) file_get_contents( ABSPATH . 'wp-admin/js/admin-app-listeners' . wp_scripts_get_suffix() . '.js' ) );
}

/**
 * Enqueues a stylesheet of the app after the ones of WordPress and plugins, on every screen.
 *
 * Some screens prepare the app before `admin-header.php` adds the first stylesheet. The rules of the app have the
 * same weight as many in `common.css`, so the order decides which ones count.
 *
 * @param string $handle The name of the stylesheet.
 */
function wp_admin_app_enqueue_style( $handle ) {
	if ( did_action( 'admin_enqueue_scripts' ) ) {
		wp_enqueue_style( $handle );
	} else {
		add_action( 'admin_enqueue_scripts', static fn() => wp_enqueue_style( $handle ), PHP_INT_MAX );
	}
}

/**
 * Turns off the view transition between pages. Most screens open without a page load. For the others, the browser
 * would keep the last page and ignore clicks until the transition is over, which is longer than the screen takes.
 *
 * What stays is that the page shows with its complete frame, and not with a part of the menu or without the toolbar.
 *
 * @since 7.3.0
 */
function wp_admin_app_replace_transition() {
	wp_dequeue_style( 'wp-view-transitions-admin' );
	echo '<link rel="expect" href="#wpbody" blocking="render">' . "\n";
}

/**
 * Prints the script that loads the files of the editor ahead when the page is there. Before that, they would only
 * slow down the app.
 *
 * @since 7.3.0
 */
function wp_admin_app_print_prefetch_script() {
	ob_start();
	wp_prefetch_admin_assets();
	$html = ob_get_clean();
	if ( $html ) {
		wp_print_inline_script_tag(
			sprintf(
				"window.addEventListener( 'load', () => setTimeout( () => document.head.append( document.createRange().createContextualFragment( %s ) ), 1000 ) );",
				wp_json_encode( $html, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES )
			),
			array( 'id' => 'wp-admin-app-prefetch' )
		);
	}
}

/**
 * Prepares the screen for the posts list.
 *
 * The list renders after the start of the page, like the classic list, because the
 * columns of plugins can depend on what their `admin_enqueue_scripts` hook did.
 *
 * @param string $post_type The post type.
 * @return Closure Prints the list up to its notices, once. Returns the rest, or an empty string when the app can
 *                 not show the list. It also runs before the notices.
 */
function wp_admin_app_post_list_init( $post_type ) {
	wp_admin_app_enqueue_plugin_modules( $post_type );
	wp_admin_app_enqueue_form();
	$open     = wp_admin_app_init( array( 'postType' => $post_type ), wp_admin_app_post_list_url( $post_type, array( 'posts_list' => 'classic' ) ) );
	$is_table = false;
	add_action(
		'admin_enqueue_scripts',
		static function () use ( $open, &$is_table ) {
			// The script of a plugin needs the rows of the classic table.
			if ( '' !== wp_admin_app_get_row_sorting() ) {
				$is_table = true;
				remove_action( 'admin_notices', $open, PHP_INT_MIN );
				wp_admin_app_show_posts_table();
				$GLOBALS['wp_admin_app_screen']->enqueue();
			}
		},
		PHP_INT_MAX
	);
	return static function () use ( $open, &$is_table ) {
		return $is_table ? '' : $open();
	};
}

/**
 * Prepares a screen of the app that WordPress prints no classic version of.
 *
 * @param array  $request     What the app shows. See wp_admin_app_get_data().
 * @param string $classic_url Optional. The URL of the classic screen. Default empty string.
 * @return Closure Prints the app up to its notices, once. Returns the rest, or an empty string when it fails. It also
 *                 runs before the notices.
 */
function wp_admin_app_init( $request, $classic_url = '' ) {
	wp_admin_app_enqueue();
	$page_style = wp_get_admin_app_pages()[ $request['page'] ?? '' ]['script'] ?? '';
	if ( wp_style_is( $page_style, 'registered' ) ) {
		wp_admin_app_enqueue_style( $page_style );
	}
	add_action( 'in_admin_header', 'wp_admin_app_print_start_script', PHP_INT_MIN );

	/*
	 * The app has an element for the notices. What the screen prints after the start of
	 * the app is in there.
	 */
	$end   = null;
	$level = null;
	$open  = static function () use ( $request, $classic_url, &$end, &$level ) {
		if ( null === $end ) {
			try {
				$end = wp_admin_app_open( $request, $classic_url );
				if ( $end ) {
					$level = ob_get_level();
					ob_start( 'wp_admin_app_balance_html' );
				}
			} catch ( Throwable $error ) {
				// Most likely, the code of a plugin.
				error_log( 'The admin app can not show ' . wp_json_encode( $request ) . ". $error" );
				$end = '';
			}
			if ( '' === $end ) {
				wp_admin_app_print_classic_script();
			}
		} elseif ( null !== $level ) {
			while ( ob_get_level() > $level ) {
				ob_end_flush();
			}
			$level = null;
		}
		return $end;
	};
	add_action( 'admin_notices', $open, PHP_INT_MIN );
	return $open;
}

/**
 * Closes the elements and comments that markup of a plugin leaves open, so that they do not contain the rest of
 * the page, with the data and the scripts of the app.
 *
 * @param string $html The markup.
 * @return string The markup, or an empty string when there is nothing in it.
 */
function wp_admin_app_balance_html( $html ) {
	return '' === trim( $html ) ? '' : trim( Dom\HTMLDocument::createFromString( "<!DOCTYPE html><meta charset=\"utf-8\"><body>$html", LIBXML_NOERROR )->body->innerHTML );
}

/**
 * Prints the classes of the body for the app, before scripts add more. When another
 * screen opens, the app replaces them.
 *
 * The class `wp-admin-app-page` is for the page before the app has drawn the screen, and goes away then.
 */
function wp_admin_app_print_start_script() {
	wp_print_inline_script_tag( 'window.wpAdminAppPage = { bodyClass: document.body.className, elements: new WeakMap(), pluginHtml: [] }; document.documentElement.classList.add( "wp-admin-app-page" );', array( 'id' => 'wp-admin-app-start' ) );
}

/**
 * Takes the class for the start of the app off the page again, because the classic screen shows.
 */
function wp_admin_app_print_classic_script() {
	wp_print_inline_script_tag( 'document.documentElement.classList.remove( "wp-admin-app-page" );' );
}

/**
 * Prints the script that measures what is around the app: the height of what plugins print above it, and of the
 * admin menu. The styles need both to fit the app into the window, and CSS can not know them.
 *
 * Many plugins print it with a script, after the first paint. So that the screen does not move then, it has the
 * room from the last time until the page is ready.
 */
function wp_admin_app_print_layout_script() {
	$script = <<<'JS'
	( ( { documentElement: root } ) => {
		const parents = [ 'wpcontent', 'wpbody-content' ].map( ( id ) => document.getElementById( id ) );
		const menu = document.getElementById( 'adminmenuwrap' );
		const key = `wpAdminAppTop ${ window.typenow || window.pagenow }`;
		const getPlace = () => document.getElementById( 'wp-admin-app-place' );
		let reserved = 0;
		let used = 0;
		/** How much of it plugins only add after the first paint. */
		let late = 0;
		let usedAtFirst = 0;
		try {
			[ reserved, late = 0 ] = ( localStorage.getItem( key ) || '0' ).split( ' ' ).map( Number );
			window.addEventListener( 'pagehide', () => localStorage.setItem( key, `${ used } ${ Math.max( 0, used - usedAtFirst ) }` ) );
		} catch {
			// The screen moves then.
		}

		// A new value makes the browser calculate the styles of the whole page.
		const values = {};
		const isDifferent = ( [ name, value ] ) => value !== ( values[ name ] ?? 0 );
		const write = ( [ name, value ] ) => {
			values[ name ] = value;
			root.style.setProperty( name, `${ value }px` );
		};
		const read = ( extra = 0 ) => {
			const app = document.getElementById( 'wp-admin-app' );
			const bounds = ( app ?? getPlace() ).getBoundingClientRect();
			// On a small phone, the room for the toolbar is in here, and else it is around the page.
			const toolbar = parseFloat( getComputedStyle( document.getElementById( 'wpbody' ) ).paddingTop );
			used = Math.max( 0, ( app ? bounds.top : bounds.bottom ) - document.getElementById( 'wpwrap' ).getBoundingClientRect().top - toolbar - extra );
			const height = menu?.offsetHeight ?? 0;
			return [
				[ '--wp-admin-app-top', Math.max( reserved, used ) ],
				// It only matters when it is higher than the window.
				[ '--wp-admin-app-menu', height > window.innerHeight - 32 ? height : 0 ],
			].filter( isDifferent );
		};
		const update = () => {
			const place = getPlace();
			let extra = parseFloat( place.style.minHeight ) || 0;
			if ( extra && place.childElementCount ) {
				place.style.minHeight = '';
				extra = 0;
			}
			const different = read( extra );
			const missing = Math.max( 0, reserved - used );
			if ( missing !== extra ) {
				place.style.minHeight = missing ? `${ missing }px` : '';
			}
			different.forEach( write );
		};

		// What it was the last time, without reading anything.
		if ( reserved ) {
			write( [ '--wp-admin-app-top', reserved ] );
		}
		if ( late ) {
			getPlace().style.minHeight = `${ late }px`;
		}
		// Right between the first layout and the first paint, so reading costs nothing and nobody sees a change.
		const first = new ResizeObserver( () => {
			first.disconnect();
			update();
			usedAtFirst = used;
		} );
		first.observe( root );

		// Later in the next frame, because WebKit reports an error when this changes a size.
		const check = () => {
			if ( getPlace().style.minHeight || read().length ) {
				requestAnimationFrame( update );
			}
		};
		window.addEventListener( 'resize', check );
		const sizes = new ResizeObserver( check );
		const observe = () => {
			sizes.disconnect();
			for ( const element of [ menu, ...parents.flatMap( ( { children } ) => [ ...children ] ) ] ) {
				if ( element && ! element.matches( '#wpadminbar, #wpbody, #wp-admin-app, script' ) ) {
					sizes.observe( element );
				}
			}
		};
		const children = new MutationObserver( observe );
		parents.forEach( ( parent ) => children.observe( parent, { childList: true } ) );
		observe();
		window.addEventListener( 'load', () => setTimeout( () => {
			reserved = 0;
			update();
		}, 2000 ) );
	} )( document );
	JS;
	wp_print_inline_script_tag( $script, array( 'id' => 'wp-admin-app-layout' ) );
}

/**
 * Prints what the app needs to open other screens without a page load.
 *
 * That is which screens it has, and what WordPress and plugins print around the app,
 * before scripts change it. See `gutenberg/routes/admin-app/`.
 */
function wp_admin_app_print_page_data() {
	$screens = array();
	$is_site = ! is_network_admin() && ! is_user_admin();
	foreach ( $is_site ? get_post_types( array( 'show_ui' => true ) ) : array() as $post_type ) {
		if ( wp_is_admin_app_post_type( $post_type ) ) {
			$screens[ 'post' === $post_type ? '/edit.php' : "/edit.php?post_type=$post_type" ] = array();
		}
	}
	foreach ( wp_get_admin_app_screens() as $file => $screen ) {
		if ( wp_is_admin_app_screen( $file ) ) {
			$screens[ "/$file" . ( isset( $screen['post_type'] ) ? "?post_type={$screen['post_type']}" : '' ) ] = $screen['actions'] ?? array();
		}
	}
	foreach ( $is_site ? wp_get_admin_app_pages() : array() as $slug => $page ) {
		if ( current_user_can( $page['capability'] ) ) {
			$screens[ isset( $page['file'] ) ? "/{$page['file']}" : "/{$page['parent']}?page=$slug" ] = array();
		}
	}
	$data = array(
		'basePath' => untrailingslashit( wp_parse_url( self_admin_url(), PHP_URL_PATH ) ),
		'screens'  => $screens,
	);

	$script = <<<'JS'
	( ( page ) => {
		page.looseElements = Array.from(
			document.querySelectorAll( ':is(body, #wpwrap) > [id]:not(#wpwrap, #adminmenumain, #wpcontent, #wpfooter, script, style, link)' ),
			( element ) => {
				const parent = element.parentElement.cloneNode();
				parent.append( element.cloneNode( true ) );
				return parent.firstChild;
			}
		);
		page.surroundings = {};
		for ( const id of [ 'wpcontent', 'wpbody-content' ] ) {
			page.surroundings[ id ] = Array.from(
				document.getElementById( id ).children
			).filter( ( element ) => ! element.matches( '#wpadminbar, #wpbody, #wp-admin-app, #screen-meta, #screen-meta-links, #wp-admin-notifications, .clear, script, noscript, style, link' ) ).map( ( element ) => element.cloneNode( true ) );
		}
		page.parts = {};
		const copyElements = ( element ) => {
			const copy = element.cloneNode( true );
			const copies = copy.querySelectorAll( '*' );
			element.querySelectorAll( '*' ).forEach( ( child, index ) => page.elements.set( child, copies[ index ] ) );
			return copy;
		};
		// Scripts can have moved what is in these parts, and put it back for the copy.
		document.dispatchEvent( new Event( 'wp-admin-screen-change' ) );
		page.pluginHtml = Array.from( document.querySelectorAll( '.admin-app__plugin-html' ), ( element ) => [ element, element.innerHTML ] );
		for ( const id of [ 'adminmenu', 'wpadminbar', 'screen-meta', 'screen-meta-links' ] ) {
			const element = document.getElementById( id );
			if ( element ) {
				page.parts[ id ] = copyElements( element );
			}
		}
		document.dispatchEvent( new Event( 'wp-admin-screen-shown' ) );
		// The place for scripts of plugins is above the content. What they put at its end belongs below that.
		page.endObserver = new MutationObserver( ( records ) => {
			for ( const { target, addedNodes } of records ) {
				for ( const node of addedNodes ) {
					if ( node.parentNode === target && node.matches?.( '[hidden] ~ :not(script, style, .notice, .updated, .error)' ) ) {
						document.getElementById( 'wp-admin-app-end' )?.append( node );
					}
				}
			}
		} );
		page.endObserver.observe( document.getElementById( 'wp-admin-app-place' ), { childList: true } );
	} )
	JS;
	wp_print_inline_script_tag(
		$script . '( Object.assign( window.wpAdminAppPage, ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ' ) );',
		array( 'id' => 'wp-admin-app-page' )
	);
}

/**
 * Prints the app up to its notices.
 *
 * React draws the screen as soon as the browser gets to the end of it, before the scripts of plugins. It finds
 * everything in the page: the data as JSON, and the notices and the markup of the classic screen in an element, from
 * where the app moves them to their place. So their scripts run, and nothing is there twice.
 *
 * @param array  $request     What the app shows. See wp_admin_app_get_data().
 * @param string $classic_url The URL that browsers without JavaScript open, or an empty string for a screen that has no classic version.
 * @param string $kind        Optional. How the app shows the screen: a 'list', a 'form' in sections, or a 'page' with the
 *                            markup of the classic screen. Default 'list'.
 * @return string The rest of the app, from the end of the element for the notices. Empty for a list that a plugin sorts
 *                by dragging, before it prints anything.
 */
function wp_admin_app_open( $request, $classic_url, $kind = 'list' ) {
	$styles = wp_styles()->queue;
	$data   = wp_admin_app_get_data( $request );
	if ( isset( $request['postType'] ) && '' !== wp_admin_app_get_row_sorting() ) {
		return '';
	}

	// The markup is not in the JSON, because the page has it already.
	$markup = '';
	foreach ( array( '' => $data['screen']['html'] ?? '' ) + (array) ( $data['screen']['parts'] ?? array() ) as $name => $html ) {
		if ( '' !== $html ) {
			$markup .= sprintf( '<div data-part="%s">%s</div>', esc_attr( $name ), $html );
		}
	}
	unset( $data['screen']['html'], $data['screen']['parts'] );
	// A plugin can cut a text in the middle of a character.
	$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR );
	if ( $classic_url ) {
		// Only for this request. The user has not chosen the classic screen.
		$classic_url = add_query_arg( 'admin_app', 'off', remove_query_arg( array( 'posts_list', 'admin_screen' ), $classic_url ) );
	}
	$rest = "</div>$markup</div>" . wp_get_inline_script_tag(
		$json,
		array(
			'type' => 'application/json',
			'id'   => 'wp-admin-app-data',
		)
	) . wp_admin_app_get_scripts( $classic_url, $data ) . '</div>';

	add_action( 'admin_print_footer_scripts', 'wp_admin_app_print_page_data', PHP_INT_MIN );
	if ( $classic_url ) {
		printf( '<noscript><meta http-equiv="refresh" content="0;url=%s"></noscript>', esc_url( $classic_url ) );
	} else {
		$message = isset( $request['error'] ) ? '<h1>' . esc_html( $request['error']['title'] ) . '</h1>' . $request['error']['html'] : '<p>' . esc_html__( 'This screen needs JavaScript.' ) . '</p>';
		echo "<noscript><div class=\"wrap\">$message</div></noscript>"; // phpcs:ignore WordPress.Security.EscapeOutput -- wp_admin_app_read_error() sanitizes the message.
	}
	// Those that plugins only enqueue for a part of the screen.
	wp_styles()->do_items( array_diff( wp_styles()->queue, $styles ) );
	// For the styles of what is around the app.
	wp_print_inline_script_tag( "document.body.classList.add( 'has-admin-app' );", array( 'id' => 'wp-admin-app-open' ) );
	wp_print_command_palette_loader();
	/*
	 * Scripts of plugins look for this element, and add their own next to it or in it. The one of a classic screen
	 * has the content, which React has here. So this is outside of what React knows. Nothing else has this class,
	 * because jQuery would add a copy to each. The element in it is where the content would be, see `endObserver`.
	 */
	echo '<div class="wrap" id="wp-admin-app-place"><i hidden></i></div>';
	wp_admin_app_print_layout_script();
	printf(
		'<div id="wp-admin-app" data-kind="%s"%s><div id="wp-admin-app-root"></div><div id="wp-admin-app-printed" hidden><div id="wp-admin-app-notices">',
		esc_attr( $kind ),
		$markup ? ' data-has-html' : ''
	);
	return $rest;
}

/**
 * Returns what the app shows, for its components.
 *
 * @global array $wp_admin_app_result The result of the function that the request asked for, as `result`.
 *
 * @param array $request {
 *     What to show. One of these.
 *
 *     @type string $postType The post type, for the list of its posts.
 *     @type int    $post     The ID of a post, for the form that edits it.
 *     @type string $page     The slug of a screen that only exists in the app.
 *     @type array  $error    An error, in place of a screen. See wp_admin_app_read_error().
 *     @type string $screen   The name of the file, such as `users.php`, for what it printed.
 * }
 * @return array The data. See `AppData` in `gutenberg/routes/admin-app/router.ts`.
 */
function wp_admin_app_get_data( $request ) {
	$data = array( 'nonce' => wp_create_nonce( 'admin-app' ) ) + ( $GLOBALS['wp_admin_app_result'] ?? array() );
	if ( isset( $request['error'] ) ) {
		return $data + array(
			'screen' => array(
				'title'         => $request['error']['title'],
				'headerActions' => array(),
			) + wp_admin_app_get_screen(),
			'error'  => $request['error'] + array( 'homeUrl' => self_admin_url() ),
		);
	}
	if ( isset( $request['postType'] ) ) {
		$screen = wp_admin_app_get_post_list_screen( $request['postType'] );
		return $data + array(
			'screen' => $screen,
			'posts'  => wp_admin_app_get_post_list( $screen ),
		);
	}
	if ( isset( $request['post'] ) ) {
		return $data + array(
			'screen' => wp_admin_app_get_post_form_screen( $request['post'] ),
			'post'   => $request['post'],
		);
	}
	if ( isset( $request['page'] ) ) {
		return $data + array(
			'screen' => wp_admin_app_get_page_data( $request['page'] ),
			'page'   => $request['page'],
		);
	}
	return $data + array( 'screen' => $GLOBALS['wp_admin_app_screen']->get_data() );
}

/**
 * Picks the split screen script handle needed for the initial screen, if any.
 * ContentScreen (such as General Settings) and ErrorScreen live inside the small `wp-admin-app` shell.
 *
 * @since 7.3.0
 *
 * @param array $data Screen data from wp_admin_app_get_data().
 * @return string The script handle, or an empty string for ContentScreen and ErrorScreen.
 */
function wp_admin_app_get_screen_handle( $data ) {
	if ( ! empty( $data['error'] ) ) {
		return '';
	}
	if ( ! empty( $data['posts'] ) ) {
		return 'wp-admin-app-posts';
	}
	if ( ! empty( $data['post'] ) ) {
		return 'wp-admin-app-post-form';
	}
	$screen      = $data['screen'] ?? array();
	$page_script = wp_get_admin_app_pages()[ $data['page'] ?? '' ]['script'] ?? '';
	if ( $page_script ) {
		return $page_script;
	}
	if (
		! empty( $data['page'] ) ||
		! empty( $screen['dashboard'] ) ||
		! empty( $screen['request'] ) ||
		! empty( $screen['options'] ) ||
		! empty( $screen['directory'] ) ||
		! empty( $screen['themes'] ) ||
		! empty( $screen['tool'] ) ||
		! empty( $screen['media'] )
	) {
		return 'wp-admin-app-more';
	}
	// The form of a term has the list of all of them next to it.
	if ( ! empty( $screen['list'] ) || ( 'term.php' === ( $screen['file'] ?? '' ) && ! empty( $screen['parent'] ) ) ) {
		return 'wp-admin-app-list';
	}
	return '';
}

/**
 * Resolves the ordered list of scripts (plus inline before/after code) still needed
 * to dynamically load a split admin-app bundle after the initial screen has printed.
 *
 * @since 7.3.0
 *
 * @param WP_Scripts $scripts The WordPress scripts registry after the initial do_items().
 * @param string     $handle  The target split bundle handle.
 * @param true[]     $known   Optional. The scripts that another bundle describes already, by handle. The new ones are
 *                            added. The translations of a script are in its description, so it is only there once.
 * @return array<int, array<string, string>|string> Ordered script descriptors. Only the handle for a known script.
 */
function wp_admin_app_resolve_bundle_entries( $scripts, $handle, &$known = array() ) {
	if ( ! isset( $scripts->registered[ $handle ] ) ) {
		return array();
	}
	$clone        = clone $scripts;
	$clone->to_do = array();
	$clone->all_deps( array( $handle ) );

	$entries = array();
	foreach ( $clone->to_do as $dep ) {
		if ( in_array( $dep, $scripts->done, true ) || ! isset( $scripts->registered[ $dep ] ) ) {
			continue;
		}
		$obj = $scripts->registered[ $dep ];
		$src = $obj->src;
		if ( ! $src ) {
			continue;
		}
		if ( isset( $known[ $dep ] ) ) {
			$entries[] = $dep;
			continue;
		}
		$known[ $dep ] = true;
		if ( ! preg_match( '|^(https?:)?//|', $src ) && ! ( $scripts->content_url && str_starts_with( $src, $scripts->content_url ) ) ) {
			$src = $scripts->base_url . $src;
		}
		$ver = null === $obj->ver ? '' : ( $obj->ver ? $obj->ver : $scripts->default_version );
		if ( $ver ) {
			$src = add_query_arg( 'ver', $ver, $src );
		}
		$before_parts = array_filter(
			array(
				$scripts->get_data( $dep, 'data' ),
				$scripts->print_translations( $dep, false ),
				$scripts->get_inline_script_data( $dep, 'before' ),
			)
		);
		$after        = $scripts->get_inline_script_data( $dep, 'after' );
		$entry        = array(
			'id'  => $dep,
			'src' => $src,
		);
		if ( $before_parts ) {
			$entry['before'] = implode( "\n", $before_parts );
		}
		if ( $after ) {
			$entry['after'] = $after;
		}
		$entries[] = $entry;
	}
	return $entries;
}

/**
 * Returns the script of the app, with everything that it needs. It is not in the footer, so that the screen does not wait
 * for the scripts of plugins.
 *
 * @param string $classic_url The URL that opens when they do not load, or an empty string.
 * @param array  $data        Optional. Screen data used to pick the initial split screen bundle.
 * @return string The HTML.
 */
function wp_admin_app_get_scripts( $classic_url, $data = array() ) {
	$scripts = wp_scripts();
	// The page has started, so one file for all of them would come too late.
	$do_concat          = $scripts->do_concat;
	$scripts->do_concat = false;
	ob_start();
	$screen_handle = wp_admin_app_get_screen_handle( $data );
	$handles       = $screen_handle && isset( $scripts->registered[ $screen_handle ] )
		? array( 'wp-admin-app', $screen_handle )
		: array( 'wp-admin-app' );
	if ( ! empty( $data['posts']['form'] ) ) {
		$handles[] = 'wp-admin-app-post-form';
	}
	$scripts->do_items( $handles );
	$scripts->do_concat = $do_concat;
	if ( isset( $_SERVER['HTTP_X_WP_ADMIN_APP'] ) ) {
		// The app that asks for this screen has its own scripts and loads the others on its own. They count as printed,
		// so that the scripts of plugins are the same as on a page.
		ob_end_clean();
		return '';
	}

	$known      = array();
	$bundle_map = array(
		'posts'          => wp_admin_app_resolve_bundle_entries( $scripts, 'wp-admin-app-posts', $known ),
		'list'           => wp_admin_app_resolve_bundle_entries( $scripts, 'wp-admin-app-list', $known ),
		'terms'          => wp_admin_app_resolve_bundle_entries( $scripts, 'wp-admin-app-list', $known ),
		'forms'          => wp_admin_app_resolve_bundle_entries( $scripts, 'wp-admin-app-forms', $known ),
		'overlays'       => wp_admin_app_resolve_bundle_entries( $scripts, 'wp-admin-app-overlays', $known ),
		'quick-edit'     => wp_admin_app_resolve_bundle_entries( $scripts, 'wp-admin-app-quick-edit', $known ),
		'post-form'      => wp_admin_app_resolve_bundle_entries( $scripts, 'wp-admin-app-post-form', $known ),
		'plugin-details' => wp_admin_app_resolve_bundle_entries( $scripts, 'wp-admin-app-plugin-details', $known ),
		'more'           => wp_admin_app_resolve_bundle_entries( $scripts, 'wp-admin-app-more', $known ),
	);
	foreach ( wp_get_admin_app_pages() as $slug => $page ) {
		if ( isset( $page['script'] ) ) {
			$bundle_map[ "page-$slug" ] = wp_admin_app_resolve_bundle_entries( $scripts, $page['script'], $known );
		}
	}
	wp_print_inline_script_tag(
		'window.wpAdminAppBundles = ' . wp_json_encode( $bundle_map, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ';',
		array( 'id' => 'wp-admin-app-bundles' )
	);
	wp_print_inline_script_tag( 'window.wp?.adminApp?.start?.();', array( 'id' => 'wp-admin-app-boot' ) );
	if ( $classic_url ) {
		wp_print_inline_script_tag( 'document.querySelector( "#wp-admin-app-root > *" ) || location.replace( ' . wp_json_encode( $classic_url, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ' );' );
	}
	return ob_get_clean();
}

/**
 * Prints the link from the classic list to the app, for users who left it.
 *
 * @param string $post_type The post type.
 */
function wp_admin_app_post_list_link( $post_type ) {
	if ( 'classic' !== get_user_setting( 'posts_list' ) || ! wp_admin_app_supports_post_type( $post_type ) ) {
		return;
	}

	printf(
		'<p><a href="%s">%s</a></p>',
		esc_url( wp_admin_app_post_list_url( $post_type, array( 'posts_list' => 'app' ) ) ),
		esc_html__( 'Switch to the new list' )
	);
}

/**
 * Returns the URL of the posts list screen.
 *
 * @param string $post_type The post type.
 * @param array  $args      Optional. More query arguments. Default empty array.
 * @return string The URL.
 */
function wp_admin_app_post_list_url( $post_type, $args = array() ) {
	if ( 'post' !== $post_type ) {
		$args = array( 'post_type' => $post_type ) + $args;
	}
	return add_query_arg( $args, admin_url( 'edit.php' ) );
}

/**
 * Returns what the app needs to know for every screen.
 *
 * @return array The data.
 */
function wp_admin_app_get_screen() {
	// JavaScript keeps it in the cookie for the settings of the user, see `divider.tsx`.
	$setting = 'list_width_' . get_current_screen()?->id;
	return array(
		'colorScheme'       => get_user_option( 'admin_color' ),
		'listWidth'         => array(
			'name'  => $setting,
			'value' => max( 0, min( 800, (int) get_user_setting( $setting, 0 ) ) ),
		),
		'hasScreenSettings' => has_filter( 'screen_settings' ),
		'hasHelp'           => (bool) get_current_screen()?->get_help_tabs(),
		'headerActions'     => wp_admin_app_get_header_actions(),
	);
}

/**
 * Returns what the posts list shows apart from the posts.
 *
 * @param string $post_type The post type.
 * @return array The data of the screen.
 * @throws RuntimeException When the user can not see the list.
 */
function wp_admin_app_get_post_list_screen( $post_type ) {
	$type = get_post_type_object( $post_type );
	if ( ! $type || ! current_user_can( $type->cap->edit_posts ) || ! current_user_can( $type->cap->edit_others_posts ) ) {
		throw new RuntimeException( 'The user is not allowed to see this list.' );
	}

	$table    = wp_admin_app_get_posts_list_table();
	$is_large = array_sum( (array) wp_count_posts( $post_type ) ) > 100000;
	$config   = wp_get_entity_view_config( 'postType', $post_type );
	$has_form = wp_admin_app_list_has_form( $post_type );
	$removed  = $table->get_removed_views();
	$use      = _wp_get_requested_use();

	// Asking for the authors takes a request, so a few come with the page.
	$authors = wp_is_large_user_count() ? array() : wp_admin_app_get_authors( $post_type, 51 );

	$modules = wp_admin_app_get_plugin_modules( $post_type );
	$fields  = array();
	foreach ( wp_get_registered_entity_fields( 'postType', $post_type ) as $field ) {
		$fields[] = array_merge(
			array_intersect_key( $field, array_flip( array( 'id', 'label', 'type', 'elements', 'enableHiding', 'enableSorting', 'enableGlobalSearch', 'filterBy', 'phrases', 'format' ) ) ),
			'author' === $field['id'] ? ( $authors && count( $authors ) <= 50 ? array( 'elements' => $authors ) : array( 'hasElements' => true ) ) : array(),
			// The most common filters are always there.
			in_array( $field['id'], array( 'author', 'status' ), true ) && ! empty( $field['filterBy'] ) ? array( 'filterBy' => array( 'isPrimary' => true ) + $field['filterBy'] ) : array(),
			isset( $modules['fields'][ $field['id'] ] ) || 'core' !== $field['origin']['registeredBy'] ? array( 'registered' => $modules['fields'][ $field['id'] ] ?? array() ) : array()
		);
	}

	// The list links to its posts from here, also when the post type has no titles.
	if ( ! in_array( 'title', array_column( $fields, 'id' ), true ) ) {
		array_unshift(
			$fields,
			array(
				'id'            => 'title',
				'label'         => _x( 'Title', 'column name' ),
				'enableSorting' => false,
				'enableHiding'  => false,
				'filterBy'      => false,
			)
		);
	}

	$columns = array();
	foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
		if ( ! $taxonomy->show_admin_column ) {
			continue;
		}
		$id        = $taxonomy->rest_base ? $taxonomy->rest_base : $taxonomy->name;
		$columns[] = $id;
		// The filter lists all terms. For a taxonomy with many, it searches them.
		$has_list = (int) wp_count_terms( array( 'taxonomy' => $taxonomy->name ) ) <= 250;
		$fields[] = array(
			'id'            => $id,
			'label'         => $taxonomy->labels->name,
			'type'          => 'array',
			'enableSorting' => false,
			'filterBy'      => $has_list || $taxonomy->show_in_rest ? array( 'operators' => array( 'isAny', 'isAll', 'isNone' ) ) : false,
			'hasElements'   => $has_list,
		) + ( ! $has_list && $taxonomy->show_in_rest ? array( 'searchPath' => rest_get_route_for_taxonomy_items( $taxonomy->name ) ) : array() );
	}

	$extra_columns = $table->get_extra_columns();
	foreach ( $extra_columns as $column ) {
		$fields[] = array(
			'id'            => $column['id'],
			'label'         => $column['label'],
			'enableSorting' => $column['isSortable'],
			'filterBy'      => false,
		);
	}

	$fields          = wp_admin_app_add_filters_to_fields( $fields, $post_type );
	$removed_columns = $table->get_removed_columns();
	$shown_fields    = array();
	foreach ( $fields as $field ) {
		if ( ! in_array( $field['id'], $removed_columns, true ) ) {
			// Only the date has an index in the database.
			$phrases        = wp_admin_app_get_phrases( $field );
			$field          = ( $phrases ? array( 'phrases' => $phrases ) : array() ) + $field;
			$shown_fields[] = $is_large && 'date' !== $field['id'] ? array( 'enableSorting' => false ) + $field : $field;
		}
	}

	$columns = array(
		'shown'  => array_merge( $columns, wp_list_pluck( wp_list_filter( $extra_columns, array( 'isHidden' => false ) ), 'id' ) ),
		'plugin' => wp_list_pluck( $extra_columns, 'id' ),
	);
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads.
	$search = array_filter( wp_unslash( array_intersect_key( $_GET, array_flip( array( 'post_type', 'post_status', 'author', 's', 'paged', 'view', 'post', 'edit', 'uses' ) ) ) ), 'is_string' );
	if ( $has_form ) {
		$config['default_layouts']['list'] = wp_admin_app_get_list_layout( $post_type, $config );
	}
	$views  = array( ...$config['view_list'], ...wp_admin_app_get_saved_views( $post_type ) );
	$views  = array_filter( wp_admin_app_count_view_list( $post_type, $views ), static fn( $view ) => ! in_array( $view['slug'], $removed, true ) );
	$views  = array_map( static fn( $view ) => $view + array( 'url' => wp_admin_app_get_view_url( $view, $views, $post_type ) ), array_values( $views ) );
	$active = wp_admin_app_get_active_view( $search, $views );
	$tab    = current( wp_list_filter( $views, array( 'slug' => $active ) ) );
	$layers = wp_admin_app_get_view_layers( $post_type, $config, $columns, $tab ? $tab : null, wp_admin_app_get_post_list_preferences( $post_type ), $has_form );
	foreach ( array_intersect_key( wp_admin_app_get_filterable_meta( $post_type ), array_column( $shown_fields, null, 'id' ) ) as $id => $meta ) {
		if ( 'number' === $meta['type'] ) {
			// Under the end of the title of its column.
			$layers['defaultLayouts']['table']['layout']['styles'][ $id ]['align'] = 'end';
		}
	}
	$filters      = wp_admin_app_resolve_view( $layers, $search )['filters'] ?? array();
	$shown_fields = wp_admin_app_add_names_of_filters( $shown_fields, $filters, $post_type );

	return wp_admin_app_get_screen() + array(
		'title'         => $type->labels->name,
		'primaryAction' => current_user_can( $type->cap->create_posts ) ? array(
			'label' => wp_admin_app_get_label( $type->labels->add_new_item, $type->labels->singular_name ),
			'url'   => admin_url( 'post' === $post_type ? 'post-new.php' : "post-new.php?post_type=$post_type" ),
		) : null,
		'description'   => $use ? array(
			/* translators: %s: Name of a pattern, a template part, or an image. */
			'text' => sprintf( __( 'Only what uses “%s”.' ), $use['label'] ),
			'link' => array(
				'text'     => __( 'Show all' ),
				'url'      => wp_admin_app_post_list_url( $post_type ),
				'isScreen' => true,
			),
		) : null,
		'classicUrl'     => wp_admin_app_post_list_url( $post_type, array( 'posts_list' => 'classic' ) ),
		'classicLabel'   => __( 'Switch to the classic list' ),
		'classicInfo'    => has_action( 'restrict_manage_posts' ) ? __( 'Has the filters that your plugins add.' ) : null,
		'postType'       => $post_type,
		'itemWords'      => wp_admin_app_get_item_words( $type->labels ),
		'labels'         => array(
			'views'           => $type->labels->filter_items_list,
			'notFound'        => $type->labels->not_found,
			'notFoundInTrash' => wp_admin_app_get_label( $type->labels->not_found_in_trash ),
			'search'          => wp_admin_app_get_label( wp_admin_app_get_search_label( $type ), $type->labels->name ),
			'edit'            => wp_admin_app_get_label( $type->labels->edit_item, $type->labels->singular_name ),
		),
		'search'         => (object) $search,
		'viewList'       => $views,
		'activeView'     => $active,
		'layers'         => $layers,
		'missing'        => wp_admin_app_get_missing_filters( $filters, $shown_fields, $tab['saved']['labels'] ?? array() ),
		'canShareViews'  => wp_admin_app_can_share_views( $post_type ),
		// In a sentence about all of them, such as "All pages".
		'allItems'       => wp_admin_app_get_label( $type->labels->all_items, $type->labels->name ),
		'hasForm'        => $has_form,
		'fields'         => $shown_fields,
		'pluginColumns'  => $columns['plugin'],
		'pluginViews'    => $table->get_extra_views(),
		'actions'        => wp_admin_app_get_post_actions( $post_type, $table ),
		'pluginActions'  => wp_admin_app_get_plugin_actions( $post_type, $modules['actions'] ),
		'bulkActions'    => $table->get_extra_bulk_actions(),
		'bulkUrl'        => add_query_arg( '_wpnonce', wp_create_nonce( 'bulk-posts' ), wp_admin_app_post_list_url( $post_type ) ),
	);
}

/**
 * Returns the label of the search of a list.
 *
 * WordPress has "Search Posts" for a post type without its own label.
 *
 * @param WP_Post_Type $type The post type.
 * @return string The label.
 */
function wp_admin_app_get_search_label( $type ) {
	$label = $type->labels->search_items;
	if ( 'post' === $type->name || get_post_type_object( 'post' )->labels->search_items !== $label ) {
		return $label;
	}
	/* translators: %s: Name of a post type, such as "Books". */
	return sprintf( __( 'Search %s' ), $type->labels->name );
}

/**
 * Returns the default view for the list next to the form of a post: its image, and the two fields that say the most.
 *
 * @param string $post_type The post type.
 * @param array  $config    The view configuration. A plugin can have other fields in `default_layouts`.
 * @return array The parts of the view that are different from the default view.
 */
function wp_admin_app_get_list_layout( $post_type, $config ) {
	$fields = array();
	foreach ( wp_get_registered_entity_fields( 'postType', $post_type ) as $field ) {
		$control = $field['Edit']['control'] ?? $field['Edit'] ?? null;
		// A number says little without its label, and a long text is too long.
		if ( str_starts_with( $field['id'], 'meta.' ) && in_array( $field['type'] ?? '', array( 'text', 'date', 'datetime' ), true ) && in_array( $control, array( null, 'date', 'datetime', 'select', 'radio', 'toggleGroup' ), true ) ) {
			$fields[] = $field['id'];
		}
	}
	// Those that the table shows come first.
	$fields = array_merge( array_intersect( $config['default_view']['fields'] ?? array(), $fields ), $fields );

	return ( $config['default_layouts']['list'] ?? array() ) + array(
		'fields'    => array_slice( array_values( array_unique( $fields ) ), 0, 2 ),
		'showMedia' => post_type_supports( $post_type, 'thumbnail' ),
	);
}

/**
 * Returns the posts of the current view of a list.
 *
 * @param array $screen The data of the screen. See wp_admin_app_get_post_list_screen().
 * @return array The `view`, whether the best matches of the search come first in it, as `isByRelevance`, what
 *               wp_admin_app_get_posts() returns, and the `form` of the post that is open.
 */
function wp_admin_app_get_post_list( $screen ) {
	$view         = wp_admin_app_resolve_view( $screen['layers'], (array) $screen['search'] );
	$is_relevance = wp_admin_app_is_sorted_by_relevance( $view, $screen['layers']['defaultView'] );
	$posts        = $screen['missing'] ? array(
		'items'      => array(),
		'totalItems' => 0,
		'totalPages' => 0,
		'termNames'  => (object) array(),
	) : wp_admin_app_get_posts( $screen['postType'], $view, $is_relevance );
	$form         = null;
	$edit         = $screen['search']->edit ?? '';
	if ( $screen['hasForm'] && 'new' !== $edit ) {
		$form = $edit ? wp_admin_app_get_post_list_form( $screen['postType'], (int) $edit ) : null;
		// A list opens with its first post.
		if ( ! $form && 'list' === $view['type'] && $posts['items'] ) {
			$form = wp_admin_app_get_post_list_form( $screen['postType'], $posts['items'][0]['id'] );
		}
	}
	return array(
		'view'          => $view,
		'isByRelevance' => $is_relevance,
		'form'          => $form,
	) + $posts;
}

/**
 * Returns how the current user changed the view of the posts list.
 *
 * @param string $post_type The post type.
 * @return array|null The parts of the view that are different, or null for none.
 */
function wp_admin_app_get_post_list_preferences( $post_type ) {
	$preferences = get_user_meta( get_current_user_id(), $GLOBALS['wpdb']->get_blog_prefix() . 'persisted_preferences', true );
	return $preferences['core/views'][ wp_admin_app_get_view_preference_name( $post_type ) ] ?? null;
}

/**
 * Adds the number of posts to the views that show all posts, those of the current
 * user, or some statuses.
 *
 * The REST API does the same, but to start it takes longer than the list.
 *
 * @param string  $post_type The post type.
 * @param array[] $views     The views.
 * @return array[] The views, with a `count` for those that have one.
 */
function wp_admin_app_count_view_list( $post_type, $views ) {
	$counts = (array) wp_count_posts( $post_type, 'readable' );
	foreach ( $views as &$view ) {
		$filters  = $view['view']['filters'] ?? array();
		$statuses = null;
		if ( 'all' === $view['slug'] && get_post_type_object( $post_type )->labels->all_items === ( $view['title'] ?? '' ) ) {
			// The title of the screen already says what they are.
			$view['title'] = __( 'All' );
		}
		if ( 'mine' === $view['slug'] ) {
			$view['count'] = wp_admin_app_query_authors( $post_type, array( 'author' => get_current_user_id() ) )->found_posts;
		} elseif ( ! $filters ) {
			$statuses = wp_admin_app_get_all_statuses();
		} elseif ( 1 === count( $filters ) && 'status' === ( $filters[0]['field'] ?? '' ) && in_array( $filters[0]['operator'] ?? '', array( 'is', 'isAny' ), true ) ) {
			$statuses = (array) $filters[0]['value'];
		}
		if ( null !== $statuses ) {
			$view['count'] = (int) array_sum( array_intersect_key( $counts, array_flip( $statuses ) ) );
		}
	}
	return $views;
}

/**
 * Returns the registered actions of core that the list has, and quick edit.
 *
 * @param string                        $post_type The post type.
 * @param WP_Admin_App_Posts_List_Table $table     The list table.
 * @return array[] The `id`, `label` and `supportsBulk` of each action.
 */
function wp_admin_app_get_post_actions( $post_type, $table ) {
	$removed = $table->get_removed_bulk_actions();
	$actions = array();
	/** This filter is documented in wp-admin/includes/class-wp-posts-list-table.php */
	if ( apply_filters( 'quick_edit_enabled_for_post_type', true, $post_type ) ) {
		$actions[] = array(
			'id'           => 'quick-edit',
			'label'        => __( 'Quick edit' ),
			'supportsBulk' => true,
		);
	}
	// The same words as in all other lists.
	$labels = array(
		'move-to-trash'      => __( 'Move to trash' ),
		'permanently-delete' => __( 'Delete permanently' ),
	);
	foreach ( wp_get_registered_entity_actions( 'postType', $post_type ) as $action ) {
		if ( 'core' === $action['origin']['registeredBy'] && 'page-header' !== ( $action['context'] ?? '' ) ) {
			$actions[] = array(
				'id'           => $action['id'],
				'label'        => $labels[ $action['id'] ] ?? $action['label'],
				'supportsBulk' => ! empty( $action['supportsBulk'] ),
			);
		}
	}
	if ( 'page' === $post_type ) {
		$actions[] = array(
			'id'           => 'homepage-settings',
			'label'        => __( 'Homepage settings…' ),
			'supportsBulk' => false,
		);
	}
	foreach ( $actions as &$action ) {
		$action['supportsBulk'] = $action['supportsBulk'] && ! in_array( $action['id'], $removed, true );
	}
	return $actions;
}

/**
 * Returns the script modules with the JavaScript of the fields and actions that
 * plugins register.
 *
 * @param string $post_type The post type.
 * @return array[] The IDs of the modules, by the ID of the field in `fields`, and by
 *                 the ID of the action in `actions`.
 */
function wp_admin_app_get_plugin_modules( $post_type ) {
	$modules = array(
		'fields'  => array(),
		'actions' => array(),
	);
	$allowed = array_column( _wp_get_allowed_entity_actions( 'postType', $post_type ), 'id' );
	foreach ( array(
		'fields'  => wp_get_registered_entity_field_modules( 'postType', $post_type ),
		'actions' => wp_get_registered_entity_action_modules( 'postType', $post_type ),
	) as $type => $registered ) {
		foreach ( $registered as $module ) {
			// The app has its own version of those from core.
			if ( ! str_starts_with( $module['id'], '@wordpress/core-' ) ) {
				foreach ( 'actions' === $type ? array_intersect( $module['actions'], $allowed ) : $module['fields'] as $id ) {
					$modules[ $type ][ $id ][] = $module['id'];
				}
			}
		}
	}
	return $modules;
}

/**
 * Returns the registered actions of plugins for the items of a list. For its header, see
 * wp_admin_app_get_header_actions().
 *
 * @param string  $post_type The post type.
 * @param array[] $modules   The IDs of their script modules, by the ID of the action.
 * @return array[] The actions.
 */
function wp_admin_app_get_plugin_actions( $post_type, $modules ) {
	$actions = array();
	foreach ( _wp_get_allowed_entity_actions( 'postType', $post_type ) as $action ) {
		// Only JavaScript can run an action.
		if ( 'core' !== $action['origin']['registeredBy'] && 'page-header' !== ( $action['context'] ?? '' ) && isset( $modules[ $action['id'] ] ) ) {
			unset( $action['origin'] );
			$actions[] = array( 'modules' => $modules[ $action['id'] ] ) + $action;
		}
	}
	return $actions;
}

/**
 * Loads what the script modules of plugins need. They only load when a plugin has some.
 *
 * @param string $post_type The post type of the screen.
 */
function wp_admin_app_enqueue_plugin_modules( $post_type ) {
	$ids       = array();
	$templates = array( 'wp_template', 'wp_template_part' );
	foreach ( array_merge( get_post_types( array( 'show_ui' => true ) ), $templates ) as $name ) {
		if ( in_array( $name, $templates, true ) || ( wp_is_admin_app_post_type( $name ) && wp_admin_app_has_post_records( $name ) ) ) {
			$modules = wp_admin_app_get_plugin_modules( $name );
			$modules = array_unique( array_merge( array(), ...array_values( $modules['fields'] ), ...array_values( $modules['actions'] ) ) );
			$ids     = array_merge( $ids, $modules );
			if ( $modules && $name === $post_type ) {
				wp_enqueue_script( 'wp-core-data' );
				wp_enqueue_script( 'wp-notices' );
			}
		}
	}
	if ( $ids ) {
		// The import map of the page can not change when another screen opens, so it has the modules for all of them.
		wp_register_script( 'wp-admin-app-modules', false );
		wp_script_add_data( 'wp-admin-app-modules', 'module_dependencies', array_values( array_unique( $ids ) ) );
		wp_enqueue_script( 'wp-admin-app-modules' );
	}
}

/**
 * Returns posts as the REST API has them, for the JavaScript of plugins.
 *
 * @param WP_Post[] $posts     The posts.
 * @param string    $post_type The post type.
 * @return array[] The posts that the user can edit, by ID.
 */
function wp_admin_app_get_post_records( $posts, $post_type ) {
	$records = array();
	// The API returns 100 posts at most.
	foreach ( array_chunk( $posts, 100 ) as $chunk ) {
		$request = new WP_REST_Request( 'GET', rest_get_route_for_post_type_items( $post_type ) );
		$request->set_query_params(
			array(
				'context'  => 'edit',
				'include'  => wp_list_pluck( $chunk, 'ID' ),
				'status'   => array_values( array_unique( wp_list_pluck( $chunk, 'post_status' ) ) ),
				'per_page' => 100,
			)
		);
		$response = rest_do_request( $request );
		if ( ! $response->is_error() ) {
			$records += array_column( $response->get_data(), null, 'id' );
		}
	}
	return $records;
}

/**
 * Runs the main query of the posts list for a view, and returns its posts.
 *
 * It is the query of the classic list, with the filters and the order of the view.
 * They are in the query before the first plugin sees it.
 *
 * @global WP_Query $wp_query WordPress Query object.
 *
 * @param string $post_type    The post type.
 * @param array  $view         The view: its `filters`, `sort`, `perPage`, `showLevels` and `fields`.
 * @param bool   $is_relevance Whether the best matches of the search come first.
 * @return array The `items`, `totalItems` and `totalPages`.
 */
function wp_admin_app_get_posts( $post_type, $view, $is_relevance ) {
	global $wp_query, $post_type_object;

	// The classic screen has it for the hooks of plugins.
	$post_type_object = get_post_type_object( $post_type );

	$table    = wp_admin_app_get_posts_list_table();
	$per_page = max( 1, min( 999, (int) $view['perPage'] ) );
	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && $table->get_pagenum() > 1 ) {
		// A server function can have removed the posts of this page. WordPress would redirect
		// then, which loads the page. This shows the last one, and the browser follows.
		wp_admin_app_query_post_ids( $post_type, $view, 1 );
		$last_page         = max( 1, (int) ceil( $wp_query->found_posts / $per_page ) );
		$_GET['paged']     = min( $table->get_pagenum(), $last_page );
		$_REQUEST['paged'] = $_GET['paged'];
	}
	// The order of a tree needs all pages, which is too much for a site with many.
	$is_tree = ! empty( $view['showLevels'] ) && is_post_type_hierarchical( $post_type ) && array_sum( (array) wp_count_posts( $post_type ) ) <= 5000;

	$set_per_page = static function () use ( $per_page ) {
		return $per_page;
	};
	$set_query    = static function ( $vars ) use ( $post_type, $view, $is_relevance, $is_tree, $per_page ) {
		$vars = wp_admin_app_get_view_query( $post_type, $view, $is_relevance ) + $vars;
		if ( $is_tree || 'id=>parent' === ( $vars['fields'] ?? '' ) ) {
			// WordPress asks for a tree whenever the URL has no order, also when the view has none.
			$vars['fields']                 = $is_tree ? 'id=>parent' : '';
			$vars['posts_per_page']         = $is_tree ? -1 : $per_page;
			$vars['posts_per_archive_page'] = $vars['posts_per_page'];
		}
		return $vars;
	};
	add_filter( "edit_{$post_type}_per_page", $set_per_page, PHP_INT_MIN );
	add_filter( 'request', $set_query, PHP_INT_MIN );
	$has_site_pages = wp_admin_app_has_site_pages( $post_type, $view );
	if ( $has_site_pages ) {
		add_filter( 'posts_orderby', 'wp_admin_app_order_site_pages', PHP_INT_MAX, 2 );
	}
	// The screen has its headers. This runs after they are sent.
	add_filter( 'wp_headers', '__return_empty_array', PHP_INT_MAX );
	$table->prepare_items();
	remove_filter( 'wp_headers', '__return_empty_array', PHP_INT_MAX );
	remove_filter( "edit_{$post_type}_per_page", $set_per_page, PHP_INT_MIN );
	remove_filter( 'request', $set_query, PHP_INT_MIN );
	remove_filter( 'posts_orderby', 'wp_admin_app_order_site_pages', PHP_INT_MAX );

	$levels = array();
	if ( $is_tree ) {
		if ( $has_site_pages ) {
			// They come first, also when they are below another page.
			$site_pages = wp_admin_app_get_site_pages();
			foreach ( $wp_query->posts as $post ) {
				$post->post_parent = in_array( (int) $post->ID, $site_pages, true ) ? 0 : $post->post_parent;
			}
		}
		$levels = array_slice( wp_admin_app_get_post_levels( $wp_query->posts ), ( $table->get_pagenum() - 1 ) * $table->get_pagination_arg( 'per_page' ), $table->get_pagination_arg( 'per_page' ), true );
		_prime_post_caches( array_keys( $levels ) );
		$wp_query->posts      = array_map( 'get_post', array_keys( $levels ) );
		$wp_query->post_count = count( $wp_query->posts );
	}

	$rows = wp_admin_app_get_post_rows( $wp_query->posts, $table, $view, $levels );
	if ( $has_site_pages && 1 === $table->get_pagenum() && ! wp_admin_app_get_site_pages()['homepage'] ) {
		array_unshift( $rows, wp_admin_app_get_latest_posts_row() );
	}

	return array(
		'items'      => $rows,
		'totalItems' => (int) $table->get_pagination_arg( 'total_items' ),
		'totalPages' => (int) $table->get_pagination_arg( 'total_pages' ),
		'termNames'  => (object) wp_admin_app_get_filter_term_names( $post_type, $view ),
	);
}

/**
 * Returns the names of the terms that a view filters by. A filter that searches the terms does not know them.
 *
 * @param string $post_type The post type.
 * @param array  $view      The view.
 * @return string[] The names, by the ID of the term.
 */
function wp_admin_app_get_filter_term_names( $post_type, $view ) {
	$ids = array();
	foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
		foreach ( wp_list_filter( $view['filters'] ?? array(), array( 'field' => $taxonomy->rest_base ? $taxonomy->rest_base : $taxonomy->name ) ) as $filter ) {
			$ids = array_merge( $ids, wp_parse_id_list( $filter['value'] ?? array() ) );
		}
	}
	if ( ! $ids ) {
		return array();
	}
	$names = get_terms(
		array(
			'include'    => $ids,
			'hide_empty' => false,
			'fields'     => 'id=>name',
		)
	);
	return array_map( static fn( $name ) => html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ), $names );
}

/**
 * Runs the main query of the posts list for a view, from the first page, only for the IDs.
 *
 * It is the query of the list, so plugins change both in the same way.
 *
 * @global WP_Query $wp_query WordPress Query object. It has the number of all posts that match.
 *
 * @param string $post_type The post type.
 * @param array  $view      The view.
 * @param int    $limit     How many posts.
 * @return int[] The IDs.
 */
function wp_admin_app_query_post_ids( $post_type, $view, $limit ) {
	global $wp_query;

	$set_query = static function ( $vars ) use ( $post_type, $view, $limit ) {
		return array(
			'fields'                 => 'ids',
			'paged'                  => 1,
			'posts_per_page'         => $limit,
			'posts_per_archive_page' => $limit,
		) + wp_admin_app_get_view_query( $post_type, $view, false ) + $vars;
	};
	add_filter( 'request', $set_query, PHP_INT_MIN );
	add_filter( 'wp_headers', '__return_empty_array', PHP_INT_MAX );
	wp_edit_posts_query();
	remove_filter( 'wp_headers', '__return_empty_array', PHP_INT_MAX );
	remove_filter( 'request', $set_query, PHP_INT_MIN );
	return array_map( 'intval', $wp_query->posts );
}

/**
 * Returns all posts that match what the list shows, on all pages, for the actions for several posts.
 *
 * @global WP_Post_Type $post_type_object The post type, for the hooks of plugins.
 *
 * @param string $post_type The post type.
 * @return array[]|WP_Error Groups of posts that are the same: their `ids`, `status`, `sitePage`, and the
 *                          `actions` that the user can take on them.
 */
function wp_admin_app_get_all_posts( $post_type ) {
	global $post_type_object;

	$post_type_object = get_post_type_object( $post_type );
	if ( ! current_user_can( $post_type_object->cap->edit_others_posts ) ) {
		// They have the list that is made from the classic table.
		return new WP_Error( 'not_allowed', __( 'Sorry, you are not allowed to do that.' ), array( 'status' => 403 ) );
	}
	$screen = wp_admin_app_get_post_list_screen( $post_type );
	$view   = wp_admin_app_resolve_view( $screen['layers'], (array) $screen['search'] );

	$site_pages = 'page' === $post_type ? wp_admin_app_get_site_pages() : array();
	$groups     = array();
	foreach ( array_chunk( wp_admin_app_query_post_ids( $post_type, $view, 5000 ), 500 ) as $ids ) {
		_prime_post_caches( $ids, false );
		foreach ( $ids as $id ) {
			$post      = get_post( $id );
			$actions   = array_values( array_intersect( array( 'quick-edit', 'move-to-trash', 'restore', 'permanently-delete' ), wp_admin_app_get_available_post_actions( $post ) ) );
			$site_page = array_search( $id, $site_pages, true );
			$key       = implode( ' ', array( $post->post_status, $site_page, ...$actions ) );

			$groups[ $key ]        ??= array(
				'status'   => $post->post_status,
				'actions'  => $actions,
				'sitePage' => $site_page ? $site_page : null,
				'ids'      => array(),
			);
			$groups[ $key ]['ids'][] = $id;
		}
	}
	return array_values( $groups );
}

/**
 * Returns the query variables for the filters and the order of a view.
 *
 * @param string $post_type    The post type.
 * @param array  $view         The view.
 * @param bool   $is_relevance Whether the best matches of the search come first.
 * @return array The query variables.
 */
function wp_admin_app_get_view_query( $post_type, $view, $is_relevance ) {
	$vars = array();
	$meta = wp_admin_app_get_filterable_meta( $post_type );

	$orderby = $view['sort']['field'] ?? 'date';
	$order   = 'asc' === ( $view['sort']['direction'] ?? '' ) ? 'ASC' : 'DESC';
	if ( $is_relevance ) {
		$vars['orderby'] = 'relevance';
	} elseif ( in_array( $orderby, array( 'author', 'date', 'title', 'parent' ), true ) ) {
		// Without a second column, posts with the same date can be on two pages.
		$vars['orderby'] = array(
			$orderby => $order,
			'ID'     => $order,
		);
	} elseif ( isset( $meta[ $orderby ] ) ) {
		$vars['wp_admin_app_meta_sort'] = $meta[ $orderby ] + array( 'order' => $order );
	} else {
		// The column of a plugin, which changes the query itself.
		$vars['orderby'] = wp_admin_app_get_posts_list_table()->get_orderby( $orderby ) ?? 'date';
		$vars['order']   = $order;
	}

	$taxonomies = array();
	foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
		$taxonomies[ $taxonomy->rest_base ? $taxonomy->rest_base : $taxonomy->name ] = $taxonomy->name;
	}

	foreach ( $view['filters'] ?? array() as $filter ) {
		$field    = $filter['field'] ?? '';
		$operator = $filter['operator'] ?? 'is';
		$values   = array_filter( (array) ( $filter['value'] ?? array() ), 'is_scalar' );
		$is_not   = in_array( $operator, array( 'isNot', 'isNone' ), true );
		if ( ! $values ) {
			continue;
		}

		if ( 'status' === $field ) {
			$vars['post_status'] = count( $values ) > 1 ? $values : reset( $values );
			$vars['perm']        = 'readable';
		} elseif ( 'author' === $field ) {
			$vars[ $is_not ? 'author__not_in' : 'author__in' ] = array_map( 'absint', $values );
		} elseif ( 'comment_status' === $field ) {
			$vars['comment_status'] = (string) reset( $values );
		} elseif ( 'date' === $field || 'last_edited_date' === $field ) {
			$condition = wp_admin_app_get_date_condition( $filter, 'date' === $field ? 'post_date' : 'post_modified' );
			if ( $condition ) {
				$vars['date_query'][] = $condition;
			}
		} elseif ( isset( $meta[ $field ] ) ) {
			$vars['wp_admin_app_meta_filters'][] = $meta[ $field ] + array(
				'operator' => $operator,
				'value'    => reset( $values ),
			);
		} elseif ( isset( $taxonomies[ $field ] ) ) {
			$vars['tax_query'][] = array(
				'taxonomy'         => $taxonomies[ $field ],
				'terms'            => array_map( 'absint', $values ),
				'operator'         => $is_not ? 'NOT IN' : ( 'isAll' === $operator ? 'AND' : 'IN' ),
				'include_children' => false,
			);
		}
	}
	return $vars;
}

/**
 * Returns the rows of posts.
 *
 * It has what the cells in the view need, what the user can do with each post, and
 * what plugins add.
 *
 * @param WP_Post[]                     $posts  The posts.
 * @param WP_Admin_App_Posts_List_Table $table  The list table.
 * @param array                         $view   The view.
 * @param int[]                         $levels The depth of each post in the tree, by ID.
 * @return array[] The rows.
 */
function wp_admin_app_get_post_rows( $posts, $table, $view, $levels ) {
	global $wpdb;

	$ids       = wp_list_pluck( $posts, 'ID' );
	$shown     = $view['fields'] ?? array();
	$has_image = ! empty( $view['showMedia'] ) || 'grid' === $view['type'];
	update_post_author_caches( $posts );
	if ( $has_image ) {
		update_post_thumbnail_cache();
	}

	$revisions = array();
	if ( $posts && post_type_supports( $table->screen->post_type, 'revisions' ) ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Only numbers.
		$results = $wpdb->get_results( "SELECT post_parent, COUNT(*) AS count, MAX(ID) AS last FROM $wpdb->posts WHERE post_type = 'revision' AND post_parent IN (" . implode( ',', array_map( 'absint', $ids ) ) . ') GROUP BY post_parent' );
		foreach ( $results as $result ) {
			$revisions[ $result->post_parent ] = array(
				'count' => (int) $result->count,
				'id'    => (int) $result->last,
			);
		}
	}

	$plugin_rows = $table->get_rows( $ids, $shown );
	$modules     = wp_admin_app_get_plugin_modules( $table->screen->post_type );
	$records     = array();
	foreach ( wp_get_registered_entity_fields( 'postType', $table->screen->post_type ) as $field ) {
		if ( in_array( $field['id'], $shown, true ) && 'core' !== $field['origin']['registeredBy'] ) {
			$modules['fields'][ $field['id'] ] ??= array();
		}
	}
	if ( $modules['actions'] || array_intersect_key( $modules['fields'], array_flip( $shown ) ) ) {
		$records = wp_admin_app_get_post_records( $posts, $table->screen->post_type );
	}
	$texts = wp_admin_app_get_meta_texts( $ids, $table->screen->post_type, $shown );
	$rows  = array();
	foreach ( $posts as $post ) {
		$status  = get_post_status_object( $post->post_status );
		$author  = get_userdata( $post->post_author );
		$removed = $plugin_rows[ $post->ID ]['removedActions'] ?? array();
		$row     = array(
			'id'          => $post->ID,
			'title'       => html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' ),
			// Another layout has room for it before the image is there.
			'hasImage'    => has_post_thumbnail( $post ),
			'level'       => $levels[ $post->ID ] ?? 0,
			'status'      => $post->post_status,
			'statusLabel' => $status ? $status->label : $post->post_status,
			'states'      => wp_admin_app_get_post_states( $post ),
			'actions'     => array_values( array_diff( wp_admin_app_get_available_post_actions( $post, $revisions[ $post->ID ]['count'] ?? 0 ), $removed ) ),
			'link'        => get_permalink( $post ),
			'revisions'   => $revisions[ $post->ID ] ?? null,
			'order'       => $post->menu_order,
			'cells'       => $plugin_rows[ $post->ID ]['cells'] ?? array(),
			'rowActions'  => $plugin_rows[ $post->ID ]['actions'] ?? array(),
			'record'      => $records[ $post->ID ] ?? null,
		) + wp_admin_app_get_site_page_props( $post );

		foreach ( $shown as $field ) {
			$row['values'][ $field ] = match ( $field ) {
				'author'         => $author ? array(
					'name'   => $author->display_name,
					'avatar' => get_option( 'show_avatars' ) ? get_avatar_url( $author->ID, array( 'size' => 48 ) ) : null,
				) : null,
				'date'           => wp_admin_app_get_post_date( $post ),
				'slug'           => $post->post_name,
				'parent'         => $post->post_parent ? get_the_title( $post->post_parent ) : null,
				'template'       => array_search( get_page_template_slug( $post ), get_page_templates( $post ), true ),
				'comment_status' => $post->comment_status,
				'excerpt'        => $post->post_excerpt,
				default          => $texts[ $field ][ $post->ID ] ?? null,
			};
		}
		if ( $has_image && $row['hasImage'] ) {
			$row['image'] = wp_get_attachment_image_url( get_post_thumbnail_id( $post ), 'grid' === $view['type'] ? 'medium_large' : 'thumbnail' );
		}
		foreach ( get_object_taxonomies( $post, 'objects' ) as $taxonomy ) {
			$id = $taxonomy->rest_base ? $taxonomy->rest_base : $taxonomy->name;
			if ( in_array( $id, $shown, true ) ) {
				$terms                = get_the_terms( $post, $taxonomy->name );
				$row['values'][ $id ] = html_entity_decode( implode( wp_get_list_item_separator(), is_array( $terms ) ? wp_list_pluck( $terms, 'name' ) : array() ), ENT_QUOTES, 'UTF-8' );
			}
		}
		$rows[] = $row;
	}
	return $rows;
}

/**
 * Returns the meta of posts as text, for the cells of its fields.
 *
 * @param int[]    $ids       The IDs of the posts.
 * @param string   $post_type The post type.
 * @param string[] $shown     The IDs of the fields that the view shows.
 * @return array[] The texts by the ID of the field and the ID of the post.
 */
function wp_admin_app_get_meta_texts( $ids, $post_type, $shown ) {
	$keys    = array();
	$private = array();
	foreach ( get_registered_meta_keys( 'post', $post_type ) + get_registered_meta_keys( 'post' ) as $key => $args ) {
		$id          = 'meta.' . ( $args['show_in_rest']['name'] ?? $key );
		$keys[ $id ] = $key;
		// Only people who can edit it may see it, as in the REST API.
		$private[ $id ] = ! $args['show_in_rest'];
	}

	$texts = array();
	foreach ( wp_get_registered_entity_fields( 'postType', $post_type ) as $field ) {
		$id = $field['id'];
		if ( ! isset( $keys[ $id ] ) || ! in_array( $id, $shown, true ) ) {
			continue;
		}
		$values = array();
		foreach ( $ids as $post_id ) {
			if ( ! $private[ $id ] || current_user_can( 'edit_post_meta', $post_id, $keys[ $id ] ) ) {
				$values[ $post_id ] = get_post_meta( $post_id, $keys[ $id ], true );
			}
		}
		// The names of what has only its ID in the value.
		$edit = $field['Edit'] ?? array();
		$edit = is_array( $edit ) ? $edit : array( 'control' => $edit );
		if ( in_array( $edit['control'] ?? '', array( 'image', 'gallery', 'file', 'relation' ), true ) ) {
			$labels = wp_list_pluck( wp_admin_app_get_control_items( $edit, $values ), 'label' );
		} else {
			$labels = array_column( $field['elements'] ?? array(), 'label', 'value' );
		}
		$type = $field['type'] ?? 'text';
		foreach ( $values as $post_id => $value ) {
			if ( is_array( $value ) && is_array( $value[0] ?? null ) ) {
				/* translators: %s: Number of items. */
				$texts[ $id ][ $post_id ] = sprintf( _n( '%s item', '%s items', count( $value ) ), number_format_i18n( count( $value ) ) );
				continue;
			}
			$parts = array();
			foreach ( is_array( $value ) ? $value : array( $value ) as $part ) {
				if ( ! is_scalar( $part ) || ( '' === $part && 'boolean' !== $type ) ) {
					continue;
				}
				$parts[] = match ( true ) {
					'boolean' === $type       => $part ? __( 'Yes' ) : __( 'No' ),
					isset( $labels[ $part ] ) => $labels[ $part ],
					'date' === $type          => mysql2date( __( 'M j, Y' ), $part ),
					'datetime' === $type      => mysql2date( __( 'M j, Y g:i a' ), $part ),
					default                   => wp_strip_all_tags( (string) $part ),
				};
			}
			$texts[ $id ][ $post_id ] = html_entity_decode( implode( wp_get_list_item_separator(), array_filter( $parts, 'strlen' ) ), ENT_QUOTES, 'UTF-8' );
		}
	}
	return $texts;
}

/**
 * Returns the states of a post that its status does not tell, such as "Sticky" or
 * "Homepage", and those of plugins.
 *
 * @param WP_Post $post The post.
 * @return string[] The states.
 */
function wp_admin_app_get_post_states( $post ) {
	$states = array_diff_key( get_post_states( $post ), array_flip( array( 'private', 'draft', 'pending', 'scheduled', $post->post_status ) ) );
	if ( isset( $states['page_on_front'] ) ) {
		$states['page_on_front'] = __( 'Homepage' );
	}
	if ( isset( $states['page_for_posts'] ) ) {
		$states['page_for_posts'] = __( 'Posts page' );
	}
	return array_values( array_filter( array_map( 'wp_strip_all_tags', $states ) ) );
}

/**
 * Returns the date of a post, worded after its status.
 *
 * @param WP_Post $post The post.
 * @return array The date, and the text around it, with `%s` for the date.
 */
function wp_admin_app_get_post_date( $post ) {
	$is_modified = 'pending' === $post->post_status && $post->post_modified > $post->post_date;
	return array(
		'time' => mysql2date( trim( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ), $is_modified ? $post->post_modified : $post->post_date ),
		'text' => match ( $post->post_status ) {
			/* translators: %s: Date. */
			'draft', 'private', 'pending' => __( 'Modified: %s' ),
			/* translators: %s: Date. */
			'future'                      => __( 'Scheduled: %s' ),
			/* translators: %s: Date. */
			'publish'                     => __( 'Published: %s' ),
			default                       => '%s',
		},
	);
}

/**
 * Returns the actions of core that the current user can take on a post.
 *
 * This is what the list shows. wp_admin_app_run_post_action() checks it again.
 *
 * @param WP_Post $post      The post.
 * @param int     $revisions The number of revisions.
 * @return string[] The IDs of the actions.
 */
function wp_admin_app_get_available_post_actions( $post, $revisions = 0 ) {
	$can_edit   = current_user_can( 'edit_post', $post->ID );
	$can_delete = current_user_can( 'delete_post', $post->ID );
	if ( 'trash' === $post->post_status ) {
		return $can_delete ? array( 'restore', 'permanently-delete' ) : array();
	}

	$actions = array();
	if ( $can_edit ) {
		$actions = array( 'edit', 'quick-edit', 'rename-post' );
		if ( post_type_supports( $post->post_type, 'page-attributes' ) ) {
			$actions[] = 'order-pages';
		}
		if ( $revisions > 1 ) {
			$actions[] = 'view-post-revisions';
		}
	}
	if ( is_post_type_viewable( $post->post_type ) ) {
		$actions[] = 'view-post';
	}
	if ( $can_delete ) {
		$actions[] = EMPTY_TRASH_DAYS ? 'move-to-trash' : 'permanently-delete';
	}
	if ( 'page' === $post->post_type && current_user_can( 'manage_options' ) ) {
		if ( in_array( $post->ID, wp_admin_app_get_site_pages(), true ) ) {
			$actions[] = 'homepage-settings';
		} elseif ( 'publish' === $post->post_status ) {
			$actions[] = 'set-as-homepage';
			$actions[] = 'set-as-posts-page';
		}
	}
	return $actions;
}

/**
 * Registers the functions of the posts list. See `gutenberg/routes/admin-post-list/functions.ts`.
 */
function wp_admin_app_register_post_functions() {
	$functions = array(
		'run-action'           => 'wp_admin_app_run_post_action',
		'save-view'            => 'wp_admin_app_save_post_list_view',
		'get-field-elements'   => 'wp_admin_app_get_field_elements',
		'get-quick-edit'       => 'wp_admin_app_get_quick_edit',
		'save-quick-edit'      => 'wp_admin_app_save_quick_edit',
		'get-all'              => 'wp_admin_app_get_all_posts',
		// For one of several steps. The answer does not need the new list, because the last one has it.
		'step-run-action'      => 'wp_admin_app_run_post_action',
		'step-save-quick-edit' => 'wp_admin_app_save_quick_edit',
	);
	foreach ( $functions as $name => $callback ) {
		wp_register_admin_app_function(
			"posts/$name",
			array(
				'callback'            => $callback,
				// Those that change posts also check each of them.
				'permission_callback' => static function ( $post_type ) {
					$type = is_string( $post_type ) ? get_post_type_object( $post_type ) : null;
					return $type && current_user_can( $type->cap->edit_posts );
				},
				'is_readonly'         => str_starts_with( $name, 'get-' ) || str_starts_with( $name, 'step-' ),
			)
		);
	}
}

/**
 * Runs an action of core on posts.
 *
 * @param string $post_type The post type.
 * @param string $action    The ID of the action.
 * @param int[]  $ids       The IDs of the posts.
 * @param mixed  $value     The new title, the new order, or `undo` to restore posts as they were before the trash.
 * @return array The number of posts that were `done`, and the messages in `errors`.
 */
function wp_admin_app_run_post_action( $post_type, $action, $ids, $value = null ) {
	$done   = 0;
	$errors = array();
	foreach ( wp_parse_id_list( $ids ) as $id ) {
		$post = get_post( $id );
		if ( ! $post || $post->post_type !== $post_type || ! in_array( $action, wp_admin_app_get_available_post_actions( $post ), true ) ) {
			$errors[] = __( 'Sorry, you are not allowed to do that.' );
			continue;
		}
		$user = wp_check_post_lock( $id );
		if ( $user ) {
			/* translators: 1: Title of a post. 2: Name of a user. */
			$errors[] = sprintf( __( '%2$s is editing “%1$s”.' ), get_the_title( $id ), get_userdata( $user )->display_name );
			continue;
		}

		$result = match ( $action ) {
			'move-to-trash'      => wp_trash_post( $id ),
			'restore'            => wp_admin_app_restore_post( $id, 'undo' === $value ),
			'permanently-delete' => wp_delete_post( $id, true ),
			'rename-post'        => wp_update_post(
				wp_slash(
					array(
						'ID'         => $id,
						'post_title' => (string) $value,
					)
				),
				true
			),
			'order-pages'        => wp_update_post(
				array(
					'ID'         => $id,
					'menu_order' => (int) $value,
				),
				true
			),
			'set-as-homepage'    => wp_admin_app_set_site_page( 'page_on_front', $id ),
			'set-as-posts-page'  => wp_admin_app_set_site_page( 'page_for_posts', $id ),
			default              => false,
		};
		if ( $result && ! is_wp_error( $result ) ) {
			++$done;
		} else {
			$errors[] = is_wp_error( $result ) ? $result->get_error_message() : __( 'An error occurred. Please try again.' );
		}
	}
	return array(
		'done'   => $done,
		'errors' => array_values( array_unique( $errors ) ),
	);
}

/**
 * Takes a post out of the trash.
 *
 * @param int  $id      The ID of the post.
 * @param bool $is_undo Whether it gets the status that it had before. WordPress makes it a draft otherwise.
 * @return WP_Post|false|null The post, or something empty when it did not work.
 */
function wp_admin_app_restore_post( $id, $is_undo ) {
	if ( $is_undo ) {
		add_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10, 3 );
	}
	$result = wp_untrash_post( $id );
	remove_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10 );
	return $result;
}

/**
 * Sets the homepage or the posts page.
 *
 * @param string $option The option.
 * @param int    $id     The ID of the page.
 * @return bool Always true.
 */
function wp_admin_app_set_site_page( $option, $id ) {
	update_option( 'show_on_front', 'page' );
	update_option( $option, $id );
	return true;
}

/**
 * Saves how the current user changed the view of the posts list.
 *
 * @param string     $post_type The post type.
 * @param array|null $changes   The parts of the view that are different from the
 *                              default, or null for none.
 */
function wp_admin_app_save_post_list_view( $post_type, $changes ) {
	$key         = $GLOBALS['wpdb']->get_blog_prefix() . 'persisted_preferences';
	$preferences = get_user_meta( get_current_user_id(), $key, true );
	$preferences = is_array( $preferences ) ? $preferences : array();
	$name        = wp_admin_app_get_view_preference_name( $post_type );
	if ( is_array( $changes ) && $changes ) {
		$preferences['core/views'][ $name ] = array_intersect_key(
			$changes,
			array_flip( array( 'type', 'filters', 'perPage', 'sort', 'fields', 'tableFields', 'layout', 'showLevels', 'showMedia', 'showTitle', 'showDescription', 'titleField', 'mediaField', 'descriptionField', 'groupBy' ) )
		);
	} else {
		unset( $preferences['core/views'][ $name ] );
	}
	// The editor keeps a copy in the browser, and uses the one that is newer.
	$preferences['_modified'] = gmdate( 'Y-m-d\TH:i:s.v\Z' );
	update_user_meta( get_current_user_id(), $key, wp_slash( $preferences ) );
}

/**
 * Returns the values that the list can filter a field by.
 *
 * @param string $post_type The post type.
 * @param string $field     The ID of the field.
 * @return array[] The `value` and `label` of each.
 */
function wp_admin_app_get_field_elements( $post_type, $field ) {
	if ( 'author' === $field ) {
		return wp_admin_app_get_authors( $post_type );
	}
	foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
		if ( $taxonomy->show_admin_column && ( $taxonomy->rest_base ? $taxonomy->rest_base : $taxonomy->name ) === $field ) {
			return wp_admin_app_get_terms( $taxonomy->name );
		}
	}
	return array();
}

/**
 * Returns the users who can be the author of a post.
 *
 * @param string $post_type The post type.
 * @param int    $number    Optional. How many at most. Default -1, for all.
 * @return array[] The `value` and `label` of each.
 */
function wp_admin_app_get_authors( $post_type, $number = -1 ) {
	$users = get_users(
		array(
			'capability' => array( get_post_type_object( $post_type )->cap->edit_posts ),
			'fields'     => array( 'ID', 'display_name' ),
			'orderby'    => 'display_name',
			'number'     => $number,
		)
	);
	return array_map(
		static function ( $user ) {
			return array(
				'value' => (int) $user->ID,
				'label' => $user->display_name,
			);
		},
		$users
	);
}

/**
 * Returns the terms of a taxonomy.
 *
 * @param string $taxonomy The taxonomy.
 * @return array[] The `value` and `label` of each.
 */
function wp_admin_app_get_terms( $taxonomy ) {
	$terms = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
		)
	);
	return array_map(
		static function ( $term ) {
			return array(
				'value' => $term->term_id,
				'label' => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
			);
		},
		is_array( $terms ) ? $terms : array()
	);
}
