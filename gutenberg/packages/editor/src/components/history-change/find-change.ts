import { isShallowEqualObjects } from '@wordpress/is-shallow-equal';

/** What a comparison needs of a block. */
export interface BlockNode {
	clientId: string;
	name: string;
	attributes: Record< string, unknown >;
	innerBlocks: BlockNode[];
}

export interface BlockChange {
	/** The blocks that are different or new, in their order. */
	clientIds: string[];
	/** How many blocks are gone. */
	removed: number;
	/** The block next to the first place where one is gone. */
	neighbor?: string;
}

const NO_CHANGE: BlockChange = { clientIds: [], removed: 0 };

function isEqual( a: BlockNode, b: BlockNode ): boolean {
	return (
		a.name === b.name &&
		isShallowEqualObjects( a.attributes, b.attributes ) &&
		a.innerBlocks.length === b.innerBlocks.length &&
		a.innerBlocks.every( ( block, index ) =>
			isEqual( block, b.innerBlocks[ index ] )
		)
	);
}

/**
 * Finds what is different between two states of the blocks.
 *
 * It compares what the blocks are and not their client IDs, because blocks of
 * another entity, such as the content of a post in its template, can get new
 * ones with each change that comes from outside of the editor.
 *
 * @param before The blocks before the change.
 * @param after  The blocks after it.
 * @param parent The client ID of the block that contains them.
 * @return The change.
 */
export function findChange(
	before: BlockNode[],
	after: BlockNode[],
	parent?: string
): BlockChange {
	let start = 0;
	while (
		start < before.length &&
		start < after.length &&
		isEqual( before[ start ], after[ start ] )
	) {
		start++;
	}
	let end = 0;
	while (
		end < before.length - start &&
		end < after.length - start &&
		isEqual(
			before[ before.length - 1 - end ],
			after[ after.length - 1 - end ]
		)
	) {
		end++;
	}
	const old = before.slice( start, before.length - end );
	const current = after.slice( start, after.length - end );

	if ( ! current.length ) {
		return old.length
			? {
					clientIds: [],
					removed: old.length,
					neighbor:
						( after[ start ] ?? after[ start - 1 ] )?.clientId ??
						parent,
				}
			: NO_CHANGE;
	}

	if (
		old.length !== current.length ||
		old.some( ( { name }, index ) => name !== current[ index ].name )
	) {
		return {
			clientIds: current.map( ( { clientId } ) => clientId ),
			removed: 0,
		};
	}

	// The same blocks, so the change is in some of them, or deeper.
	return current.reduce< BlockChange >( ( change, block, index ) => {
		const next = isShallowEqualObjects(
			old[ index ].attributes,
			block.attributes
		)
			? findChange(
					old[ index ].innerBlocks,
					block.innerBlocks,
					block.clientId
				)
			: { clientIds: [ block.clientId ], removed: 0 };
		return {
			clientIds: [ ...change.clientIds, ...next.clientIds ],
			removed: change.removed + next.removed,
			neighbor: change.neighbor ?? next.neighbor,
		};
	}, NO_CHANGE );
}
