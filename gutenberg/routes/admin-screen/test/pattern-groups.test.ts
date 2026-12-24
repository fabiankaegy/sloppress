import { describe, expect, it } from 'vitest';
import {
	ALL,
	COMPONENTS,
	FAVORITES,
	filterByGroup,
	getCategoryNames,
	getGroupCounts,
	PAGES,
	searchPatterns,
	SITE,
	UNCATEGORIZED,
} from '../patterns/groups';
import type { Pattern } from '../patterns/types';

const create = ( id: string, changes: Partial< Pattern > ) =>
	( {
		id,
		title: id,
		description: '',
		keywords: [],
		categories: [],
		source: 'theme',
		isSynced: false,
		isPage: false,
		blocks: [],
		text: '',
		...changes,
	} ) as unknown as Pattern;

const patterns = [
	create( 'core/block/5', { source: 'user', title: 'Crew' } ),
	create( 'acme/hero', { isSynced: true, text: 'Lanterns at low tide' } ),
	create( 'acme/home', { isPage: true, categories: [ 'about' ] } ),
	create( 'core/social', { source: 'pattern-directory/core' } ),
];
const categories = [
	{ name: 'about', label: 'Über uns', description: '', id: null },
];
const getIds = ( items: Pattern[] ) => items.map( ( { id } ) => id );

describe( 'the groups of patterns', () => {
	it( 'has each pattern where people look for it', () => {
		const inGroup = ( group: string ) =>
			getIds( filterByGroup( patterns, group, [ 'core/social' ] ) );
		expect( inGroup( ALL ) ).toHaveLength( 4 );
		expect( inGroup( COMPONENTS ) ).toEqual( [ 'acme/hero' ] );
		expect( inGroup( PAGES ) ).toEqual( [ 'acme/home' ] );
		expect( inGroup( SITE ) ).toEqual( [ 'core/block/5' ] );
		expect( inGroup( FAVORITES ) ).toEqual( [ 'core/social' ] );
	} );

	it( 'counts what the lists show, and a favorite wherever it is from', () => {
		expect(
			getGroupCounts( patterns, [ 'core/social' ], [ 'user', 'theme' ] )
		).toEqual( {
			[ ALL ]: 3,
			[ COMPONENTS ]: 1,
			[ PAGES ]: 1,
			[ SITE ]: 1,
			[ FAVORITES ]: 1,
		} );
	} );

	it( 'finds patterns by their text and by the label of a category', () => {
		expect(
			getIds( searchPatterns( patterns, 'lantern', categories ) )
		).toEqual( [ 'acme/hero' ] );
		expect(
			getIds( searchPatterns( patterns, 'uber', categories ) )
		).toEqual( [ 'acme/home' ] );
	} );

	it( 'has a category for patterns without one that is known', () => {
		expect( getCategoryNames( patterns[ 2 ], categories ) ).toEqual( [
			'about',
		] );
		expect(
			getCategoryNames(
				create( 'acme/old', { categories: [ 'gone' ] } ),
				categories
			)
		).toEqual( [ UNCATEGORIZED ] );
	} );
} );
