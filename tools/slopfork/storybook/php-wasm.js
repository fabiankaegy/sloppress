/** PHP as WebAssembly, for computers without PHP. It runs the same files as the PHP of a computer, one request at a time. */

const { execFileSync } = require( 'child_process' );
const fs = require( 'fs' );
const path = require( 'path' );
const { cacheDir, moveInto } = require( './wordpress' );

/** All packages with their versions and checksums, which npm compares. */
const lock = require( './php-wasm-lock.json' );
const { dependencies } = lock.packages[ '' ];

/** Installs PHP when it is needed for the first time, because it is large, and most computers have one. */
function install() {
	const directory = path.join( cacheDir, `php-wasm-${ dependencies[ '@php-wasm/node' ] }` );
	if ( ! fs.existsSync( directory ) ) {
		console.error( 'There is no PHP on this computer that can run WordPress, so this loads one. It happens only once.' );
		const next = `${ directory }.${ process.pid }`;
		fs.mkdirSync( next, { recursive: true } );
		fs.writeFileSync( path.join( next, 'package.json' ), JSON.stringify( { name: lock.name, private: true, dependencies } ) );
		fs.writeFileSync( path.join( next, 'package-lock.json' ), JSON.stringify( lock ) );
		execFileSync( process.platform === 'win32' ? 'npm.cmd' : 'npm', [ 'ci', '--ignore-scripts', '--no-audit', '--no-fund', '--silent' ], { cwd: next, stdio: [ 'ignore', 'ignore', 'inherit' ], shell: process.platform === 'win32' } );
		moveInto( next, directory );
	}
	return directory;
}

async function start( config ) {
	const directory = install();
	const [ { loadNodeRuntime, useHostFilesystem }, { PHP } ] = await Promise.all( [ '@php-wasm/node', '@php-wasm/universal' ].map( ( name ) => import( require.resolve( name, { paths: [ directory ] } ) ) ) );
	const php = new PHP( await loadNodeRuntime( '8.4', { emscriptenOptions: { processId: 1 } } ) );
	useHostFilesystem( php );
	let queue = Promise.resolve();
	const request = ( { method = 'GET', url, headers = {}, body } ) => {
		const run = async () => {
			const { httpStatusCode, headers: answered, bytes, errors } = await php.run( {
				scriptPath: path.join( __dirname, 'php/index.php' ),
				relativeUri: url,
				method,
				headers: { host: 'localhost', ...headers },
				body: body && new Uint8Array( Buffer.from( body ) ),
				env: { WP_STORYBOOK: JSON.stringify( config ) },
				$_SERVER: { REQUEST_URI: url, HTTP_HOST: headers.host ?? 'localhost', REMOTE_ADDR: '127.0.0.1' },
			} ).catch( ( error ) => {
				// PHP has stopped with an error, and its answer says which one.
				if ( ! error.response ) {
					throw error;
				}
				return error.response;
			} );
			if ( errors ) {
				process.stderr.write( errors );
			}
			return { status: httpStatusCode, headers: Object.fromEntries( Object.entries( answered ).map( ( [ name, values ] ) => [ name, values.join( ', ' ) ] ) ), body: Buffer.from( bytes ) };
		};
		const result = queue.then( run );
		queue = result.catch( () => {} );
		return result;
	};
	const { status, body } = await request( { url: `${ config.base }/?rest_route=/` } );
	if ( status >= 500 ) {
		throw new Error( `WordPress does not start: ${ body }` );
	}
	return { request, stop: () => php.exit() };
}

module.exports = { start };
