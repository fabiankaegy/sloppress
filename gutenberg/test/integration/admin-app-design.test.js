import { globSync, readFileSync } from 'node:fs';
import path from 'node:path';
import { describe, expect, it } from 'vitest';

const ROUTES = path.resolve( import.meta.dirname, '../../routes' );

const files = globSync( 'admin-{media,post-list,screen}/**/*.tsx', {
	cwd: ROUTES,
	exclude: ( name ) => String( name ).includes( 'node_modules' ),
} ).filter( ( file ) => ! file.includes( '/test/' ) );

// `tools/stylelint/admin-app.js` has the rules for the styles.
describe( 'The screens of the admin app', () => {
	it( 'have the header of `AdminScreen` and `AdminPanel`, and none of their own', () => {
		expect( files.length ).toBeGreaterThan( 50 );
		const own = files.filter( ( file ) =>
			/<h1\b|\bPage\b[^}]*\} from '@wordpress\/admin-ui'/.test(
				readFileSync( path.join( ROUTES, file ), 'utf8' )
			)
		);
		expect( own ).toEqual( [] );
	} );

	it( 'load the styles of `DataViews` only for a list', () => {
		const index = readFileSync(
			path.join( ROUTES, 'admin-app/index.ts' ),
			'utf8'
		);
		expect( index ).not.toMatch( /from '\.\/list'/ );
	} );

	it( 'show their lists with `AdminList`', () => {
		const own = files.filter( ( file ) =>
			/<DataViews\s/.test(
				readFileSync( path.join( ROUTES, file ), 'utf8' )
			)
		);
		// Its items are cards of its own, with the parts of `DataViews` around them.
		expect( own ).toEqual( [
			'admin-screen/directory/directory-frame.tsx',
		] );
	} );
} );
