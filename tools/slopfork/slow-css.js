/**
 * Finds CSS that makes a page slow, in files given as arguments. `lint.sh` runs it. What it finds
 * must not come back, because nobody sees the reason for the delay:
 *
 * - `.card:has(img) > :last-child` or `.card:has(img) a`. Something with `:has()` that ends without a
 *   class, also in a rule inside of it. Browsers keep the ends of all rules with `:has()` in one
 *   list, also those of plugins. When something changes in an element that any of them is about, they
 *   calculate everything in it that is in this list, such as every link. With a class at the end,
 *   they only look at the elements that have it.
 * - `.card:has(img) .ab-item`. The same with a class that every row, cell or item of the toolbar has.
 *   Set a custom property on the card, and use it in a rule for `.ab-item` without `:has()`.
 * - `body:has(.footer) .message`. Browsers calculate the whole page again for each element that
 *   something adds. Start at an element close to the other one, such as `.page:has(.footer) ~ .message`.
 * - `:has([class~="open"])`. Browsers check it for the whole page whenever any class changes. Use
 *   `:has(.open)`.
 * - `[class*="col-"] *`. The same, for everything in an element whose class changes.
 * - `transition: all` watches every property, and the ones for the size and place of an element
 *   make browsers calculate the layout for each frame. Use `transform` and `opacity`.
 */

const fs = require( 'fs' );
const path = require( 'path' );
const { createRequire } = require( 'module' );

const requireFromGutenberg = createRequire( path.resolve( __dirname, '../../gutenberg/packages/theme-build-tools/package.json' ) );
const scss = requireFromGutenberg( 'postcss-scss' );

const SLOW_TRANSITION = /(^|[\s,])(all|width|height|top|left|right|bottom|margin[a-z-]*|padding[a-z-]*|inset[a-z-]*|grid-template[a-z-]*)(?=[\s,]|$)/;

/** What upstream has, and what is the smaller problem here. */
const ALLOWED_TRANSITIONS = new Set( [
	// The edges of a list, when its width changes.
	'padding ease-out 0.1s',
] );

/** Classes that many elements of a page have. */
const COMMON = /\.(ab-item|button|dataviews-(title-field|selection-checkbox|view-table__cell-content-wrapper|view-table-header-button))(?![\w-])/;

/** Splits a selector where it is not in parentheses. */
function split( selector, separator ) {
	const parts = [ '' ];
	let depth = 0;
	for ( const character of selector ) {
		depth += { '(': 1, '[': 1, ')': -1, ']': -1 }[ character ] ?? 0;
		if ( ! depth && separator.test( character ) ) {
			parts.push( '' );
		} else {
			parts[ parts.length - 1 ] += character;
		}
	}
	return parts.map( ( part ) => part.trim() ).filter( Boolean );
}

/** Takes out a pseudo-class with everything in its parentheses. */
function without( selector, name ) {
	const start = selector.indexOf( `:${ name }(` );
	if ( start < 0 ) {
		return selector;
	}
	let end = start + name.length + 1;
	let depth = 0;
	do {
		depth += { '(': 1, ')': -1 }[ selector[ end ] ] ?? 0;
		end++;
	} while ( depth && end < selector.length );
	return without( selector.slice( 0, start ) + selector.slice( end ), name );
}

/**
 * Tells whether the elements at the end of a selector have a name.
 *
 * @param {string} selector The selector.
 * @param {RegExp} name     What a name is. Default a class, an ID, an attribute, or a tag.
 * @return {boolean} Whether they do.
 */
function hasName( selector, name = /[.#[&]|^[a-z]/i ) {
	const last = without( without( split( selector, /[\s>+~]/ ).pop() ?? '', 'has' ), 'not' );
	const inner = /:(?:is|where)\((.*)\)/.exec( last )?.[ 1 ];
	const own = last.replace( /:(?:is|where)\(.*\)/, '' ).replace( /::?[a-z-]+(\([^)]*\))?/g, '' );
	return name.test( own ) || ( !! inner && split( inner, /,/ ).every( ( one ) => hasName( one, name ) ) );
}

/**
 * Tells whether a selector with `:has()` ends with something that only a few elements have. When
 * the elements at the end are the ones that `:has()` is about, a tag is enough.
 */
function hasRareName( selector ) {
	const parts = split( selector, /[\s>+~]/ );
	const last = parts.pop();
	const inner = /:(?:is|where)\((.*)\)/.exec( last )?.[ 1 ];
	if ( inner && ! split( inner, /,/ ).filter( ( one ) => one.includes( ':has(' ) && split( one, /[\s>+~]/ ).length > 1 ).every( hasRareName ) ) {
		return false;
	}
	if ( COMMON.test( last ) && parts.some( ( part ) => part.includes( ':has(' ) ) ) {
		return false;
	}
	// A page has only a few line breaks, with nothing in them.
	return 'br' === last || hasName( selector, last.includes( ':has(' ) ? undefined : /[.#]|\[data-/ );
}

/** Returns the selectors of a rule, with the ones around it. */
function getSelectors( rule ) {
	let parent = rule.parent;
	while ( parent && parent.type !== 'rule' ) {
		parent = parent.parent;
	}
	const own = split( rule.selector.replace( /\/\*.*?\*\/|\/\/.*$/gms, '' ), /,/ );
	if ( ! parent ) {
		return own;
	}
	const outer = getSelectors( parent );
	return own.flatMap( ( selector ) =>
		outer.map( ( around ) => ( selector.includes( '&' ) ? selector.replaceAll( '&', around ) : `${ around } ${ selector }` ) )
	);
}

const problems = [];
for ( const file of process.argv.slice( 2 ) ) {
	const report = ( { source }, text ) => problems.push( `${ file }:${ source.start.line }: ${ text }` );
	const root = scss.parse( fs.readFileSync( file, 'utf8' ), { from: file } );
	root.walkRules( ( rule ) => {
		if ( rule.parent.name?.endsWith( 'keyframes' ) ) {
			return;
		}
		for ( const selector of getSelectors( rule ) ) {
			if ( /(^|[\s>+~(])(html|body|:root)[^\s>+~]*:has\(/.test( selector ) ) {
				report( rule, `\`${ selector }\` has :has() on the whole page. Use an element closer to what it changes.` );
			} else if ( /:has\([^{]*\[(class|style)[~^$*|]?=/.test( selector ) ) {
				report( rule, `\`${ selector }\` checks an attribute in :has(). Use a class.` );
			} else if ( selector.includes( ':has(' ) && ! hasRareName( selector ) ) {
				report( rule, `\`${ selector }\` has :has(), and many elements are like the one at its end. Use a class that only a few have, or a custom property.` );
			} else if ( /\[(class|style)[~^$*|]?=/.test( selector ) && ! hasName( selector ) ) {
				report( rule, `\`${ selector }\` checks an attribute and has no name at the end. Add a class or a tag there.` );
			}
		}
	} );
	root.walkDecls( /^transition(-property)?$/, ( declaration ) => {
		if ( SLOW_TRANSITION.test( declaration.value ) && ! ALLOWED_TRANSITIONS.has( declaration.value ) ) {
			report( declaration, `\`${ declaration.prop }: ${ declaration.value.replace( /\s+/g, ' ' ) }\` makes the browser calculate the layout for each frame. Use transform and opacity.` );
		}
	} );
}
if ( problems.length ) {
	console.error( [ ...new Set( problems ) ].join( '\n' ) );
	process.exit( 1 );
}
