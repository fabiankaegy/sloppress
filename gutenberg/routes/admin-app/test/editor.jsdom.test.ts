import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { getEditorPath } from '../editor';

describe( 'getEditorPath', () => {
	beforeEach( () => {
		window.wpAdminAppPage = {
			basePath: '/wp-admin',
			screens: {
				'/edit.php': [],
				'/post.php?post_type=attachment': [],
			},
			editors: [ 'post', 'page' ],
		} as unknown as typeof window.wpAdminAppPage;
	} );

	afterEach( () => {
		delete window.wpAdminAppPage;
	} );

	it.each( [
		'/wp-admin/post.php?post=1&action=edit',
		'/wp-admin/post-new.php',
		'/wp-admin/post-new.php?post_type=page',
	] )( 'finds %s', ( path ) => {
		expect( getEditorPath( path ) ).toBe( path );
	} );

	it.each( [
		// The app has its own screen for a file.
		'/wp-admin/post.php?post=1&action=edit&post_type=attachment',
		'/wp-admin/post.php?post=1&action=trash&_wpnonce=a',
		'/wp-admin/post-new.php?post_type=product',
		'/wp-admin/edit.php',
		'https://example.com/wp-admin/post.php?post=1&action=edit',
	] )( 'leaves out %s', ( path ) => {
		expect( getEditorPath( path ) ).toBeUndefined();
	} );
} );
