<?php
/**
 * Shows the classic screens to the tests of them. The tests of the admin app do not
 * send the header. The utilities of Playwright read the classic screens, too, such as
 * to switch the theme. They do not use a browser.
 *
 * @package WordPress
 */

if ( isset( $_SERVER['HTTP_X_E2E_CLASSIC_SCREENS'] ) || str_starts_with( $_SERVER['HTTP_USER_AGENT'] ?? '', 'Playwright/' ) ) {
	add_filter( 'admin_app_screens', '__return_empty_array' );
	add_filter( 'use_post_form', '__return_false' );
}
