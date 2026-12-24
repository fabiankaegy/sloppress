/** PHP as WebAssembly, for computers without PHP. It runs the same files as the PHP of a computer, one request at a time. */

const { execFileSync } = require( 'child_process' );
const fs = require( 'fs' );
const path = require( 'path' );
const { cacheDir } = require( './wordpress' );

const VERSION = '3.1.72';

/** Installs PHP when it is needed for the first time, because it is large, and most computers have one. */
function install() {
	const directory = path.join( cacheDir, `php-wasm-${ VERSION }` );
	if ( ! fs.existsSync( path.join( directory, 'node_modules/@php-wasm/node' ) ) ) {
		console.error( 'There is no PHP on this computer that can run WordPress, so this loads one. It happens only once.' );
		fs.mkdirSync( directory, { recursive: true } );
		fs.writeFileSync( path.join( directory, 'package.json' ), '{ "private": true }' );
		execFileSync( process.platform === 'win32' ? 'npm.cmd' : 'npm', [ 'install', '--no-audit', '--no-fund', '--silent', `@php-wasm/node@${ VERSION }`, `@php-wasm/universal@${ VERSION }` ], { cwd: directory, stdio: [ 'ignore', 'ignore', 'inherit' ], shell: process.platform === 'win32' } );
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
