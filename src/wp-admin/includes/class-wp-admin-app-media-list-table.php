<?php
/**
 * List Table API: WP_Admin_App_Media_List_Table class
 *
 * @package WordPress
 * @subpackage Administration
 */

require_once ABSPATH . 'wp-admin/includes/trait-wp-admin-app-list-rows.php';

/**
 * The media list table that the admin app reads. Nobody sees it, and the app has images of its own.
 *
 * @see wp_admin_app_read_list()
 */
class WP_Admin_App_Media_List_Table extends WP_Media_List_Table {
	use WP_Admin_App_List_Rows {
		single_row_columns as protected list_row_columns;
	}

	const FILE        = 'upload.php';
	const OWN_COLUMNS = array( 'title' );

	/**
	 * The markup of the link that edits the current file, or an empty string when the user can not do that.
	 *
	 * @var string
	 */
	private $edit_link = '';

	/**
	 * Cached bulk action nonce for detach links in the grid.
	 *
	 * @var string|null
	 */
	private $bulk_nonce = null;

	/**
	 * Skips table column rendering in the grid, where no table cells are shown.
	 *
	 * Row actions still run so hooks of plugins stay active.
	 *
	 * @param WP_Post $item The attachment.
	 */
	protected function single_row_columns( $item ) {
		if ( ! $this->prints_rows && 'grid' === wp_admin_app_get_media_mode() ) {
			list( , , , $primary ) = $this->get_column_info();
			$this->row_actions     = array();
			$this->handle_row_actions( $item, $primary, $primary );
			$this->app_rows[] = $this->get_app_row( $item, array(), wp_admin_app_read_actions( $this->row_actions, wp_admin_app_get_list_config( self::FILE ) ) );
			return;
		}
		$this->list_row_columns( $item );
	}

	/**
	 * Returns no image, because each one takes longer than the rest of its row.
	 *
	 * @param int $attachment_id Not used.
	 * @return string An empty string.
	 */
	protected function get_thumbnail( $attachment_id ) {
		return '';
	}

	/**
	 * Keeps the link of WordPress that edits the file. The title has it, too, whatever plugins do with the actions.
	 *
	 * @param WP_Post $item        The attachment.
	 * @param string  $column_name The current column.
	 * @param string  $primary     The primary column.
	 * @return string The HTML.
	 */
	protected function handle_row_actions( $item, $column_name, $primary ) {
		$keep = function ( $actions ) {
			$this->edit_link = $actions['edit'] ?? '';
			return $actions;
		};
		add_filter( 'media_row_actions', $keep, PHP_INT_MIN );
		$html = parent::handle_row_actions( $item, $column_name, $primary );
		remove_filter( 'media_row_actions', $keep, PHP_INT_MIN );
		return $html;
	}

	/**
	 * Keeps the actions of a row.
	 *
	 * @param string[] $actions        The markup of the actions, by their names.
	 * @param bool     $always_visible Not used.
	 * @return string The HTML, when the table prints it.
	 */
	protected function row_actions( $actions, $always_visible = false ) {
		$this->row_actions = $actions;
		return $this->prints_rows ? parent::row_actions( $actions, $always_visible ) : '';
	}

	/**
	 * Returns the row for the app.
	 *
	 * @param WP_Post  $post    The attachment.
	 * @param string[] $cells   The markup of the cells, by the names of the columns.
	 * @param array[]  $actions The actions. See wp_admin_app_read_actions().
	 * @return array The row. See wp_admin_app_read_list_row().
	 */
	protected function get_app_row( $post, $cells, $actions ) {
		// Plugins make the check slow, and the action has done it.
		$url     = preg_match( '~href="([^"]*)"~', $this->edit_link, $matches ) ? html_entity_decode( $matches[1], ENT_QUOTES | ENT_HTML5 ) : '';
		$row     = array(
			'id'           => '',
			'isSelectable' => '' !== $url || current_user_can( 'edit_post', $post->ID ),
			'title'        => '',
			'detail'       => '',
			'image'        => null,
			'href'         => '' !== $url ? $url : null,
			'level'        => 0,
			'cells'        => $cells,
			'actions'      => $actions,
		);
		$is_grid = 'grid' === wp_admin_app_get_media_mode();
		if ( $is_grid ) {
			if ( $row['isSelectable'] ) {
				if ( $post->post_parent > 0 && get_post( $post->post_parent ) ) {
					$this->bulk_nonce       ??= wp_create_nonce( 'bulk-' . $this->_args['plural'] );
					$row['actions']['detach'] = array(
						'label' => __( 'Detach' ),
						'href'  => add_query_arg(
							array(
								'parent_post_id' => $post->post_parent,
								'media[]'        => $post->ID,
								'_wpnonce'       => $this->bulk_nonce,
							),
							'upload.php'
						),
						'html'  => '',
					);
				} else {
					$row['actions']['attach'] = array(
						'label' => __( 'Attach' ),
						'href'  => null,
						'html'  => '',
					);
				}
			}
			$file = wp_admin_app_get_file_summary( $post, $url );
		} else {
			// The links to attach and to detach it are actions in the app.
			if ( preg_match( '~<br />\s*<a ([^>]+)>([^<]*)</a>~', $cells['parent'] ?? '', $matches ) ) {
				list( $html, $attributes, $label ) = $matches;

				$is_attached  = str_contains( $attributes, 'detach-from-parent' );
				$has_url      = $is_attached && preg_match( '~href="([^"]*)"~', $attributes, $url_matches );
				$row['cells'] = array( 'parent' => trim( str_replace( $html, '', $cells['parent'] ) ) ) + $cells;

				$row['actions'][ $is_attached ? 'detach' : 'attach' ] = array(
					'label' => html_entity_decode( $label, ENT_QUOTES | ENT_HTML5 ),
					'href'  => $has_url ? html_entity_decode( $url_matches[1], ENT_QUOTES | ENT_HTML5 ) : null,
					'html'  => '',
				);
			}
			$file = wp_admin_app_get_file( $post, $url );
		}
		$row          = wp_admin_app_add_file_to_row( $row, $file );
		$row['cells'] = (object) $row['cells'];
		return $row;
	}

	/**
	 * Returns the name of the checkboxes.
	 *
	 * @return string The name.
	 */
	public function get_checkbox_name() {
		return 'media[]';
	}
}
