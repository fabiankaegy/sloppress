import type { CommandConfig } from '../store/types';
import { PICK_SCORE, WEAK_SCORE, type Match } from './rank';

/** The groups of the results, from top to bottom. */
export const GROUPS = [ 'results', 'content', 'more' ] as const;

export type Group = ( typeof GROUPS )[ number ];

export type Arrangement = Record< Group, CommandConfig[] >;

/** What a person sees for a text. */
export interface Shown {
	search: string;
	groups: Arrangement;
}

/**
 * Checks whether a command opens content, such as a page.
 *
 * @param command The command.
 */
export const isContent = ( command: CommandConfig ) =>
	command.category === 'edit' && !! command.url;

/**
 * Checks whether a command only opens something, so that nothing happens by accident.
 *
 * @param command The command.
 */
export const isOpener = ( command: CommandConfig ) =>
	!! command.url ||
	command.category === 'view' ||
	command.category === 'edit';

/**
 * Checks whether a command deletes something. Actions have no property for that, only a name.
 *
 * @param command The command.
 */
export const isDestructive = ( command: CommandConfig ) =>
	! isOpener( command ) &&
	/(?<!un)(trash|delete|remove|erase)/.test( command.name );

/**
 * Puts the matches for a text into groups, so that nothing moves that someone sees already.
 *
 * The commands are there at once, and the content comes from the server. So the content has
 * a group below, even if it matches better. Weak matches come below that, when everything
 * has loaded. What arrives after that is added at the end. What deletes something is never first,
 * unless there is nothing else.
 *
 * @param matches   The matches, the best one first.
 * @param isLoading Whether there can be more.
 * @param shown     What is there for the same text already.
 */
export function arrange(
	matches: Match[],
	isLoading: boolean,
	shown?: Arrangement
): Arrangement {
	const last = shown
		? GROUPS.findLastIndex( ( group ) => shown[ group ].length > 0 )
		: -1;
	const places = new Map< string, [ Group, number ] >();
	GROUPS.forEach( ( group ) =>
		shown?.[ group ].forEach( ( { name }, index ) =>
			places.set( name, [ group, index ] )
		)
	);

	const result: Arrangement = { results: [], content: [], more: [] };
	for ( const { command, score } of matches ) {
		let group: Group =
			isContent( command ) && score < PICK_SCORE ? 'content' : 'results';
		if ( score <= WEAK_SCORE ) {
			group = 'more';
		}
		const place = places.get( command.name );
		if ( place ) {
			group = place[ 0 ];
		} else if ( group === 'more' && isLoading ) {
			continue;
		} else if ( GROUPS.indexOf( group ) < last ) {
			group = GROUPS[ last ];
		}
		result[ group ].push( command );
	}

	const getIndex = ( { name }: CommandConfig ) =>
		places.get( name )?.[ 1 ] ?? Infinity;
	for ( const group of GROUPS ) {
		result[ group ].sort( ( a, b ) =>
			getIndex( a ) === getIndex( b ) ? 0 : getIndex( a ) - getIndex( b )
		);
	}
	if ( ! shown ) {
		const { results } = result;
		const first = results.findIndex(
			( command ) => ! isDestructive( command )
		);
		if ( first > 0 ) {
			results.unshift( ...results.splice( first, 1 ) );
		}
	}
	return result;
}
