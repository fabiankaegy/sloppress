/** The server for the cases in this directory. */

import http from 'node:http';
import { gzipSync } from 'node:zlib';

const wait = ( time ) => new Promise( ( resolve ) => setTimeout( resolve, time ) );

/** Ends a response that nothing else ended, so that a mistake does not wait forever. */
async function endLate( response, text ) {
	await wait( 5000 );
	if ( ! response.writableEnded ) {
		response.end( text );
	}
}

/** The responses of `together`. */
const waiting = [];

/** Sends the next part of `parts`. */
let sendPart;

const pages = {
	/** Returns what it got. */
	async echo( request, response ) {
		const chunks = [];
		for await ( const chunk of request ) {
			chunks.push( chunk );
		}
		const names = [ 'content-type', 'content-length', 'x-test', 'authorization', 'cookie', 'accept' ];
		const headers = Object.fromEntries( names.filter( ( name ) => name in request.headers ).map( ( name ) => [ name, request.headers[ name ].replace( /(boundary=).*/, '$1…' ) ] ) );
		const body = Buffer.concat( chunks )
			.toString( 'latin1' )
			.replace( /-*form-?data-[\w-]+/gi, '…' );
		response.setHeader( 'Content-Type', 'application/json' ).end( JSON.stringify( { method: request.method, url: request.url, headers, body } ) );
	},
	redirect( request, response, query ) {
		response.writeHead( Number( query.get( 'status' ) ?? 302 ), { Location: query.get( 'to' ) } ).end( 'Moved' );
	},
	status( request, response, query ) {
		response.writeHead( Number( query.get( 'code' ) ), 'Something Else', { 'Content-Type': 'text/plain' } ).end( 'Text' );
	},
	headers( request, response ) {
		response.writeHead( 200, [ [ 'Set-Cookie', 'a=1, 2' ], [ 'Set-Cookie', 'b=2' ], [ 'X-List', 'one' ], [ 'X-List', 'two' ], [ 'X-Latin', 'caf\u00e9' ], [ 'Content-Type', 'Text/HTML; Charset="UTF-8"' ] ].flat() ).end( 'é' );
	},
	gzip( request, response ) {
		response.writeHead( 200, { 'Content-Encoding': 'gzip' } ).end( gzipSync( 'Compressed '.repeat( 50 ) ) );
	},
	hints( request, response ) {
		response.writeEarlyHints( { link: '</style.css>; rel=preload' } );
		response.end( 'After the hints' );
	},
	/** Sends a part, and the others only when the client asks for them with `next`. */
	parts( request, response ) {
		const parts = [ 'one', 'two', 'three' ];
		response.writeHead( 200, { 'Content-Type': 'text/plain' } );
		sendPart = () => {
			if ( parts.length ) {
				response.write( parts.shift() );
			} else {
				response.end();
			}
		};
		sendPart();
		return endLate( response, 'Nobody asked' );
	},
	next( request, response ) {
		sendPart();
		response.end();
	},
	text( request, response ) {
		response.end( 'Text' );
	},
	/** Does not answer, so that the client ends the request. */
	nothing( request, response ) {
		return endLate( response, 'Late' );
	},
	/** Answers when five requests wait for it at the same time. */
	together( request, response ) {
		waiting.push( response );
		if ( waiting.length === 5 ) {
			waiting.splice( 0 ).forEach( ( other ) => other.end( 'Together' ) );
		}
		return endLate( response, 'Alone' );
	},
	/** Ends in the middle. */
	async broken( request, response ) {
		response.writeHead( 200, { 'Content-Length': 100 } );
		response.write( 'Start' );
		await wait( 50 );
		response.destroy();
	},
};

/** Starts it, and returns its URL and a function that ends it. */
export async function start() {
	const server = http.createServer( ( request, response ) => {
		const url = new URL( request.url, 'http://localhost' );
		pages[ url.pathname.slice( 1 ) ]( request, response, url.searchParams );
	} );
	await new Promise( ( resolve ) => server.listen( 0, resolve ) );
	return { port: server.address().port, stop: () => server.closeAllConnections() ?? server.close() };
}
