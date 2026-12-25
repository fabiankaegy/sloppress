import { describe, expect, it } from 'vitest';
import { getDesignedState, withDesignedState } from '../designed-state';

const getState = (
	selected: string,
	selectedBlockStyleState: object | null | undefined
) =>
	( {
		blocks: {
			byClientId: new Map( [
				[ 'query', { name: 'core/query' } ],
				[ 'hint', {} ],
				[ 'other', {} ],
				[ 'message', {} ],
				[ 'text', {} ],
			] ),
			attributes: new Map( [
				[
					'message',
					{
						metadata: {
							blockVisibility: {
								states: {
									'core/query': {
										'-loading': true,
										'-error': true,
									},
								},
							},
						},
					},
				],
			] ),
			parents: new Map( [
				[ 'hint', 'query' ],
				[ 'query', '' ],
				[ 'other', '' ],
				[ 'message', 'query' ],
				[ 'text', 'message' ],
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
		const designed = { clientId: 'query', name: '-no-results' };
		expect( getDesignedState( state, 'query' ) ).toEqual( designed );
		expect( getDesignedState( state, 'hint' ) ).toEqual( designed );
		expect( getDesignedState( state, 'other' ) ).toBeNull();
	} );

	it( 'is the space of a block, too', () => {
		const value = {
			custom: 'default',
			pseudo: 'default',
			space: '@narrow',
		};
		const state = getState( 'query', { clientId: 'query', value } );
		expect( getDesignedState( state, 'hint' ) ).toEqual( {
			clientId: 'query',
			name: '@narrow',
		} );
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

	it( 'starts the state that the selected block needs to show', () => {
		// Also for what is in that block.
		for ( const clientId of [ 'message', 'text' ] ) {
			expect( select( clientId ) ).toMatchObject( {
				clientId: 'query',
				value: { custom: '-loading' },
			} );
		}
		// It shows in this one, too.
		const error = {
			clientId: 'query',
			value: { ...noResults.value, custom: '-error' },
		};
		expect( select( 'text', error ) ).toBe( error );
	} );

	it( 'leaves other states alone', () => {
		const value = { ...noResults.value, custom: 'default' };
		expect( select( 'hint', { clientId: 'query', value } ) ).toBeNull();
	} );
} );
