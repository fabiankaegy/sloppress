/**
 * Finds what looks different on the site and in the editor.
 *
 * The editor has more elements and attributes than the site, so this compares what people see: the texts and
 * images in their order, with their place, size, lines, and the styles that say how a text looks.
 *
 * It names the cause, and not what follows from it. If one more line moves everything below, only the line counts.
 */

const STYLES = { color: 'color', fontFamily: 'font-family', fontSize: 'font-size', fontStyle: 'font-style', fontWeight: 'font-weight', lineHeight: 'line-height', letterSpacing: 'letter-spacing', textAlign: 'text-align', textTransform: 'text-transform' };

/** Styles that decide where a line ends. */
const LINES = { textWrapStyle: 'text-wrap', hyphens: 'hyphens', wordBreak: 'word-break' };

const TOLERANCE = 1.5;

/**
 * What the editor shows where there is no content yet, and the buttons to add some. The site leaves these out.
 *
 * An empty text inside of a component has no element on the site. An empty paragraph has one, see `getEditorItems()`.
 * Blocks can mark their own hints with `data-editor-hint`.
 */
const PLACEHOLDER = '.components-placeholder, .block-editor-media-placeholder';
// Also the element around it, if there is nothing else in it.
const HINT = `:is(${ PLACEHOLDER }, [data-editor-hint], :is(figure, div, span, [data-block]):has(> :is(${ PLACEHOLDER })):not(:has(> :not(${ PLACEHOLDER }))))`;
const HINTS = `
.is-comparing :is(${ HINT }, .block-list-appender, .block-editor-button-block-appender, .block-editor-default-block-appender),
.is-comparing :has(> [data-rich-text-placeholder]),
.is-comparing .wp-block-button:has([data-rich-text-placeholder]) { display: none !important; }
/* On the site, the next block is the first one then. */
.is-comparing :is(.is-layout-flow, .is-layout-constrained) > ${ HINT }:first-child + * { margin-block-start: 0 !important; }
`;

/** What the editor always shows as an example, because it does not know what a page of the site will have there. */
const EXAMPLES = [ 'query-no-results', 'query-pagination', 'post-navigation-link', 'post-terms', 'post-author-biography', 'avatar', 'query-title', 'term-description', 'comments', 'post-comments-form' ].map( ( name ) => `[data-type="core/${ name }"]` ).join( ', ' ) + ', p[data-type="core/post-template"]';

/** Writes a text as people type it. On the site, WordPress has better quotes and dashes. */
const normalize = ( text ) => text.replace( /[\uFEFF\s]+/g, ' ' ).replace( /[‘’′]/g, "'" ).replace( /[“”″]/g, '"' ).replace( /…/g, '...' ).replace( /[–—]|--+/g, '-' ).replace( /×/g, 'x' ).trim();

/** Tools of the editor, which are not content. */
const TOOLS = '.components-button, .block-editor-block-list__insertion-point, style, script';

/** Returns the last words of each line of a text, except for the last line. */
function getLines( node ) {
	const range = node.ownerDocument.createRange();
	const lines = [];
	let last;
	for ( const { 0: word, index } of node.data.matchAll( /[^\s\uFEFF]+/g ) ) {
		range.setStart( node, index );
		range.setEnd( node, index + 1 );
		const { bottom } = range.getBoundingClientRect();
		if ( last && bottom - last.bottom > 2 ) {
			lines.push( normalize( last.words.slice( -3 ).join( ' ' ) ) );
			last = null;
		}
		last = { bottom, words: [ ...( last?.words ?? [] ), word ] };
	}
	return lines;
}

/** Whether anything of an element is on the page: not if it is hidden, or cut off by an element around it, such as a closed panel. */
function isVisible( element, rect ) {
	if ( ! rect.width || ! rect.height || ! element.checkVisibility( { opacityProperty: true, visibilityProperty: true } ) ) {
		return false;
	}
	const view = element.ownerDocument.defaultView;
	let { left, right, top, bottom } = rect;
	for ( let around = element; around && around !== element.ownerDocument.body; around = around.parentElement ) {
		if ( view.getComputedStyle( around ).overflow !== 'visible' ) {
			const box = around.getBoundingClientRect();
			[ left, right, top, bottom ] = [ Math.max( left, box.left ), Math.min( right, box.right ), Math.max( top, box.top ), Math.min( bottom, box.bottom ) ];
		}
	}
	// Texts for screen readers are one pixel, and a line can be as thin as that.
	return Math.min( right - left, bottom - top ) > 0 && Math.max( right - left, bottom - top ) > 1;
}

/** Returns what is visible in a document. */
function getItems( root ) {
	const items = [];
	const view = root.ownerDocument.defaultView;
	const top = root.getBoundingClientRect();
	const add = ( element, text, rect, lines ) => {
		if ( isVisible( element, rect ) ) {
			const style = view.getComputedStyle( element );
			// `start` is the left or the right side.
			const read = ( key ) => ( style[ key ] === 'start' ? ( style.direction === 'rtl' ? 'right' : 'left' ) : style[ key ] );
			const styles = lines && Object.fromEntries( [ ...Object.keys( STYLES ), ...Object.keys( LINES ) ].map( ( key ) => [ key, read( key ) ] ) );
			items.push( { text, isExample: Boolean( element.closest( EXAMPLES ) ), lines, styles, x: rect.x - top.x, y: rect.y - top.y, width: rect.width, height: rect.height } );
		}
	};
	const walker = root.ownerDocument.createTreeWalker( root, 5 );
	while ( walker.nextNode() ) {
		const { currentNode: node } = walker;
		if ( node.nodeType === 3 ) {
			const text = normalize( node.data );
			if ( text && ! node.parentElement.closest( TOOLS ) ) {
				const range = root.ownerDocument.createRange();
				// Spaces at the start or end have no place.
				range.setStart( node, node.data.search( /[^\uFEFF\s]/ ) );
				range.setEnd( node, node.data.replace( /[\uFEFF\s]+$/, '' ).length );
				add( node.parentElement, text, range.getBoundingClientRect(), getLines( node ) );
			}
		} else if ( /^(IMG|VIDEO|AUDIO|HR|svg)$/.test( node.nodeName ) && ! node.closest( TOOLS ) ) {
			add( node, `<${ node.nodeName.toLowerCase() }>`, node.getBoundingClientRect() );
		}
	}
	return items;
}

/** Hides the hints of the editor while it reads what is visible. Nothing of that reaches the screen. */
function getEditorItems( root ) {
	const { body, head } = root.ownerDocument;
	if ( ! head.querySelector( '#story-hints' ) ) {
		const style = root.ownerDocument.createElement( 'style' );
		style.id = 'story-hints';
		style.textContent = HINTS;
		head.append( style );
	}
	// The margins of an empty element collapse, which a hint would prevent.
	const empty = [ ...root.querySelectorAll( '[data-block]:has(> [data-rich-text-placeholder])' ) ].map( ( element ) => {
		const copy = element.cloneNode( false );
		// What people can write in always has the height of a line.
		copy.removeAttribute( 'contenteditable' );
		element.before( copy );
		return copy;
	} );
	body.classList.add( 'is-comparing' );
	try {
		return getItems( root );
	} finally {
		empty.forEach( ( copy ) => copy.remove() );
		body.classList.remove( 'is-comparing' );
	}
}

const px = ( value ) => `${ Math.round( value * 10 ) / 10 }px`;

/** Pairs what is on both sides, with as few leftovers as possible. */
function pair( before, after ) {
	const lengths = Array.from( { length: before.length + 1 }, () => new Uint16Array( after.length + 1 ) );
	for ( let i = before.length - 1; i >= 0; i-- ) {
		for ( let j = after.length - 1; j >= 0; j-- ) {
			lengths[ i ][ j ] = before[ i ].text === after[ j ].text ? lengths[ i + 1 ][ j + 1 ] + 1 : Math.max( lengths[ i + 1 ][ j ], lengths[ i ][ j + 1 ] );
		}
	}
	const pairs = [];
	let i = 0;
	let j = 0;
	while ( i < before.length || j < after.length ) {
		if ( i < before.length && j < after.length && before[ i ].text === after[ j ].text ) {
			pairs.push( [ before[ i++ ], after[ j++ ] ] );
		} else if ( j >= after.length || ( i < before.length && lengths[ i + 1 ][ j ] >= lengths[ i ][ j + 1 ] ) ) {
			pairs.push( [ before[ i++ ], null ] );
		} else {
			pairs.push( [ null, after[ j++ ] ] );
		}
	}
	// The same thing can have another place in the code, but not on the screen.
	for ( const leftover of pairs.filter( ( [ , editor ] ) => ! editor ) ) {
		const other = pairs.find( ( [ site, editor ] ) => ! site && editor.text === leftover[ 0 ].text );
		if ( other ) {
			leftover[ 1 ] = other[ 1 ];
			pairs.splice( pairs.indexOf( other ), 1 );
		}
	}
	return pairs;
}

/**
 * Compares two lists of what is visible.
 *
 * @return {Object[]} The causes. Each has a `property`, the `cause` as a sentence, the values on both sides, and the
 *                    `texts` where it is.
 */
export function compareItems( before, after ) {
	const causes = new Map();
	const add = ( text, property, cause, site, editor ) => {
		const known = causes.get( cause ) ?? { property, cause, site, editor, texts: [] };
		known.texts.push( text );
		causes.set( cause, known );
	};
	// How far something has moved because of what is before it.
	const shifts = { x: [ 0 ], y: [ 0 ] };
	const steps = { x: [], y: [] };
	const last = { x: 0, y: 0 };
	let isAfterLeftover = false;
	const has = ( values, value ) => values.some( ( known ) => Math.abs( known - value ) <= TOLERANCE );
	// The same step again and again, as with another gap in a list, is one cause.
	const isKnown = ( axis, value ) => has( shifts[ axis ], value ) || has( steps[ axis ], value - last[ axis ] );
	const move = ( axis, value ) => ! has( shifts[ axis ], value ) && shifts[ axis ].push( value );

	for ( const [ site, editor ] of pair( before, after ) ) {
		if ( ! site && editor.isExample ) {
			isAfterLeftover = true;
			continue;
		}
		if ( ! site || ! editor ) {
			const { text } = site ?? editor;
			const property = site ? 'Only on the site' : 'Only in the editor';
			add( text, property, `${ property }: ${ text.length > 60 ? `${ text.slice( 0, 60 ) }…` : text }`, site ? 'There' : 'Missing', site ? 'Missing' : 'There' );
			isAfterLeftover = true;
			continue;
		}
		const shift = { x: editor.x - site.x, y: editor.y - site.y };
		if ( isAfterLeftover ) {
			// What is only on one side can move the next one.
			move( 'x', shift.x );
			move( 'y', shift.y );
			isAfterLeftover = false;
		}
		const styles = site.styles ? Object.entries( STYLES ).filter( ( [ key ] ) => site.styles[ key ] !== editor.styles[ key ] ) : [];
		styles.forEach( ( [ key, name ] ) => add( site.text, name, `\`${ name }\` is ${ site.styles[ key ] } on the site and ${ editor.styles[ key ] } in the editor`, site.styles[ key ], editor.styles[ key ] ) );
		const line = site.lines ? Array.from( { length: Math.max( site.lines.length, editor.lines.length ) } ).findIndex( ( _, index ) => site.lines[ index ] !== editor.lines[ index ] ) : -1;
		if ( line !== -1 && ! styles.some( ( [ key ] ) => key !== 'color' ) ) {
			const reason = Object.entries( LINES ).find( ( [ key ] ) => site.styles[ key ] !== editor.styles[ key ] );
			const describe = ( { lines } ) => ( lines[ line ] ? `… ${ lines[ line ] }` : 'One line' );
			add( site.text, reason ? reason[ 1 ] : 'Lines', reason ? `\`${ reason[ 1 ] }: ${ site.styles[ reason[ 0 ] ] }\` is ${ editor.styles[ reason[ 0 ] ] === 'auto' ? 'missing' : editor.styles[ reason[ 0 ] ] } in the editor` : 'Lines end at another word', describe( site ), describe( editor ) );
		}
		// Another color does not move a text, but another font does.
		const isExplained = styles.some( ( [ key ] ) => key !== 'color' ) || line !== -1;
		if ( ! isExplained ) {
			for ( const [ axis, name ] of [ [ 'x', 'Left' ], [ 'y', 'Top' ] ] ) {
				if ( ! isKnown( axis, shift[ axis ] ) ) {
					add( site.text, name, `${ px( Math.abs( shift[ axis ] ) ) } ${ axis === 'x' ? ( shift.x > 0 ? 'more to the right' : 'more to the left' ) : shift.y > 0 ? 'lower' : 'higher' } in the editor`, px( site[ axis ] ), px( editor[ axis ] ) );
					steps[ axis ].push( shift[ axis ] - last[ axis ] );
				}
			}
			for ( const name of site.lines ? [ 'height' ] : [ 'width', 'height' ] ) {
				if ( Math.abs( site[ name ] - editor[ name ] ) > TOLERANCE ) {
					add( site.text, name, `Another ${ name } in the editor: ${ px( editor[ name ] ) } instead of ${ px( site[ name ] ) }`, px( site[ name ] ), px( editor[ name ] ) );
				}
			}
		}
		// What comes after it moves by the same, or also by the difference of its size.
		move( 'x', shift.x );
		move( 'y', shift.y );
		if ( ! site.lines || line !== -1 ) {
			move( 'x', shift.x + editor.width - site.width );
		}
		move( 'y', shift.y + editor.height - site.height );
		Object.assign( last, shift );
	}
	return [ ...causes.values() ];
}

export const compare = ( site, editor ) => compareItems( getItems( site ), getEditorItems( editor ) );
