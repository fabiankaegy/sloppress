/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * WordPress dependencies
 */
import { test } from '@wordpress/e2e-test-utils-playwright';

/**
 * Adds a plugin that only works in the browser of one test, because other tests share the
 * site and the file stays until the next run.
 *
 * @param {Object} page     The page.
 * @param {Object} muPlugin The fixture for plugins.
 * @param {string} name     The name of the plugin.
 * @param {string} code     The code.
 * @return {Promise<string>} The path of its file.
 */
export const addPagePlugin = async ( page, muPlugin, name, code ) => {
	const value = randomUUID();
	await page
		.context()
		.addCookies( [
			{ name, value, url: test.info().project.use.baseURL },
		] );
	return muPlugin.write(
		`${ name }.php`,
		`<?php
		if ( '${ value }' !== ( $_COOKIE['${ name }'] ?? '' ) ) {
			return;
		}
		${ code }`
	);
};
