<?php
/**
 * List Table API: WP_Admin_App_Posts_List_Table class
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Collects what plugins add to the posts list table, for the admin app.
 *
 * The app shows the columns, views and actions of core itself. This class runs the
 * hooks of the classic list table to find the ones that are not from core, and the
 * ones of core that a plugin removes.
 *
 * @see WP_Posts_List_Table
 */
class WP_Admin_App_Posts_List_Table extends WP_Posts_List_Table {

	/**
	 * The name of each row action and bulk action of core, with its ID in the app.
	 *
	 * @var string[]
	 */
	const CORE_ACTIONS = array(
		'edit'                 => null,
		'inline hide-if-no-js' => 'quick-edit',
		'view'                 => 'view-post',
		'trash'                => 'move-to-trash',
		'untrash'              => 'restore',
		'delete'               => 'permanently-delete',
	);

	/**
	 * The row actions of the last post, keyed by their name.
	 *
	 * @var string[]
	 */
	private $last_row_actions = array();

	/**
	 * The row actions of the last post, before the changes of plugins.
	 *
	 * @var string[]
	 */
	private $last_core_actions = array();

	/**
	 * The bulk actions, with the changes of plugins.
	 *
	 * @var array
	 */
	private $filtered_bulk_actions;

	/**
	 * The views of core, and the views with the changes of plugins.
	 *
	 * @var array[]
	 */
	private $filtered_views;

	/**
	 * Returns the columns that the app does not have.
	 *
	 * Comments are the only column of core among them, because the REST API does
	 * not have the number of comments of a post. The app hides that column until
	 * the user shows it.
	 *
	 * @return array[] The `id` and `label` of each column, and whether the list can be
	 *                 sorted by it, and hides it at first.
	 */
	public function get_extra_columns() {
		list( $columns, $hidden, $sortable ) = $this->get_column_info();

		$extra = array();
		foreach ( $columns as $id => $label ) {
			if ( in_array( $id, array( 'cb', 'title', 'author', 'categories', 'tags', 'date' ), true ) || str_starts_with( $id, 'taxonomy-' ) ) {
				continue;
			}
			$extra[] = array(
				'id'         => (string) $id,
				'label'      => trim( html_entity_decode( wp_strip_all_tags( $label ), ENT_QUOTES, 'UTF-8' ) ),
				'isHidden'   => 'comments' === $id || in_array( $id, $hidden, true ),
				'isSortable' => isset( $sortable[ $id ] ),
			);
		}
		return $extra;
	}

	/**
	 * Returns the `orderby` argument of a column, which plugins look for in the query.
	 *
	 * @param string $column The name of the column.
	 * @return string|null The argument, or null when the list can not be sorted by it.
	 */
	public function get_orderby( $column ) {
		return $this->get_column_info()[2][ $column ][0] ?? null;
	}

	/**
	 * Returns the columns of core that a plugin removes.
	 *
	 * @return string[] The IDs of their fields in the app.
	 */
	public function get_removed_columns() {
		$columns = array( 'date' => 'date' );
		if ( post_type_supports( $this->screen->post_type, 'author' ) ) {
			$columns['author'] = 'author';
		}
		$names = array(
			'category' => 'categories',
			'post_tag' => 'tags',
		);
		foreach ( get_object_taxonomies( $this->screen->post_type, 'objects' ) as $taxonomy ) {
			if ( $taxonomy->show_admin_column ) {
				$name             = $names[ $taxonomy->name ] ?? "taxonomy-$taxonomy->name";
				$columns[ $name ] = $taxonomy->rest_base ? $taxonomy->rest_base : $taxonomy->name;
			}
		}
		return array_values( array_diff_key( $columns, $this->get_column_info()[0] ) );
	}

	/**
	 * Returns the views of core, and the views with the changes of plugins.
	 *
	 * @return array[] Both lists of links, keyed by the name of the view.
	 */
	private function get_filtered_views() {
		if ( ! isset( $this->filtered_views ) ) {
			$this->filtered_views = array( array(), array() );
			if ( has_filter( "views_{$this->screen->id}" ) ) {
				$GLOBALS['avail_post_stati'] = get_available_post_statuses( $this->screen->post_type );

				$views = $this->get_views();
				/** This filter is documented in wp-admin/includes/class-wp-list-table.php */
				$this->filtered_views = array( $views, (array) apply_filters( "views_{$this->screen->id}", $views ) ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores
			}
		}
		return $this->filtered_views;
	}

	/**
	 * Returns the views that plugins add to the classic list.
	 *
	 * The app cannot know what a view shows, so its link opens the classic list,
	 * without changing the choice of the user.
	 *
	 * @return array[] The `label` and `url` of each view.
	 */
	public function get_extra_views() {
		list( $core, $filtered ) = $this->get_filtered_views();

		$views = array();
		foreach ( array_diff_key( $filtered, $core ) as $html ) {
			$link = new WP_HTML_Tag_Processor( $html );
			if ( $link->next_tag( 'A' ) && is_string( $link->get_attribute( 'href' ) ) ) {
				$url = $link->get_attribute( 'href' );
				// Some plugins have the number in an element of its own, and others in the text.
				$count = preg_match( '~<span class="count">\D*([\d.,\s]+)\D*</span>~u', $html, $match ) || preg_match( '~\(([\d.,\s]+)\)\s*(?:</a>)?\s*$~u', $html, $match )
					? (int) preg_replace( '/\D/', '', $match[1] )
					: null;
				if ( 0 === $count ) {
					// Like the views of core, it shows when there is something in it.
					continue;
				}
				$views[] = array(
					'label' => trim( html_entity_decode( wp_strip_all_tags( null === $count ? $html : str_replace( $match[0], '', $html ) ), ENT_QUOTES, 'UTF-8' ) ),
					'count' => $count,
					'url'   => preg_match( '/^[^?]*edit\.php(\?|$)/', $url ) || str_starts_with( $url, '?' )
						? add_query_arg( 'filter_action', '1', $url )
						: $url,
				);
			}
		}
		return $views;
	}

	/**
	 * Returns the views of core that a plugin removes from the classic list.
	 *
	 * @return string[] The slugs of the views in the app.
	 */
	public function get_removed_views() {
		list( $core, $filtered ) = $this->get_filtered_views();

		$slugs = array(
			'publish' => 'published',
			'draft'   => 'drafts',
		);
		return array_map(
			static function ( $name ) use ( $slugs ) {
				return $slugs[ $name ] ?? (string) $name;
			},
			array_keys( array_diff_key( $core, $filtered ) )
		);
	}

	/**
	 * Checks whether a plugin changes the row actions.
	 *
	 * @return bool Whether a plugin changes the row actions.
	 */
	public function has_row_actions() {
		return (bool) has_filter( is_post_type_hierarchical( $this->screen->post_type ) ? 'page_row_actions' : 'post_row_actions' );
	}

	/**
	 * Returns the bulk actions, with the changes of plugins.
	 *
	 * This also has the actions of the Trash, in every view.
	 *
	 * @return string[] The labels, keyed by the name of the action.
	 */
	private function get_filtered_bulk_actions() {
		if ( ! isset( $this->filtered_bulk_actions ) ) {
			$core = array(
				'edit'    => __( 'Edit' ),
				'trash'   => __( 'Move to Trash' ),
				'untrash' => __( 'Restore' ),
				'delete'  => __( 'Delete permanently' ),
			);
			/** This filter is documented in wp-admin/includes/class-wp-list-table.php */
			$actions = (array) apply_filters( "bulk_actions-{$this->screen->id}", $core ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores

			$this->filtered_bulk_actions = array();
			// Plugins can group their actions.
			array_walk_recursive(
				$actions,
				function ( $label, $id ) {
					$this->filtered_bulk_actions[ $id ] = $label;
				}
			);
		}
		return $this->filtered_bulk_actions;
	}

	/**
	 * Returns the bulk actions that are not from core.
	 *
	 * @return array[] The `id` and `label` of each action.
	 */
	public function get_extra_bulk_actions() {
		$extra = array();
		foreach ( array_diff_key( $this->get_filtered_bulk_actions(), self::CORE_ACTIONS ) as $id => $label ) {
			$extra[] = array(
				'id'    => (string) $id,
				'label' => html_entity_decode( wp_strip_all_tags( $label ), ENT_QUOTES, 'UTF-8' ),
			);
		}
		return $extra;
	}

	/**
	 * Returns the bulk actions of core that a plugin removes.
	 *
	 * @return string[] The IDs of the actions in the app.
	 */
	public function get_removed_bulk_actions() {
		$actions = array(
			'edit'    => 'quick-edit',
			'trash'   => 'move-to-trash',
			'untrash' => 'restore',
			'delete'  => 'permanently-delete',
		);
		return array_values( array_diff_key( $actions, $this->get_filtered_bulk_actions() ) );
	}

	/**
	 * Returns the cells and row actions that are not from core, and the row actions
	 * of core that a plugin removes.
	 *
	 * The markup is what the classic list prints for the same post.
	 *
	 * @param int[]    $ids   The IDs of the posts.
	 * @param string[] $shown The columns that the list shows.
	 * @return array[] The `cells`, `actions` and `removedActions` of each post, keyed
	 *                 by post ID. The first two hold markup, keyed by the name of the
	 *                 column or the action. The last one has IDs of actions in the app.
	 */
	public function get_rows( $ids, $shown ) {
		$ids = array_filter( $ids );
		_prime_post_caches( $ids );
		$this->comment_pending_count = get_pending_comments_num( $ids );

		$columns     = array_intersect( wp_list_pluck( $this->get_extra_columns(), 'id' ), $shown );
		$global_post = get_post();
		$rows        = array();

		// Remembers the row actions before the first plugin changes them.
		$filter = is_post_type_hierarchical( $this->screen->post_type ) ? 'page_row_actions' : 'post_row_actions';
		$keep   = function ( $actions ) {
			$this->last_core_actions = $actions;
			return $actions;
		};
		if ( $this->has_row_actions() ) {
			add_filter( $filter, $keep, PHP_INT_MIN );
		}

		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post || $post->post_type !== $this->screen->post_type || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}

			$GLOBALS['post'] = $post;
			setup_postdata( $post );

			$cells = array();
			foreach ( $columns as $column ) {
				$cells[ $column ] = $this->get_cell( $post, $column );
			}

			$actions = array();
			$removed = array();
			if ( has_filter( $filter, $keep ) ) {
				$this->handle_row_actions( $post, 'title', 'title' );
				$actions = array_diff_key( $this->last_row_actions, self::CORE_ACTIONS );
				$removed = array_diff_key( $this->last_core_actions, $this->last_row_actions );
				$removed = array_values( array_filter( array_intersect_key( self::CORE_ACTIONS, $removed ) ) );
			}

			$rows[ $id ] = array(
				'cells'          => (object) $cells,
				'actions'        => (object) $actions,
				'removedActions' => $removed,
			);
		}

		remove_filter( $filter, $keep, PHP_INT_MIN );
		$GLOBALS['post'] = $global_post;
		return $rows;
	}

	/**
	 * Returns the markup of a cell.
	 *
	 * A plugin can open or close an output buffer too many. The classic list hides
	 * that, but here it would move the markup to another cell.
	 *
	 * @param WP_Post $post   The post.
	 * @param string  $column The name of the column.
	 * @return string The markup.
	 */
	private function get_cell( $post, $column ) {
		$level = ob_get_level();
		ob_start();
		if ( method_exists( $this, "column_$column" ) ) {
			call_user_func( array( $this, "column_$column" ), $post );
		} else {
			$this->column_default( $post, $column );
		}

		while ( ob_get_level() > $level + 1 ) {
			ob_end_flush();
		}
		return ob_get_level() > $level ? ob_get_clean() : '';
	}

	/**
	 * Keeps the row actions instead of rendering them.
	 *
	 * @param string[] $actions        An array of action links.
	 * @param bool     $always_visible Not used.
	 * @return string An empty string.
	 */
	protected function row_actions( $actions, $always_visible = false ) {
		$this->last_row_actions = $actions;
		return '';
	}
}
