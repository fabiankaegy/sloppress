/**
 * Checks that the minifier of core understands stylesheets.
 *
 * It does not know nesting. It drops what it can not read, and can end a media query too early, so that
 * a site in production looks different from the one of a developer. The build does not say so.
 *
 * Usage: node tools/slopfork/check-minified-css.js <file>...
 */

const { readFileSync } = require( 'node:fs' );
const CleanCSS = require( 'clean-css' );

let isValid = true;
for ( const file of process.argv.slice( 2 ) ) {
	const css = readFileSync( file, 'utf8' )
		// What is in here is lost too, but then a transition only has no start.
		.replace( /@starting-style\s*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/g, '' );
	// The options of `cssmin` in Gruntfile.js.
	const { errors, warnings } = new CleanCSS( {
		compatibility: 'ie11',
	} ).minify( css );
	for ( const problem of [ ...errors, ...warnings ] ) {
		isValid = false;
		console.error( `${ file }: ${ problem.replace( /\s+/g, ' ' ) }` );
	}
}
process.exitCode = isValid ? 0 : 1;
