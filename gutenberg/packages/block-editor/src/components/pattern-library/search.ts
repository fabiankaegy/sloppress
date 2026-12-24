import { getBlockType } from '@wordpress/blocks';
import {
	getNormalizedSearchTerms,
	SEARCH_RANK,
	searchItems,
} from '../../utils/search-ranking';

/**
 * What a pattern can be found by.
 */
export interface PatternSearchFields {
	title?: string;
	name?: string;
	keywords?: string[];
	/** Labels of the categories. */
	categories?: string[];
	description?: string;
	/** The serialized blocks. */
	content?: string;
}

interface ContentWords {
	/** Of the names of the blocks. */
	blocks: string[];
	/** Of the text in the blocks. */
	text: string[];
}

// Reading the content of all patterns takes longer than a key press.
const wordsByContent = new Map< string, ContentWords >();

function getContentWords( content = '' ): ContentWords {
	let words = wordsByContent.get( content );
	if ( ! words ) {
		const names = new Set(
			Array.from( content.matchAll( /<!-- wp:([a-z0-9/-]+)/g ) ).map(
				( [ , name ] ) =>
					name.includes( '/' ) ? name : `core/${ name }`
			)
		);
		const titles = Array.from( names ).map(
			( name ) => getBlockType( name )?.title ?? ''
		);
		words = {
			blocks: getNormalizedSearchTerms( titles.join( ' ' ) ),
			// Without the tags, and the comments with the attributes.
			text: getNormalizedSearchTerms(
				content.replace( /<[^>]*>/g, ' ' )
			),
		};
		wordsByContent.set( content, words );
	}
	return words;
}

/**
 * Whether a word starts with a term that has one typo: a wrong, missing, extra,
 * or swapped letter. The first letter has to be right.
 *
 * @param word The word.
 * @param term The term.
 */
function startsWithTypo( word: string, term: string ) {
	let index = 0;
	while ( index < term.length && word[ index ] === term[ index ] ) {
		index++;
	}
	const rest = word.slice( index );
	const typed = term.slice( index );
	return (
		index > 0 &&
		term.length > 3 &&
		( rest.slice( 1 ).startsWith( typed.slice( 1 ) ) ||
			rest.slice( 1 ).startsWith( typed ) ||
			rest.startsWith( typed.slice( 1 ) ) ||
			rest.startsWith(
				typed.slice( 0, 2 ).split( '' ).reverse().join( '' ) +
					typed.slice( 2 )
			) )
	);
}

/**
 * Finds patterns by everything that someone may remember about them. The best
 * match is first: the title, then the other details, the blocks that a pattern
 * is made of, and last its text. A typo only counts when nothing else matches.
 *
 * @param patterns    The patterns.
 * @param searchValue What to search for.
 * @param getFields   Returns what a pattern can be found by.
 */
export function searchPatterns< T extends object >(
	patterns: T[],
	searchValue: string,
	getFields: ( pattern: T ) => PatternSearchFields
): T[] {
	const terms = getNormalizedSearchTerms( searchValue );
	if ( ! terms.length ) {
		return patterns;
	}

	const best = searchItems( patterns, searchValue, {
		fields: [
			{ get: ( pattern ) => getFields( pattern ).title },
			{
				// Without the theme or plugin, which is the same for most.
				get: ( pattern ) =>
					getFields( pattern ).name?.split( '/' ).pop(),
				maxRank: SEARCH_RANK.WORD_STARTS_WITH,
			},
			{
				get: ( pattern ) => getFields( pattern ).keywords,
				maxRank: SEARCH_RANK.WORD_STARTS_WITH,
			},
			{
				get: ( pattern ) => getFields( pattern ).categories,
				maxRank: SEARCH_RANK.CONTAINS,
			},
			{
				get: ( pattern ) => getFields( pattern ).description,
				maxRank: SEARCH_RANK.CONTAINS,
			},
		],
	} );

	const found = new Set( best );
	const others = patterns
		.filter( ( pattern ) => ! found.has( pattern ) )
		.map( ( pattern ) => {
			const { title, name, keywords, categories, description, content } =
				getFields( pattern );
			const { blocks, text } = getContentWords( content );
			const details = getNormalizedSearchTerms(
				[ title, name, keywords, categories, description ]
					.flat()
					.join( ' ' )
			);
			return { pattern, text, known: [ ...details, ...blocks ] };
		} );
	// In a text, a few letters are in nearly every pattern, so only the start of
	// a word counts.
	const matches = (
		words: string[],
		isMatch = ( word: string, term: string ) => word.startsWith( term )
	) =>
		terms.every( ( term ) =>
			words.some( ( word ) => isMatch( word, term ) )
		);

	const byBlocks = others.filter( ( { known } ) => matches( known ) );
	const byText = others.filter(
		( other ) =>
			! byBlocks.includes( other ) &&
			matches( [ ...other.known, ...other.text ] )
	);
	const results = [
		...best,
		...[ ...byBlocks, ...byText ].map( ( { pattern } ) => pattern ),
	];
	return results.length
		? results
		: others
				.filter( ( { known } ) => matches( known, startsWithTypo ) )
				.map( ( { pattern } ) => pattern );
}
