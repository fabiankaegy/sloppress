<?php
/**
 * Shows the classic screens to the tests of them. The tests of the admin app do not
 * send the header.
 *
 * @package WordPress
 */

if ( isset( $_SERVER['HTTP_X_E2E_CLASSIC_SCREENS'] ) ) {
	add_filter( 'admin_app_screens', '__return_empty_array' );
}
