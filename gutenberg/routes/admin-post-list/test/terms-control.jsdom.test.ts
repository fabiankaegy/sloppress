import { describe, expect, it } from 'vitest';
import { getTermChanges } from '../terms-control';

describe( 'getTermChanges', () => {
	const food = { id: 1, name: 'Food' };
	const drinks = { id: 2, name: 'Drinks' };

	it( 'has what is new and what is gone, and not what stays', () => {
		expect(
			getTermChanges( [ drinks, { name: 'Tea' } ], [ food, drinks ] )
		).toEqual( { add: [ 'Tea' ], remove: [ 1 ] } );
		expect( getTermChanges( [ food ], [] ) ).toEqual( {
			add: [ 1 ],
			remove: [],
		} );
	} );

	it( 'is empty when someone takes a change back', () => {
		expect( getTermChanges( [ drinks, food ], [ food, drinks ] ) ).toEqual(
			{ add: [], remove: [] }
		);
	} );
} );
