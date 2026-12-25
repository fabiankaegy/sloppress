/**
 * Finds the blocks that have the same place as a block in the other items of a
 * repeated structure, such as the buttons of all cards in a grid.
 */
import { canEditBlock, getBlockEditingMode } from './selectors';
import { getArrangement, isSimilar } from './content-areas';
import type { State } from './types';

type Attributes = Record< string, any >;

// Two blocks next to each other are often a pair, such as a filled and an
// outlined button, and so are two sections of a page.
const MIN_ITEMS_WITHOUT_STRUCTURE = 3;

// How many of the types of blocks two containers need to have in common.
const MIN_SHARED_TYPES = 0.5;

const getName = ( state: State, clientId: string ) =>
	state.blocks.byClientId.get( clientId )?.name ?? '';

const getAttributes = ( state: State, clientId: string ): Attributes =>
	state.blocks.attributes.get( clientId ) ?? {};

const getChildren = ( state: State, clientId: string ) =>
	state.blocks.order.get( clientId ) ?? [];

/**
 * Whether a container has mostly the same types of blocks in it as another one.
 *
 * @param state Block editor state.
 * @param a     Client ID of a container.
 * @param b     Client ID of the other container.
 * @return Whether they have enough in common.
 */
function sharesTypes( state: State, a: string, b: string ) {
	const getTypes = ( clientId: string ) =>
		new Set(
			getChildren( state, clientId ).map( ( id ) => getName( state, id ) )
		);
	const types = getTypes( a );
	const others = getTypes( b );
	const all = new Set( [ ...types, ...others ] );
	const shared = [ ...types ].filter( ( name ) => others.has( name ) );
	return shared.length / all.size >= MIN_SHARED_TYPES;
}

/**
 * Whether two blocks are the same kind of item.
 *
 * @param state      Block editor state.
 * @param a          Client ID of a block.
 * @param b          Client ID of the other block.
 * @param isArranged Whether they are in a row, a stack, or a grid.
 * @return Whether the blocks are of the same kind.
 */
function isSameKind( state: State, a: string, b: string, isArranged: boolean ) {
	if ( a === b ) {
		return true;
	}
	if ( getName( state, a ) !== getName( state, b ) ) {
		return false;
	}
	const isContainer = getChildren( state, a ).length > 0;
	if ( isContainer !== getChildren( state, b ).length > 0 ) {
		return false;
	}
	return (
		! isContainer ||
		( isSimilar( state, a, b, isArranged ) && sharesTypes( state, a, b ) )
	);
}

/**
 * Returns the blocks that are items together with a block, such as the cards of
 * a grid.
 *
 * @param state         Block editor state.
 * @param clientId      Client ID of the block.
 * @param parent        Client ID of its container.
 * @param hasInnerItems Whether something inside of the block repeats already.
 * @param holdsItems    Whether the block is the container of these items.
 * @return Client IDs of the items with the block itself, or undefined if it is
 *         none.
 */
function getItems(
	state: State,
	clientId: string,
	parent: string,
	hasInnerItems: boolean,
	holdsItems: boolean
): string[] | undefined {
	const siblings = getChildren( state, parent );
	const isArranged = !! getArrangement( state, parent );
	const isSame = ( id: string | undefined ) =>
		!! id && isSameKind( state, clientId, id, isArranged );

	if ( isArranged ) {
		const items = siblings.filter( isSame );
		const isStructure = getChildren( state, clientId ).length > 0;
		return items.length >= 2 &&
			( isStructure ||
				( items.length === siblings.length &&
					items.length >= MIN_ITEMS_WITHOUT_STRUCTURE ) )
			? items
			: undefined;
	}

	// Text below each other is an article, and not a list of items. The same
	// goes for the sections of a page: nobody expects that a change of one grid
	// is also for another one further down. Only rows that directly follow each
	// other are items, or several rows of columns that look like one grid.
	if (
		! getChildren( state, clientId ).length ||
		( hasInnerItems && ! holdsItems )
	) {
		return undefined;
	}
	let start = siblings.indexOf( clientId );
	let end = start;
	while ( isSame( siblings[ start - 1 ] ) ) {
		start--;
	}
	while ( isSame( siblings[ end + 1 ] ) ) {
		end++;
	}
	const items = siblings.slice( start, end + 1 );
	return items.length >= ( holdsItems ? 2 : MIN_ITEMS_WITHOUT_STRUCTURE )
		? items
		: undefined;
}

/**
 * Says how much speaks for two blocks having the same role in their containers.
 *
 * @param state      Block editor state.
 * @param a          Client ID of a block.
 * @param b          Client ID of the other block.
 * @param siblings   The blocks around the first one.
 * @param others     The blocks around the other one.
 * @param attributes The attributes that the first block had before the change.
 * @return The score.
 */
function getLikeness(
	state: State,
	a: string,
	b: string,
	siblings: string[],
	others: string[],
	attributes: Attributes = getAttributes( state, a )
) {
	const other = getAttributes( state, b );
	const getNeighbor = ( ids: string[], id: string, offset: number ) =>
		getName( state, ids[ ids.indexOf( id ) + offset ] );
	const isSameName =
		!! attributes.metadata?.name &&
		attributes.metadata.name === other.metadata?.name;
	const isSameLook = [
		'level',
		'className',
		'fontSize',
		'textColor',
		'backgroundColor',
		'style',
	].every(
		( key ) =>
			JSON.stringify( attributes[ key ] ) ===
			JSON.stringify( other[ key ] )
	);
	return (
		( isSameName ? 8 : 0 ) +
		( isSameLook ? 4 : 0 ) +
		( getNeighbor( siblings, a, -1 ) === getNeighbor( others, b, -1 )
			? 1
			: 0 ) +
		( getNeighbor( siblings, a, 1 ) === getNeighbor( others, b, 1 )
			? 1
			: 0 )
	);
}

/**
 * Returns the block that has the same role in another container.
 *
 * @param state      Block editor state.
 * @param clientId   Client ID of the block.
 * @param siblings   The blocks around it.
 * @param others     The blocks in the other container.
 * @param attributes The attributes that the block had before the change.
 * @return Client ID of the block, or undefined if the other container has none.
 */
function getCounterpart(
	state: State,
	clientId: string,
	siblings: string[],
	others: string[],
	attributes: Attributes
) {
	const isSameType = ( id: string ) =>
		getName( state, id ) === getName( state, clientId );
	const own = siblings.filter( isSameType );
	const candidates = others.filter( isSameType );
	const hasSameCount = own.length === candidates.length;

	const getScore = ( id: string, candidate: string ) =>
		getLikeness(
			state,
			id,
			candidate,
			siblings,
			others,
			id === clientId ? attributes : undefined
		) +
		( own.indexOf( id ) === candidates.indexOf( candidate )
			? // Without a missing or an additional block, the order says most.
				( hasSameCount && 2 ) || 0.5
			: 0 );
	const getBest = (
		ids: string[],
		getScoreOf: ( id: string ) => number
	): string | undefined =>
		ids.reduce< string | undefined >(
			( best, id ) =>
				best === undefined || getScoreOf( id ) > getScoreOf( best )
					? id
					: best,
			undefined
		);

	const best = getBest( candidates, ( id ) => getScore( clientId, id ) );
	// When another block fits it better, this one is missing over there.
	return best !== undefined &&
		getBest( own, ( id ) => getScore( id, best ) ) === clientId
		? best
		: undefined;
}

/**
 * Returns the blocks that match a block: the same type, in the same place of a
 * repeated structure. A block that the user may not style is left out.
 *
 * It looks at every block of the structure, so call it after a change, and not
 * in a component that renders while someone types.
 *
 * @param state      Block editor state.
 * @param clientId   Client ID of the block.
 * @param attributes The attributes that the block had before it changed.
 *                   They tell blocks apart when some are missing.
 * @return Client IDs of the matching blocks, without the block itself.
 */
export function getMatchingBlocks(
	state: State,
	clientId: string,
	attributes: Attributes = getAttributes( state, clientId )
): string[] {
	// The way from the block up to the post, or to the pattern or the template
	// part that it belongs to.
	const path: { clientId: string; parent: string; items?: string[] }[] = [];
	let current = clientId;
	while ( current && ! ( path.length && isEntityRoot( state, current ) ) ) {
		const parent = state.blocks.parents.get( current ) ?? '';
		const items = getItems(
			state,
			current,
			parent,
			path.some( ( step ) => step.items ),
			!! path[ 0 ]?.items
		);
		path.unshift( { clientId: current, parent, items } );
		current = parent;
	}

	// The same way down, but through all items where something repeats.
	let matches = [ path[ 0 ]?.parent ?? '' ];
	for ( const step of path ) {
		const isArranged = !! getArrangement( state, step.parent );
		const siblings = getChildren( state, step.parent );

		matches = matches.flatMap( ( container ) => {
			if ( container === step.parent ) {
				return step.items ?? [ step.clientId ];
			}
			const children = getChildren( state, container );
			if ( step.items ) {
				return children.filter( ( id ) =>
					isSameKind( state, step.clientId, id, isArranged )
				);
			}
			const counterpart = getCounterpart(
				state,
				step.clientId,
				siblings,
				children,
				step.clientId === clientId
					? attributes
					: getAttributes( state, step.clientId )
			);
			return counterpart ? [ counterpart ] : [];
		} );
	}

	return matches.filter(
		( id ) =>
			id !== clientId &&
			canEditBlock( state, id ) &&
			getBlockEditingMode( state, id ) === 'default'
	);
}

/**
 * Whether the blocks in a block belong to something else, such as a synced
 * pattern, a template part, or the content of the post in its template.
 *
 * @param state    Block editor state.
 * @param clientId Client ID of the block.
 * @return Whether another entity starts there.
 */
function isEntityRoot( state: State, clientId: string ) {
	return state.blocks.controlledInnerBlocks.has( clientId );
}
