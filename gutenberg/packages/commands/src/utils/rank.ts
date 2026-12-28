import type { CommandConfig } from '../store/types';

/** What the order of the results depends on, besides the text. */
export interface Memory {
	/** The names of the commands that the person used, the last one first. */
	recent: string[];
	/** The name of the command that the person chose for a text before. */
	picks: Record< string, string >;
}

export interface Match {
	command: CommandConfig;
	/** How well it matches, see `getScore()`. */
	score: number;
}

/** The score of what the person chose for the same text before. */
export const PICK_SCORE = 9;

/** The score of a label that starts with the text. */
const START_SCORE = 7;

/** Matches with this score or less only show below everything else. */
export const WEAK_SCORE = 2;

/** The shortest word that can have a typing mistake, or find something without the other words. */
const LONG_WORD = 4;

interface Words {
	label: string[];
	labelAndPath: string[];
	/** The words of each keyword, because one can have several. */
	keywords: string[][];
	all: string[];
	about: string[];
}

/** The words of commands, because each letter that someone types needs them again. */
const cache = new WeakMap< CommandConfig, Words >();

/**
 * Makes texts comparable: without accents, capitals and spaces at the ends.
 *
 * @param text The text.
 */
export const normalize = ( text: string ): string =>
	text.normalize( 'NFD' ).replace( /\p{M}/gu, '' ).toLowerCase().trim();

const split = ( text: string ) =>
	text.split( /[^\p{L}\p{N}]+/u ).filter( Boolean );

function getWords( command: CommandConfig ): Words {
	let words = cache.get( command );
	if ( ! words ) {
		const label = split( normalize( command.label ) );
		const labelAndPath = [
			...label,
			...split( normalize( command.path ?? '' ) ),
		];
		const keywords = [
			...( command.keywords ?? [] ),
			command.searchLabel ?? '',
		].map( ( keyword ) => split( normalize( keyword ) ) );
		words = {
			label,
			labelAndPath,
			keywords,
			all: [ ...labelAndPath, ...keywords.flat() ],
			about: split( normalize( command.about ?? '' ) ),
		};
		cache.set( command, words );
	}
	return words;
}

const hasStart = ( words: string[], start: string ) =>
	words.some( ( word ) => word.startsWith( start ) );

/**
 * Checks whether a text starts with another one. The spaces can be different, so that
 * "time zone" is "timezone", but "logo" is not the start of "log out".
 *
 * @param words The words of the text.
 * @param terms The words that it may start with.
 */
function startsWith( words: string[], terms: string[] ): boolean {
	const start = terms.join( '' );
	return (
		words.join( ' ' ).startsWith( terms.join( ' ' ) ) ||
		words[ 0 ]?.startsWith( start ) ||
		words.some(
			( _, index ) => words.slice( 0, index + 1 ).join( '' ) === start
		)
	);
}

/**
 * Says how well a command matches a text.
 *
 * @param command The command.
 * @param query   The normalized text.
 * @return From 8 for the same text to 2 for words in its description, and 0 for no match.
 */
export function getScore( command: CommandConfig, query: string ): number {
	const terms = split( query );
	if ( ! terms.length ) {
		return 0;
	}
	const words = getWords( command );
	const isIn = ( list: string[] ) =>
		terms.every( ( term ) => hasStart( list, term ) );

	if ( words.label.join( '' ) === terms.join( '' ) ) {
		return 8;
	}
	if ( startsWith( words.label, terms ) ) {
		return START_SCORE;
	}
	if ( isIn( words.label ) ) {
		return 6;
	}
	if ( words.label.join( ' ' ).includes( terms.join( ' ' ) ) ) {
		return 5;
	}
	if (
		words.keywords.some(
			( keyword ) => startsWith( keyword, terms ) || isIn( keyword )
		)
	) {
		return 4;
	}
	if ( isIn( words.all ) ) {
		return 3;
	}
	return isIn( [ ...words.all, ...words.about ] ) ? WEAK_SCORE : 0;
}

/**
 * Checks whether two words are the same apart from one letter that is missing, too
 * much, wrong, or in the wrong place.
 *
 * @param a One word.
 * @param b The other word.
 */
function isAlmost( a: string, b: string ): boolean {
	let start = 0;
	while ( start < a.length && a[ start ] === b[ start ] ) {
		start++;
	}
	const restA = a.slice( start );
	const restB = b.slice( start );
	return (
		restA.slice( 1 ) === restB.slice( 1 ) ||
		restA === restB.slice( 1 ) ||
		restA.slice( 1 ) === restB ||
		( restA[ 0 ] === restB[ 1 ] &&
			restA[ 1 ] === restB[ 0 ] &&
			restA.slice( 2 ) === restB.slice( 2 ) )
	);
}

/**
 * Says how well a command matches a text that nothing matches: with a typing mistake,
 * or with words that no command has, such as "change the timezone".
 *
 * @param command The command.
 * @param query   The normalized text.
 * @return Up to 1, and 0 for no match.
 */
function getLooseScore( command: CommandConfig, query: string ): number {
	const { label, all } = getWords( command );
	const terms = split( query ).filter(
		( { length } ) => length >= LONG_WORD
	);
	const isNear = ( list: string[], term: string ) =>
		list.some( ( word ) =>
			[ -1, 0, 1 ].some( ( more ) =>
				isAlmost( term, word.slice( 0, term.length + more ) )
			)
		);
	const score = terms.reduce(
		( sum, term ) =>
			sum +
			( ( hasStart( label, term ) && 4 ) ||
				( hasStart( all, term ) && 3 ) ||
				( isNear( label, term ) && 2 ) ||
				( isNear( all, term ) && 1 ) ||
				0 ),
		0
	);
	return score / ( 4 * terms.length || 1 );
}

/**
 * Finds the commands that match a text, the best one first.
 *
 * What the person chose for the same text before comes first. After that, only the text
 * counts, and what they used last decides between matches that are equally good. Then comes the
 * shortest label of those that start with the text. The rest keeps the order that it has.
 *
 * @param commands The commands.
 * @param search   The text.
 * @param memory   What the person did before.
 */
export function findCommands(
	commands: CommandConfig[],
	search: string,
	memory: Memory
): Match[] {
	const query = normalize( search );
	const find = ( score: typeof getScore ) =>
		commands
			.filter(
				( { isFallback, isForAnyText } ) =>
					! isFallback && ! isForAnyText
			)
			.map( ( command ) => ( {
				command,
				score: score( command, query ),
			} ) )
			.filter( ( match ) => match.score > 0 );
	let matches = find( getScore );
	if ( ! matches.length ) {
		matches = find( getLooseScore );
	}

	const pick = matches.find(
		( { command } ) => command.name === memory.picks[ query ]
	);
	if ( pick ) {
		pick.score = PICK_SCORE;
	}
	const getAge = ( { command: { name } }: Match ) => {
		const index = memory.recent.indexOf( name );
		return index === -1 ? memory.recent.length : index;
	};
	// Among names that start with the text, "Templates" is closer to "templ" than "Template Parts".
	const getRest = ( { command, score }: Match ) =>
		score === START_SCORE ? command.label.length : 0;
	return matches.sort(
		( a, b ) =>
			b.score - a.score ||
			getAge( a ) - getAge( b ) ||
			getRest( a ) - getRest( b ) ||
			// The screen "Pages" is what people mean, and not the template that this page uses.
			Number( !! a.command.isUsedHere ) -
				Number( !! b.command.isUsedHere )
	);
}
