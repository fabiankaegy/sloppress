/**
 * States of the post that a block shows, such as an event that is sold out. PHP registers them for the
 * whole site, with `wp_register_content_state()`, so they are the same for every editor on the page,
 * like block types.
 */
import type { ComponentType } from 'react';
import type { select as globalSelect } from '@wordpress/data';
import { getBlockCustomStates } from '../hooks/custom-states';
import type { BlockCustomState } from '../hooks/custom-states';
import type { BlockAttributes, State } from '../store/types';

export interface ContentState {
	/** Name of the state in the attributes of blocks, such as `-events-sold-out`. */
	name: string;
	/** Name for people. */
	label: string;
	/** Post types that can be in the state. */
	postTypes: string[];
	/** Whether people have to know about the state, so that it also needs a text. */
	needsText: boolean;
	/** For a field that is empty, the key of its meta. */
	metaKey?: string;
	/** For a state of terms, the single states of which one is enough, such as `-category-news`. */
	anyOf?: string[];
}

/** A taxonomy. Its terms are states of posts too. */
export interface ContentStateTaxonomy {
	name: string;
	label: string;
	postTypes: string[];
}

/**
 * What the editor knows about posts. This package makes no requests.
 */
export interface ContentStatesSetting {
	/** Whether someone edits a pattern, whose blocks can show any post. */
	isPattern: boolean;
	/** Returns the names of the states that a post is in, or undefined while it loads. */
	selectStates: (
		select: typeof globalSelect,
		postType: string,
		postId: number
	) => string[] | undefined;
	/** Returns the ID of a post that is in a state, or null when there is none. */
	selectExample: (
		select: typeof globalSelect,
		postType: string,
		name: string
	) => number | null | undefined;
	/** Returns the name of a term for people, or undefined while it loads. */
	selectTermName: (
		select: typeof globalSelect,
		taxonomy: string,
		term: string
	) => string | undefined;
	/** A dialog to choose one or several terms. */
	TermsDialog: ComponentType< {
		taxonomies: ContentStateTaxonomy[];
		onSelect: ( name: string ) => void;
		onClose: () => void;
	} >;
}

let contentStates: ContentState[] = [];
let taxonomies: ContentStateTaxonomy[] = [];
const termStates = new Map< string, ContentState >();

/**
 * Says which states posts can be in.
 *
 * @param states            The states, in the order of their styles.
 * @param stateOfTaxonomies The taxonomies whose terms are states too.
 */
export function setContentStates(
	states: ContentState[] = [],
	stateOfTaxonomies: ContentStateTaxonomy[] = []
) {
	contentStates = states;
	taxonomies = stateOfTaxonomies;
}

export const getContentStates = () => contentStates;

/**
 * Returns the taxonomies whose terms are states of a post type.
 *
 * @param postType The post type. Without one, all taxonomies.
 */
export const getContentStateTaxonomies = ( postType?: string ) =>
	taxonomies.filter(
		( { postTypes } ) =>
			postTypes.length > 0 &&
			( ! postType || postTypes.includes( postType ) )
	);

const getTermPrefix = ( taxonomy: string ) =>
	`-${ taxonomy.replaceAll( '_', '-' ) }-`;

/**
 * Returns the name of the state in which a post has one of several terms.
 *
 * Mirror of `_wp_get_term_in_content_state()`.
 *
 * @param taxonomy Name of the taxonomy.
 * @param terms    The terms.
 */
export const getNameOfTermState = (
	taxonomy: string,
	terms: { id: number; slug: string }[]
) =>
	getTermPrefix( taxonomy ) +
	terms
		.map( ( { id, slug } ) =>
			/^[a-z0-9]+(-[a-z0-9]+)*$/.test( slug ) ? slug : `id-${ id }`
		)
		.sort()
		.join( '--' );

/**
 * Returns the state in which a post has a term, or one of several. Nobody registers these.
 *
 * @param name        Name of the state, such as `-category-news--opinion`.
 * @param getTermName Returns the name of a term for people. Without it, it is the last known one.
 */
export function getTermState(
	name?: string,
	getTermName?: ( taxonomy: string, term: string ) => string | undefined
): ContentState | undefined {
	if ( ! name?.startsWith( '-' ) ) {
		return undefined;
	}
	// Of the taxonomies `genre` and `genre-group`, the longer name counts.
	const taxonomy = taxonomies
		.filter( ( item ) => name.startsWith( getTermPrefix( item.name ) ) )
		.sort( ( a, b ) => b.name.length - a.name.length )[ 0 ];
	const prefix = taxonomy && getTermPrefix( taxonomy.name );
	const terms = prefix ? name.slice( prefix.length ).split( '--' ) : [];
	if ( ! taxonomy || terms.includes( '' ) ) {
		return undefined;
	}
	const known = termStates.get( name );
	if ( known && ! getTermName ) {
		return known;
	}
	const label = `${ taxonomy.label }: ${ terms
		.map( ( term ) => getTermName?.( taxonomy.name, term ) ?? term )
		.join( ', ' ) }`;
	if ( known?.label === label ) {
		return known;
	}
	// The same object as long as it is the same state, because it goes through `useSelect()`.
	const state = {
		name,
		label,
		postTypes: taxonomy.postTypes,
		needsText: false,
		anyOf: terms.map( ( term ) => prefix + term ),
	};
	termStates.set( name, state );
	return state;
}

/**
 * Returns the names of the states in the styles of a block, also of those for a screen size.
 *
 * @param style The styles.
 */
const getNamesInStyle = ( style: unknown ): string[] =>
	isObject( style )
		? Object.entries( style ).flatMap( ( [ key, value ] ) => {
				if ( ! isObject( value ) ) {
					return [];
				}
				return key.startsWith( '@' )
					? Object.keys( value ).filter( ( name ) =>
							name.startsWith( '-' )
						)
					: [ key ].filter( ( name ) => name.startsWith( '-' ) );
			} )
		: [];

/**
 * Returns the states of terms in the styles of a block. A single term counts more than a group of
 * them, and between equal ones it is the first in the alphabet, so that one is the last here.
 *
 * Mirror of `_wp_compare_content_states()`.
 *
 * @param style The styles.
 */
const getTermStatesInStyle = ( style: unknown ) =>
	[ ...new Set( getNamesInStyle( style ) ) ]
		.map( ( name ) => getTermState( name ) )
		.filter( ( state ) => state !== undefined )
		.sort(
			( a, b ) =>
				b.anyOf!.length - a.anyOf!.length ||
				( a.name < b.name ? 1 : -1 )
		);

/**
 * Returns a state of posts, unless the block declares a state with the same name.
 *
 * @param name      Name of the state.
 * @param blockName Name of the block type.
 */
export const getContentState = ( name?: string, blockName?: string ) =>
	blockName &&
	getBlockCustomStates( blockName ).some( ( own ) => own.name === name )
		? undefined
		: ( contentStates.find( ( state ) => state.name === name ) ??
			getTermState( name ) );

/**
 * Returns all states that a single block can have styles for: the ones that its type declares, and
 * the ones of the post around it.
 *
 * Mirror of `_wp_get_states_of_single_block()`.
 *
 * @param blockName Name of the block type.
 * @param style     Styles of the block. The states of terms are only the ones in it.
 */
export function getStatesOfSingleBlock( blockName: string, style?: unknown ) {
	const all = getBlockCustomStates( blockName );
	const isEmptyState = ( state: BlockCustomState ) => state.name === '-empty';
	// When all fields are empty, each single one is too. The design for all of them counts then.
	const own = all.filter( ( state ) => ! isEmptyState( state ) );
	return contentStates.length === 0
		? all
		: [
				...own,
				...[ ...getTermStatesInStyle( style ), ...contentStates ]
					.filter(
						( { name } ) =>
							! own.some( ( state ) => state.name === name )
					)
					.map( ( { name, label } ): BlockCustomState => ( {
						name,
						label,
						isInner: false,
						// On the block itself: a post in a card would otherwise get the state
						// of the card.
						selector: `[data-wp-state~="${ name.slice( 1 ) }"]`,
					} ) ),
				...all.filter( isEmptyState ),
			];
}

type Shows = Record< string, boolean | undefined >;

const getVisibilityInPost = ( attributes?: BlockAttributes ) => {
	const visibility = attributes?.metadata?.blockVisibility;
	return (
		visibility && typeof visibility === 'object'
			? ( visibility as { states?: { post?: Shows } } ).states?.post
			: undefined
	) as Shows | undefined;
};

/**
 * Returns whether a block shows in a state: `false` when it is hidden, `true` when it only shows
 * then, and otherwise nothing.
 *
 * @param attributes Attributes of the block.
 * @param name       Name of the state.
 */
export const getShowsInContentState = (
	attributes: BlockAttributes | undefined,
	name: string
) => getVisibilityInPost( attributes )?.[ name ];

const isObject = ( value: unknown ): value is Record< string, unknown > =>
	!! value && typeof value === 'object';

/**
 * Checks if a block has styles for a state, also when they are for one screen size.
 *
 * @param attributes Attributes of the block.
 * @param name       Name of the state.
 */
export function hasStylesForContentState(
	attributes: BlockAttributes | undefined,
	name: string
) {
	const style = attributes?.style;
	return (
		isObject( style ) &&
		( !! style[ name ] ||
			Object.entries( style ).some(
				( [ key, value ] ) =>
					key.startsWith( '@' ) && isObject( value ) && value[ name ]
			) )
	);
}

/**
 * Returns the styles of a block without those of a state.
 *
 * @param style Styles of the block.
 * @param name  Name of the state.
 */
export const removeStylesOfContentState = (
	style: Record< string, unknown > | undefined,
	name: string
) =>
	Object.fromEntries(
		Object.entries( style ?? {} )
			.filter( ( [ key ] ) => key !== name )
			.map( ( [ key, value ] ) =>
				key.startsWith( '@' ) && isObject( value )
					? [ key, { ...value, [ name ]: undefined } ]
					: [ key, value ]
			)
	);

/**
 * Checks if a block has a design for any state of its post.
 *
 * @param attributes Attributes of the block.
 */
export const hasContentStates = ( attributes: BlockAttributes ) =>
	getNamesOfContentStates( attributes ).length > 0;

/**
 * Checks if a block looks different when all fields inside of it are empty.
 *
 * @param attributes Attributes of the block.
 */
export const hasStylesWithoutFields = ( attributes: BlockAttributes ) =>
	hasStylesForContentState( attributes, '-empty' );

/**
 * Returns the names of the states of its post that a block has a design for.
 *
 * @param attributes Attributes of the block.
 */
export const getNamesOfContentStates = ( attributes?: BlockAttributes ) =>
	[
		...new Set( [
			...getNamesInStyle( attributes?.style ),
			...Object.keys( getVisibilityInPost( attributes ) ?? {} ),
		] ),
	].filter( ( name ) => getContentState( name ) );

/**
 * Checks if a post is in a state.
 *
 * @param name   Name of the state.
 * @param states The states of the post, with one for each of its terms.
 */
export const isInContentState = ( name: string, states: string[] ) =>
	states.includes( name ) ||
	!! getTermState( name )?.anyOf?.some( ( term ) => states.includes( term ) );

/**
 * Checks if a block is hidden in a post.
 *
 * Mirror of `_wp_get_visibility_in_content_states()`.
 *
 * @param attributes Attributes of the block.
 * @param states     Names of the states that the post is in.
 */
export function isHiddenInPost(
	attributes: BlockAttributes,
	states: string[]
) {
	const visibility = Object.entries(
		getVisibilityInPost( attributes ) ?? {}
	);
	const isIn = ( [ name ]: [ string, unknown ] ) =>
		isInContentState( name, states );
	const only = visibility.filter( ( [ , shows ] ) => shows === true );
	return (
		visibility.some( ( entry ) => entry[ 1 ] === false && isIn( entry ) ) ||
		( only.length > 0 && ! only.some( isIn ) )
	);
}

/**
 * Blocks that show other posts than the blocks around them.
 */
const POST_SCOPES = [
	'core/post-template',
	'core/query',
	'core/post-content',
	'core/comments',
	'core/navigation',
	'core/repeat',
];

/**
 * Returns the block that decides which post a block shows. Blocks with the same one are in the same
 * card.
 *
 * @param state    Editor state.
 * @param clientId The block.
 *
 * @return Client ID, or an empty string when it is the post of the page.
 */
export function getPostScope( state: State, clientId: string ) {
	let current = state.blocks.parents.get( clientId );
	while (
		current &&
		! POST_SCOPES.includes(
			state.blocks.byClientId.get( current )?.name as string
		)
	) {
		current = state.blocks.parents.get( current );
	}
	return current ?? '';
}
