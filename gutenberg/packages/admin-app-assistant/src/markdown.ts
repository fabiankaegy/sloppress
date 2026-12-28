/**
 * Reads the text of a model: Markdown, and references to things of the site such as `[[page 149]]`.
 *
 * It returns data and never HTML. A tag is text, and so is an address, because a model can have it from a page that
 * somebody else wrote. While the text is still being written, what is not finished at its end does not show yet.
 */
export interface Reference {
	type: 'reference';
	kind: string;
	ids: string[];
}

export type Inline =
	| { type: 'text'; text: string }
	| { type: 'code'; text: string }
	| { type: 'strong' | 'em'; content: Inline[] }
	| Reference;

export interface ListItem {
	content: Inline[];
	/** The list in this item. */
	list?: List;
}

export interface List {
	type: 'list';
	/** The first number, or null for a list without numbers. */
	start: number | null;
	items: ListItem[];
}

export type Block =
	| { type: 'paragraph' | 'heading' | 'quote'; content: Inline[] }
	| { type: 'code'; text: string }
	| { type: 'rule' }
	| { type: 'table'; head: Inline[][]; rows: Inline[][][] }
	| List
	| Reference;

/** A block with the text that it was made of. As long as that is the same, so is the block. */
export interface SourceBlock {
	source: string;
	block: Block;
}

/** As many as the server looks up at once for one part. */
const MAX_IDS = 20;
const MAX_DEPTH = 5;

const REFERENCE =
	/^\[\[([a-z][a-z0-9-]*(?:\/[a-z0-9-]+)?)((?: +[A-Za-z0-9_-]{1,64})+)\]\]/;

function readReference( text: string ): [ Reference, number ] | null {
	const match = text.match( REFERENCE );
	const ids = match?.[ 2 ].trim().split( / +/ );
	return match && ids!.length <= MAX_IDS
		? [
				{ type: 'reference', kind: match[ 1 ], ids: ids! },
				match[ 0 ].length,
			]
		: null;
}

/** What can be bold. `_` does not count inside of a word, such as a file name. */
const MARKS = [
	{ mark: '**', type: 'strong' },
	{ mark: '__', type: 'strong' },
	{ mark: '*', type: 'em' },
	{ mark: '_', type: 'em' },
] as const;

const isWord = ( char: string | undefined ) =>
	!! char && /[\p{L}\p{N}]/u.test( char );

/**
 * Finds the end of something bold.
 *
 * @param text The text.
 * @param mark Such as `**`.
 * @param from Where it starts, after the mark.
 */
function findEnd( text: string, mark: string, from: number ) {
	for ( let at = from + 1; at < text.length; at++ ) {
		at = text.indexOf( mark, at );
		if ( at === -1 ) {
			return -1;
		}
		if (
			! /\s/.test( text[ at - 1 ] ) &&
			// `*` must not end in the middle of `**`.
			( mark.length > 1 ||
				( text[ at + 1 ] !== mark && text[ at - 1 ] !== mark ) ) &&
			! ( mark[ 0 ] === '_' && isWord( text[ at + mark.length ] ) )
		) {
			return at;
		}
	}
	return -1;
}

/**
 * Reads what is in a line.
 *
 * @param text   The line.
 * @param isOpen Whether more of it can come.
 * @param depth  How many marks it is in.
 */
export function readInline(
	text: string,
	isOpen = false,
	depth = 0
): Inline[] {
	const result: Inline[] = [];
	let plain = '';
	const flush = () => {
		if ( plain ) {
			result.push( { type: 'text', text: plain } );
			plain = '';
		}
	};
	let i = 0;
	while ( i < text.length ) {
		const rest = text.slice( i );
		if ( rest[ 0 ] === '\\' && /^\\[!-/:-@[-`{-~]/.test( rest ) ) {
			plain += rest[ 1 ];
			i += 2;
			continue;
		}
		if ( rest[ 0 ] === '`' ) {
			const mark = rest.match( /^`+/ )![ 0 ];
			const end = rest.indexOf( mark, mark.length );
			if ( end > 0 || isOpen ) {
				flush();
				const code = rest.slice(
					mark.length,
					end > 0 ? end : undefined
				);
				if ( code ) {
					result.push( { type: 'code', text: code } );
				}
				i += end > 0 ? end + mark.length : rest.length;
				continue;
			}
		}
		if ( rest.startsWith( '[[' ) ) {
			const reference = readReference( rest );
			if ( reference ) {
				flush();
				result.push( reference[ 0 ] );
				i += reference[ 1 ];
				continue;
			}
			if ( isOpen && ! rest.includes( ']]' ) ) {
				break;
			}
		}
		// The address stays in view, because the words of a link can say something else.
		const link = rest.match( /^!?\[([^\][]*)\]\(<?([^\s()<>]+)>?[^()]*\)/ );
		if ( link ) {
			plain += link[ 1 ] ? `${ link[ 1 ] } (${ link[ 2 ] })` : link[ 2 ];
			i += link[ 0 ].length;
			continue;
		}
		// Nobody writes bold in bold in bold. Without a limit, a long text could stop the page.
		const mark =
			depth < MAX_DEPTH &&
			MARKS.find(
				( { mark: name } ) =>
					rest.startsWith( name ) &&
					! ( name[ 0 ] === '_' && isWord( text[ i - 1 ] ) )
			);
		if ( mark ) {
			const { mark: name, type } = mark;
			const next = rest[ name.length ];
			if ( next && ! /\s/.test( next ) ) {
				const end = findEnd( rest, name, name.length );
				if ( end > 0 || isOpen ) {
					flush();
					result.push( {
						type,
						content: readInline(
							rest
								.slice( name.length, end > 0 ? end : undefined )
								// The first half of the mark that ends it.
								.replace( end > 0 ? /$^/ : /[*_]+$/, '' ),
							isOpen && end < 0,
							depth + 1
						),
					} );
					i += end > 0 ? end + name.length : rest.length;
					continue;
				}
			} else if ( isOpen && ! next ) {
				break;
			}
			plain += name;
			i += name.length;
			continue;
		}
		if ( isOpen && rest === '[' ) {
			break;
		}
		plain += rest[ 0 ];
		i++;
	}
	flush();
	return result;
}

const LIST_ITEM = /^( *)(?:[-*+]|(\d{1,9})[.)])(?: +(.*)|$)/;
const HEADING = /^(#{1,6})(?: +(.*?))?(?: +#+)?$/;
const FENCE = /^(`{3,}|~{3,})/;
const RULE = /^(?:(?:- *){3,}|(?:\* *){3,}|(?:_ *){3,})$/;
const SEPARATOR = /^\|?(?: *:?-+:? *\|)+(?: *:?-+:? *)?$|^\| *:?-+:? *$/;

const readCells = ( line: string ) =>
	line
		.trim()
		.replace( /^\||(?<!\\)\|$/g, '' )
		.split( /(?<!\\)\|/ )
		.map( ( cell ) => readInline( cell.trim().replace( /\\\|/g, '|' ) ) );

/**
 * Puts the lines of a paragraph into one, as a browser does. Two spaces at the end stay a line break.
 * @param lines
 */
const join = ( lines: string[] ) =>
	lines
		.map( ( line, index ) => {
			const isLast = index === lines.length - 1;
			if ( / {2,}$|\\$/.test( line ) && ! isLast ) {
				return line.replace( / +$|\\$/, '' ).trimStart() + '\n';
			}
			return line.trim() + ( isLast ? '' : ' ' );
		} )
		.join( '' );

function readList( lines: string[], isOpen: boolean ): List {
	const first = lines[ 0 ].match( LIST_ITEM )!;
	const indent = first[ 1 ].length;
	const list: List = {
		type: 'list',
		start: first[ 2 ] === undefined ? null : Number( first[ 2 ] ),
		items: [],
	};
	const items: { text: string[]; inner: string[] }[] = [];
	for ( const line of lines ) {
		const match = line.match( LIST_ITEM );
		if ( match && match[ 1 ].length <= indent + 1 ) {
			items.push( { text: [ match[ 3 ] ?? '' ], inner: [] } );
		} else if ( match || items.at( -1 )!.inner.length ) {
			items.at( -1 )!.inner.push( line );
		} else if ( line.trim() ) {
			items.at( -1 )!.text.push( line );
		}
	}
	items.forEach( ( { text, inner }, index ) => {
		const isLast = isOpen && index === items.length - 1;
		list.items.push( {
			content: readInline( join( text ), isLast && ! inner.length ),
			...( inner.length ? { list: readList( inner, isLast ) } : {} ),
		} );
	} );
	// The sign of the next item is there before its text.
	const last = list.items.at( -1 )!;
	if (
		isOpen &&
		list.items.length > 1 &&
		! last.content.length &&
		! last.list
	) {
		list.items.pop();
	}
	return list;
}

/**
 * Reads a text.
 *
 * @param text   The text.
 * @param isOpen Whether it is still being written.
 */
export function readText( text: string, isOpen = false ): SourceBlock[] {
	const lines = text
		.replace( /\r\n?/g, '\n' )
		// The next line can belong to the same block.
		.replace( isOpen ? /\n$/ : /$^/, '' )
		.split( '\n' );
	const blocks: SourceBlock[] = [];
	let i = 0;

	while ( i < lines.length ) {
		const start = i;
		const line = lines[ i ];
		const trimmed = line.trim();
		let block: Block | null = null;
		if ( ! trimmed ) {
			i++;
			continue;
		}

		const fence = trimmed.match( FENCE );
		const reference = readReference( trimmed );
		const heading = trimmed.match( HEADING );
		if ( fence ) {
			i++;
			const code = [];
			while (
				i < lines.length &&
				! lines[ i ].trim().startsWith( fence[ 1 ] )
			) {
				code.push( lines[ i++ ] );
			}
			i++;
			block = { type: 'code', text: code.join( '\n' ) };
		} else if ( reference && reference[ 1 ] === trimmed.length ) {
			i++;
			block = reference[ 0 ];
		} else if ( heading ) {
			i++;
			const isLast = isOpen && i === lines.length;
			const content = readInline( heading[ 2 ] ?? '', isLast );
			block = content.length ? { type: 'heading', content } : null;
		} else if ( RULE.test( trimmed ) ) {
			i++;
			// `---` can also be the start of something else, and at the end of a text it separates nothing.
			block =
				blocks.length && lines.slice( i ).some( ( l ) => l.trim() )
					? { type: 'rule' }
					: null;
		} else if ( LIST_ITEM.test( line ) ) {
			const hasNumbers = line.match( LIST_ITEM )![ 2 ] !== undefined;
			const belongs = ( next: string | undefined ) => {
				const item = next?.match( LIST_ITEM );
				return item
					? item[ 1 ].length > 1 ||
							( item[ 2 ] !== undefined ) === hasNumbers
					: /^ {2,}\S/.test( next ?? '' );
			};
			do {
				i++;
			} while (
				belongs( lines[ i ] ) ||
				// An empty line between two items.
				( lines[ i ]?.trim() === '' && belongs( lines[ i + 1 ] ) )
			);
			block = readList(
				lines.slice( start, i ),
				isOpen && i === lines.length
			);
		} else if ( trimmed.startsWith( '>' ) ) {
			while ( i < lines.length && lines[ i ].trim().startsWith( '>' ) ) {
				i++;
			}
			const content = readInline(
				join(
					lines
						.slice( start, i )
						.map( ( l ) => l.trim().replace( /^> ?/, '' ) )
				),
				isOpen && i === lines.length
			);
			block = content.length ? { type: 'quote', content } : null;
		} else if (
			trimmed.includes( '|' ) &&
			SEPARATOR.test( lines[ i + 1 ]?.trim() ?? '' ) &&
			readCells( line ).length === readCells( lines[ i + 1 ] ).length
		) {
			i += 2;
			while ( i < lines.length && lines[ i ].includes( '|' ) ) {
				i++;
			}
			const end = isOpen && i === lines.length ? i - 1 : i;
			const head = readCells( line );
			block = {
				type: 'table',
				head,
				rows: lines
					.slice( start + 2, Math.max( end, start + 2 ) )
					.map( ( row ) => {
						const cells = readCells( row );
						return head.map( ( _, index ) => cells[ index ] ?? [] );
					} ),
			};
		} else {
			do {
				i++;
			} while (
				i < lines.length &&
				lines[ i ].trim() &&
				! readReference( lines[ i ].trim() ) &&
				! FENCE.test( lines[ i ].trim() ) &&
				! HEADING.test( lines[ i ].trim() ) &&
				! LIST_ITEM.test( lines[ i ] ) &&
				! (
					lines[ i ].includes( '|' ) &&
					SEPARATOR.test( lines[ i + 1 ]?.trim() ?? '' )
				)
			);
			const isLast = isOpen && i === lines.length;
			// It can become a table, a list or a heading, and must not show as text before.
			const isUnclear =
				isLast &&
				( trimmed.startsWith( '|' ) ||
					/^(?:#{1,6}|[-*+_=~`]{1,3}|\d{1,3}[.)]?)$/.test(
						lines[ i - 1 ].trim()
					) );
			const from = isUnclear && ! trimmed.startsWith( '|' ) ? i - 1 : i;
			const content =
				isUnclear && trimmed.startsWith( '|' )
					? []
					: readInline( join( lines.slice( start, from ) ), isLast );
			block = content.length ? { type: 'paragraph', content } : null;
		}
		if ( block ) {
			blocks.push( {
				source: lines.slice( start, i ).join( '\n' ),
				block,
			} );
		}
	}
	return blocks;
}

/**
 * Reads only the references in a text, and leaves everything else as it is.
 *
 * @param text The text.
 */
export function readReferences( text: string ): ( string | Reference )[] {
	const pieces: ( string | Reference )[] = [];
	let from = 0;
	for (
		let at = text.indexOf( '[[' );
		at !== -1;
		at = text.indexOf( '[[', at + 2 )
	) {
		const reference = readReference( text.slice( at ) );
		if ( reference ) {
			pieces.push( text.slice( from, at ), reference[ 0 ] );
			from = at + reference[ 1 ];
		}
	}
	return [ ...pieces, text.slice( from ) ].filter( Boolean );
}

/**
 * Returns the pages in the lists of a text, such as `[[pages 12 34]]`.
 *
 * @param text The text.
 */
export const getListedPages = ( text: string ): string[] =>
	readReferences( text ).flatMap( ( piece ) =>
		typeof piece !== 'string' && piece.kind === 'pages' ? piece.ids : []
	);

/**
 * Returns what a text refers to, such as `page:149`, each once.
 *
 * @param blocks The blocks.
 */
export function getReferences( blocks: SourceBlock[] ): string[] {
	const found = new Set< string >();
	const add = ( { kind, ids }: Reference ) =>
		ids.forEach( ( id ) => found.add( getKey( kind, id ) ) );
	const readAll = ( content: Inline[] ) =>
		content.forEach( ( inline ) => {
			if ( inline.type === 'reference' ) {
				add( inline );
			} else if ( 'content' in inline ) {
				readAll( inline.content );
			}
		} );
	const readItems = ( { items }: List ) =>
		items.forEach( ( { content, list } ) => {
			readAll( content );
			if ( list ) {
				readItems( list );
			}
		} );
	for ( const { block } of blocks ) {
		if ( block.type === 'reference' ) {
			add( block );
		} else if ( block.type === 'list' ) {
			readItems( block );
		} else if ( block.type === 'table' ) {
			[ block.head, ...block.rows ].flat().forEach( readAll );
		} else if ( 'content' in block ) {
			readAll( block.content );
		}
	}
	return [ ...found ];
}

/**
 * Returns what a text shows as a whole: only what is on a line of its own. In a sentence, there is only a title.
 *
 * @param blocks The blocks.
 */
export const getShownReferences = ( blocks: SourceBlock[] ): string[] =>
	blocks.flatMap( ( { block } ) =>
		block.type === 'reference'
			? block.ids.map( ( id ) => getKey( block.kind, id ) )
			: []
	);

/** Kinds that are several things of another kind. */
const PLURALS: Record< string, string > = { pages: 'page' };

/**
 * Returns how the server names a thing.
 *
 * @param kind The kind in the text.
 * @param id   The ID.
 */
export const getKey = ( kind: string, id: string ) =>
	`${ PLURALS[ kind ] ?? kind }:${ id }`;
