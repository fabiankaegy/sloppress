/** PHP as WebAssembly, for computers without PHP. It runs the same files as the PHP of a computer, one request at a time. */

const path = require( 'path' );

/** The packages of WordPress Playground. They are not a dependency yet, see `README.md`. */
const load = ( name ) => import( require.resolve( name, { paths: [ process.env.WP_PLAYGROUND_DIR ?? __dirname ] } ) );

async function start( config ) {
	const [ { loadNodeRuntime, useHostFilesystem }, { PHP } ] = await Promise.all( [ load( '@php-wasm/node' ), load( '@php-wasm/universal' ) ] );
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
	return { name: 'WordPress Playground', request, stop: () => php.exit() };
}

module.exports = { start };
