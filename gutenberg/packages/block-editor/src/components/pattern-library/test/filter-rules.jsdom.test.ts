import { describe, expect, it } from 'vitest';
import {
	filterBySources,
	filterPatterns,
	getPatternSource,
	getShownFilters,
	NO_FILTERS,
} from '../filter-rules';

const PATTERNS = [
	{ name: 'theme/copied', source: 'theme' },
	{ name: 'plugin/synced', source: 'plugin', synced: true },
	{ name: 'core/one', source: 'core' },
	{ name: 'core/two', source: 'pattern-directory/featured' },
	{ name: 'core/block/1', syncStatus: '', isCurrentUserPattern: true },
	{ name: 'core/block/2', syncStatus: 'unsynced' },
];
const getNames = ( patterns: { name: string }[] ) =>
	patterns.map( ( { name } ) => name );

describe( 'getPatternSource', () => {
	it( 'knows patterns of the inserter and of the REST API', () => {
		expect( PATTERNS.map( getPatternSource ) ).toEqual( [
			'theme',
			'theme',
			'directory',
			'directory',
			'user',
			'user',
		] );
		expect( getPatternSource( { type: 'wp_block' } ) ).toBe( 'user' );
		// Registered without saying where it is from.
		expect( getPatternSource( { name: 'my/pattern' } ) ).toBe( 'theme' );
		expect( getPatternSource( { name: 'core/blocks' } ) ).toBe( 'theme' );
	} );
} );

describe( 'filterPatterns', () => {
	const filter = ( filters: Partial< typeof NO_FILTERS > ) =>
		getNames( filterPatterns( PATTERNS, { ...NO_FILTERS, ...filters } ) );

	it( 'finds synced patterns of themes and of users', () => {
		expect( filter( { syncStatus: 'fully' } ) ).toEqual( [
			'plugin/synced',
			'core/block/1',
		] );
		expect( filter( { syncStatus: 'unsynced' } ) ).toEqual( [
			'theme/copied',
			'core/one',
			'core/two',
			'core/block/2',
		] );
	} );

	it( 'filters by source and author', () => {
		expect( filter( {} ) ).toHaveLength( PATTERNS.length );
		expect( filter( { source: 'theme' } ) ).toEqual( [
			'theme/copied',
			'plugin/synced',
		] );
		expect( filter( { source: 'directory' } ) ).toEqual( [
			'core/one',
			'core/two',
		] );
		expect( filter( { source: 'user', author: 'currentUser' } ) ).toEqual( [
			'core/block/1',
		] );
	} );
} );

describe( 'getShownFilters', () => {
	const filters = {
		source: 'theme',
		syncStatus: 'unsynced',
		author: 'currentUser',
	};

	it( 'only filters by author where all patterns are from users', () => {
		expect( getShownFilters( filters ).author ).toBe( 'all' );
		expect( getShownFilters( { ...filters, source: 'user' } ).author ).toBe(
			'currentUser'
		);
		expect( getShownFilters( filters, 'sitePatterns' ) ).toEqual( {
			...filters,
			source: 'all',
		} );
	} );

	it( 'does not filter components by whether they are synced', () => {
		expect( getShownFilters( filters, 'components' ).syncStatus ).toBe(
			'all'
		);
	} );
} );

describe( 'filterBySources', () => {
	it( 'hides other sources, but not from favorites and site patterns', () => {
		const filter = ( category: string, sources?: string[] ) =>
			getNames( filterBySources( PATTERNS, sources, category ) );
		const start = [ 'user', 'theme' ];

		expect( filter( 'all-patterns', start ) ).toEqual( [
			'theme/copied',
			'plugin/synced',
			'core/block/1',
			'core/block/2',
		] );
		expect( filter( 'all-patterns' ) ).toHaveLength( PATTERNS.length );
		expect( filter( 'all-patterns', [] ) ).toHaveLength( PATTERNS.length );
		expect( filter( 'core/favorites', start ) ).toHaveLength(
			PATTERNS.length
		);
		expect( filter( 'my-patterns', start ) ).toHaveLength(
			PATTERNS.length
		);
	} );
} );
