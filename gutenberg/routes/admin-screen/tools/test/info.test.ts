import { describe, expect, it } from 'vitest';
import { getCopyText, searchGroups } from '../info';
import type { InfoGroup } from '../types';

const group = ( label: string, fields: Record< string, string[] > ) =>
	( {
		id: label,
		label,
		fields: Object.entries( fields ).map( ( [ name, values ] ) => ( {
			label: name,
			values,
			size: '',
		} ) ),
	} ) as InfoGroup;

const groups = [
	group( 'Server', { 'PHP version': [ '8.4' ], Web: [ 'nginx' ] } ),
	group( 'Themes', { Active: [ 'Name: Acme', 'Version: 8.4' ] } ),
];

describe( 'searchGroups', () => {
	it( 'has everything without a text', () => {
		expect( searchGroups( groups, '  ' ) ).toBe( groups );
	} );

	it( 'finds labels and values, and leaves out the rest', () => {
		const found = searchGroups( groups, ' 8.4 ' );
		expect(
			found.map( ( { fields } ) => fields.map( ( { label } ) => label ) )
		).toEqual( [ [ 'PHP version' ], [ 'Active' ] ] );
		expect( searchGroups( groups, 'NGINX' ) ).toHaveLength( 1 );
		expect( searchGroups( groups, 'apache' ) ).toEqual( [] );
	} );

	it( 'has all details of a group with that name', () => {
		expect( searchGroups( groups, 'server' ) ).toEqual( [ groups[ 0 ] ] );
	} );
} );

describe( 'getCopyText', () => {
	it( 'adds the sizes that are known', () => {
		const text =
			'themes_size: loading...\ndatabase_size: loading...\nuploads_size: loading...';
		expect(
			getCopyText( text, {
				themes_size: { size: '1 MB', debug: '1 MB ($& bytes)' },
				database_size: { size: '2 MB' },
				uploads_size: {},
			} )
		).toBe(
			'themes_size: 1 MB ($& bytes)\ndatabase_size: 2 MB\nuploads_size: loading...'
		);
	} );
} );
