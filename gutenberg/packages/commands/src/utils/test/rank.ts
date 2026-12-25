import { describe, expect, it } from 'vitest';
import type { CommandConfig } from '../../store/types';
import { findCommands, type Memory } from '../rank';

const command = (
	name: string,
	label: string,
	more: Partial< CommandConfig > = {}
): CommandConfig => ( { name, label, url: `${ name }.php`, ...more } );

const commands = [
	command( 'posts', 'All Posts', { path: 'Posts' } ),
	command( 'add-post', 'Add Post', { path: 'Posts' } ),
	command( 'add-page', 'Add Page', { path: 'Pages' } ),
	command( 'media', 'Library', { path: 'Media' } ),
	command( 'timezone', 'Timezone', {
		path: 'Settings › General',
		keywords: [ 'UTC', ' local time' ],
	} ),
	command( 'time-format', 'Time Format', {
		path: 'Settings › General',
		about: 'Date and time.',
	} ),
	command( 'icon', 'Site icon', {
		path: 'Settings › General',
		keywords: [ 'favicon' ],
	} ),
	command( 'cafe', 'Café menu' ),
	command( 'password', 'New Password', { keywords: [ 'change password' ] } ),
];

const NOTHING: Memory = { recent: [], picks: {} };

const find = ( search: string, memory: Partial< Memory > = {} ) =>
	findCommands( commands, search, { ...NOTHING, ...memory } ).map(
		( match ) => match.command.name
	);

describe( 'findCommands', () => {
	it( 'puts the same text first, then the start of the label', () => {
		expect( find( 'time' ) ).toEqual( [ 'timezone', 'time-format' ] );
		expect( find( 'timezone' ) ).toEqual( [ 'timezone' ] );
	} );

	it( 'puts the shorter of two labels that start with the text first', () => {
		const search = ( recent: string[] ) =>
			findCommands(
				[
					command( 'parts', 'Template Parts' ),
					command( 'templates', 'Templates' ),
				],
				'templ',
				{ ...NOTHING, recent }
			).map( ( match ) => match.command.name );
		expect( search( [] ) ).toEqual( [ 'templates', 'parts' ] );
		expect( search( [ 'parts' ] ) ).toEqual( [ 'parts', 'templates' ] );
	} );

	it( 'puts a screen before what the page uses, when both have the same name', () => {
		expect(
			findCommands(
				[
					command( 'template', 'Pages', { isUsedHere: true } ),
					command( 'pages', 'Pages' ),
				],
				'pages',
				NOTHING
			).map( ( match ) => match.command.name )
		).toEqual( [ 'pages', 'template' ] );
	} );

	it( 'does not depend on spaces, capitals and accents', () => {
		expect( find( 'Time ZONE' )[ 0 ] ).toBe( 'timezone' );
		expect( find( 'cafe' ) ).toEqual( [ 'cafe' ] );
		expect( find( 'CAFÉ' ) ).toEqual( [ 'cafe' ] );
	} );

	it( 'finds words in any order, also those of the place', () => {
		expect( find( 'page add' ) ).toEqual( [ 'add-page' ] );
		expect( find( 'media library' ) ).toEqual( [ 'media' ] );
		expect( find( 'general icon' ) ).toEqual( [ 'icon' ] );
	} );

	it( 'finds other words for the same', () => {
		expect( find( 'favicon' ) ).toEqual( [ 'icon' ] );
		expect( find( 'local time' ) ).toEqual( [ 'timezone' ] );
	} );

	it( 'does not find a word that begins in one and ends in another', () => {
		expect(
			findCommands(
				[
					command( 'log-out', 'Log Out', {
						keywords: [ 'log off' ],
					} ),
				],
				'logo',
				NOTHING
			).filter( ( { score } ) => score > 1 )
		).toEqual( [] );
	} );

	it( 'puts matches in the description last', () => {
		expect( find( 'date' ) ).toEqual( [ 'time-format' ] );
	} );

	it( 'accepts a mistake only when nothing else matches', () => {
		expect( find( 'favicn' ) ).toEqual( [ 'icon' ] );
		expect( find( 'timzeone' ) ).toEqual( [ 'timezone' ] );
		expect( find( 'libary' ) ).toEqual( [ 'media' ] );
		// It is one letter away from "New", which must not show.
		expect( find( 'nex' ) ).toEqual( [] );
	} );

	it( 'finds the word that counts in a sentence', () => {
		expect( find( 'switch the timezone' ) ).toEqual( [ 'timezone' ] );
	} );

	it( 'finds nothing for words that nobody has', () => {
		expect( find( 'zebra' ) ).toEqual( [] );
		expect( find( '???' ) ).toEqual( [] );
	} );

	it( 'learns what someone chooses for a text', () => {
		expect( find( 'add' ) ).toEqual( [ 'add-post', 'add-page' ] );
		expect( find( 'add', { picks: { add: 'add-page' } } ) ).toEqual( [
			'add-page',
			'add-post',
		] );
		// Another text stays as it is.
		expect( find( 'add p', { picks: { add: 'add-page' } } )[ 0 ] ).toBe(
			'add-post'
		);
		// It does not match, so it does not show.
		expect( find( 'add', { picks: { add: 'media' } } )[ 0 ] ).toBe(
			'add-post'
		);
	} );

	it( 'puts what was used last first, but only among equal matches', () => {
		expect( find( 'add', { recent: [ 'add-page' ] } )[ 0 ] ).toBe(
			'add-page'
		);
		expect( find( 'timezone', { recent: [ 'time-format' ] } )[ 0 ] ).toBe(
			'timezone'
		);
	} );
} );
