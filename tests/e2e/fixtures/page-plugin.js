/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * WordPress dependencies
 */
import { test } from '@wordpress/e2e-test-utils-playwright';

/** For `deletePosts()`. */
const DELETE_ROUTE = `
add_action( 'rest_api_init', function () {
	register_rest_route( 'e2e/v1', '/posts/(?P<type>[a-z0-9_]+)', array(
		'methods'             => 'DELETE',
		'permission_callback' => fn() => current_user_can( 'manage_options' ),
		'callback'            => function ( $request ) {
			$ids = get_posts( array( 'post_type' => $request['type'], 'post_status' => array_keys( get_post_stati() ), 'numberposts' => -1, 'fields' => 'ids' ) );
			return array_map( fn( $id ) => (bool) wp_delete_post( $id, true ), $ids );
		},
	) );
} );
`;

/**
 * Deletes all posts of a post type from a plugin with `isForRequests`. Without the plugin, WordPress
 * complains about them on the screens of other tests, for example when one has a comment.
 *
 * @param {Object} requestUtils The utilities of Playwright.
 * @param {string} postType     The post type.
 */
export const deletePosts = ( requestUtils, postType ) =>
	requestUtils.rest( {
		method: 'DELETE',
		path: `/e2e/v1/posts/${ postType }`,
	} );

/**
 * Adds a plugin that only works in the browser of one test, because other tests share the
 * site and the file stays until the next run.
 *
 * @param {Object} page     The page.
 * @param {Object} muPlugin The fixture for plugins.
 * @param {string} name     The name of the plugin.
 * @param {string} code     The code.
 * @param {Object} options
 * @param {boolean} options.isForRequests Whether it also works for the requests of `requestUtils`, which are not from
 *                                        a browser. Those of other tests have it then too.
 * @return {Promise<string>} The path of its file.
 */
export const addPagePlugin = async (
	page,
	muPlugin,
	name,
	code,
	{ isForRequests = false } = {}
) => {
	const value = randomUUID();
	await page
		.context()
		.addCookies( [
			{ name, value, url: test.info().project.use.baseURL },
		] );
	return muPlugin.write(
		`${ name }.php`,
		`<?php
		if (
			'${ value }' !== ( $_COOKIE['${ name }'] ?? '' ) &&
			! ( ${ isForRequests } && str_starts_with( $_SERVER['HTTP_USER_AGENT'] ?? '', 'Playwright/' ) )
		) {
			return;
		}
		${ isForRequests ? DELETE_ROUTE : '' }
		${ code.replace( /^<\?php/, '' ) }`
	);
};
