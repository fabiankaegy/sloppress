/**
 * Runs PHP for stories: the PHP of this computer, or that of WordPress Playground if there is none.
 *
 * Both answer `request()` in the same way, and run `php/index.php`.
 */

const { spawn, execFileSync } = require( 'child_process' );
const { createHash } = require( 'crypto' );
const fs = require( 'fs' );
const http = require( 'http' );
const net = require( 'net' );
const os = require( 'os' );
const path = require( 'path' );

const coreDir = process.env.WP_CORE_DIR ?? path.resolve( __dirname, '../../../src' );
const cacheDir = path.join( process.env.XDG_CACHE_HOME ?? path.join( os.homedir(), '.cache' ), 'wordpress-storybook' );
const SQLITE = '3.2.1';

/** Finds out what the project is: a theme has a `style.css` with a name, and a plugin a PHP file with one. */
function findProject( directory ) {
	const root = fs.realpathSync( directory );
	const slug = path.basename( root );
	const getHeader = ( file, header ) => ( fs.existsSync( path.join( root, file ) ) ? fs.readFileSync( path.join( root, file ), 'utf8' ).slice( 0, 8192 ).match( new RegExp( `^[ \\t/*#@]*${ header }:(.*)$`, 'mi' ) )?.[ 1 ].trim() : undefined );
	const theme = getHeader( 'style.css', 'Theme Name' );
	if ( theme ) {
		return { root, slug, title: theme, type: 'theme' };
	}
	const file = fs.readdirSync( root ).find( ( name ) => name.endsWith( '.php' ) && getHeader( name, 'Plugin Name' ) );
	if ( file ) {
		return { root, slug, title: getHeader( file, 'Plugin Name' ), type: 'plugin', file };
	}
	throw new Error( `${ root } is not a theme or a plugin: there is no style.css with a "Theme Name", and no PHP file with a "Plugin Name".` );
}

/** The plugin that lets WordPress use a file as its database. */
async function getSqlite() {
	const target = path.join( cacheDir, `sqlite-database-integration-${ SQLITE }` );
	if ( ! fs.existsSync( target ) ) {
		const next = `${ target }.${ process.pid }`;
		fs.mkdirSync( next, { recursive: true } );
		const response = await fetch( `https://downloads.wordpress.org/plugin/sqlite-database-integration.${ SQLITE }.zip` );
		if ( ! response.ok ) {
			throw new Error( `Could not load the database for stories: ${ response.status }` );
		}
		fs.writeFileSync( `${ next }.zip`, Buffer.from( await response.arrayBuffer() ) );
		execFileSync( 'unzip', [ '-q', `${ next }.zip`, '-d', next ] );
		fs.rmSync( `${ next }.zip` );
		fs.renameSync( path.join( next, 'sqlite-database-integration' ), target );
		fs.rmSync( next, { recursive: true } );
	}
	return target;
}

/** Creates the `wp-content` of a project. It only has the database, uploads, and links to the project. */
async function prepare( project, base ) {
	const sqlite = await getSqlite();
	const content = path.join( cacheDir, `${ project.slug }-${ createHash( 'sha256' ).update( project.root + fs.readFileSync( path.join( __dirname, 'php/fixtures.php' ) ) ).digest( 'hex' ).slice( 0, 8 ) }`, 'wp-content' );
	for ( const directory of [ 'plugins', 'themes' ] ) {
		fs.mkdirSync( path.join( content, directory ), { recursive: true } );
	}
	fs.writeFileSync( path.join( content, 'db.php' ), fs.readFileSync( path.join( sqlite, 'db.copy' ), 'utf8' ).replaceAll( '{SQLITE_IMPLEMENTATION_FOLDER_PATH}', sqlite ).replaceAll( '{SQLITE_PLUGIN}', 'sqlite-database-integration/load.php' ) );
	const parents = path.dirname( project.root );
	if ( project.type === 'plugin' && ! fs.existsSync( path.join( content, 'plugins', project.slug ) ) ) {
		fs.symlinkSync( project.root, path.join( content, 'plugins', project.slug ) );
	}
	return {
		core: coreDir,
		content,
		base,
		// The first request creates it.
		installed: path.join( content, 'database/installed' ),
		log: path.join( content, 'debug.log' ),
		theme: project.type === 'theme' ? project.slug : 'twentytwentyfive',
		themes: [ ...new Set( [ project.type === 'theme' ? parents : path.join( content, 'themes' ), path.join( coreDir, 'wp-content/themes' ) ] ) ],
		// `npm run build:dev` creates no minified files.
		debug: ! fs.existsSync( path.join( coreDir, 'wp-admin/css/common.min.css' ) ),
		plugins: project.type === 'plugin' ? [ `${ project.slug }/${ project.file }` ] : [],
	};
}

const getPort = () =>
	new Promise( ( resolve ) => {
		const server = net.createServer().listen( 0, '127.0.0.1', () => {
			const { port } = server.address();
			server.close( () => resolve( port ) );
		} );
	} );

/** Uses the PHP of this computer, with a few processes, because the editor asks for several things at once. */
async function startNative( config ) {
	const port = await getPort();
	const [ command, ...args ] = ( process.env.PHP ?? 'php' ).split( ' ' );
	const child = spawn(
		command,
		[ ...args, '-d', 'opcache.enable_cli=1', '-d', 'opcache.revalidate_freq=0', '-d', 'opcache.memory_consumption=256', '-d', 'opcache.max_accelerated_files=20000', '-d', 'memory_limit=512M', '-d', 'display_errors=0', '-d', 'log_errors=1', '-S', `127.0.0.1:${ port }`, path.join( __dirname, 'php/index.php' ) ],
		{ stdio: [ 'ignore', 'ignore', fs.openSync( path.join( config.content, 'php.log' ), 'w' ) ], env: { ...process.env, PHP_CLI_SERVER_WORKERS: '4', WP_STORYBOOK: JSON.stringify( config ) } }
	);
	const stop = () => child.kill();
	process.once( 'exit', stop );
	const send = ( { method = 'GET', url, headers = {}, body } ) =>
		new Promise( ( resolve, reject ) => {
			const request = http.request( { host: '127.0.0.1', port, method, path: url, headers: { ...headers, host: headers.host ?? 'localhost', ...( body && { 'content-length': Buffer.byteLength( body ) } ) } }, ( response ) => {
				const parts = [];
				response.on( 'data', ( part ) => parts.push( part ) );
				response.on( 'end', () => resolve( { status: response.statusCode, headers: response.headers, body: Buffer.concat( parts ) } ) );
			} );
			request.on( 'error', reject );
			request.end( body );
		} );
	// The first start can take long, for example in a container. When PHP ends, this ends at once.
	const giveUpAt = Date.now() + 60000;
	while ( true ) {
		try {
			// This also creates the database.
			const { status, body } = await send( { url: `${ config.base }/?rest_route=/` } );
			if ( status >= 500 ) {
				throw Object.assign( new Error( `WordPress does not start: ${ fs.readFileSync( path.join( config.content, 'php.log' ), 'utf8' ).slice( -2000 ) || body }` ), { isFinal: true } );
			}
			break;
		} catch ( error ) {
			if ( error.isFinal || Date.now() > giveUpAt || child.exitCode !== null ) {
				stop();
				throw error;
			}
			await new Promise( ( resolve ) => setTimeout( resolve, 50 ) );
		}
	}
	return { name: `PHP of this computer`, request: send, stop };
}

function hasNative() {
	if ( process.env.PHP ) {
		return true;
	}
	try {
		return execFileSync( 'php', [ '-r', 'echo PHP_VERSION_ID >= 80400 && extension_loaded( "pdo_sqlite" ) && extension_loaded( "dom" ) && extension_loaded( "mbstring" ) ? 1 : 0;' ] ).toString() === '1';
	} catch {
		return false;
	}
}

/** @param {string} kind `native`, `wasm`, or nothing to take what there is. */
async function startPhp( project, base, kind = process.env.WP_STORYBOOK_PHP ) {
	const config = await prepare( project, base );
	const useNative = kind ? kind === 'native' : hasNative();
	const php = useNative ? await startNative( config ) : await require( './php-wasm' ).start( config );
	return { ...php, config };
}

module.exports = { findProject, startPhp, coreDir };
