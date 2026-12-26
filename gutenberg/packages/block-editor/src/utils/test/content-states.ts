import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import {
	getContentStateTaxonomies,
	getNameOfTermState,
	getNamesOfContentStates,
	getStatesOfSingleBlock,
	getTermState,
	isHiddenInPost,
	isInContentState,
	removeStylesOfContentState,
	setContentStates,
} from '../content-states';

const state = ( name: string, label: string ) => ( {
	name,
	label,
	postTypes: [ 'post' ],
	needsText: false,
} );

beforeAll( () =>
	setContentStates(
		[ state( '-events-over', 'Over' ), state( '-first', 'First' ) ],
		[
			{ name: 'category', label: 'Categories', postTypes: [ 'post' ] },
			{ name: 'genre', label: 'Genres', postTypes: [ 'book' ] },
			{ name: 'genre_group', label: 'Groups', postTypes: [ 'book' ] },
		]
	)
);
afterAll( () => setContentStates() );

describe( 'states of terms', () => {
	it( 'has the same name for the same terms', () => {
		const [ news, opinion ] = [
			{ id: 1, slug: 'news' },
			{ id: 2, slug: 'opinion' },
		];
		const name = '-category-news--opinion';
		expect( getNameOfTermState( 'category', [ news, opinion ] ) ).toBe(
			name
		);
		expect( getNameOfTermState( 'category', [ opinion, news ] ) ).toBe(
			name
		);
	} );

	it( 'uses the ID when the slug has other letters', () => {
		expect(
			getNameOfTermState( 'genre_group', [
				{ id: 7, slug: '%e6%96%b0' },
			] )
		).toBe( '-genre-group-id-7' );
	} );

	it( 'finds the taxonomy with the longest name', () => {
		expect( getTermState( '-genre-group-poems' )?.label ).toBe(
			'Groups: poems'
		);
		expect( getTermState( '-genre-poems' )?.label ).toBe( 'Genres: poems' );
	} );

	it( 'is nothing without a term or a taxonomy', () => {
		for ( const name of [
			undefined,
			'-category-',
			'-category-news--',
			'-color-red',
		] ) {
			expect( getTermState( name ) ).toBeUndefined();
		}
	} );

	it( 'needs only one of several terms', () => {
		const name = '-category-news--opinion';
		expect( isInContentState( name, [ '-category-opinion' ] ) ).toBe(
			true
		);
		expect( isInContentState( name, [ '-category-sport' ] ) ).toBe( false );
	} );

	it( 'returns the same object, because it goes through useSelect()', () => {
		const getName = () => 'News';
		expect( getTermState( '-category-news', getName ) ).toBe(
			getTermState( '-category-news', getName )
		);
	} );

	it( 'has the taxonomies of a post type', () => {
		expect(
			getContentStateTaxonomies( 'book' ).map( ( { name } ) => name )
		).toEqual( [ 'genre', 'genre_group' ] );
	} );
} );

it( 'puts the states in the order in which they count', () => {
	const names = getStatesOfSingleBlock( 'core/paragraph', {
		'-category-a': {},
		'-category-b': {},
		'@mobile': { '-category-a--b': {} },
	} ).map( ( { name } ) => name );
	expect( names ).toEqual( [
		'-category-a--b',
		'-category-b',
		'-category-a',
		'-events-over',
		'-first',
	] );
} );

it( 'finds the states that a block has a design for', () => {
	expect(
		getNamesOfContentStates( {
			style: {
				color: {},
				'-events-over': {},
				'-unknown': {},
				'@mobile': { '-first': {} },
			},
			metadata: {
				blockVisibility: {
					states: { post: { '-category-news': true } },
				},
			},
		} as any )
	).toEqual( [ '-events-over', '-first', '-category-news' ] );
} );

describe( 'isHiddenInPost', () => {
	const isHidden = ( post: object, states: string[] ) =>
		isHiddenInPost(
			{ metadata: { blockVisibility: { states: { post } } } } as any,
			states
		);

	it( 'hides a block in a state, or in all others', () => {
		expect( isHidden( { '-first': false }, [ '-first' ] ) ).toBe( true );
		expect( isHidden( { '-first': false }, [] ) ).toBe( false );
		expect( isHidden( { '-first': true }, [ '-first' ] ) ).toBe( false );
		expect( isHidden( { '-first': true }, [] ) ).toBe( true );
	} );

	it( 'hides it when one state says so, and another one shows it', () => {
		const post = { '-first': true, '-events-over': false };
		expect( isHidden( post, [ '-first', '-events-over' ] ) ).toBe( true );
	} );
} );

it( 'removes a state, also for one screen size', () => {
	expect(
		removeStylesOfContentState(
			{ color: 1, '-first': 2, '@mobile': { '-first': 3, color: 4 } },
			'-first'
		)
	).toEqual( { color: 1, '@mobile': { '-first': undefined, color: 4 } } );
} );
