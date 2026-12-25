/**
 * Runs PHP for stories: the PHP of this computer, or that of WordPress Playground if there is none.
 *
 * Both answer `request()` in the same way, and run `php/index.php`.
 */

const { spawn, execFileSync } = require( 'child_process' );
const { createHash } = require( 'crypto' );
const fs = require( 'fs' );
const http = require( 'http' );
const path = require( 'path' );
const { findPort } = require( './port' );
const { cacheDir, findWordPress, getVersion, getZip } = require( './wordpress' );

const SQLITE = '3.2.1';

/** Creates the `wp-content` of a project. It only has the database, uploads, and links to the project. */
async function prepare( project, base ) {
	const core = await findWordPress( project );
	// This lets WordPress use a file as its database.
	const sqlite = path.join( await getZip( `https://downloads.wordpress.org/plugin/sqlite-database-integration.${ SQLITE }.zip`, `sqlite-${ SQLITE }` ), 'sqlite-database-integration' );
	const active = [ ...project.needs, ...project.sources ];
	const themes = active.filter( ( { type } ) => type === 'theme' );
	const plugins = active.filter( ( { type } ) => type === 'plugin' );

	const version = createHash( 'sha256' ).update( project.root + core + getVersion( core ) + plugins.map( ( { file, slug } ) => slug + file ) + [ 'fixtures', 'index' ].map( ( name ) => fs.readFileSync( path.join( __dirname, `php/${ name }.php` ) ) ) ).digest( 'hex' ).slice( 0, 8 );
	const content = path.join( cacheDir, `${ path.basename( project.root ) }-${ version }`, 'wp-content' );
	for ( const directory of [ 'database', 'plugins', 'themes' ] ) {
		fs.mkdirSync( path.join( content, directory ), { recursive: true } );
	}
	fs.writeFileSync( path.join( content, 'db.php' ), fs.readFileSync( path.join( sqlite, 'db.copy' ), 'utf8' ).replaceAll( '{SQLITE_IMPLEMENTATION_FOLDER_PATH}', sqlite ).replaceAll( '{SQLITE_PLUGIN}', 'sqlite-database-integration/load.php' ) );
	for ( const { root, slug } of plugins ) {
		const link = path.join( content, 'plugins', slug );
		try {
			fs.rmSync( link, { force: true } );
			fs.symlinkSync( root, link, 'junction' );
		} catch ( error ) {
			// Another Storybook of the same project can start at the same time.
			if ( error.code !== 'EEXIST' ) {
				throw error;
			}
		}
	}
	const coreThemes = path.join( core, 'wp-content/themes' );
	return {
		root: project.root,
		core,
		content,
		base,
		// The first request creates the database, and then this file.
		installed: path.join( content, 'database/installed' ),
		log: path.join( content, 'debug.log' ),
		theme: project.theme ?? [ 'twentytwentyfive', ...( fs.existsSync( coreThemes ) ? fs.readdirSync( coreThemes ).reverse() : [] ) ].find( ( slug ) => fs.existsSync( path.join( coreThemes, slug, 'style.css' ) ) ),
		// Themes next to one of the project can be its parent.
		themes: [ ...new Set( [ ...themes.map( ( { root } ) => path.dirname( root ) ), path.join( content, 'themes' ), coreThemes ] ) ],
		plugins: plugins.map( ( { slug, file } ) => `${ slug }/${ file }` ),
		// `npm run build:dev` creates no minified files.
		debug: ! fs.existsSync( path.join( core, 'wp-admin/css/common.min.css' ) ),
	};
}

/** Uses the PHP of this computer, with a few processes, because the editor asks for several things at once. */
async function startNative( config ) {
	const port = await findPort();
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
	return { request: send, stop };
}

/** Whether the PHP of this computer can run WordPress. */
function hasNative( core ) {
	if ( process.env.PHP ) {
		return true;
	}
	const [ major, minor ] = getVersion( core, 'required_php_version' ).split( '.' );
	try {
		return execFileSync( 'php', [ '-r', `echo PHP_VERSION_ID >= ${ major * 10000 + minor * 100 } && extension_loaded( "pdo_sqlite" ) && extension_loaded( "dom" ) && extension_loaded( "mbstring" ) ? 1 : 0;` ], { stdio: [ 'ignore', 'pipe', 'ignore' ] } ).toString() === '1';
	} catch {
		return false;
	}
}

/** @param {string} kind `native`, `wasm`, or nothing to take what there is. */
async function startPhp( project, base, kind = process.env.WP_STORYBOOK_PHP ) {
	const config = await prepare( project, base );
	const useNative = kind ? kind === 'native' : hasNative( config.core );
	const php = useNative ? await startNative( config ) : await require( './php-wasm' ).start( config );
	return { ...php, config };
}

module.exports = { startPhp };
