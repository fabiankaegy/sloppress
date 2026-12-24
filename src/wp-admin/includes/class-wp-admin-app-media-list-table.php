<?php
/**
 * List Table API: WP_Admin_App_Media_List_Table class
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * The media list table that the admin app reads. Nobody sees it, and the app has images of its own.
 *
 * @see wp_admin_app_read_list()
 */
class WP_Admin_App_Media_List_Table extends WP_Media_List_Table {

	/**
	 * Returns no image, because each one takes longer than the rest of its row.
	 *
	 * @param int $attachment_id Not used.
	 * @return string An empty string.
	 */
	protected function get_thumbnail( $attachment_id ) {
		return '';
	}
}
