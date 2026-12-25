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

	it( 'have names of their own for what they style', () => {
		// All styles are in one file, so a card of one screen would also be around something in another one.
		const screens = {};
		for ( const file of globSync(
			'admin-{media,post-form,post-list}/*.css',
			{
				cwd: ROUTES,
			}
		).concat( globSync( 'admin-screen/*/*.css', { cwd: ROUTES } ) ) ) {
			const css = readFileSync(
				path.join( ROUTES, file ),
				'utf8'
			).replace( /\/\*[^]*?\*\//g, '' );
			const screen = path.dirname( file );
			for ( const [ , name ] of css.matchAll(
				/\.(admin-app__[\w-]+)/g
			) ) {
				screens[ name ] ??= { styled: new Set(), plain: new Set() };
				screens[ name ].styled.add( screen );
			}
			// A rule without anything else in its selector counts on every screen.
			for ( const [ , name ] of css.matchAll(
				/(?:^|[},]\s*)\.(admin-app__[\w-]+)\s*(?=[,{])/g
			) ) {
				screens[ name ]?.plain.add( screen );
			}
		}
		const shared = Object.entries( screens )
			.filter(
				( [ , { styled, plain } ] ) => plain.size && styled.size > 1
			)
			.map( ( [ name ] ) => name )
			.sort();
		expect( shared ).toEqual( [
			// The dashboard and the forms with meta boxes have the same board.
			'admin-app__board-list',
			// Connectors look like the importers.
			'admin-app__importer',
			'admin-app__tile',
		] );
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
