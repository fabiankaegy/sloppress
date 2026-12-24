/**
 * Compares a synced pattern that was changed on a site with a new version of its file.
 *
 * There are three versions: what the file had when the site changed the pattern, what it
 * has now, and what the site has. Each difference between the first two is a change that
 * the site can take, and the third one tells whether that would replace something that
 * was changed on the site.
 */
import { getBlockAttributesNamesByRole, type Block } from '@wordpress/blocks';
import {
	applyChanges,
	getChanges,
	isEmpty,
	isObject,
	type Attributes,
} from './pattern-options';

export type PatternChangeType =
	'add' | 'remove' | 'content' | 'design' | 'instances';

export interface PatternChange {
	id: string;
	type: PatternChangeType;
	/** The block to add, or the one that changes. */
	block: Block;
	/** Whether this replaces something that was changed on the site. */
	isConflict: boolean;
	/** Changes for `applyChanges()`. */
	attributes?: Attributes;
	/** Client ID of the block that gets a new one, or `undefined` for the pattern itself. */
	parentId?: string;
	/** Client IDs of the blocks that a new one can come after, the closest one first. */
	after?: string[];
}

const getName = ( { attributes }: Block ) =>
	( attributes.metadata as { name?: string } | undefined )?.name;

const getContent = ( { name, attributes, innerBlocks }: Block ): unknown => [
	name,
	attributes,
	innerBlocks.map( getContent ),
];

const isSame = ( a: Block, b: Block ) =>
	JSON.stringify( getContent( a ) ) === JSON.stringify( getContent( b ) );

/**
 * Collects the words in the attributes of a block and of the blocks in it.
 *
 * @param block The block.
 *
 * @return Each word once.
 */
function getWords( block: Block ) {
	const words = new Set< string >();
	// Goes through all values, however deep they are.
	JSON.stringify( getContent( block ), ( key, value ) => {
		if ( typeof value !== 'object' ) {
			String( value )
				.split( /\s+/ )
				.forEach( ( word ) => words.add( word ) );
		}
		return value;
	} );
	return words;
}

/**
 * Finds out which blocks of two versions are the same block. Blocks have no ID that stays
 * the same between versions, so this looks for the pairs that have the most in common,
 * without changing the order.
 *
 * @param from Blocks of one version.
 * @param to   Blocks of the other version.
 *
 * @return The blocks of the first version that still exist, with their new version.
 */
function matchBlocks( from: Block[], to: Block[] ) {
	const fromWords = from.map( getWords );
	const toWords = to.map( getWords );
	const getScore = ( i: number, j: number ) => {
		if ( from[ i ].name !== to[ j ].name ) {
			return 0;
		}
		const common = [ ...fromWords[ i ] ].filter( ( word ) =>
			toWords[ j ].has( word )
		).length;
		const name = getName( from[ i ] );
		return (
			// The share of words that are in both.
			( 2 * common ) / ( fromWords[ i ].size + toWords[ j ].size ) +
			// Instances find their content by this name, so it rarely changes.
			( name && name === getName( to[ j ] ) ? 2 : 0 )
		);
	};

	// The best score of what comes after each pair.
	const scores = Array.from( { length: from.length + 1 }, () =>
		new Array< number >( to.length + 1 ).fill( 0 )
	);
	for ( let i = from.length - 1; i >= 0; i-- ) {
		for ( let j = to.length - 1; j >= 0; j-- ) {
			const score = getScore( i, j );
			scores[ i ][ j ] = Math.max(
				scores[ i + 1 ][ j ],
				scores[ i ][ j + 1 ],
				score && score + scores[ i + 1 ][ j + 1 ]
			);
		}
	}

	const matches = new Map< Block, Block >();
	let i = 0;
	let j = 0;
	while ( i < from.length && j < to.length ) {
		if ( scores[ i ][ j ] === scores[ i + 1 ][ j ] ) {
			i++;
		} else if ( scores[ i ][ j ] === scores[ i ][ j + 1 ] ) {
			j++;
		} else {
			matches.set( from[ i++ ], to[ j++ ] );
		}
	}
	return matches;
}

/**
 * Splits changes by whether the site changed the same values.
 *
 * @param changes     Changes of the file.
 * @param siteChanges Changes of the site.
 *
 * @return Both kinds. What the site has already is in neither of them.
 */
function splitChanges( changes: Attributes, siteChanges: Attributes ) {
	const clean: Attributes = {};
	const conflicts: Attributes = {};
	for ( const [ key, change ] of Object.entries( changes ) ) {
		const siteChange = siteChanges[ key ];
		if ( siteChange === undefined ) {
			clean[ key ] = change;
		} else if ( isObject( change ) && isObject( siteChange ) ) {
			const nested = splitChanges( change, siteChange );
			if ( ! isEmpty( nested.clean ) ) {
				clean[ key ] = nested.clean;
			}
			if ( ! isEmpty( nested.conflicts ) ) {
				conflicts[ key ] = nested.conflicts;
			}
		} else if (
			JSON.stringify( change ) !== JSON.stringify( siteChange )
		) {
			conflicts[ key ] = change;
		}
	}
	return { clean, conflicts };
}

/**
 * Groups changes of a block by what they mean for people.
 *
 * @param block   The block.
 * @param changes Changes of its attributes.
 *
 * @return Changes by type.
 */
function groupChanges( block: Block, changes: Attributes ) {
	const content = [
		...getBlockAttributesNamesByRole( block.name, 'content' ),
		// What an instance of another pattern has in it.
		...( block.name === 'core/block' ? [ 'content', 'slots' ] : [] ),
	];
	const groups: Partial< Record< PatternChangeType, Attributes > > = {};
	for ( const [ key, change ] of Object.entries( changes ) ) {
		let type: PatternChangeType = 'design';
		if ( key === 'metadata' ) {
			type = 'instances';
		} else if ( content.includes( key ) ) {
			type = 'content';
		}
		groups[ type ] = { ...groups[ type ], [ key ]: change };
	}
	return Object.entries( groups ) as Array<
		[ PatternChangeType, Attributes ]
	>;
}

/**
 * Lists what a new version of the file changes, compared to the one that the site is
 * based on.
 *
 * Changes to blocks that the site removed are left out, and so are changes that the site
 * made too.
 *
 * @param previous What the file had when the site changed the pattern.
 * @param next     What the file has now.
 * @param current  What the site has.
 * @param parentId Client ID of the block on the site that these are in.
 *
 * @return The changes, in the order of the blocks.
 */
export function getPatternChanges(
	previous: Block[],
	next: Block[],
	current: Block[],
	parentId?: string
): PatternChange[] {
	const nextByPrevious = matchBlocks( previous, next );
	const currentByPrevious = matchBlocks( previous, current );
	const previousByNext = new Map(
		Array.from( nextByPrevious, ( [ from, to ] ) => [ to, from ] )
	);
	const addedOnSite = new Set( current );
	currentByPrevious.forEach( ( block ) => addedOnSite.delete( block ) );

	const changes: PatternChange[] = [];

	// Adds the blocks that the file removed from one position on.
	const addRemoved = ( index: number ) => {
		for (
			let block = previous[ index ];
			block && ! nextByPrevious.has( block );
			block = previous[ ++index ]
		) {
			const target = currentByPrevious.get( block );
			if ( target ) {
				changes.push( {
					id: `remove-${ target.clientId }`,
					type: 'remove',
					block: target,
					isConflict: ! isSame( target, block ),
				} );
			}
		}
	};
	addRemoved( 0 );

	let after: string[] = [];
	for ( const block of next ) {
		const before = previousByNext.get( block );
		const target = before && currentByPrevious.get( before );
		if ( before && target ) {
			after = [ target.clientId, ...after ];
			const { clean, conflicts } = splitChanges(
				getChanges( before.attributes, block.attributes ),
				getChanges( before.attributes, target.attributes )
			);
			for ( const isConflict of [ false, true ] ) {
				for ( const [ type, attributes ] of groupChanges(
					target,
					isConflict ? conflicts : clean
				) ) {
					changes.push( {
						id: `${ type }-${ isConflict }-${ target.clientId }`,
						type,
						block: target,
						isConflict,
						attributes,
					} );
				}
			}
			changes.push(
				...getPatternChanges(
					before.innerBlocks,
					block.innerBlocks,
					target.innerBlocks,
					target.clientId
				)
			);
		} else if ( ! before ) {
			const same = [ ...addedOnSite ].find( ( added ) =>
				isSame( added, block )
			);
			if ( same ) {
				addedOnSite.delete( same );
				after = [ same.clientId, ...after ];
				continue;
			}
			changes.push( {
				id: `add-${ block.clientId }`,
				type: 'add',
				block,
				isConflict: false,
				parentId,
				after,
			} );
			after = [ block.clientId, ...after ];
		}
		if ( before ) {
			addRemoved( previous.indexOf( before ) + 1 );
		}
	}

	return changes;
}

/**
 * Takes changes of the file into the pattern of the site.
 *
 * @param blocks   What the site has.
 * @param changes  The changes to take, from `getPatternChanges()`.
 * @param parentId Client ID of the block that these are in.
 *
 * @return The blocks. The ones that do not change stay the same objects.
 */
export function applyPatternChanges(
	blocks: Block[],
	changes: PatternChange[],
	parentId?: string
): Block[] {
	if ( ! changes.length ) {
		return blocks;
	}

	const result = blocks.flatMap( ( block ) => {
		const own = changes.filter(
			( change ) =>
				change.type !== 'add' &&
				change.block.clientId === block.clientId
		);
		if ( own.some( ( { type } ) => type === 'remove' ) ) {
			return [];
		}
		const innerBlocks = applyPatternChanges(
			block.innerBlocks,
			changes,
			block.clientId
		);
		return ! own.length &&
			innerBlocks.every(
				( inner, index ) => inner === block.innerBlocks[ index ]
			) &&
			innerBlocks.length === block.innerBlocks.length
			? block
			: {
					...block,
					attributes: own.reduce< Attributes >(
						( attributes, change ) =>
							applyChanges( attributes, change.attributes! ),
						block.attributes
					),
					innerBlocks,
				};
	} );

	for ( const change of changes ) {
		if ( change.type === 'add' && change.parentId === parentId ) {
			const previousId = change.after!.find( ( id ) =>
				result.some( ( { clientId } ) => clientId === id )
			);
			result.splice(
				result.findIndex(
					( { clientId } ) => clientId === previousId
				) + 1,
				0,
				change.block
			);
		}
	}
	return result;
}
