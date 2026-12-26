import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { setContentStates } from '../../utils/content-states';
import {
	getDesignedState,
	getDesignedStateOfPosts,
	withDesignedState,
} from '../designed-state';

const getState = (
	selected: string,
	selectedBlockStyleState: object | null | undefined
) =>
	( {
		blocks: {
			byClientId: new Map( [
				[ 'query', {} ],
				[ 'hint', {} ],
				[ 'other', {} ],
			] ),
			parents: new Map( [
				[ 'hint', 'query' ],
				[ 'query', '' ],
				[ 'other', '' ],
			] ),
		},
		selection: { selectionStart: { clientId: selected } },
		selectedBlockStyleState,
	} ) as any;

const noResults = {
	clientId: 'query',
	value: { viewport: 'default', custom: '-no-results', pseudo: 'default' },
};

describe( 'getDesignedState', () => {
	it( 'is for the block and what is in it', () => {
		const state = getState( 'query', noResults );
		const designed = {
			clientId: 'query',
			name: '-no-results',
			isOfPost: false,
		};
		expect( getDesignedState( state, 'query' ) ).toEqual( designed );
		expect( getDesignedState( state, 'hint' ) ).toEqual( designed );
		expect( getDesignedState( state, 'other' ) ).toBeNull();
	} );

	it( 'is nothing for other states', () => {
		const value = {
			...noResults.value,
			custom: 'default',
			pseudo: ':hover',
		};
		for ( const selectedState of [ null, { clientId: 'query', value } ] ) {
			expect(
				getDesignedState( getState( 'query', selectedState ), 'query' )
			).toBeNull();
		}
	} );
} );

describe( 'withDesignedState', () => {
	// The reducer of the store forgets the state with each new selection.
	const select = ( clientId: string, before: object = noResults ) =>
		withDesignedState( () => getState( clientId, null ) )(
			getState( 'query', before ),
			{ type: 'TEST' } as any
		).selectedBlockStyleState;

	it( 'keeps the state while the selection stays in the block', () => {
		expect( select( 'hint' ) ).toBe( noResults );
	} );

	it( 'ends with the selection of another block', () => {
		expect( select( 'other' ) ).toBeNull();
	} );

	it( 'leaves other states alone', () => {
		const value = { ...noResults.value, custom: 'default' };
		expect( select( 'hint', { clientId: 'query', value } ) ).toBeNull();
	} );
} );

describe( 'a state of a post', () => {
	const over = {
		clientId: 'title',
		value: { viewport: 'default', custom: '-over', pseudo: 'default' },
	};
	const getList = ( selected: string, designed: object | null ) => {
		const names = {
			list: 'core/post-template',
			title: 'core/post-title',
			text: 'core/paragraph',
			other: 'core/paragraph',
		};
		return {
			blocks: {
				byClientId: new Map(
					Object.entries( names ).map( ( [ id, name ] ) => [
						id,
						{ name },
					] )
				),
				parents: new Map( [
					[ 'title', 'list' ],
					[ 'text', 'list' ],
					[ 'list', '' ],
					[ 'other', '' ],
				] ),
			},
			selection: { selectionStart: { clientId: selected } },
			selectedBlockStyleState: designed,
		} as any;
	};

	beforeAll( () =>
		setContentStates( [
			{ name: '-over', label: 'Over', postTypes: [], needsText: true },
		] )
	);
	afterAll( () => setContentStates() );

	it( 'is the one of all blocks that show the post', () => {
		const state = getList( 'title', over );
		expect( getDesignedState( state, 'text' )?.isOfPost ).toBe( true );
		expect( getDesignedState( state, 'other' ) ).toBeNull();
		expect( getDesignedStateOfPosts( state, 'list' ) ).toBe( '-over' );
	} );

	it( 'goes on with the next block of the card', () => {
		const select = ( clientId: string ) =>
			withDesignedState( () => getList( clientId, null ) )(
				getList( 'title', over ),
				{ type: 'TEST' } as any
			).selectedBlockStyleState;
		expect( select( 'text' ) ).toMatchObject( {
			clientId: 'text',
			value: { custom: '-over' },
		} );
		expect( select( 'other' ) ).toBeNull();
	} );
} );
