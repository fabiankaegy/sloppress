/**
 * Formats numbers and dates in the language of the page.
 *
 * JavaScript uses the language of the browser if code does not say which one it wants, for example in
 * `count.toLocaleString()`. PHP does not know that language, and a text such as "20 von 5.015" should not mix two of
 * them. So files for the browser ask for the language that PHP had, which is the one of the page.
 */

const METHODS = { __proto__: null, localeCompare: 1, toLocaleDateString: 0, toLocaleString: 0, toLocaleTimeString: 0 };
const CLASSES = new Set( [ 'Collator', 'DateTimeFormat', 'DurationFormat', 'ListFormat', 'NumberFormat', 'PluralRules', 'RelativeTimeFormat', 'Segmenter' ] );

/**
 * Returns the language of the page. This has to be the same as `Intl::setLocale()` in PHP.
 *
 * PHP writes `data-language` when it had to use another one.
 */
function getPageLanguage() {
	const { documentElement } = document;
	const language = document.getElementById( 'wp-react-data' )?.dataset.language ?? documentElement.lang;
	return /^[a-z]{2,3}(?:-[A-Z][a-z]{3})?(?:-(?:[A-Z]{2}|\d{3}))?(?=-|$)/.exec( language )?.[ 0 ] ?? 'en-US';
}

/** Returns the position of the language in the arguments of a call, or -1 if the call has none. */
function findPosition( callee ) {
	if ( callee.type !== 'MemberExpression' || callee.computed ) {
		return -1;
	}
	const { object, property } = callee;
	if ( object.type === 'Identifier' && object.name === 'Intl' ) {
		return CLASSES.has( property.name ) ? 0 : -1;
	}
	return METHODS[ property.name ] ?? -1;
}

/** Returns whether a call means the language of the browser: `undefined`, which a bundler can write as `void 0`, or an empty list. */
const isNone = ( { type, name, operator, elements } ) => ( type === 'Identifier' && name === 'undefined' ) || ( type === 'UnaryExpression' && operator === 'void' ) || elements?.length === 0;

/** Adds the language to all calls in a file that can go without one. */
function addPageLanguage( utils, code ) {
	if ( ! /\bIntl\b|[cC]ompare\b|\btoLocale/.test( code ) ) {
		return code;
	}
	const { program } = utils.parseSync( 'chunk.js', code );
	const changes = [];
	const visit = ( { callee, arguments: values, end } ) => {
		const position = findPosition( callee );
		if ( position === -1 || values.length < position || values.some( ( { type } ) => type === 'SpreadElement' ) ) {
			return;
		}
		const value = values[ position ];
		if ( ! value ) {
			const last = values.at( -1 );
			// `new Intl.NumberFormat` does not need parentheses.
			const hasNone = ! last && callee.end === end;
			changes.push( last ? [ last.end, last.end, ', $pageLanguage()' ] : hasNone ? [ end, end, '($pageLanguage())' ] : [ end - 1, end - 1, '$pageLanguage()' ] );
		} else if ( isNone( value ) ) {
			changes.push( [ value.start, value.end, '$pageLanguage()' ] );
		} else if ( ! /^(Literal|TemplateLiteral|ArrayExpression)$/.test( value.type ) ) {
			changes.push( [ value.start, value.start, '((' ], [ value.end, value.end, ') ?? $pageLanguage())' ] );
		}
	};
	new utils.Visitor( { CallExpression: visit, NewExpression: visit } ).visit( program );
	if ( ! changes.length ) {
		return code;
	}
	changes.sort( ( [ a ], [ b ] ) => b - a );
	const result = changes.reduce( ( text, [ start, end, change ] ) => text.slice( 0, start ) + change + text.slice( end ), code );
	return `${ result }\n${ getPageLanguage.toString().replace( 'getPageLanguage', '$pageLanguage' ) }\n`;
}

/** The plugin of the bundler. */
const pageLanguage = ( utils ) => ( {
	name: 'page-language',
	renderChunk: ( code ) => ( { code: addPageLanguage( utils, code ) } ),
} );

module.exports = { addPageLanguage, pageLanguage };
