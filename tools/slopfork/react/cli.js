#!/usr/bin/env node

/**
 * The commands for the blocks of a theme or plugin, in its folder:
 *
 *     wp-react build [blocks] [--out build] [--name my-plugin/blocks] [--watch] [--no-minify]
 *     wp-react create my-plugin/card
 */

const fs = require( 'fs' );
const path = require( 'path' );
const { parseArgs } = require( 'util' );

/** The arguments of a build. What is missing has the usual value. */
function toBuildOptions( args, directory = process.cwd() ) {
	const { positionals, values } = parseArgs( { args, allowPositionals: true, options: { out: { type: 'string', default: 'build' }, name: { type: 'string' }, 'no-minify': { type: 'boolean' }, watch: { type: 'boolean' } } } );
	const name = values.name ?? `${ path.basename( directory ).toLowerCase().replace( /[^a-z0-9]+/g, '-' ) }/blocks`;
	return { entry: path.resolve( directory, positionals[ 0 ] ?? 'blocks' ), out: path.resolve( directory, values.out ), name, minify: ! values[ 'no-minify' ], isWatching: values.watch };
}

async function run( [ command, ...args ] ) {
	if ( command === 'create' ) {
		const { positionals, values } = parseArgs( { args, allowPositionals: true, options: { dir: { type: 'string' } } } );
		return require( './create' ).create( positionals[ 0 ], values.dir );
	}
	if ( command !== 'build' ) {
		throw new Error( 'Usage:\n  wp-react build [blocks] [--out build] [--watch]\n  wp-react create <plugin>/<block>' );
	}
	const { isWatching, ...options } = toBuildOptions( args );
	if ( ! fs.existsSync( options.entry ) ) {
		throw new Error( `There is no ${ path.relative( process.cwd(), options.entry ) }. \`wp-react create my-plugin/card\` creates the first block.` );
	}
	if ( isWatching ) {
		return require( './watch' ).watch( options );
	}
	const { build, report } = require( './build' );
	console.log( `Built ${ options.name }. On the site, visitors load:\n${ report( await build( options ) ) }` );
}

module.exports = { toBuildOptions };

if ( require.main === module ) {
	run( process.argv.slice( 2 ) ).catch( ( { message } ) => {
		console.error( message );
		process.exit( 1 );
	} );
}
