<?php
/**
 * A navigation menu of blocks, which is a `wp_navigation` post.
 *
 * @package WordPress
 */
final class WP_Block_Menu extends WP_Editable_Menu {

	/**
	 * The meta of a menu that gets new pages.
	 *
	 * @var string
	 */
	const NEW_PAGES_META = '_wp_menu_has_new_pages';

	/**
	 * The location that stands for all Navigation blocks that do not name a menu.
	 *
	 * @var string
	 */
	const DEFAULT_LOCATION = 'default';

	/**
	 * Returns what identifies the menu, also in URLs.
	 *
	 * @return string The key, or an empty string for a menu that nobody saved.
	 */
	public function get_key() {
		return $this->id ? (string) $this->id : '';
	}

	/**
	 * Returns the name.
	 *
	 * @return string The name, as text.
	 */
	public function get_name() {
		return $this->id ? html_entity_decode( get_post( $this->id )->post_title, ENT_QUOTES ) : '';
	}

	/**
	 * Returns the items. A Navigation block on a site without a menu lists all pages.
	 *
	 * @return array[] The items. See wp_get_menu_items().
	 */
	public function get_items() {
		return wp_get_menu_items( parse_blocks( $this->id ? get_post( $this->id )->post_content : '<!-- wp:page-list /-->' ) );
	}

	/**
	 * Whether the menu gets each new page at the top level.
	 *
	 * @return bool Whether it does.
	 */
	public function has_new_pages() {
		return $this->id && get_post_meta( $this->id, self::NEW_PAGES_META, true );
	}

	/**
	 * Saves the menu.
	 *
	 * @param array $data The menu. See WP_Editable_Menu::save().
	 * @return WP_Block_Menu|WP_Error The menu, or what went wrong.
	 */
	public function save( $data ) {
		$post = array(
			'post_type'    => 'wp_navigation',
			'post_status'  => 'publish',
			'post_title'   => $data['name'],
			'post_content' => serialize_blocks( wp_get_menu_item_blocks( $data['items'] ) ),
		);
		$keep = $this->get_filter_for_unchanged_items( $data['items'] );
		// Without this, a new menu would show in all blocks that do not name one.
		$default = wp_get_default_navigation_id();
		if ( $keep ) {
			add_filter( 'content_save_pre', $keep );
		}
		try {
			$id = $this->id
				? wp_update_post( wp_slash( array( 'ID' => $this->id ) + $post ), true )
				: wp_insert_post( wp_slash( $post ), true );
		} finally {
			if ( $keep ) {
				remove_filter( 'content_save_pre', $keep );
			}
		}
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( ! $default || in_array( self::DEFAULT_LOCATION, $data['locations'], true ) ) {
			$default = $id;
		}
		update_option( 'site_menu', $default );
		if ( $data['hasNewPages'] ) {
			update_post_meta( $id, self::NEW_PAGES_META, 1 );
		} else {
			delete_post_meta( $id, self::NEW_PAGES_META );
		}
		return new self( $id );
	}

	/**
	 * Returns a filter that brings back the items that nobody has changed, after WordPress has filtered all of them.
	 *
	 * The screen saves the whole menu. For someone without `unfiltered_html`, moving one link would remove the HTML
	 * that somebody else has put into another item. The filter of WordPress always runs, and everything that is not
	 * in this menu already, exactly as it is, stays filtered. When a plugin changes the content too, its result counts.
	 *
	 * @param array[] $items The new items.
	 * @return Closure|null The filter for `content_save_pre`. Null when there is nothing to bring back.
	 */
	private function get_filter_for_unchanged_items( $items ) {
		// Nobody has seen the HTML of a menu that is not published, so it is filtered like a new one.
		if ( ! has_filter( 'content_save_pre', 'wp_filter_post_kses' ) || ! $this->id || 'publish' !== get_post_status( $this->id ) ) {
			return null;
		}
		$get_key = static fn( $item ) => serialize( array( $item['attrs'] ?? array(), $item['content'] ?? '' ) );
		$old     = array();
		$add     = static function ( $items ) use ( &$add, &$old, $get_key ) {
			foreach ( $items as $item ) {
				$old[ $get_key( $item ) ] = true;
				$add( $item['children'] );
			}
		};
		$add( $this->get_items() );

		$filter_changed = static function ( $items ) use ( &$filter_changed, $old, $get_key ) {
			foreach ( $items as &$item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				if ( ! isset( $old[ $get_key( $item ) ] ) ) {
					$item['attrs']   = filter_block_kses_value( (array) ( $item['attrs'] ?? array() ), 'post' );
					$item['content'] = wp_unslash( wp_filter_post_kses( wp_slash( (string) ( $item['content'] ?? '' ) ) ) );
				}
				if ( is_array( $item['children'] ?? null ) ) {
					$item['children'] = $filter_changed( $item['children'] );
				}
			}
			return $items;
		};
		$filtered       = wp_filter_post_kses( wp_slash( serialize_blocks( wp_get_menu_item_blocks( $items ) ) ) );
		$new            = wp_slash( serialize_blocks( wp_get_menu_item_blocks( $filter_changed( $items ) ) ) );
		return static fn( $content ) => $content === $filtered ? $new : $content;
	}

	/**
	 * Moves the menu to the trash.
	 *
	 * @return bool Whether that worked.
	 */
	public function delete() {
		return (bool) wp_trash_post( $this->id );
	}

	/**
	 * Returns the places that can show any menu of this kind.
	 *
	 * @return array[] The places. See WP_Editable_Menu::get_locations().
	 */
	public function get_locations() {
		$default = wp_get_default_navigation_id();
		$used    = array_column( wp_get_navigation_block_locations()[0] ?? array(), 'label' );
		return $used ? array(
			array(
				'name'  => self::DEFAULT_LOCATION,
				'label' => implode( ', ', $used ),
				'menu'  => $default ? (string) $default : '',
			),
		) : array();
	}
}
