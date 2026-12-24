/**
 * Builds an app again when a file changes, and shows the change in the browser.
 *
 * The `index.php` of the app has the URL of `reload.js`, which a small server on this computer provides.
 * The last build, on Ctrl+C, is without it.
 */

const { randomBytes } = require( 'crypto' );
const fs = require( 'fs' );
const http = require( 'http' );
const path = require( 'path' );
const { build, report } = require( './build' );

function watch( options ) {
	const out = path.resolve( options.out );
	// Other sites that are open in the browser must not find this.
	const secret = randomBytes( 8 ).toString( 'hex' );
	const clients = new Set();
	const watchers = new Map();
	const cache = new Map();
	let last = {};
	let url, timeout, running, hasChanges;

	const server = http.createServer( ( { url: requested }, response ) => {
		const headers = { 'Access-Control-Allow-Origin': '*', 'Cache-Control': 'no-store' };
		if ( requested === `/${ secret }/reload.js` ) {
			response.writeHead( 200, { ...headers, 'Content-Type': 'text/javascript' } );
			fs.createReadStream( path.join( __dirname, 'reload.js' ) ).pipe( response );
		} else if ( requested === `/${ secret }/events` ) {
			response.writeHead( 200, { ...headers, 'Content-Type': 'text/event-stream' } );
			clients.add( response );
			response.on( 'close', () => clients.delete( response ) );
			response.write( `data: ${ JSON.stringify( last ) }\n\n` );
		} else {
			response.writeHead( 404 ).end();
		}
	} );

	const send = ( event ) => {
		last = event;
		clients.forEach( ( client ) => client.write( `data: ${ JSON.stringify( event ) }\n\n` ) );
	};

	const add = ( directory ) => {
		if ( [ ...watchers.keys() ].some( ( known ) => directory === known || directory.startsWith( known + path.sep ) ) ) {
			return;
		}
		const onChange = ( type, file ) => {
			if ( ! ( path.join( directory, file ?? '' ) + path.sep ).startsWith( out + path.sep ) ) {
				clearTimeout( timeout );
				timeout = setTimeout( run, 50 );
			}
		};
		watchers.set( directory, fs.watch( directory, { recursive: true }, onChange ) );
	};

	async function run() {
		if ( running ) {
			hasChanges = true;
			return;
		}
		do {
			hasChanges = false;
			const start = Date.now();
			running = build( { ...options, minify: false, watch: url, cache } );
			try {
				const result = await running;
				const { name, style, clients: modules, editor, ...rest } = result.manifest;
				const { script, ...editorRest } = editor ?? {};
				console.log( `${ new Date().toLocaleTimeString() } Built ${ name } in ${ Date.now() - start } ms. On the site, visitors load:\n${ report( result ) }` );
				result.files.forEach( ( file ) => add( path.dirname( file ) ) );
				// For anything apart from these files, the page has to load again.
				const definitions = result.manifest.types.map( ( type ) => fs.readFileSync( path.join( out, type, 'block.json' ), 'utf8' ) );
				send( { name, script, style, version: JSON.stringify( [ editorRest, Object.keys( modules ), rest, definitions ] ) } );
			} catch ( error ) {
				console.error( `${ new Date().toLocaleTimeString() } ${ error.message }` );
				send( { ...last, error: error.message } );
			}
		} while ( hasChanges );
		running = null;
	}

	let isStopping = false;
	const stop = async () => {
		// Ctrl+C in npm sends two signals.
		if ( isStopping ) {
			return;
		}
		isStopping = true;
		server.close();
		clients.forEach( ( client ) => client.end() );
		watchers.forEach( ( watcher ) => watcher.close() );
		await running?.catch( () => {} );
		await build( options ).catch( ( error ) => console.error( error.message ) );
		process.exit();
	};
	process.on( 'SIGINT', stop );
	process.on( 'SIGTERM', stop );

	server.listen( 0, '127.0.0.1', () => {
		url = `http://127.0.0.1:${ server.address().port }/${ secret }/reload.js`;
		const entry = path.resolve( options.entry );
		if ( ! fs.existsSync( entry ) ) {
			console.error( `There is no ${ options.entry }.` );
			process.exit( 1 );
		}
		add( fs.statSync( entry ).isDirectory() ? entry : path.dirname( entry ) );
		run();
		console.log( 'Watching for changes. Press Ctrl+C to stop.' );
	} );
}

module.exports = { watch };
