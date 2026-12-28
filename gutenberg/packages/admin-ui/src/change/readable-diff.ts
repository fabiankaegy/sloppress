import type { ChangedPart } from './types';

/**
 * Makes readable text of the differences that PHP sends.
 *
 * They come from `wp_text_diff()`: a table with the markup as escaped text. Nothing in it is ever used as HTML here. The
 * tags are read as characters, only to know what is text for people. What changes in the markup and not in the text,
 * such as the address of a link, is in `code`, so that nobody agrees to something that they have not seen.
 */
export interface ReadableLine {
	kind: 'heading' | 'item' | 'text';
	/** The text. Empty when only the markup changes. */
	parts: ChangedPart[];
	/** All of the line as markup, when something changes in it that the text does not show. */
	code: ChangedPart[];
	isChanged: boolean;
}

/** A piece of a line of one version. `isMarked` is what the other version does not have. */
interface Run {
	text: string;
	isMarked: boolean;
}

/** A character with what is known about it. */
interface Char {
	type: 'same' | 'old' | 'new';
	char: string;
	isMarkup: boolean;
	/** Whether it belongs to a tag that needs a look when it changes. */
	isNotable: boolean;
}

/** Tags that only say what kind of text it is, as WordPress writes them. Everything else is worth a look. */
const PLAIN_TAGS = [
	/^<\/?(?:p|h[1-6]|ul|ol|li|strong|em|b|i|br|blockquote|cite)(?: class="wp-block-(?:heading|list|quote)")?\s*\/?>$/i,
	// Only blocks that are nothing but text. Any other one shows more, or does something.
	/^<!-- \/?wp:(?:paragraph|heading|list|list-item|quote) -->$/,
];

/** Reads the markup of one version from its start to its end, because a tag can have several lines. */
class Reader {
	private state: 'text' | 'tag' | 'comment' = 'text';
	private quote = '';
	private tag = '';

	/**
	 * Says for each character whether it is markup, and whether that needs a look.
	 *
	 * @param line The next line.
	 */
	read( line: string ) {
		const isMarkup = new Array< boolean >( line.length ).fill( false );
		const isNotable = new Array< boolean >( line.length ).fill( false );
		let start = 0;
		const end = ( at: number ) => {
			const isPlain = PLAIN_TAGS.some( ( tag ) => tag.test( this.tag ) );
			isNotable.fill( ! isPlain, start, at );
			this.state = 'text';
			this.quote = '';
			this.tag = '';
		};
		for ( let i = 0; i < line.length; i++ ) {
			const char = line[ i ];
			if ( this.state === 'text' ) {
				const next = line.slice( i, i + 4 );
				if ( next === '<!--' ) {
					this.state = 'comment';
				} else if ( /^<[/!?]?[a-z]/i.test( next ) ) {
					this.state = 'tag';
				} else {
					continue;
				}
				start = i;
			}
			isMarkup[ i ] = true;
			this.tag += char;
			if ( this.state === 'comment' ) {
				if ( this.tag.length > 6 && this.tag.endsWith( '-->' ) ) {
					end( i + 1 );
				}
			} else if ( this.quote ) {
				this.quote = char === this.quote ? '' : this.quote;
			} else if ( char === '"' || char === "'" ) {
				this.quote = char;
			} else if ( char === '>' ) {
				end( i + 1 );
			}
		}
		if ( this.state !== 'text' ) {
			// It goes on in the next line.
			isNotable.fill( true, start );
			this.tag += '\n';
		}
		return { isMarkup, isNotable };
	}
}

/**
 * Reads a cell of the table. The words that differ from the other cell are in `ins` or `del`.
 *
 * @param cell The cell.
 */
function getRuns( cell: Element | undefined ): Run[] | null {
	if (
		! cell ||
		! /\bdiff-(addedline|deletedline|context)\b/.test( cell.className )
	) {
		return null;
	}
	return (
		Array.from( cell.childNodes )
			// What only says "Added:" and has the sign for it.
			.filter( ( { nodeName } ) => nodeName !== 'SPAN' )
			.map( ( node ) => ( {
				text: node.textContent ?? '',
				isMarked: node.nodeName === 'INS' || node.nodeName === 'DEL',
			} ) )
			.filter( ( { text } ) => text )
	);
}

const getText = ( runs: Run[] ) => runs.map( ( { text } ) => text ).join( '' );

/**
 * Puts the old and the new version of a line into one, in the order in which people read it.
 *
 * @param before      The old line.
 * @param after       The new line.
 * @param beforeMarks What `Reader` said about the old line.
 * @param afterMarks  What `Reader` said about the new line.
 */
function merge(
	before: Run[] | null,
	after: Run[] | null,
	beforeMarks: ReturnType< Reader[ 'read' ] >,
	afterMarks: ReturnType< Reader[ 'read' ] >
): Char[] {
	const expand = (
		runs: Run[] | null,
		marks: ReturnType< Reader[ 'read' ] >,
		type: 'old' | 'new',
		isAll: boolean
	) => {
		let at = 0;
		return ( runs ?? [] ).flatMap( ( { text, isMarked } ) =>
			// Not by code point, because the marks count like a string.
			text.split( '' ).map( ( char ): Char => {
				const index = at++;
				return {
					type: isAll || isMarked ? type : 'same',
					char,
					isMarkup: marks.isMarkup[ index ],
					isNotable: marks.isNotable[ index ],
				};
			} )
		);
	};
	const same = ( chars: Char[] ) =>
		chars
			.filter( ( { type } ) => type === 'same' )
			.map( ( { char } ) => char )
			.join( '' );
	let from = expand( before, beforeMarks, 'old', false );
	let to = expand( after, afterMarks, 'new', false );
	const hasMarks = [ ...from, ...to ].some( ( { type } ) => type !== 'same' );
	if (
		same( from ) !== same( to ) ||
		( ! hasMarks && ! before !== ! after )
	) {
		// They are too different for WordPress to compare the words, or one of them does not exist.
		from = expand( before, beforeMarks, 'old', true );
		to = expand( after, afterMarks, 'new', true );
		return [ ...from, ...to ];
	}
	const all: Char[] = [];
	let i = 0;
	let j = 0;
	while ( i < from.length || j < to.length ) {
		while ( from[ i ]?.type === 'old' ) {
			all.push( from[ i++ ] );
		}
		while ( to[ j ]?.type === 'new' ) {
			all.push( to[ j++ ] );
		}
		if ( j < to.length ) {
			all.push( to[ j ] );
		}
		i++;
		j++;
	}
	return all;
}

function getParts( chars: Char[] ): ChangedPart[] {
	const parts: ChangedPart[] = [];
	for ( const { type, char } of chars ) {
		const last = parts.at( -1 );
		if ( last?.type === type ) {
			last.text += char;
		} else {
			parts.push( { type, text: char } );
		}
	}
	return parts;
}

/**
 * Reads HTML in a document of its own, which loads and runs nothing.
 *
 * @param html The HTML.
 */
const readHtml = ( html: string ) =>
	new DOMParser().parseFromString( html, 'text/html' ).body;

/**
 * `&amp;` is `&` for people. What is cut by a change, such as `&am`, stays as it is.
 *
 * @param parts The pieces.
 */
const decode = ( parts: ChangedPart[] ) =>
	parts.map( ( part ) =>
		part.text.includes( '&' )
			? {
					...part,
					text:
						readHtml(
							`<i>${ part.text.replaceAll( '<', '&lt;' ) }</i>`
						).textContent ?? '',
				}
			: part
	);

/**
 * Returns the lines of a difference that somebody can read, and those with a change that is not in the text.
 *
 * @param html The table of `wp_text_diff()`, in the split view.
 */
export function getReadableLines( html: string ): ReadableLine[] {
	const body = readHtml( html );
	const before = new Reader();
	const after = new Reader();
	return Array.from( body.querySelectorAll( 'tr' ) ).flatMap(
		( row ): ReadableLine[] => {
			const cells = row.children;
			const from = getRuns( cells[ 0 ] );
			const to = getRuns( cells[ 1 ] );
			if ( ! from && ! to ) {
				return [];
			}
			const chars = merge(
				from,
				to,
				before.read( getText( from ?? [] ) ),
				after.read( getText( to ?? [] ) )
			);
			const parts = decode(
				getParts( chars.filter( ( { isMarkup } ) => ! isMarkup ) )
			);
			const hasText = parts.some( ( { text } ) => text.trim() );
			const isTextChanged = parts.some(
				( { type, text } ) => type !== 'same' && !! text.trim()
			);
			const hasCode = chars.some(
				( { type, isMarkup, isNotable } ) =>
					type !== 'same' &&
					// Around a text that stays the same, every tag counts, such as when a heading becomes a paragraph.
					isMarkup &&
					( isNotable || ( hasText && ! isTextChanged ) )
			);
			if ( ! hasText && ! hasCode ) {
				return [];
			}
			const source = getText( to ?? from ?? [] );
			let kind: ReadableLine[ 'kind' ] = 'text';
			if ( /^\s*<h[1-6][\s>]/i.test( source ) ) {
				kind = 'heading';
			} else if ( /<li[\s>]/i.test( source ) ) {
				kind = 'item';
			}
			return [
				{
					kind,
					parts: hasText ? parts : [],
					code: hasCode ? getParts( chars ) : [],
					isChanged: hasCode || isTextChanged,
				},
			];
		}
	);
}

/** Lines, or how many that are the same are between them. */
export type LineGroup =
	| { type: 'lines'; lines: ReadableLine[] }
	| { type: 'same'; lines: ReadableLine[] };

/** How many lines that are the same stay in view around a change. */
const CONTEXT = 1;
/** Fewer than this are not worth a button. */
const MIN_FOLDED = 3;

/**
 * Folds long parts that stay the same.
 *
 * @param lines The lines.
 */
export function foldLines( lines: ReadableLine[] ): LineGroup[] {
	const isNear = lines.map( ( _, index ) =>
		lines
			.slice( Math.max( 0, index - CONTEXT ), index + CONTEXT + 1 )
			.some( ( { isChanged } ) => isChanged )
	);
	const groups: LineGroup[] = [];
	lines.forEach( ( line, index ) => {
		const type = isNear[ index ] ? 'lines' : 'same';
		const last = groups.at( -1 );
		if ( last?.type === type ) {
			last.lines.push( line );
		} else {
			groups.push( { type, lines: [ line ] } );
		}
	} );
	return groups.map( ( group ) =>
		group.type === 'same' && group.lines.length < MIN_FOLDED
			? { ...group, type: 'lines' }
			: group
	);
}
