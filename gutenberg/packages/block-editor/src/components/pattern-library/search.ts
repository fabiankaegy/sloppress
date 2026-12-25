import { getBlockType } from '@wordpress/blocks';
import { getNormalizedSearchTerms } from '../../utils/search-ranking';
import {
	rankPatterns,
	type PatternSearchRuleFields,
	type PatternWords,
} from './search-rules';

/**
 * What a pattern can be found by.
 */
export interface PatternSearchFields extends Omit<
	PatternSearchRuleFields,
	'getWords'
> {
	/** The serialized blocks. */
	content?: string;
}

// Reading the content of all patterns takes longer than a key press.
const wordsByContent = new Map< string, PatternWords >();

function getContentWords( content = '' ): PatternWords {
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
 * Finds patterns by everything that someone may remember about them. The best match is first.
 *
 * @param patterns    The patterns.
 * @param searchValue What to search for.
 * @param getFields   Returns what a pattern can be found by.
 */
export const searchPatterns = < T extends object >(
	patterns: T[],
	searchValue: string,
	getFields: ( pattern: T ) => PatternSearchFields
): T[] =>
	rankPatterns( patterns, searchValue, ( pattern ) => {
		const { content, ...fields } = getFields( pattern );
		return { ...fields, getWords: () => getContentWords( content ) };
	} );
