<?php
/**
 * WP_Change_Not_Noted_Exception class
 *
 * @package WordPress
 * @since 7.3.0
 */

/**
 * The log of changes could not be written, so something could not be undone.
 *
 * It ends what wants to change something, before it happens where that is possible. wp_run_as_change() and an ability make
 * an error of it that people and apps can read.
 *
 * @since 7.3.0
 */
final class WP_Change_Not_Noted_Exception extends RuntimeException {

	/**
	 * Constructor.
	 *
	 * @since 7.3.0
	 *
	 * @param string $reason What the database said. Only for the error log.
	 */
	public function __construct( string $reason ) {
		parent::__construct( "A change could not be noted: $reason" );
	}

	/**
	 * Returns an error that people and apps can read, without anything of the database.
	 *
	 * It can not say that nothing happened: a new post is there already when its categories are noted.
	 *
	 * @since 7.3.0
	 */
	public function get_error(): WP_Error {
		return new WP_Error(
			'change_not_noted',
			__( 'WordPress stopped this, because its database did not accept the note that is needed to undo it. A part of it may be done already, so look at the result before you try again.' ),
			array( 'status' => 503 )
		);
	}
}
