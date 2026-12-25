<?php
/**
 * Plugin Name: Classic screens
 * Description: Gutenberg's tests use the classic screens of the admin, such as to switch the theme.
 */

add_filter( 'admin_app_screens', '__return_empty_array' );
