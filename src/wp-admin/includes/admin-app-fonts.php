<?php
/**
 * Admin app: the fonts of the site.
 *
 * The screen takes the place of the one in `font-library.php`. The first tab has the fonts of the theme
 * and the installed ones, with the styles of each that the site uses. The others have the collections to
 * install from. A collection can have thousands of fonts, so PHP searches it and only sends one page.
 * Changes go through the REST API, which has the checks and the hooks for them. See
 * `gutenberg/routes/admin-screen/fonts/`.
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Shows the screen in place of the classic one.
 */
function wp_admin_app_add_fonts_page() {
	if ( ! wp_get_admin_app_screens() ) {
		return;
	}
	$hook = wp_register_admin_app_page(
		'fonts',
		array(
			'parent'     => 'themes.php',
			'file'       => 'font-library.php',
			'title'      => _x( 'Fonts', 'Font Library admin page title' ),
			'capability' => 'edit_theme_options',
			'data'       => 'wp_admin_app_get_fonts_screen',
			'script'     => 'wp-admin-app-fonts',
		)
	);
	if ( $hook ) {
		// The scripts of the classic one.
		remove_action( 'admin_enqueue_scripts', 'wp_font_library_wp_admin_enqueue_scripts' );
	}
}
add_action( 'admin_menu', 'wp_admin_app_add_fonts_page' );

/**
 * Returns what the screen shows.
 *
 * @return array The data. See `FontsData` in `gutenberg/routes/admin-screen/fonts/types.ts`.
 */
function wp_admin_app_get_fonts_screen() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reads.
	$args = array_filter( wp_unslash( array_intersect_key( $_GET, array_flip( array( 'collection', 'font', 's', 'category', 'paged', 'per_page' ) ) ) ), 'is_string' );
	// phpcs:enable
	$can_install = current_user_can( get_post_type_object( 'wp_font_family' )->cap->create_posts );
	$collections = $can_install ? WP_Font_Library::get_instance()->get_font_collections() : array();
	$collection  = $collections[ $args['collection'] ?? '' ] ?? null;

	$tabs = array();
	foreach ( $collections as $slug => $each ) {
		$tabs[] = array(
			'slug'  => $slug,
			// The name of the only one says nothing.
			'label' => 1 === count( $collections ) && 'google-fonts' === $slug ? __( 'Install fonts' ) : wp_admin_app_get_font_collection_name( $each ),
		);
	}

	$fonts = wp_admin_app_get_fonts();
	return array(
		'url'         => 'font-library.php',
		'canInstall'  => $can_install,
		'collections' => $tabs,
		'font'        => $args['font'] ?? null,
		'fonts'       => array_map( static fn( $font ) => array_diff_key( $font, array( 'definition' => true ) ), $fonts ),
		// Those of a collection have pictures.
		'css'         => $collection ? '' : wp_admin_app_get_font_faces_css( $fonts ),
		'collection'  => $collection ? wp_admin_app_get_font_collection( $collection, $args ) : null,
	);
}

/**
 * Returns the fonts of the theme and those that people installed.
 *
 * @access private
 *
 * @return array[] {
 *     The fonts by their name, first those of the theme.
 *
 *     @type string   $id         The source and the slug.
 *     @type string   $source     Where it is from: 'theme' or 'custom'.
 *     @type string   $slug       The slug.
 *     @type string   $name       The name.
 *     @type string   $fontFamily The value for CSS.
 *     @type int|null $postId     The ID of the post of an installed font.
 *     @type bool     $canDelete  Whether the user can delete it.
 *     @type array[]  $faces      The styles. See wp_admin_app_get_font_styles().
 *     @type string[] $active     The keys of the styles that the site uses.
 *     @type array    $definition The font, as in a `theme.json`.
 * }
 */
function wp_admin_app_get_fonts() {
	$families = array(
		'theme'  => WP_Theme_JSON_Resolver::get_theme_data()->get_raw_data()['settings']['typography']['fontFamilies']['theme'] ?? array(),
		'custom' => wp_admin_app_get_installed_fonts(),
	);
	$active   = wp_admin_app_get_active_fonts();

	$fonts = array();
	foreach ( $families as $source => $definitions ) {
		$used = array_column( $active[ $source ] ?? array(), null, 'slug' );
		$list = array();
		foreach ( $definitions as $definition ) {
			$slug    = $definition['slug'];
			$post_id = $definition['id'] ?? null;
			unset( $definition['id'] );
			$list[] = array(
				'id'         => "$source/$slug",
				'source'     => $source,
				'slug'       => $slug,
				'name'       => $definition['name'] ?? $definition['fontFamily'] ?? $slug,
				'fontFamily' => $definition['fontFamily'] ?? '',
				'postId'     => $post_id,
				'canDelete'  => $post_id && current_user_can( 'delete_post', $post_id ),
				'faces'      => wp_admin_app_get_font_styles( $definition ),
				'active'     => isset( $used[ $slug ] ) ? array_column( wp_admin_app_get_font_styles( $used[ $slug ] ), 'key' ) : array(),
				'definition' => $definition,
			);
		}
		usort( $list, static fn( $a, $b ) => strnatcasecmp( $a['name'], $b['name'] ) );
		$fonts = array( ...$fonts, ...$list );
	}
	return $fonts;
}

/**
 * Returns the fonts that the site uses, as in a `theme.json`.
 *
 * @access private
 *
 * @return array[] The fonts, by their source.
 */
function wp_admin_app_get_active_fonts() {
	return WP_Theme_JSON_Resolver::get_merged_data( 'custom' )->get_raw_data()['settings']['typography']['fontFamilies'] ?? array();
}

/**
 * Returns the fonts that people installed.
 *
 * @access private
 *
 * @return array[] The fonts, as in a `theme.json`, with the `id` of their post.
 */
function wp_admin_app_get_installed_fonts() {
	$posts = get_posts(
		array(
			'post_type'              => 'wp_font_family',
			'numberposts'            => -1,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);
	$faces = array();
	foreach ( $posts ? get_posts(
		array(
			'post_type'              => 'wp_font_face',
			'post_parent__in'        => array_column( $posts, 'ID' ),
			'numberposts'            => -1,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	) : array() as $post ) {
		$face = json_decode( $post->post_content, true );
		if ( is_array( $face ) ) {
			$faces[ $post->post_parent ][] = $face;
		}
	}
	return array_map(
		static function ( $post ) use ( $faces ) {
			$settings = json_decode( $post->post_content, true );
			return array_filter(
				array(
					'id'         => $post->ID,
					'name'       => $post->post_title,
					'slug'       => $post->post_name,
					'fontFamily' => $settings['fontFamily'] ?? '',
					'preview'    => $settings['preview'] ?? '',
					'fontFace'   => $faces[ $post->ID ] ?? array(),
				)
			);
		},
		$posts
	);
}

/**
 * Returns the styles of a font, such as "bold" and "bold italic".
 *
 * Several files can be for the same style, such as one for each script. They are one style here. A font
 * of the system has no files, and one style.
 *
 * @access private
 *
 * @param array $definition The font, as in a `theme.json`.
 * @return array[] {
 *     The styles, first the upright ones, by their weight.
 *
 *     @type string          $key     The key. See wp_admin_app_get_font_face_key().
 *     @type string          $style   The value for CSS.
 *     @type string          $weight  The value for CSS, which is a range for a variable font.
 *     @type string|string[] $src     The files.
 *     @type string          $preview The URL of a picture, or an empty string.
 * }
 */
function wp_admin_app_get_font_styles( $definition ) {
	$styles = array();
	foreach ( empty( $definition['fontFace'] ) ? array( array() ) : $definition['fontFace'] as $face ) {
		$styles[ wp_admin_app_get_font_face_key( $face ) ] ??= array(
			'key'     => wp_admin_app_get_font_face_key( $face ),
			'style'   => $face['fontStyle'] ?? 'normal',
			'weight'  => (string) ( $face['fontWeight'] ?? '400' ),
			'src'     => $face['src'] ?? '',
			'preview' => $face['preview'] ?? '',
		);
	}
	usort(
		$styles,
		static fn( $a, $b ) => array( 'normal' !== $a['style'], $a['style'], (int) strtr( $a['weight'], array( 'normal' => 400, 'bold' => 700 ) ) ) // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			<=> array( 'normal' !== $b['style'], $b['style'], (int) strtr( $b['weight'], array( 'normal' => 400, 'bold' => 700 ) ) ) // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	);
	return $styles;
}

/**
 * Returns what a style goes by in its font.
 *
 * @access private
 *
 * @param array $face The style, as in a `theme.json`.
 * @return string The key, such as "normal 400".
 */
function wp_admin_app_get_font_face_key( $face ) {
	return ( $face['fontStyle'] ?? 'normal' ) . ' ' . ( $face['fontWeight'] ?? '400' );
}

/**
 * Returns the CSS that loads fonts. The browser only gets the files that the page shows.
 *
 * @access private
 *
 * @param array[] $fonts The fonts. See wp_admin_app_get_fonts().
 * @return string The CSS.
 */
function wp_admin_app_get_font_faces_css( $fonts ) {
	$families = array();
	foreach ( $fonts as $font ) {
		$faces = array();
		foreach ( $font['definition']['fontFace'] ?? array() as $face ) {
			$converted = array( 'font-family' => trim( explode( ',', $font['fontFamily'] )[0], " \"'" ) );
			foreach ( $face as $name => $value ) {
				if ( ! in_array( $name, array( 'fontFamily', 'preview' ), true ) ) {
					$converted[ _wp_to_kebab_case( $name ) ] = $value;
				}
			}
			$converted['src'] = array_map(
				static fn( $src ) => str_starts_with( $src, 'file:./' ) ? get_theme_file_uri( substr( $src, strlen( 'file:./' ) ) ) : $src,
				(array) ( $face['src'] ?? array() )
			);
			// The name shows at once, in another font until the file is there.
			$converted['font-display'] = 'swap';
			$faces[]                   = $converted;
		}
		if ( $faces ) {
			$families[] = $faces;
		}
	}
	if ( ! $families ) {
		return '';
	}
	ob_start();
	wp_print_font_faces( $families );
	return trim( wp_strip_all_tags( preg_replace( '~^\s*<style[^>]*>|</style>\s*$~', '', ob_get_clean() ) ) );
}

/**
 * Returns the name of a collection, without loading its fonts.
 *
 * @access private
 *
 * @param WP_Font_Collection $collection The collection.
 * @return string The name.
 */
function wp_admin_app_get_font_collection_name( $collection ) {
	// Only the REST API has it, and that loads the fonts.
	$data = ( new ReflectionProperty( $collection, 'data' ) )->getValue( $collection );
	// It is an error when the fonts could not be loaded before.
	return is_array( $data ) ? $data['name'] : $collection->slug;
}

/**
 * Returns a page of a collection.
 *
 * @access private
 *
 * @param WP_Font_Collection $collection The collection.
 * @param string[]           $args       The query arguments of the URL.
 * @return array {
 *     The page.
 *
 *     @type string      $slug        The slug of the collection.
 *     @type string      $name        The name.
 *     @type string      $description The description.
 *     @type bool        $isAllowed   Whether the user allowed the connection to its server.
 *     @type string|null $error       Why there are no fonts.
 *     @type array[]     $categories  The categories, with a `name` and a `slug`.
 *     @type array[]     $fonts       The fonts, like those of wp_admin_app_get_fonts().
 *     @type int         $total       The number of fonts that match.
 *     @type array       $view        The `search`, the `category`, the `page` and the number of fonts `perPage`.
 * }
 */
function wp_admin_app_get_font_collection( $collection, $args ) {
	$view = array(
		'search'   => trim( $args['s'] ?? '' ),
		'category' => $args['category'] ?? '',
		'page'     => max( 1, (int) ( $args['paged'] ?? 1 ) ),
		'perPage'  => min( 100, max( 10, (int) ( $args['per_page'] ?? 20 ) ) ),
	);
	$page = array(
		'slug'        => $collection->slug,
		'name'        => wp_admin_app_get_font_collection_name( $collection ),
		'description' => '',
		'isAllowed'   => 'google-fonts' !== $collection->slug || in_array( $collection->slug, wp_admin_app_get_allowed_font_collections(), true ),
		'error'       => null,
		'categories'  => array(),
		'fonts'       => array(),
		'total'       => 0,
		'view'        => $view,
	);
	if ( ! $page['isAllowed'] ) {
		return $page;
	}
	$data = $collection->get_data();
	if ( is_wp_error( $data ) ) {
		$page['error'] = $data->get_error_message();
		return $page;
	}

	$fonts = array_filter(
		$data['font_families'],
		static fn( $font ) => ( '' === $view['category'] || in_array( $view['category'], $font['categories'] ?? array(), true ) )
			&& ( '' === $view['search'] || false !== mb_stripos( $font['font_family_settings']['name'], $view['search'] ) )
	);

	$page['description'] = $data['description'];
	$page['categories']  = $data['categories'];
	$page['total']       = count( $fonts );
	$page['fonts']       = array_map(
		static function ( $font ) use ( $collection ) {
			$settings = $font['font_family_settings'];
			return array(
				'id'         => "$collection->slug/{$settings['slug']}",
				'source'     => $collection->slug,
				'slug'       => $settings['slug'],
				'name'       => $settings['name'],
				'fontFamily' => $settings['fontFamily'],
				'preview'    => $settings['preview'] ?? '',
				'postId'     => null,
				'canDelete'  => false,
				'faces'      => wp_admin_app_get_font_styles( $settings ),
				'active'     => array(),
			);
		},
		array_slice( $fonts, ( $view['page'] - 1 ) * $view['perPage'], $view['perPage'] )
	);
	return $page;
}

/**
 * Returns the collections that the user allowed a connection to.
 *
 * @access private
 *
 * @return string[] Their slugs.
 */
function wp_admin_app_get_allowed_font_collections() {
	$allowed = get_user_meta( get_current_user_id(), 'allowed_font_collections', true );
	return is_array( $allowed ) ? $allowed : array();
}

/**
 * Allows a connection to the server of a collection, or takes that back.
 *
 * @param string $slug       The slug of the collection.
 * @param bool   $is_allowed Whether it is allowed.
 */
function wp_admin_app_allow_font_collection( $slug, $is_allowed ) {
	$allowed = array_diff( wp_admin_app_get_allowed_font_collections(), array( $slug ) );
	if ( $is_allowed && WP_Font_Library::get_instance()->get_font_collection( $slug ) ) {
		$allowed[] = $slug;
	}
	update_user_meta( get_current_user_id(), 'allowed_font_collections', array_values( $allowed ) );
}

/**
 * Sets which styles of fonts the site uses.
 *
 * @param array[] $changes The fonts that change, by their ID, with the keys of the styles to use.
 * @return WP_Error|null An error when that did not work.
 */
function wp_admin_app_save_fonts( $changes ) {
	$active  = wp_admin_app_get_active_fonts();
	$sources = array();
	foreach ( wp_admin_app_get_fonts() as $font ) {
		if ( ! isset( $changes[ $font['id'] ] ) || ! is_array( $changes[ $font['id'] ] ) ) {
			continue;
		}
		$definition = $font['definition'];
		$keys       = $changes[ $font['id'] ];
		if ( ! empty( $definition['fontFace'] ) ) {
			$definition['fontFace'] = array_values( array_filter( $definition['fontFace'], static fn( $face ) => in_array( wp_admin_app_get_font_face_key( $face ), $keys, true ) ) );
		}
		$source             = $font['source'];
		$sources[ $source ] = true;
		$list               = $active[ $source ] ?? array();
		$index              = array_search( $font['slug'], array_column( $list, 'slug' ), true );
		$is_used            = $keys && ( ! isset( $definition['fontFace'] ) || $definition['fontFace'] );
		if ( false === $index ) {
			$index = count( $list );
		}
		// It keeps its place, because that is its order in the list of the editor.
		array_splice( $list, $index, 1, $is_used ? array( $definition ) : array() );
		$active[ $source ] = $list;
	}
	return $sources ? wp_admin_app_save_active_fonts( array_intersect_key( $active, $sources ) ) : null;
}

/**
 * Deletes an installed font with its files.
 *
 * @param string $id    The ID of the font.
 * @return WP_Error|null An error when that did not work.
 */
function wp_admin_app_delete_font( $id ) {
	$font = array_column( wp_admin_app_get_fonts(), null, 'id' )[ $id ] ?? null;
	if ( ! $font || ! $font['postId'] ) {
		return null;
	}
	$request = new WP_REST_Request( 'DELETE', "/wp/v2/font-families/{$font['postId']}" );
	$request->set_param( 'force', true );
	$response = rest_do_request( $request );
	if ( $response->is_error() ) {
		return $response->as_error();
	}
	$custom = wp_admin_app_get_active_fonts()['custom'] ?? array();
	return wp_admin_app_save_active_fonts( array( 'custom' => array_values( array_filter( $custom, static fn( $active ) => $active['slug'] !== $font['slug'] ) ) ) );
}

/**
 * Saves the fonts that the site uses in its global styles.
 *
 * @access private
 *
 * @param array[] $sources The fonts of one or two sources, as in a `theme.json`.
 * @return WP_Error|null An error when that did not work.
 */
function wp_admin_app_save_active_fonts( $sources ) {
	$post_id  = WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
	$config   = json_decode( get_post( $post_id )->post_content ?? '', true );
	$settings = $config['settings'] ?? array();
	foreach ( $sources as $source => $fonts ) {
		$settings['typography']['fontFamilies'][ $source ] = $fonts;
	}
	// Without changes, the site follows the theme, also after an update of it.
	$theme = WP_Theme_JSON_Resolver::get_theme_data()->get_raw_data()['settings']['typography']['fontFamilies']['theme'] ?? array();
	if ( ( $settings['typography']['fontFamilies']['theme'] ?? null ) === $theme ) {
		unset( $settings['typography']['fontFamilies']['theme'] );
	}
	$request = new WP_REST_Request( 'POST', "/wp/v2/global-styles/$post_id" );
	$request->set_param( 'settings', $settings );
	$response = rest_do_request( $request );
	WP_Theme_JSON_Resolver::clean_cached_data();
	if ( $response->is_error() ) {
		return $response->as_error();
	}
	$removed = array_filter( WP_Unchanged_Global_Styles::get_removed( $post_id ), static fn( $path ) => str_starts_with( $path, 'settings.typography.fontFamilies.' ) );
	return $removed ? new WP_Error(
		'not_allowed',
		sprintf(
			/* translators: %s: Names of fonts. */
			__( 'WordPress does not accept these fonts from your role: %s.' ),
			implode( ', ', array_map( static fn( $path ) => substr( strrchr( $path, '.' ), 1 ), $removed ) )
		)
	) : null;
}

/**
 * Registers the functions that the screen calls. See `gutenberg/routes/admin-screen/fonts/functions.ts`.
 */
function wp_admin_app_register_font_functions() {
	wp_register_admin_app_function(
		'fonts/save',
		array(
			'callback'            => 'wp_admin_app_save_fonts',
			'permission_callback' => static fn() => current_user_can( 'edit_theme_options' ),
		)
	);
	wp_register_admin_app_function(
		'fonts/delete',
		array(
			'callback'            => 'wp_admin_app_delete_font',
			'permission_callback' => static fn() => current_user_can( 'edit_theme_options' ),
		)
	);
	wp_register_admin_app_function(
		'fonts/allow-collection',
		array(
			'callback'            => 'wp_admin_app_allow_font_collection',
			'permission_callback' => static fn() => current_user_can( 'edit_theme_options' ),
		)
	);
}
add_action( 'admin_init', 'wp_admin_app_register_font_functions' );
