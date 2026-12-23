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
 * The app shows the columns and actions of core itself. This class runs the hooks
 * of the classic list table to find the columns, row actions and bulk actions
 * that are not from core.
 *
 * @see WP_Posts_List_Table
 */
class WP_Admin_App_Posts_List_Table extends WP_Posts_List_Table {

	/**
	 * The row actions of the last post, keyed by their name.
	 *
	 * @var string[]
	 */
	private $last_row_actions = array();

	/**
	 * Returns the columns that the app does not have.
	 *
	 * Comments are the only column of core among them, because the REST API does
	 * not have the number of comments of a post. The app hides that column until
	 * the user shows it.
	 *
	 * @return array[] The `id` and `label` of each column.
	 */
	public function get_extra_columns() {
		list( $columns, $hidden ) = $this->get_column_info();

		$extra = array();
		foreach ( $columns as $id => $label ) {
			if ( in_array( $id, array( 'cb', 'title', 'author', 'categories', 'tags', 'date' ), true ) || str_starts_with( $id, 'taxonomy-' ) ) {
				continue;
			}
			$extra[] = array(
				'id'       => (string) $id,
				'label'    => trim( html_entity_decode( wp_strip_all_tags( $label ), ENT_QUOTES, 'UTF-8' ) ),
				'isHidden' => 'comments' === $id || in_array( $id, $hidden, true ),
			);
		}
		return $extra;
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
	 * Checks whether the rows have anything that the app does not show itself.
	 *
	 * @return bool Whether get_rows() returns anything the app shows by default.
	 */
	public function has_rows() {
		return $this->has_row_actions() || in_array( false, array_column( $this->get_extra_columns(), 'isHidden' ), true );
	}

	/**
	 * Returns the bulk actions that are not from core.
	 *
	 * @return array[] The `id` and `label` of each action.
	 */
	public function get_extra_bulk_actions() {
		/** This filter is documented in wp-admin/includes/class-wp-list-table.php */
		$actions = apply_filters( "bulk_actions-{$this->screen->id}", $this->get_bulk_actions() ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores

		$extra = array();
		array_walk_recursive(
			$actions,
			static function ( $label, $id ) use ( &$extra ) {
				if ( ! in_array( $id, array( 'edit', 'trash', 'untrash', 'delete' ), true ) ) {
					$extra[] = array(
						'id'    => (string) $id,
						'label' => html_entity_decode( wp_strip_all_tags( $label ), ENT_QUOTES, 'UTF-8' ),
					);
				}
			}
		);
		return $extra;
	}

	/**
	 * Returns the cells and row actions that are not from core.
	 *
	 * The markup is what the classic list prints for the same post.
	 *
	 * @param int[] $ids The IDs of the posts.
	 * @return array[] The `cells` and `actions` of each post, keyed by post ID. Both
	 *                 hold markup, keyed by the name of the column or the action.
	 */
	public function get_rows( $ids ) {
		$ids = array_filter( $ids );
		_prime_post_caches( $ids );
		$this->comment_pending_count = get_pending_comments_num( $ids );

		$columns     = wp_list_pluck( $this->get_extra_columns(), 'id' );
		$global_post = get_post();
		$rows        = array();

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
			if ( $this->has_row_actions() ) {
				$this->handle_row_actions( $post, 'title', 'title' );
				$actions = array_diff_key(
					$this->last_row_actions,
					array_flip( array( 'edit', 'inline hide-if-no-js', 'trash', 'untrash', 'delete', 'view' ) )
				);
			}

			$rows[ $id ] = array(
				'cells'   => (object) $cells,
				'actions' => (object) $actions,
			);
		}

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
