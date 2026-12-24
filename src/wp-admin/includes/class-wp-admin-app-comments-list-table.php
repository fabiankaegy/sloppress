<?php
/**
 * List Table API: WP_Admin_App_Comments_List_Table class
 *
 * @package WordPress
 * @subpackage Administration
 */

require_once ABSPATH . 'wp-admin/includes/trait-wp-admin-app-list-rows.php';

/**
 * The comments list table that the admin app reads.
 *
 * It leaves out the extra comments, which the scripts of the classic screen show when another one is gone.
 *
 * @see wp_admin_app_read_list()
 */
class WP_Admin_App_Comments_List_Table extends WP_Comments_List_Table {
	use WP_Admin_App_List_Rows;

	const FILE        = 'edit-comments.php';
	const OWN_COLUMNS = array( 'author', 'date' );

	/**
	 * The markup of the author of the current comment.
	 *
	 * @var string
	 */
	private $author = '';

	/**
	 * Prints the author. The cell of the comment has it, too.
	 *
	 * @param WP_Comment $comment The comment.
	 */
	public function column_author( $comment ) {
		ob_start();
		parent::column_author( $comment );
		$this->author = ob_get_flush();
	}

	/**
	 * Keeps the actions of a row.
	 *
	 * @param WP_Comment $item        The comment.
	 * @param string     $column_name The current column.
	 * @param string     $primary     The primary column.
	 * @return string The HTML.
	 */
	protected function handle_row_actions( $item, $column_name, $primary ) {
		$keep = function ( $actions ) {
			$this->row_actions = $actions;
			return $actions;
		};
		add_filter( 'comment_row_actions', $keep, PHP_INT_MAX );
		$html = parent::handle_row_actions( $item, $column_name, $primary );
		remove_filter( 'comment_row_actions', $keep, PHP_INT_MAX );
		return $html;
	}

	/**
	 * Returns the row for the app.
	 *
	 * @param WP_Comment $comment The comment.
	 * @param string[]   $cells   The markup of the cells, by the names of the columns.
	 * @param array[]    $actions The actions. See wp_admin_app_read_actions().
	 * @return array The row. See wp_admin_app_read_list_row().
	 */
	protected function get_app_row( $comment, $cells, $actions ) {
		$id     = $comment->comment_ID;
		$status = (string) wp_get_comment_status( $comment );
		$author = $this->read_author();

		// The author is before the comment, and what quick edit needs is after it.
		$text             = substr( $cells['comment'], strlen( "<div class=\"comment-author\">{$this->author}</div>" ) );
		$end              = strrpos( $text, "<div id=\"inline-$id\"" );
		$cells['comment'] = trim( false === $end ? $text : substr( $text, 0, $end ) );

		unset( $actions[ 'unapproved' === $status ? 'unapprove' : 'approve' ] );
		if ( 'approved' === $status && $comment->comment_post_ID ) {
			$url             = get_comment_link( $comment );
			$actions['view'] = array(
				'label' => __( 'View' ),
				'href'  => $url,
				'html'  => sprintf( '<a href="%s">%s</a>', esc_url( $url ), __( 'View' ) ),
			);
		}
		$row = array(
			'id'           => $this->user_can ? $id : "comment-$id",
			'isSelectable' => $this->user_can,
			'title'        => '' !== $author['name'] ? $author['name'] : __( 'Anonymous' ),
			'detail'       => $author['email'],
			'image'        => $author['image'],
			'href'         => $actions['edit']['href'] ?? null,
			'level'        => 0,
			'cells'        => (object) wp_admin_app_add_comment_cells( $cells, $status, $comment ),
			'actions'      => $actions,
			'isLinked'     => false,
		);
		if ( isset( $this->row_actions['reply'] ) ) {
			$row['reply'] = array(
				'postId'    => (int) $comment->comment_post_ID,
				'commentId' => (int) $id,
				'isPending' => 'unapproved' === $status,
			);
		}
		return $row;
	}

	/**
	 * Reads the author of the current comment. Plugins can change the name and the image.
	 *
	 * @return array The `name`, the `email` and the `image`, which is the URL or null.
	 */
	private function read_author() {
		$author    = array(
			'name'  => '',
			'email' => '',
			'image' => null,
		);
		$processor = new WP_HTML_Tag_Processor( $this->author );
		$part      = null;
		while ( $processor->next_token() ) {
			$is_closer = $processor->is_tag_closer();
			switch ( $processor->get_token_name() ) {
				case 'IMG':
					$author['image'] ??= $processor->get_attribute( 'src' );
					break;
				case 'STRONG':
					$part = $is_closer ? null : 'name';
					break;
				case 'A':
					if ( 'name' !== $part ) {
						$part = ! $is_closer && str_starts_with( (string) $processor->get_attribute( 'href' ), 'mailto:' ) ? 'email' : null;
					}
					break;
				case '#text':
					if ( $part ) {
						$author[ $part ] .= $processor->get_modifiable_text();
					}
			}
		}
		$author['name']  = trim( preg_replace( '/\s+/u', ' ', $author['name'] ) );
		$author['email'] = trim( $author['email'] );
		return $author;
	}

	/**
	 * Returns the name of the checkboxes.
	 *
	 * @return string The name.
	 */
	public function get_checkbox_name() {
		return 'delete_comments[]';
	}
}
