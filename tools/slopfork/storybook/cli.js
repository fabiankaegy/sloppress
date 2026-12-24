#!/usr/bin/env node

/**
 * Storybook for the components of a theme or a plugin. Run it in the folder of the project.
 *
 *     node tools/slopfork/storybook/cli.js [-p 6006]
 *     node tools/slopfork/storybook/cli.js list [part of a title] [--json]
 *     node tools/slopfork/storybook/cli.js test [part of a title] [--browser firefox] [--pictures [--update]]
 */

const { spawn } = require( 'child_process' );
const fs = require( 'fs' );
const net = require( 'net' );
const path = require( 'path' );
const { parseArgs } = require( 'util' );

const modules = path.resolve( __dirname, '../../../gutenberg/storybook/node_modules' );
if ( ! fs.existsSync( modules ) ) {
	console.error( 'Install and build WordPress first: npm ci && npm run build:dev' );
	process.exit( 1 );
}
// Storybook is a dependency of Gutenberg's workspace, so that there is only one version of it.
const link = path.join( __dirname, 'node_modules' );
if ( ! fs.existsSync( link ) ) {
	fs.symlinkSync( path.relative( __dirname, modules ), link );
}

function start( args, options ) {
	const { bin } = require( 'storybook/package.json' );
	const file = path.join( path.dirname( require.resolve( 'storybook/package.json' ) ), typeof bin === 'string' ? bin : bin.storybook );
	const child = spawn( process.execPath, [ file, 'dev', '-c', path.join( __dirname, 'config' ), '--disable-telemetry', ...args ], { cwd: __dirname, env: { ...process.env, WP_STORYBOOK_PROJECT: process.env.WP_STORYBOOK_PROJECT ?? process.cwd() }, ...options } );
	[ 'SIGINT', 'SIGTERM' ].forEach( ( signal ) => process.on( signal, () => child.kill( signal ) ) );
	return child;
}

/** Starts Storybook on a free port, tests the stories, and stops it. */
async function runTests( args ) {
	const { positionals, values } = parseArgs( { args, allowPositionals: true, options: { browser: { type: 'string' }, pictures: { type: 'boolean' }, update: { type: 'boolean' }, workers: { type: 'string' } } } );
	const port = await new Promise( ( resolve ) => {
		const server = net.createServer().listen( 0, '127.0.0.1', () => {
			const { port: free } = server.address();
			server.close( () => resolve( free ) );
		} );
	} );
	const child = start( [ '-p', port, '--ci' ], { stdio: [ 'ignore', 'pipe', 'pipe' ] } );
	let output = '';
	[ child.stdout, child.stderr ].forEach( ( stream ) => stream.on( 'data', ( part ) => ( output += part ) ) );
	process.on( 'exit', () => child.kill() );
	const url = `http://localhost:${ port }`;
	while ( ! ( await fetch( `${ url }/index.json` ).then( ( { ok } ) => ok, () => false ) ) ) {
		if ( child.exitCode !== null ) {
			throw new Error( output );
		}
		await new Promise( ( resolve ) => setTimeout( resolve, 100 ) );
	}
	const { test } = require( './test' );
	return test( url, { filter: positionals[ 0 ], browser: values.browser, workers: values.workers && Number( values.workers ), pictures: values.pictures && { directory: path.resolve( 'tests/pictures' ), update: values.update } } );
}

/** Prints the components, for people and agents. With a part of a title, it prints everything about these. */
async function list( args ) {
	const { positionals, values } = parseArgs( { args, allowPositionals: true, options: { json: { type: 'boolean' } } } );
	const { getComponents, toText } = require( './list' );
	const project = await require( './project' ).getProject();
	const [ filter ] = positionals;
	const components = await getComponents( project, { filter, hasMarkup: Boolean( filter || values.json ) } );
	project.php.stop();
	console.log( values.json ? JSON.stringify( components, null, 2 ) : components.length ? toText( components, Boolean( filter ) ) : `There is no component${ filter ? ` with "${ filter }" in its title` : '' }.` );
}

function fail( { message } ) {
	console.error( message );
	process.exit( 1 );
}

const [ command, ...rest ] = process.argv.slice( 2 );
if ( command === 'test' ) {
	runTests( rest ).then( ( isOk ) => process.exit( isOk ? 0 : 1 ), fail );
} else if ( command === 'list' ) {
	list( rest ).then( () => process.exit(), fail );
} else {
	const args = command === 'dev' ? rest : process.argv.slice( 2 );
	const hasPort = args.some( ( arg ) => /^(-p|--port)/.test( arg ) );
	start( [ ...( hasPort ? [] : [ '-p', '6006' ] ), ...args ], { stdio: 'inherit' } ).on( 'exit', ( code ) => process.exit( code ?? 0 ) );
}
