import { describe, expect, it } from 'vitest';
import { findChange, type BlockNode } from '../find-change';

let count = 0;
const block = (
	content: string,
	innerBlocks: BlockNode[] = [],
	name = 'core/paragraph'
): BlockNode => ( {
	clientId: `${ content }-${ ++count }`,
	name,
	attributes: { content },
	innerBlocks,
} );
const group = ( content: string, innerBlocks: BlockNode[] ) =>
	block( content, innerBlocks, 'core/group' );

describe( 'findChange', () => {
	it( 'finds nothing when only the client IDs are different', () => {
		expect(
			findChange(
				[ block( 'a' ), group( 'g', [ block( 'b' ) ] ) ],
				[ block( 'a' ), group( 'g', [ block( 'b' ) ] ) ]
			)
		).toEqual( { clientIds: [], removed: 0 } );
	} );

	it( 'finds the innermost block that is different', () => {
		const changed = block( 'new' );
		expect(
			findChange(
				[ block( 'a' ), group( 'g', [ block( 'b' ), block( 'c' ) ] ) ],
				[ block( 'a' ), group( 'g', [ block( 'b' ), changed ] ) ]
			).clientIds
		).toEqual( [ changed.clientId ] );
	} );

	it( 'finds all blocks that a step has changed', () => {
		const first = block( 'x' );
		const last = block( 'z' );
		expect(
			findChange(
				[ block( 'a' ), block( 'b' ), block( 'c' ) ],
				[ first, block( 'b' ), last ]
			).clientIds
		).toEqual( [ first.clientId, last.clientId ] );
	} );

	it( 'finds blocks that are back', () => {
		const back = [ block( 'b' ), block( 'c' ) ];
		expect(
			findChange(
				[ block( 'a' ), block( 'd' ) ],
				[ block( 'a' ), ...back, block( 'd' ) ]
			).clientIds
		).toEqual( back.map( ( { clientId } ) => clientId ) );
	} );

	it( 'says how many blocks are gone, and what is next to them', () => {
		const after = block( 'd' );
		expect(
			findChange(
				[ block( 'a' ), block( 'b' ), block( 'c' ), block( 'd' ) ],
				[ block( 'a' ), after ]
			)
		).toEqual( { clientIds: [], removed: 2, neighbor: after.clientId } );
	} );

	it( 'takes the block around one that was the last in it', () => {
		const empty = group( 'g', [] );
		expect(
			findChange( [ group( 'g', [ block( 'a' ) ] ) ], [ empty ] )
		).toEqual( { clientIds: [], removed: 1, neighbor: empty.clientId } );
	} );
} );
