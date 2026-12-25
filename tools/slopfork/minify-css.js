/**
 * Minifies the CSS of core, as the Grunt task `cssmin`.
 *
 * The minifier of upstream does not know the CSS of today: it drops nested rules, `@starting-style` and more,
 * and the build does not say so. This one is the minifier that Gutenberg uses too. It stops the build
 * when it can not read something.
 */

const LICENSES = /\/\*![\s\S]*?\*\//g;

/**
 * @param {string} css
 * @param {string} filename For messages.
 * @return {string} The same rules in fewer bytes.
 */
function minify( css, filename ) {
	// Not at the top, because Grunt installs new packages after it has read this file. And not the copy in `gutenberg/`,
	// because CI does not install the packages there when it has a build.
	const { Features, transform } = require( 'lightningcss' );
	const { code } = transform( {
		filename,
		code: Buffer.from( css ),
		minify: true,
		// `(min-width: 783px)` stays, because older browsers do not know `(width >= 783px)`.
		include: Features.MediaQueries,
	} );
	const rules = code
		.toString()
		.replace( LICENSES, '' )
		.trim()
		// Icons stay `\f141`, because the page can have another charset.
		.replace( /([^\0-\x7f])([\da-f\s]?)/giu, ( _, character, next ) => `\\${ character.codePointAt( 0 ).toString( 16 ) }${ next && ' ' }${ next }` );
	// Only the first license would stay in its place.
	return [ ...( css.match( LICENSES ) ?? [] ), rules ].join( '\n' );
}

function registerTask( grunt ) {
	grunt.registerMultiTask( 'cssmin', 'Minifies CSS files.', function() {
		const sizes = [ 0, 0 ];
		this.files.forEach( ( { src, dest } ) => {
			const css = src.map( ( file ) => grunt.file.read( file ) ).join( '\n' );
			try {
				const minified = minify( css, src.join() );
				grunt.file.write( dest, minified );
				sizes[ 0 ] += css.length;
				sizes[ 1 ] += minified.length;
			} catch ( error ) {
				grunt.fail.warn( `${ src.join( ', ' ) }:${ error.loc?.line ?? '' } ${ error.message }` );
			}
		} );
		grunt.log.ok( `${ this.files.length } files created. ${ sizes.map( ( size ) => `${ Math.round( size / 1000 ) } kB` ).join( ' → ' ) }` );
	} );
}

module.exports = { minify, registerTask };
