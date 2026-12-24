import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import {
	registerBlockType,
	unregisterBlockType,
	type Block,
} from '@wordpress/blocks';
import { applyPatternChanges, getPatternChanges } from '../pattern-update';

let lastId = 0;
const block = (
	name: string,
	attributes: Record< string, unknown > = {},
	innerBlocks: Block[] = []
) =>
	( {
		name: `test/${ name }`,
		clientId: `block-${ ++lastId }`,
		isValid: true,
		attributes,
		innerBlocks,
	} ) as Block;
const text = ( content: string, attributes = {} ) =>
	block( 'text', { content, ...attributes } );

const toText = ( blocks: Block[] ): unknown[] =>
	blocks.map( ( { attributes, innerBlocks } ) =>
		innerBlocks.length ? toText( innerBlocks ) : attributes.content
	);

/**
 * Takes an update the way it is offered: everything that replaces nothing of the site.
 *
 * @param previous What the file had.
 * @param next     What it has now.
 * @param current  What the site has.
 */
function update( previous: Block[], next: Block[], current: Block[] ) {
	const changes = getPatternChanges( previous, next, current );
	const clean = changes.filter( ( { isConflict } ) => ! isConflict );
	return {
		changes,
		conflicts: changes.filter( ( { isConflict } ) => isConflict ),
		result: applyPatternChanges( current, clean ),
		all: applyPatternChanges( current, changes ),
	};
}

describe( 'pattern updates', () => {
	const names = [ 'test/text', 'test/group' ];

	beforeAll( () => {
		for ( const name of names ) {
			registerBlockType( name, {
				apiVersion: 3,
				title: name,
				category: 'text',
				attributes: {
					content: { type: 'string', role: 'content' },
					url: { type: 'string', role: 'content' },
					backgroundColor: { type: 'string' },
					style: { type: 'object' },
				},
				save: () => null,
			} );
		}
	} );

	afterAll( () => names.forEach( ( name ) => unregisterBlockType( name ) ) );

	it( 'combines changes to different blocks', () => {
		const { changes, result } = update(
			[ text( 'Title' ), text( 'Text' ) ],
			[ text( 'Title' ), text( 'New text' ) ],
			[ text( 'My title' ), text( 'Text' ) ]
		);

		expect( changes ).toHaveLength( 1 );
		expect( changes[ 0 ] ).toMatchObject( {
			type: 'content',
			attributes: { content: 'New text' },
			isConflict: false,
		} );
		expect( toText( result ) ).toEqual( [ 'My title', 'New text' ] );
	} );

	it( 'keeps what the site changed, unless someone chooses otherwise', () => {
		const { conflicts, result, all } = update(
			[ text( 'Title' ) ],
			[ text( 'New title' ) ],
			[ text( 'My title' ) ]
		);

		expect( conflicts ).toHaveLength( 1 );
		expect( toText( result ) ).toEqual( [ 'My title' ] );
		expect( toText( all ) ).toEqual( [ 'New title' ] );
	} );

	it( 'compares each value of an object', () => {
		const previous = { spacing: { padding: '1px', margin: '1px' } };
		const { changes, conflicts, result, all } = update(
			[ text( 'Title', { style: previous } ) ],
			[
				text( 'Title', {
					style: { spacing: { padding: '2px', margin: '2px' } },
					backgroundColor: 'grey',
				} ),
			],
			[
				text( 'Title', {
					style: {
						spacing: { padding: '3px', margin: '1px' },
						border: { width: '3px' },
					},
				} ),
			]
		);

		expect( changes.map( ( { type } ) => type ) ).toEqual( [
			'design',
			'design',
		] );
		expect( conflicts[ 0 ].attributes ).toEqual( {
			style: { spacing: { padding: '2px' } },
		} );
		expect( result[ 0 ].attributes ).toEqual( {
			content: 'Title',
			style: {
				spacing: { padding: '3px', margin: '2px' },
				border: { width: '3px' },
			},
			backgroundColor: 'grey',
		} );
		expect( all[ 0 ].attributes.style ).toEqual( {
			spacing: { padding: '2px', margin: '2px' },
			border: { width: '3px' },
		} );
	} );

	it( 'adds blocks next to the ones that they follow', () => {
		const { result } = update(
			[ text( 'A' ), block( 'group', {}, [ text( 'B' ) ] ), text( 'C' ) ],
			[
				text( 'First' ),
				text( 'A' ),
				text( 'After A' ),
				text( 'After that' ),
				block( 'group', {}, [ text( 'B' ), text( 'After B' ) ] ),
				text( 'C' ),
			],
			[
				text( 'A' ),
				text( 'Mine' ),
				block( 'group', {}, [ text( 'B' ), text( 'Mine too' ) ] ),
			]
		);

		expect( toText( result ) ).toEqual( [
			'First',
			'A',
			'After A',
			'After that',
			'Mine',
			[ 'B', 'After B', 'Mine too' ],
		] );
	} );

	it( 'adds a block after an earlier one if the site removed the closest', () => {
		const { result } = update(
			[ text( 'A' ), block( 'group' ) ],
			[ text( 'A' ), block( 'group' ), text( 'C' ) ],
			[ text( 'A' ), text( 'Mine' ) ]
		);

		expect( toText( result ) ).toEqual( [ 'A', 'C', 'Mine' ] );
	} );

	it( 'asks before it removes a block that the site changed', () => {
		const { changes, conflicts, result, all } = update(
			[ text( 'A' ), block( 'group', {}, [ text( 'B' ) ] ), text( 'C' ) ],
			[ text( 'C' ) ],
			[
				text( 'A' ),
				block( 'group', {}, [ text( 'My B' ) ] ),
				text( 'C' ),
			]
		);

		expect( changes.map( ( { type } ) => type ) ).toEqual( [
			'remove',
			'remove',
		] );
		expect( conflicts ).toHaveLength( 1 );
		expect( toText( result ) ).toEqual( [ [ 'My B' ], 'C' ] );
		expect( toText( all ) ).toEqual( [ 'C' ] );
	} );

	it( 'leaves out what the site did already', () => {
		const { changes } = update(
			[ text( 'A' ), text( 'B' ), text( 'C' ), text( 'D' ) ],
			[ text( 'New A' ), text( 'C' ), text( 'E' ) ],
			[ text( 'New A' ), text( 'C' ), text( 'E' ) ]
		);

		expect( changes ).toEqual( [] );
	} );

	it( 'does not bring back a block that the site removed', () => {
		const { changes } = update(
			[ text( 'A' ), text( 'B', { metadata: { name: 'B' } } ) ],
			[ text( 'A' ), text( 'New B', { metadata: { name: 'B' } } ) ],
			[ text( 'A' ) ]
		);

		expect( changes ).toEqual( [] );
	} );

	it( 'finds a block by what it has in common', () => {
		const { changes, result } = update(
			[ text( 'One two' ), text( 'Three four' ), text( 'Five six' ) ],
			[ text( 'New' ), text( 'Three four!' ), text( 'Five six' ) ],
			[ text( 'Mine' ), text( 'Three four' ), text( 'Five six mine' ) ]
		);

		expect( changes.map( ( { isConflict } ) => isConflict ) ).toEqual( [
			true,
			false,
		] );
		expect( toText( result ) ).toEqual( [
			'Mine',
			'Three four!',
			'Five six mine',
		] );
	} );

	it( 'finds a block by its name', () => {
		const named = ( name: string, content: string ) =>
			text( content, { metadata: { name } } );
		const { result } = update(
			[ named( 'Title', 'A' ), named( 'Text', 'B' ) ],
			[
				named( 'Eyebrow', 'New' ),
				named( 'Title', 'A2' ),
				named( 'Text', 'B' ),
			],
			[ named( 'Title', 'A' ), named( 'Text', 'My B' ) ]
		);

		expect( toText( result ) ).toEqual( [ 'New', 'A2', 'My B' ] );
	} );

	it( 'tells changes for instances from the design', () => {
		const { changes } = update(
			[ block( 'group' ) ],
			[
				block( 'group', {
					metadata: { slot: { type: 'free' } },
					backgroundColor: 'grey',
				} ),
			],
			[ block( 'group' ) ]
		);

		expect( changes.map( ( { type } ) => type ) ).toEqual( [
			'instances',
			'design',
		] );
	} );

	it( 'does not touch blocks that stay the same', () => {
		const current = [ block( 'group', {}, [ text( 'A' ) ] ), text( 'B' ) ];
		const { result } = update(
			[ block( 'group', {}, [ text( 'A' ) ] ), text( 'B' ) ],
			[ block( 'group', {}, [ text( 'A' ) ] ), text( 'B2' ) ],
			current
		);

		expect( result[ 0 ] ).toBe( current[ 0 ] );
		expect( result[ 1 ].clientId ).toBe( current[ 1 ].clientId );
	} );
} );
