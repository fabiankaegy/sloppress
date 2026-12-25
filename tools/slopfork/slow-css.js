/**
 * Finds CSS that makes a page slow, in files given as arguments. `lint.sh` runs it. What it finds
 * must not come back, because nobody sees the reason for the delay:
 *
 * - `.card:has(img) > :last-child`. Something with `:has()` that ends without a name. When any other
 *   rule on the page has `:has()`, also one of a plugin, browsers calculate the styles of thousands
 *   of elements again for each one that something adds or changes. With a class at the end, they
 *   only look at the elements that have it.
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

/** Tells whether the elements at the end of a selector have a class, an ID, an attribute, or a tag. */
function hasName( selector ) {
	const last = without( without( split( selector, /[\s>+~]/ ).pop() ?? '', 'has' ), 'not' );
	const inner = /:(?:is|where)\((.*)\)/.exec( last )?.[ 1 ];
	const own = last.replace( /:(?:is|where)\(.*\)/, '' ).replace( /::?[a-z-]+(\([^)]*\))?/g, '' );
	return /[.#[]|^[a-z]/i.test( own ) || ( !! inner && split( inner, /,/ ).every( hasName ) );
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
			} else if ( selector.includes( ':has(' ) && ! hasName( selector ) ) {
				report( rule, `\`${ selector }\` has :has() and no name at the end. Add a class there.` );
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
