<?php
/**
 * A classic navigation menu, which is a term with a `nav_menu_item` post for each item.
 *
 * It saves in the same way as `nav-menus.php`, so the hooks of plugins get what they get there.
 *
 * @package WordPress
 */
final class WP_Classic_Menu extends WP_Editable_Menu {

	/**
	 * Returns what identifies the menu, also in URLs.
	 *
	 * @return string The key, or an empty string for a menu that nobody saved.
	 */
	public function get_key() {
		return $this->id ? "classic-$this->id" : '';
	}

	/**
	 * Returns the name.
	 *
	 * @return string The name, as text.
	 */
	public function get_name() {
		return $this->id ? html_entity_decode( wp_get_nav_menu_object( $this->id )->name, ENT_QUOTES ) : '';
	}

	/**
	 * Returns the items.
	 *
	 * An item has the attributes of a link in a menu of blocks, and `itemId` for the ID of its post. It has
	 * no label when it has the title of what it links to.
	 *
	 * @return array[] The items. See wp_get_menu_items().
	 */
	public function get_items() {
		$posts     = $this->id ? wp_get_nav_menu_items( $this->id, array( 'post_status' => 'any' ) ) : array();
		$by_parent = array();
		$ids       = array_flip( wp_list_pluck( $posts, 'ID' ) );
		foreach ( $posts as $post ) {
			$parent = (int) $post->menu_item_parent;

			$by_parent[ isset( $ids[ $parent ] ) ? $parent : 0 ][] = $post;
		}
		return self::convert_posts( $by_parent, 0 );
	}

	/**
	 * Converts the posts of one level to items.
	 *
	 * @param array $by_parent The posts, by the ID of their parent.
	 * @param int   $parent_id The parent.
	 * @return array[] The items.
	 */
	private static function convert_posts( $by_parent, $parent_id ) {
		$items = array();
		foreach ( $by_parent[ $parent_id ] ?? array() as $post ) {
			$is_custom = 'custom' === $post->type;
			$items[]   = array(
				'uid'      => "item-$post->ID",
				'name'     => 'core/navigation-link',
				'attrs'    => array_filter(
					array(
						'label'         => $post->post_title,
						'type'          => $is_custom ? '' : $post->object,
						'id'            => $is_custom ? 0 : (int) $post->object_id,
						'url'           => (string) $post->url,
						'kind'          => str_replace( '_', '-', $post->type ),
						'opensInNewTab' => '_blank' === $post->target,
						'title'         => $post->post_excerpt,
						'description'   => trim( $post->post_content ),
						'className'     => trim( implode( ' ', (array) $post->classes ) ),
						'rel'           => $post->xfn,
						'itemId'        => $post->ID,
					)
				),
				'content'  => '',
				'children' => self::convert_posts( $by_parent, $post->ID ),
			);
		}
		return $items;
	}

	/**
	 * Whether the menu gets each new page at the top level.
	 *
	 * @return bool Whether it does.
	 */
	public function has_new_pages() {
		$options = get_option( 'nav_menu_options' );
		return $this->id && in_array( $this->id, array_map( 'intval', (array) ( $options['auto_add'] ?? array() ) ), true );
	}

	/**
	 * Saves the menu.
	 *
	 * @param array $data The menu. See WP_Editable_Menu::save().
	 * @return WP_Classic_Menu|WP_Error The menu, or what went wrong.
	 */
	public function save( $data ) {
		$id = wp_update_nav_menu_object( $this->id, array( 'menu-name' => wp_slash( esc_html( $data['name'] ) ) ) );
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$old = array();
		foreach ( self::flatten( $this->get_items() ) as $item ) {
			$old[ $item['attrs']['itemId'] ] = $item;
		}
		$post    = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The screen checked its own.
		$request = $_REQUEST;
		self::set_form( $id, $data, $old );
		try {
			$result = $this->save_items( $id, $data['items'], $old );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			foreach ( array_keys( $old ) as $item_id ) {
				wp_delete_post( $item_id, true );
			}
			self::save_options( $id, $data );

			/** This action is documented in wp-includes/nav-menu.php */
			do_action( 'wp_update_nav_menu', $id );
		} finally {
			$_POST    = $post;
			$_REQUEST = $request;
		}
		return new self( $id );
	}

	/**
	 * Saves whether a menu gets new pages, and where the theme shows it.
	 *
	 * @param int   $id   The menu.
	 * @param array $data The menu. See WP_Editable_Menu::save().
	 */
	private static function save_options( $id, $data ) {
		$options             = (array) get_option( 'nav_menu_options', array() );
		$options['auto_add'] = array_values( array_diff( array_map( 'intval', (array) ( $options['auto_add'] ?? array() ) ), array( $id ) ) );
		if ( $data['hasNewPages'] ) {
			$options['auto_add'][] = $id;
		}
		update_option( 'nav_menu_options', $options, false );

		$locations = get_nav_menu_locations();
		foreach ( array_keys( get_registered_nav_menus() ) as $name ) {
			if ( in_array( $name, $data['locations'], true ) ) {
				$locations[ $name ] = $id;
			} elseif ( ( $locations[ $name ] ?? 0 ) === $id ) {
				$locations[ $name ] = 0;
			}
		}
		set_theme_mod( 'nav_menu_locations', $locations );
	}

	/**
	 * Saves the items of one level that changed, and the levels below them.
	 *
	 * @param int      $menu_id   The menu.
	 * @param array[]  $items     The items.
	 * @param array[]  $old       The items before, by their ID. What is not in the menu anymore stays. By reference.
	 * @param int      $parent_id Optional. The item that they are below. Default 0.
	 * @param int|null $position  Optional. The number of items before them. By reference.
	 * @return true|WP_Error True, or what went wrong.
	 */
	private function save_items( $menu_id, $items, &$old, $parent_id = 0, &$position = 0 ) {
		foreach ( $items as $item ) {
			$attrs   = (array) ( $item['attrs'] ?? array() );
			$item_id = (int) ( $attrs['itemId'] ?? 0 );
			$before  = $old[ $item_id ] ?? null;
			// The same item twice is a copy.
			$item_id = $before ? $item_id : 0;
			unset( $old[ $item_id ] );
			++$position;

			$post = $item_id ? get_post( $item_id ) : null;
			if ( ! $post
				|| $before['attrs'] != $attrs // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- The order does not matter.
				|| $position !== $post->menu_order
				|| (int) get_post_meta( $item_id, '_menu_item_menu_item_parent', true ) !== $parent_id
				|| isset( $item['fields'] )
			) {
				$item_id = wp_update_nav_menu_item( $menu_id, $item_id, wp_slash( self::get_item_data( $attrs, $position, $parent_id ) ) );
				if ( is_wp_error( $item_id ) ) {
					return $item_id;
				}
			}
			$result = $this->save_items( $menu_id, (array) ( $item['children'] ?? array() ), $old, $item_id, $position );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		return true;
	}

	/**
	 * Returns an item for `wp_update_nav_menu_item()`.
	 *
	 * @param array $attrs     The attributes of the item.
	 * @param int   $position  The number of the item.
	 * @param int   $parent_id The ID of the item that it is below.
	 * @return array The data.
	 */
	private static function get_item_data( $attrs, $position, $parent_id ) {
		$get    = static fn( $name ) => is_scalar( $attrs[ $name ] ?? '' ) ? (string) ( $attrs[ $name ] ?? '' ) : '';
		$type   = str_replace( '-', '_', $get( 'kind' ) );
		$object = $get( 'type' );
		if ( ! in_array( $type, array( 'post_type', 'taxonomy', 'post_type_archive' ), true ) ) {
			$type = 'custom';
		}
		return array(
			'menu-item-type'        => $type,
			// The Navigation block has this name for it.
			'menu-item-object'      => 'taxonomy' === $type && 'tag' === $object ? 'post_tag' : $object,
			'menu-item-object-id'   => (int) $get( 'id' ),
			'menu-item-title'       => $get( 'label' ),
			'menu-item-url'         => $get( 'url' ),
			'menu-item-description' => $get( 'description' ),
			'menu-item-attr-title'  => $get( 'title' ),
			'menu-item-target'      => $get( 'opensInNewTab' ) ? '_blank' : '',
			'menu-item-classes'     => $get( 'className' ),
			'menu-item-xfn'         => $get( 'rel' ),
			'menu-item-position'    => $position,
			'menu-item-parent-id'   => $parent_id,
			'menu-item-status'      => 'publish',
		);
	}

	/**
	 * Puts everything in `$_POST` that the form of the classic screen sends when it saves a menu: the menu, its items,
	 * and the fields that plugins add to these.
	 *
	 * Plugins delete their data when it is not in there, also when someone only moves an item.
	 *
	 * @param int     $menu_id The menu.
	 * @param array   $data    The menu. See WP_Editable_Menu::save().
	 * @param array[] $old     The items before, by their ID.
	 */
	private static function set_form( $menu_id, $data, $old ) {
		$form = array(
			'action'                => 'update',
			'menu'                  => (string) $menu_id,
			'menu-name'             => $data['name'],
			'update-nav-menu-nonce' => wp_create_nonce( 'update-nav_menu' ),
			'closedpostboxesnonce'  => wp_create_nonce( 'closedpostboxes' ),
			'meta-box-order-nonce'  => wp_create_nonce( 'meta-box-order' ),
			'menu-locations'        => array_fill_keys( $data['locations'], (string) $menu_id ),
		);
		if ( $data['hasNewPages'] ) {
			$form['auto-add-pages'] = '1';
		}

		$has_fields = has_action( 'wp_nav_menu_item_custom_fields' );
		$position   = 0;
		$add_items  = static function ( $items, $parent_id ) use ( &$add_items, &$form, &$position, $has_fields, $menu_id, $old ) {
			foreach ( $items as $item ) {
				$attrs   = (array) ( $item['attrs'] ?? array() );
				$item_id = (int) ( $attrs['itemId'] ?? 0 );
				++$position;
				// A new item has no ID yet, and the same item twice is a copy.
				$is_known = isset( $old[ $item_id ] ) && ! isset( $form['menu-item-db-id'][ $item_id ] );
				if ( $is_known ) {
					$form['menu-item-db-id'][ $item_id ] = (string) $item_id;
					foreach ( self::get_item_data( $attrs, $position, $parent_id ) as $name => $value ) {
						// The form has no field for this one.
						if ( 'menu-item-status' !== $name ) {
							$form[ $name ][ $item_id ] = (string) $value;
						}
					}
					if ( $has_fields ) {
						$fields = array();
						wp_parse_str( (string) ( $item['fields'] ?? self::get_form_values( self::get_custom_fields( $item_id, $menu_id ) ) ), $fields );
						$form = array_replace_recursive( $form, $fields );
					}
				}
				$add_items( (array) ( $item['children'] ?? array() ), $is_known ? $item_id : 0 );
			}
		};
		$add_items( $data['items'], 0 );

		/**
		 * Filters what a classic menu sends when it saves, for plugins that check more than the fields of the items,
		 * such as a nonce that they print elsewhere on the classic screen.
		 *
		 * @param array $form    The fields, by their name in the form.
		 * @param int   $menu_id The menu.
		 */
		$form  = (array) apply_filters( 'classic_menu_form_data', $form, $menu_id );
		$_POST = wp_slash( $form );
		// Some plugins read this one.
		$_REQUEST = $_POST + $_REQUEST;
	}

	/**
	 * Returns what plugins add to the settings of an item on the classic screen.
	 *
	 * @param int $item_id The item.
	 * @param int $menu_id Optional. The menu. Default the one of the item.
	 * @return string The HTML.
	 */
	public static function get_custom_fields( $item_id, $menu_id = 0 ) {
		$post = get_post( $item_id );
		if ( ! $post || 'nav_menu_item' !== $post->post_type ) {
			return '';
		}
		$depth  = 0;
		$parent = $item_id;
		while ( $depth < 20 ) {
			$parent = (int) get_post_meta( $parent, '_menu_item_menu_item_parent', true );
			if ( ! $parent ) {
				break;
			}
			++$depth;
		}
		$menu_id = $menu_id ? $menu_id : ( wp_get_object_terms( $item_id, 'nav_menu', array( 'fields' => 'ids' ) )[0] ?? 0 );
		/** This filter is documented in wp-admin/includes/nav-menu.php */
		apply_filters( 'wp_edit_nav_menu_walker', 'Walker_Nav_Menu_Edit', $menu_id );
		ob_start();
		/** This action is documented in wp-admin/includes/class-walker-nav-menu-edit.php */
		do_action( 'wp_nav_menu_item_custom_fields', (string) $item_id, wp_setup_nav_menu_item( $post ), $depth, null, 0 );
		return trim( ob_get_clean() );
	}

	/**
	 * Returns what a form would send.
	 *
	 * @param string $html The HTML of the controls.
	 * @return string The values as a query string.
	 */
	private static function get_form_values( $html ) {
		$values    = array();
		$select    = null;
		$processor = WP_HTML_Processor::create_fragment( $html );
		while ( $processor->next_tag() ) {
			$tag  = $processor->get_tag();
			$name = $processor->get_attribute( 'name' );
			if ( 'OPTION' === $tag ) {
				if ( $select && null !== $processor->get_attribute( 'selected' ) ) {
					$value    = $processor->get_attribute( 'value' );
					$values[] = array( $select, is_string( $value ) ? $value : '' );
				}
				continue;
			}
			$select = 'SELECT' === $tag ? $name : null;
			if ( ! is_string( $name ) || null !== $processor->get_attribute( 'disabled' ) ) {
				continue;
			}
			if ( 'TEXTAREA' === $tag ) {
				$values[] = array( $name, $processor->get_modifiable_text() );
			} elseif ( 'INPUT' === $tag ) {
				$type  = strtolower( (string) $processor->get_attribute( 'type' ) );
				$value = $processor->get_attribute( 'value' );
				if ( in_array( $type, array( 'checkbox', 'radio' ), true ) ) {
					if ( null === $processor->get_attribute( 'checked' ) ) {
						continue;
					}
					$value ??= 'on';
				} elseif ( in_array( $type, array( 'submit', 'button', 'reset', 'image', 'file' ), true ) ) {
					continue;
				}
				$values[] = array( $name, is_string( $value ) ? $value : '' );
			}
		}
		return implode( '&', array_map( static fn( $pair ) => rawurlencode( $pair[0] ) . '=' . rawurlencode( $pair[1] ), $values ) );
	}

	/**
	 * Returns all items of a tree.
	 *
	 * @param array[] $items The tree.
	 * @return array[] The items.
	 */
	private static function flatten( $items ) {
		$all = array();
		foreach ( $items as $item ) {
			array_push( $all, $item, ...self::flatten( (array) ( $item['children'] ?? array() ) ) );
		}
		return $all;
	}

	/**
	 * Deletes the menu.
	 *
	 * @return bool Whether that worked.
	 */
	public function delete() {
		return true === wp_delete_nav_menu( $this->id );
	}

	/**
	 * Returns the places that can show any menu of this kind.
	 *
	 * @return array[] The places. See WP_Editable_Menu::get_locations().
	 */
	public function get_locations() {
		$menus     = get_nav_menu_locations();
		$locations = array();
		foreach ( get_registered_nav_menus() as $name => $label ) {
			$id          = (int) ( $menus[ $name ] ?? 0 );
			$locations[] = array(
				'name'  => $name,
				'label' => $label,
				'menu'  => $id && is_nav_menu( $id ) ? "classic-$id" : '',
			);
		}
		return $locations;
	}
}
