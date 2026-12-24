import { describe, expect, it } from 'vitest';
import type { Post } from '@wordpress/core-data';
import type { Action, Field } from '@wordpress/dataviews';
import { getListActions, isolateField } from '../registered-parts';
import type { Row, ScreenData } from '../screen-data';

const post = { id: 1 } as Post;
const screen = {
	removed: { columns: [], views: [], bulkActions: [ 'move-to-trash' ] },
} as unknown as ScreenData;

const getAction = ( id: string, registeredBy: string, props = {} ) =>
	( {
		id,
		label: id,
		origin: { registeredBy },
		isPrimary: true,
		supportsBulk: true,
		callback: () => {},
		...props,
	} ) as Action< Post >;

describe( 'getListActions', () => {
	it( 'shows the primary actions of plugins on the row', () => {
		const actions = getListActions(
			[
				getAction( 'view-post', 'core' ),
				getAction( 'acme/approve', 'acme' ),
			],
			screen,
			{}
		);
		expect( actions.map( ( { isPrimary } ) => isPrimary ) ).toEqual( [
			false,
			true,
		] );
	} );

	it( 'leaves out what a plugin removes with the classic hooks', () => {
		const rows = {
			1: { cells: {}, actions: {}, removedActions: [ 'view-post' ] },
		} as Record< string, Row >;
		const [ view, trash ] = getListActions(
			[
				getAction( 'view-post', 'core' ),
				getAction( 'move-to-trash', 'core' ),
			],
			screen,
			rows
		);
		expect( view.isEligible?.( post ) ).toBe( false );
		expect( view.isEligible?.( { ...post, id: 2 } ) ).toBe( true );
		expect( view.supportsBulk ).toBe( true );
		expect( trash.isEligible?.( post ) ).toBe( true );
		expect( trash.supportsBulk ).toBe( false );
	} );

	it( 'hides an action that fails', () => {
		const [ action ] = getListActions(
			[
				getAction( 'acme/broken', 'acme', {
					isEligible: () => {
						throw new Error( 'broken' );
					},
				} ),
			],
			screen,
			{}
		);
		expect( action.isEligible?.( post ) ).toBe( false );
		expect( console ).toHaveErrored();
	} );
} );

describe( 'isolateField', () => {
	const getField = ( registeredBy: string ) =>
		( {
			id: 'acme/words',
			origin: { registeredBy },
			render: () => null,
		} ) as unknown as Field< Post >;

	it( 'returns the same field each time', () => {
		const field = getField( 'acme' );
		expect( isolateField( field ) ).toBe( isolateField( field ) );
		const coreField = getField( 'core' );
		expect( isolateField( coreField ) ).toBe( coreField );
	} );
} );
