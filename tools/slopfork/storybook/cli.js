#!/usr/bin/env node

/**
 * Storybook for the components of a project, a theme, or a plugin. Run it in its folder. In the repository of WordPress,
 * `node tools/slopfork/storybook/cli.js` is the same as `wp-storybook`.
 *
 *     wp-storybook [-p 6006]
 *     wp-storybook list [part of a title] [--json]
 *     wp-storybook build [--out storybook-static] [--variations]
 *     wp-storybook test [part of a title] [--browser firefox] [--pictures [--update]]
 */

const { spawn } = require( 'child_process' );
const fs = require( 'fs' );
const path = require( 'path' );
const { parseArgs } = require( 'util' );
const { findPort } = require( './port' );

// In the repository of WordPress, Storybook is a dependency of Gutenberg's workspace, so that there is only one version.
const modules = path.resolve( __dirname, '../../../gutenberg/storybook/node_modules' );
const link = path.join( __dirname, 'node_modules' );
if ( fs.existsSync( path.join( __dirname, '../../../gutenberg/storybook/package.json' ) ) && ! fs.existsSync( link ) ) {
	if ( ! fs.existsSync( modules ) ) {
		console.error( 'Install and build WordPress first: npm ci && npm run build:dev' );
		process.exit( 1 );
	}
	fs.symlinkSync( path.relative( __dirname, modules ), link );
}

/** Storybook itself. It must never be left behind. */
let running;
process.on( 'exit', () => running?.kill() );
[ 'SIGINT', 'SIGTERM' ].forEach( ( signal ) => process.on( signal, () => process.exit( 0 ) ) );

function start( args, { command: action = 'dev', ...options } ) {
	const { bin } = require( 'storybook/package.json' );
	const file = path.join( path.dirname( require.resolve( 'storybook/package.json' ) ), typeof bin === 'string' ? bin : bin.storybook );
	running = spawn( process.execPath, [ file, action, '-c', path.join( __dirname, 'config' ), '--disable-telemetry', ...args ], { cwd: __dirname, env: { ...process.env, WP_STORYBOOK_PROJECT: process.env.WP_STORYBOOK_PROJECT ?? process.cwd() }, ...options } );
	return running;
}

/** Lists the files of this tool. `node_modules` is a link to a very large folder, so this must not look into it. */
const listFiles = ( directory ) =>
	fs
		.readdirSync( directory, { withFileTypes: true } )
		.filter( ( { name } ) => name !== 'node_modules' )
		.flatMap( ( entry ) => ( entry.isDirectory() ? listFiles( path.join( directory, entry.name ) ) : /\.(jsx?|mjs|css|json|php)$/.test( entry.name ) ? [ path.join( directory, entry.name ) ] : [] ) );

/** What these files look like. It is something else after an update of the package, or when someone works on it. */
function getOwnVersion() {
	try {
		return listFiles( __dirname ).map( ( file ) => `${ file }${ fs.statSync( file ).mtimeMs }` ).join();
	} catch {
		// npm is replacing them right now.
		return null;
	}
}

/**
 * Runs Storybook until someone stops it. The browser loads the files of this tool again when they change, but the
 * server keeps the old ones. Together, these do not work, and no story would load. So it starts again then.
 */
function serve( args ) {
	const run = () => start( args, { stdio: 'inherit' } ).on( 'exit', ( code ) => ( isRestarting ? restart() : process.exit( code ?? 0 ) ) );
	const restart = () => {
		isRestarting = false;
		run();
	};
	let isRestarting = false;
	let version = getOwnVersion();
	let last = version;
	run();
	setInterval( () => {
		const current = getOwnVersion();
		// Only when all files are there, and nothing has changed since the last time.
		if ( current && current === last && current !== version && ! isRestarting ) {
			console.log( 'The files of Storybook have changed, so it starts again.' );
			version = current;
			isRestarting = true;
			running.kill();
		}
		last = current;
	}, 1000 );
}

/** Starts Storybook on a free port, does something with it, and stops it. */
async function withStorybook( use ) {
	const port = await findPort();
	const child = start( [ '-p', port, '--ci' ], { stdio: [ 'ignore', 'pipe', 'pipe' ] } );
	let output = '';
	[ child.stdout, child.stderr ].forEach( ( stream ) => stream.on( 'data', ( part ) => ( output += part ) ) );
	const url = `http://localhost:${ port }`;
	while ( ! ( await fetch( `${ url }/index.json` ).then( ( { ok } ) => ok, () => false ) ) ) {
		if ( child.exitCode !== null ) {
			throw new Error( output );
		}
		await new Promise( ( resolve ) => setTimeout( resolve, 100 ) );
	}
	return use( url );
}

function runTests( args ) {
	const { positionals, values } = parseArgs( { args, allowPositionals: true, options: { browser: { type: 'string' }, pictures: { type: 'boolean' }, update: { type: 'boolean' }, workers: { type: 'string' } } } );
	const { test } = require( './test' );
	return withStorybook( ( url ) => test( url, { filter: positionals[ 0 ], browser: values.browser, workers: values.workers && Number( values.workers ), pictures: values.pictures && { directory: path.resolve( 'tests/pictures' ), update: values.update } } ) );
}

/** Builds a Storybook that needs no PHP. */
async function buildStatic( args ) {
	const { values } = parseArgs( { args, options: { out: { type: 'string', default: 'storybook-static' }, variations: { type: 'boolean' } } } );
	const directory = path.resolve( values.out );
	if ( values.variations ) {
		process.env.WP_STORYBOOK_VARIATIONS = '1';
	}
	const child = start( [ '-o', directory ], { command: 'build', stdio: [ 'ignore', 'pipe', 'pipe' ] } );
	let output = '';
	[ child.stdout, child.stderr ].forEach( ( stream ) => stream.on( 'data', ( part ) => ( output += part ) ) );
	const code = await new Promise( ( resolve ) => child.on( 'exit', resolve ) );
	if ( code ) {
		throw new Error( output );
	}
	const { count, size } = await withStorybook( ( url ) => require( './static' ).saveStories( url, directory, { hasVariations: values.variations } ) );
	console.log( `${ values.out } has ${ count } stories, and ${ ( size / 1024 / 1024 ).toFixed( 1 ) } MB from WordPress. Any web server can show it.` );
}

/** Prints the components, for people and agents. With a part of a title, it prints everything about these. */
async function list( args ) {
	const { positionals, values } = parseArgs( { args, allowPositionals: true, options: { json: { type: 'boolean' } } } );
	const { getComponents, getProblems, toText } = require( './list' );
	const project = await require( './project' ).getProject();
	const [ filter ] = positionals;
	const components = await getComponents( project, { filter, hasMarkup: Boolean( filter || values.json ) } );
	project.php.stop();
	const problems = [ project.getError(), ...getProblems( project ) ].filter( Boolean );
	if ( problems.length ) {
		console.error( `Not in the list:\n\n${ problems.join( '\n' ) }\n` );
	}
	console.log( values.json ? JSON.stringify( components, null, 2 ) : components.length ? toText( components, Boolean( filter ) ) : `There is no component${ filter ? ` with "${ filter }" in its title` : '' }.` );
}

function fail( { message } ) {
	console.error( message );
	process.exit( 1 );
}

const [ command, ...rest ] = process.argv.slice( 2 );
if ( command === 'test' ) {
	runTests( rest ).then( ( isOk ) => process.exit( isOk ? 0 : 1 ), fail );
} else if ( command === 'build' ) {
	buildStatic( rest ).then( () => process.exit(), fail );
} else if ( command === 'list' ) {
	list( rest ).then( () => process.exit(), fail );
} else {
	const args = command === 'dev' ? rest : process.argv.slice( 2 );
	const hasPort = args.some( ( arg ) => /^(-p|--port)/.test( arg ) );
	process.env.WP_STORYBOOK_START = '1';
	serve( [ ...( hasPort ? [] : [ '-p', '6006' ] ), ...args ] );
}
