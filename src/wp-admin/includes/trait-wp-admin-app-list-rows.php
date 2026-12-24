<?php
/**
 * List Table API: WP_Admin_App_List_Rows trait
 *
 * @package WordPress
 * @subpackage Administration
 */

/**
 * Hands the rows of a list table to the admin app, without printing and parsing them.
 *
 * Nobody sees this table. All of its functions and hooks run as usual, so the columns and the actions
 * of plugins are there.
 *
 * @see wp_admin_app_read_list()
 */
trait WP_Admin_App_List_Rows {

	/**
	 * The rows, or null when the table has printed them. See wp_admin_app_read_list_row().
	 *
	 * @var array[]|null
	 */
	public $app_rows = null;

	/**
	 * Whether to print the rows. The app turns it off when it shows the screen, and scripts do not need them.
	 *
	 * @var bool
	 */
	public $prints_rows = true;

	/**
	 * The markup of the actions of the current row, by their names.
	 *
	 * @var string[]
	 */
	private $row_actions = array();

	/**
	 * Returns the row for the app.
	 *
	 * @param object   $item    The item.
	 * @param string[] $cells   The markup of the cells, by the names of the columns.
	 * @param array[]  $actions The actions. See wp_admin_app_read_actions().
	 * @return array The row. See wp_admin_app_read_list_row().
	 */
	abstract protected function get_app_row( $item, $cells, $actions );

	/**
	 * Returns the name of the checkboxes.
	 *
	 * @return string The name.
	 */
	abstract public function get_checkbox_name();

	/**
	 * Makes the rows for the app.
	 */
	public function display_rows_or_placeholder() {
		if ( $this->prints_rows || ! $this->has_items() ) {
			parent::display_rows_or_placeholder();
		} elseif ( null === $this->app_rows ) {
			$this->app_rows = array();
			// What is around the cells.
			ob_start();
			$this->display_rows();
			ob_end_clean();
			echo '<!-- wp-admin-app-rows -->';
		}
	}

	/**
	 * Adds the rows to what the table printed, for when the app can not show it.
	 *
	 * @param string $html What the table printed.
	 * @return string The HTML with the rows.
	 */
	public function restore_rows( $html ) {
		$this->prints_rows = true;
		ob_start();
		$this->display_rows_or_placeholder();
		return str_replace( '<!-- wp-admin-app-rows -->', ob_get_clean(), $html );
	}

	/**
	 * Makes the cells of a row.
	 *
	 * @param object $item The item.
	 */
	protected function single_row_columns( $item ) {
		if ( $this->prints_rows ) {
			parent::single_row_columns( $item );
			return;
		}
		list( $columns, , , $primary ) = $this->get_column_info();
		$cells                         = array();
		foreach ( array_keys( $columns ) as $name ) {
			// The app makes these itself.
			if ( 'cb' === $name || in_array( $name, self::OWN_COLUMNS, true ) ) {
				continue;
			}
			ob_start();
			echo method_exists( $this, "column_$name" ) ? $this->{"column_$name"}( $item ) : $this->column_default( $item, $name );
			$cells[ $name ] = trim( ob_get_clean() );
		}
		$this->row_actions = array();
		$this->handle_row_actions( $item, $primary, $primary );
		$this->app_rows[] = $this->get_app_row( $item, $cells, wp_admin_app_read_actions( $this->row_actions, wp_admin_app_get_list_config( self::FILE ) ) );
	}
}
