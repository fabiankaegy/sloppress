<?php
/**
 * A navigation menu that the screen "Navigation" edits.
 *
 * There are two kinds: menus of blocks, which are `wp_navigation` posts, and classic menus, which are
 * terms with a `nav_menu_item` post for each item. The screen and its preview only know this class.
 *
 * @package WordPress
 */
abstract class WP_Editable_Menu {

	/**
	 * The ID of the post or the term, or 0 for a menu that nobody saved.
	 *
	 * @var int
	 */
	public readonly int $id;

	/**
	 * Sets the ID.
	 *
	 * @param int $id Optional. The ID. Default 0 for a new menu.
	 */
	final public function __construct( $id = 0 ) {
		$this->id = (int) $id;
	}

	/**
	 * Returns the menu that has a key.
	 *
	 * @param string $key The key. See get_key().
	 * @return WP_Editable_Menu|null The menu, or null when it does not exist.
	 */
	public static function find( $key ) {
		if ( preg_match( '/^classic-(\d+)$/', $key, $matches ) ) {
			return is_nav_menu( (int) $matches[1] ) ? new WP_Classic_Menu( $matches[1] ) : null;
		}
		$post = ctype_digit( $key ) ? get_post( (int) $key ) : null;
		return $post && 'wp_navigation' === $post->post_type && 'publish' === $post->post_status ? new WP_Block_Menu( $post->ID ) : null;
	}

	/**
	 * Returns a menu that nobody saved, of the kind that the theme shows.
	 *
	 * @return WP_Editable_Menu The menu.
	 */
	public static function create() {
		return wp_is_block_theme() ? new WP_Block_Menu() : new WP_Classic_Menu();
	}

	/**
	 * Returns the main menu of the site. On a site without a menu, nobody saved it yet.
	 *
	 * @return WP_Editable_Menu The menu.
	 */
	public static function get_main() {
		if ( wp_is_block_theme() ) {
			return new WP_Block_Menu( wp_get_site_menu_id() );
		}
		// The first location of a theme is for the main menu.
		$locations = array_filter( array_intersect_key( get_nav_menu_locations(), get_registered_nav_menus() ), 'is_nav_menu' );
		$menus     = wp_get_nav_menus();
		return new WP_Classic_Menu( $locations ? reset( $locations ) : ( $menus[0]->term_id ?? 0 ) );
	}

	/**
	 * Returns all menus, with those first that the theme shows.
	 *
	 * @return WP_Editable_Menu[] The menus.
	 */
	public static function get_all() {
		$blocks  = array_map(
			static fn( $id ) => new WP_Block_Menu( $id ),
			get_posts(
				array(
					'post_type'      => 'wp_navigation',
					'post_status'    => 'publish',
					'posts_per_page' => 100,
					'orderby'        => 'title',
					'order'          => 'ASC',
					'fields'         => 'ids',
				)
			)
		);
		$classic = array_map( static fn( $menu ) => new WP_Classic_Menu( $menu->term_id ), wp_get_nav_menus() );
		return wp_is_block_theme() ? array_merge( $blocks, $classic ) : array_merge( $classic, $blocks );
	}

	/**
	 * Returns what identifies the menu, also in URLs.
	 *
	 * @return string The key, or an empty string for a menu that nobody saved.
	 */
	abstract public function get_key();

	/**
	 * Returns the name.
	 *
	 * @return string The name, as text.
	 */
	abstract public function get_name();

	/**
	 * Returns the items.
	 *
	 * @return array[] The items. See wp_get_menu_items().
	 */
	abstract public function get_items();

	/**
	 * Returns something that is different after each change, to find out whether someone else changed the menu.
	 *
	 * @return string The version.
	 */
	public function get_version() {
		return md5( serialize( array( $this->get_name(), $this->get_items() ) ) );
	}

	/**
	 * Whether the menu gets each new page at the top level.
	 *
	 * @return bool Whether it does.
	 */
	abstract public function has_new_pages();

	/**
	 * Saves the menu.
	 *
	 * @param array $data {
	 *     The menu.
	 *
	 *     @type string   $name        The name.
	 *     @type array[]  $items       The items. See wp_get_menu_items().
	 *     @type bool     $hasNewPages Whether it gets each new page at the top level.
	 *     @type string[] $locations   The names of the locations that show it. See get_locations().
	 * }
	 * @return WP_Editable_Menu|WP_Error The menu, or what went wrong.
	 */
	abstract public function save( $data );

	/**
	 * Deletes the menu.
	 *
	 * @return bool Whether that worked.
	 */
	abstract public function delete();

	/**
	 * Returns the places that can show any menu of this kind.
	 *
	 * @return array[] {
	 *     The places.
	 *
	 *     @type string $name  The name, as in `register_nav_menus()`.
	 *     @type string $label The label.
	 *     @type string $menu  The key of the menu that is there now, or an empty string.
	 * }
	 */
	abstract public function get_locations();
}
