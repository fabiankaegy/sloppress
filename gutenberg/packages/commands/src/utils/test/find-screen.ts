import { describe, expect, it } from 'vitest';
import type { CommandConfig } from '../../store/types';
import { findScreen } from '../find-screen';

const ADMIN = 'https://example.org/wp-admin/';

const screens: CommandConfig[] = [
	{ name: 'home', label: 'Home', url: `${ ADMIN }index.php`, menu: 'home' },
	{ name: 'posts', label: 'Posts', url: `${ ADMIN }edit.php`, menu: 'posts' },
	{
		name: 'pages',
		label: 'Pages',
		url: `${ ADMIN }edit.php?post_type=page`,
		menu: 'pages',
	},
	{ name: 'setting', label: 'Setting', url: `${ ADMIN }options.php` },
];

const find = ( path: string ) => findScreen( screens, ADMIN + path )?.name;

describe( 'findScreen', () => {
	it( 'finds the screen with a filter in its address', () => {
		expect( find( 'edit.php' ) ).toBe( 'posts' );
		expect( find( 'edit.php?post_status=draft' ) ).toBe( 'posts' );
	} );

	it( 'finds the dashboard at the address without a file', () => {
		expect( find( '' ) ).toBe( 'home' );
	} );

	it( 'prefers the screen that has more of the address', () => {
		expect( find( 'edit.php?post_type=page&paged=2' ) ).toBe( 'pages' );
	} );

	it( 'finds nothing when the menu has no such screen', () => {
		expect( find( 'options.php' ) ).toBeUndefined();
		expect( find( 'upload.php' ) ).toBeUndefined();
	} );
} );
