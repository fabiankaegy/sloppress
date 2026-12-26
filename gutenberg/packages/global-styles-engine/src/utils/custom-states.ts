import { getBlockDefaultClassName, getBlockType } from '@wordpress/blocks';
import type { BlockType } from '@wordpress/blocks';
import { _x, __ } from '@wordpress/i18n';
import { splitSelectorList } from './common';

/**
 * A state that a block type declares in its `block.json`, such as `-open`. The format is in
 * `wp-includes/block-supports/custom-states.php`, which does the same on the server.
 */
export interface BlockCustomState {
	/** Name of the state, with a dash in front. It is the key in `style` and `theme.json`. */
	name: string;
	/** Selector of what is in the state. */
	selector: string;
	/** Whether that is an element in the block, and not the block itself. */
	isInner: boolean;
	/** Name for people. */
	label: string;
}

const NO_STATES: BlockCustomState[] = [];

const getKnownLabel = ( name: string ) =>
	( {
		'-current': _x( 'Current', 'state of a block' ),
		'-open': _x( 'Open', 'state of a block' ),
		'-no-results': __( 'No results' ),
		'-empty': __( 'All fields are empty' ),
	} )[ name ];

const getFallbackLabel = ( name: string ) => {
	const text = name.replaceAll( '-', ' ' ).trim();
	return text.charAt( 0 ).toUpperCase() + text.slice( 1 );
};

/**
 * Whether a selector starts with a block, and is for an element inside of it.
 *
 * @param selector The selector.
 * @param root     Selector of the block.
 */
export function isSelectorInsideOf( selector: string, root: string ) {
	const rest = selector.slice( root.length );
	if ( ! selector.startsWith( root ) || /^[-\w]/.test( rest ) ) {
		return false;
	}
	let depth = 0;
	for ( const char of rest ) {
		if ( char === '(' || char === '[' ) {
			depth++;
		} else if ( char === ')' || char === ']' ) {
			depth--;
		} else if ( depth === 0 && /[\s>+~]/.test( char ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Returns the states that a block type declares.
 *
 * @param nameOrType The block type, or its name.
 *
 * @return The states.
 */
export function getBlockCustomStates(
	nameOrType: string | BlockType
): BlockCustomState[] {
	const blockType =
		typeof nameOrType === 'string'
			? getBlockType( nameOrType )
			: nameOrType;
	const selectors = blockType?.selectors?.states;
	if ( ! selectors || typeof selectors !== 'object' ) {
		return NO_STATES;
	}

	const ownRoot = blockType?.selectors?.root;
	const root =
		typeof ownRoot === 'string'
			? ownRoot
			: `.${ getBlockDefaultClassName( blockType!.name ) }`;
	const labels = blockType?.supports?.states as
		Record< string, { label?: string } | undefined > | undefined;

	return Object.entries( selectors ).flatMap( ( [ name, selector ] ) => {
		if (
			! /^-[a-z][a-z0-9-]*$/.test( name ) ||
			typeof selector !== 'string' ||
			! selector.trim()
		) {
			return [];
		}
		const parts = splitSelectorList( selector ).map( ( part ) => {
			part = part.trim();
			if ( /^[[:]/.test( part ) ) {
				return root + part;
			}
			return part.startsWith( '>' ) ? `${ root } ${ part }` : part;
		} );
		return {
			name,
			selector: parts.join( ', ' ),
			isInner: parts.some( ( part ) => isSelectorInsideOf( part, root ) ),
			label:
				labels?.[ name ]?.label ||
				getKnownLabel( name ) ||
				getFallbackLabel( name ),
		};
	} );
}
