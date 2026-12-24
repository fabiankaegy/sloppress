/**
 * External dependencies
 */
import { execFileSync } from 'node:child_process';
import {
	mkdirSync,
	mkdtempSync,
	readFileSync,
	rmSync,
	writeFileSync,
} from 'node:fs';
import { tmpdir } from 'node:os';
import { join, relative } from 'node:path';

/**
 * Reads the examples from a guide. Each section with code is one plugin.
 *
 * @param {string} file Path of the Markdown file.
 * @return {Object[]} The plugins, with a `title`, a `slug`, and `blocks` with a `language` and `code`.
 */
export function readPlugins( file ) {
	return readFileSync( file, 'utf8' )
		.split( /^## /m )
		.slice( 1 )
		.map( ( section ) => {
			const title = section.split( '\n', 1 )[ 0 ];
			return {
				title,
				slug: title.toLowerCase().replace( /\W+/g, '-' ),
				blocks: [
					...section.matchAll( /^```(\w+)\n(.*?)^```$/gms ),
				].map( ( [ , language, code ] ) => ( { language, code } ) ),
			};
		} )
		.filter( ( { blocks } ) => blocks.length );
}

/**
 * Writes the examples of a guide as plugins, and builds them in the way that the guide describes.
 *
 * The plugins are not active. A must-use plugin has to load the main file.
 *
 * @param {Object[]} plugins   The plugins from `readPlugins()`.
 * @param {string}   setup     The code that starts the main file of every plugin.
 * @param {string}   directory Directory of the plugins.
 */
export function buildPlugins( plugins, setup, directory ) {
	const source = mkdtempSync( join( tmpdir(), 'documented-plugins-' ) );
	const entries = [];

	for ( const { slug, blocks } of plugins ) {
		const plugin = join( directory, slug );
		const get = ( type ) =>
			blocks
				.filter( ( { language } ) => language === type )
				.map( ( { code } ) => code );

		mkdirSync( join( plugin, 'build' ), { recursive: true } );
		writeFileSync(
			join( plugin, 'plugin.php' ),
			[ setup, ...get( 'php' ) ].join( '\n' )
		);
		for ( const code of get( 'js' ) ) {
			// The first line has the name of the file.
			writeFileSync(
				join( plugin, code.match( /^\/\/ (.+)$/m )[ 1 ] ),
				code
			);
		}
		const entry = join( source, `${ slug }.js` );
		writeFileSync( entry, get( 'jsx' ).join( '\n' ) );
		entries.push( relative( process.cwd(), entry ) );
	}

	try {
		execFileSync(
			process.execPath,
			[
				require.resolve( '@wordpress/scripts/bin/wp-scripts.js' ),
				'build',
				...entries,
				`--config=${ require.resolve(
					'@wordpress/scripts/config/webpack.config.js'
				) }`,
				`--output-path=${ join( source, 'build' ) }`,
			],
			{ encoding: 'utf8', stdio: 'pipe' }
		);
		for ( const { slug } of plugins ) {
			for ( const extension of [ 'js', 'asset.php' ] ) {
				writeFileSync(
					join( directory, slug, `build/index.${ extension }` ),
					readFileSync(
						join( source, `build/${ slug }.${ extension }` )
					)
				);
			}
		}
	} catch ( error ) {
		throw new Error( error.stdout || error.message );
	} finally {
		rmSync( source, { recursive: true, force: true } );
	}
}
