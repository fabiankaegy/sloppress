#!/usr/bin/env node

/**
 * Lists the texts that each script translates, in `src/wp-includes/assets/script-texts.php`, and those of PHP.
 *
 * Language packs have a file for each script of upstream, and know nothing about the ones that are only here, or
 * about texts that moved to another script. PHP finds the translations of these texts with this list, see
 * `src/wp-includes/script-translations.php`.
 *
 * It reads the finished scripts, because only these have everything that a bundle includes.
 */

const fs = require( 'fs' );
const path = require( 'path' );
const ts = require( 'typescript' );

const rootDir = path.resolve( process.argv[ 2 ] ?? path.join( __dirname, '../../src' ) );
const FOLDERS = [ 'wp-admin/js', 'wp-includes/js' ];

/** The arguments after the text, by the name of the function. */
const FUNCTIONS = {
	__: [ 'domain' ],
	_x: [ 'context', 'domain' ],
	_n: [ 'plural', 'number', 'domain' ],
	_nx: [ 'plural', 'number', 'context', 'domain' ],
};

/**
 * Returns the texts of WordPress in a script, as a language file names them.
 *
 * @param {string} code The code.
 * @return {string[]} The texts, with their context before them, and their plural after them.
 */
function getTexts( code ) {
	const texts = new Set();
	const visit = ( node ) => {
		if ( ts.isCallExpression( node ) ) {
			// Bundlers write `( 0, i18n.__ )( 'Text' )`.
			let callee = node.expression;
			while ( ts.isParenthesizedExpression( callee ) || ts.isBinaryExpression( callee ) ) {
				callee = callee.expression ?? callee.right;
			}
			const name = callee.name?.text ?? callee.text;
			const [ text, ...others ] = node.arguments;
			if ( Object.hasOwn( FUNCTIONS, name ) && text && ts.isStringLiteralLike( text ) && text.text ) {
				const values = {};
				FUNCTIONS[ name ].forEach( ( key, index ) => {
					if ( others[ index ] && ts.isStringLiteralLike( others[ index ] ) ) {
						values[ key ] = others[ index ].text;
					}
				} );
				// The others are texts of plugins.
				if ( ( values.domain ?? 'default' ) === 'default' ) {
					texts.add( ( values.context ? `${ values.context }\u0004` : '' ) + text.text + ( values.plural ? `\0${ values.plural }` : '' ) );
				}
			}
		}
		ts.forEachChild( node, visit );
	};
	visit( ts.createSourceFile( 'script.js', code, ts.ScriptTarget.Latest, false, ts.ScriptKind.JS ) );
	return Array.from( texts ).sort();
}

const STRING = `'((?:\\\\.|[^'\\\\])*)'`;

/**
 * Returns the texts of WordPress in a file of PHP, except for those with a plural.
 *
 * @param {string} code The code.
 * @return {string[]} The texts, with their context before them.
 */
function getPhpTexts( code ) {
	const unquote = ( text ) => text.replace( /\\([\\'])/g, '$1' );
	return [
		...Array.from( code.matchAll( RegExp( `\\b(?:__|_e|esc_(?:html|attr)_[_e])\\(\\s*${ STRING }\\s*\\)`, 'g' ) ), ( [ , text ] ) => unquote( text ) ),
		...Array.from(
			code.matchAll( RegExp( `\\b(?:_x|_ex|esc_(?:html|attr)_x)\\(\\s*${ STRING },\\s*${ STRING }\\s*\\)`, 'g' ) ),
			( [ , text, context ] ) => `${ unquote( context ) }\u0004${ unquote( text ) }`
		),
		// Only labels exist with other capitals.
	].filter( ( text ) => text && text.length < 80 );
}

const quote = ( text ) => `'${ text.replace( /[\\']/g, '\\$&' ) }'`;

function build() {
	const lines = [];
	for ( const folder of FOLDERS ) {
		const files = fs.readdirSync( path.join( rootDir, folder ), { recursive: true } ).sort();
		for ( const file of files ) {
			if ( ! file.endsWith( '.js' ) || /\.min\.js$|(^|\/)(development|vendor|tinymce)\//.test( file ) ) {
				continue;
			}
			const texts = getTexts( fs.readFileSync( path.join( rootDir, folder, file ), 'utf8' ) );
			if ( texts.length ) {
				lines.push( `\t${ quote( `${ folder }/${ file.replaceAll( path.sep, '/' ) }` ) } => array(${ texts.map( quote ).join( ',' ) }),` );
			}
		}
	}

	const phpTexts = new Set();
	for ( const folder of [ 'wp-admin', 'wp-includes' ] ) {
		for ( const file of fs.readdirSync( path.join( rootDir, folder ), { recursive: true } ) ) {
			if ( file.endsWith( '.php' ) && ! file.startsWith( 'assets' ) ) {
				getPhpTexts( fs.readFileSync( path.join( rootDir, folder, file ), 'utf8' ) ).forEach( ( text ) => phpTexts.add( text ) );
			}
		}
	}
	lines.push( `\t'php' => array(${ Array.from( phpTexts ).sort().map( quote ).join( ',' ) }),` );

	const target = path.join( rootDir, 'wp-includes/assets/script-texts.php' );
	fs.writeFileSync( target, `<?php return array(\n${ lines.join( '\n' ) }\n);\n` );
	// eslint-disable-next-line no-console -- It is a command.
	console.log( `Listed the texts of ${ lines.length - 1 } scripts and of PHP.` );
}

if ( require.main === module ) {
	build();
}

module.exports = { getTexts, getPhpTexts };
