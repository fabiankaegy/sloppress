// The parts of the web platform that Node.js has too. `npm run test:wpt` checks many more details.

const print = ( label, ...values ) => console.log( label, values.map( ( value ) => ( typeof value === 'string' ? value : JSON.stringify( value ) ?? String( value ) ) ).join( ' | ' ) );
const attempt = async ( label, run ) => {
	try {
		print( label, await run() );
	} catch ( error ) {
		print( label, 'throws', error?.name ?? String( error ) );
	}
};
const hex = ( bytes ) => [ ...new Uint8Array( bytes ) ].map( ( byte ) => byte.toString( 16 ).padStart( 2, '0' ) ).join( '' );
const members = ( object ) => {
	const names = [];
	for ( const name in object ) {
		names.push( name );
	}
	return names.sort().join( ' ' );
};

// Addresses.
const url = new URL( '../b/./c?x=1&y=ä b#h', 'https://user:p%40ss@EXAMPLE.org:8080/a/d/' );
print( 'url', url.href, url.origin, url.username, url.password, url.host, url.pathname, url.search, url.hash );
url.searchParams.append( 'z', '1+1=2' );
url.searchParams.delete( 'x' );
url.port = '443';
url.hash = '';
url.pathname = '/ä/ü';
print( 'changed', url.href, url, String( url ) );
for ( const [ input, base ] of [ [ '//a.b/c', 'http://x' ], [ '?q', 'http://x/a?b#c' ], [ 'http://0x7f.1/' ], [ 'http://[::1:0:0]/' ], [ 'http://münchen.de/' ], [ 'file:///C|/a/..' ], [ 'mailto:a@b.c' ], [ 'http://a b/' ], [ '/a' ], [ 'http://1.2.3.4.5/' ], [ 'blob:https://a.b/c' ] ] ) {
	print( `url ${ input }`, URL.canParse( input, base ), URL.parse( input, base )?.href ?? null );
}
const query = new URLSearchParams( 'b=2&a=1&b=1&c=%F0%9F%98%80&d=%ZZ+x' );
query.sort();
print( 'query', String( query ), query.getAll( 'b' ), query.has( 'b', '3' ), query.size, [ ...query.keys() ], String( new URLSearchParams( { a: 'ä&', b: undefined } ) ), String( new URLSearchParams( [ [ 'x', '1' ] ] ) ) );

// Requests and responses.
const headers = new Headers( { 'X-B': ' 1 ', a: '2' } );
headers.append( 'x-b', '3' );
headers.append( 'Set-Cookie', 'a=1' );
headers.append( 'Set-Cookie', 'b=2' );
print( 'headers', [ ...headers ], headers.get( 'X-B' ), headers.getSetCookie(), headers.get( 'none' ) );
await attempt( 'header name', () => headers.set( 'a b', '1' ) );
const response = new Response( 'Hällo', { status: 201, statusText: 'Yes', headers: { 'x-a': '1' } } );
const copy = response.clone();
print( 'response', response.status, response.ok, response.statusText, response.type, [ ...response.headers ], await response.text(), response.bodyUsed, copy.bodyUsed, hex( await copy.arrayBuffer() ) );
await attempt( 'twice', () => response.text() );
await attempt( 'no JSON', () => new Response( '{' ).json() );
await attempt( 'status', () => new Response( null, { status: 99 } ) );
await attempt( 'body and status', () => new Response( 'a', { status: 204 } ) );
print( 'json', await Response.json( { a: [ 1, null ] }, { status: 400 } ).json(), Response.json( 1 ).headers.get( 'content-type' ), Response.redirect( 'https://a.b/', 303 ).headers.get( 'location' ), Response.error().type );
const request = new Request( 'https://a.b/c#d', { method: 'post', body: new URLSearchParams( { a: '1 2' } ), headers: { b: 'c' } } );
print( 'request', request.method, request.url, [ ...request.headers ], request.redirect, await request.clone().text(), Object.fromEntries( await request.formData() ) );
await attempt( 'GET with a body', () => new Request( 'https://a.b', { body: 'a' } ) );
const form = new FormData();
form.append( 'text', 'a\nb' );
form.append( 'file', new File( [ 'content' ], 'ä "1".txt', { type: 'text/plain' } ) );
const sent = new Response( form );
const received = await sent.formData();
print( 'form', received.get( 'text' ), received.get( 'file' ).name, received.get( 'file' ).type, await received.get( 'file' ).text() );
form.set( 'text', 'c' );
form.append( 'later', '1' );
for ( const [ name ] of form ) {
	print( 'loop over a form', name );
	if ( name === 'later' ) {
		form.append( 'last', '2' );
	}
}
await attempt( 'forEach without a function', () => form.forEach() );
await attempt( 'loop over something else', () => Headers.prototype.entries.call( form ) );

// Events.
const target = new EventTarget();
const seen = [];
const once = ( event ) => seen.push( `once ${ event.type }` );
target.addEventListener( 'a', once, { once: true } );
target.addEventListener( 'a', { handleEvent: ( event ) => seen.push( `object ${ event.detail } ${ event.target === target }` ) } );
target.addEventListener( 'a', ( event ) => event.preventDefault() );
print( 'dispatch', target.dispatchEvent( new CustomEvent( 'a', { detail: 5, cancelable: true } ) ), target.dispatchEvent( new CustomEvent( 'a', { detail: 6 } ) ), seen );
const controller = new AbortController();
const either = AbortSignal.any( [ controller.signal, new AbortController().signal ] );
either.addEventListener( 'abort', ( event ) => print( 'aborted', event.type, either.reason.name, either.reason.code, either.aborted ) );
controller.abort();
controller.abort( 'again' );
print( 'abort', controller.signal.aborted, String( controller.signal.reason ) );
await attempt( 'throwIfAborted', () => AbortSignal.abort().throwIfAborted() );
await attempt( 'timeout', () => new Promise( ( resolve, reject ) => {
	const signal = AbortSignal.timeout( 5 );
	signal.onabort = () => reject( signal.reason );
	setTimeout( () => {}, 20 );
} ) );
const error = new DOMException( 'message', 'AbortError' );
print( 'exception', error.name, error.code, error.message, error instanceof Error, String( error ), DOMException.ABORT_ERR );

// Copies.
const source = { date: new Date( 0 ), map: new Map( [ [ 'a', new Set( [ 1 ] ) ] ] ), regex: /a/gi, bytes: new Uint8Array( [ 1, 2 ] ), big: 1n, error: new RangeError( 'e' ), nothing: undefined, list: [ 1, , 3 ] }; // eslint-disable-line no-sparse-arrays
source.self = source;
const clone = structuredClone( source );
print( 'clone', clone !== source, clone.self === clone, clone.date.getTime(), clone.map.get( 'a' ).has( 1 ), String( clone.regex ), [ ...clone.bytes ], String( clone.big ), clone.error.name, clone.error.message, 'nothing' in clone, 1 in clone.list );
await attempt( 'clone of a function', () => structuredClone( () => {} ) );
const buffer = new ArrayBuffer( 4 );
print( 'transfer', structuredClone( buffer, { transfer: [ buffer ] } ).byteLength, buffer.byteLength );
const { port1, port2 } = new MessageChannel();
await new Promise( ( resolve ) => {
	port2.onmessage = ( { data } ) => {
		print( 'message', data );
		resolve();
	};
	port1.postMessage( { a: [ 1 ] } );
} );
port1.close();

// Streams.
const numbers = () =>
	new ReadableStream( {
		start( c ) {
			this.count = 0;
			c.enqueue( 'start' );
		},
		async pull( c ) {
			await null;
			if ( ++this.count > 3 ) {
				c.close();
			} else {
				c.enqueue( this.count );
			}
		},
	} );
const collect = async ( stream ) => {
	const chunks = [];
	for await ( const chunk of stream ) {
		chunks.push( chunk );
	}
	return chunks;
};
print( 'stream', await collect( numbers() ) );
const [ first, second ] = numbers().tee();
print( 'tee', await collect( first ), await collect( second ) );
print( 'transform', await collect( numbers().pipeThrough( new TransformStream( { transform: ( chunk, c ) => c.enqueue( `<${ chunk }>` ), flush: ( c ) => c.enqueue( 'end' ) } ) ) ) );
print( 'from', await collect( ReadableStream.from( [ 'a', Promise.resolve( 'b' ) ] ) ) );
const written = [];
await ReadableStream.from( [ 1, 2 ] ).pipeTo( new WritableStream( { write: ( chunk ) => void written.push( chunk ), close: () => void written.push( 'closed' ) } ) );
print( 'write', written );
await attempt( 'broken stream', () => collect( new ReadableStream( { pull: ( c ) => c.error( new RangeError( 'x' ) ) } ) ) );
print( 'body', await new Response( ReadableStream.from( [ 'ä', 'b' ] ).pipeThrough( new TextEncoderStream() ) ).text(), await collect( new Response( 'äb' ).body.pipeThrough( new TextDecoderStream() ) ) );
const reader = new Blob( [ 'blob' ] ).stream().getReader( { mode: 'byob' } );
print( 'bytes', hex( ( await reader.read( new Uint8Array( 2 ) ) ).value ), hex( ( await reader.read( new Uint8Array( 9 ) ) ).value ) );
for ( const format of [ 'gzip', 'deflate', 'deflate-raw' ] ) {
	const packed = new Response( 'many '.repeat( 1000 ) ).body.pipeThrough( new CompressionStream( format ) );
	const bytes = await new Response( packed ).arrayBuffer();
	print( format, bytes.byteLength < 100, ( await new Response( new Blob( [ bytes ] ).stream().pipeThrough( new DecompressionStream( format ) ) ).text() ).length );
}
await attempt( 'broken gzip', () => new Response( new Response( 'no' ).body.pipeThrough( new DecompressionStream( 'gzip' ) ) ).text() );

// Text as bytes.
const bytes = new Uint8Array( [ 0x80, 0xe4, 0xf6, 0x41, 0xa4 ] );
for ( const label of [ 'latin1', 'windows-1251', 'iso-8859-15', 'koi8-r', 'macintosh', 'utf-16le', 'utf-16be', 'shift_jis', 'gbk' ] ) {
	const decoder = new TextDecoder( label );
	print( label, decoder.encoding, decoder.decode( bytes ) );
}
const parts = new TextDecoder();
print( 'parts', parts.decode( new Uint8Array( [ 0xf0, 0x9f ] ), { stream: true } ), parts.decode( new Uint8Array( [ 0x98, 0x80 ] ) ), new TextDecoder().decode( new Uint8Array( [ 0xef, 0xbb, 0xbf, 0x61, 0xff ] ) ) );
// Parts that end inside of a character, after each of its bytes.
for ( const [ label, bytes ] of Object.entries( { 'utf-16le': [ 0x3d, 0xd8, 0, 0xde, 0x41, 0, 0, 0xd8, 0x3d, 0xd8, 0, 0xde ], 'utf-16be': [ 0xd8, 0x3d, 0xde, 0, 0, 0x41, 0xd8, 0, 0xd8, 0x3d, 0xde, 0 ], shift_jis: [ 0x82, 0xa0, 0x41, 0x82, 0xa2 ], 'euc-jp': [ 0xa4, 0xa2, 0x41, 0xa4, 0xa4 ] } ) ) {
	for ( const size of [ 1, 2, 3, 5 ] ) {
		const decoder = new TextDecoder( label );
		let text = '';
		for ( let i = 0; i < bytes.length; i += size ) {
			text += decoder.decode( new Uint8Array( bytes.slice( i, i + size ) ), { stream: true } );
		}
		print( label, size, text + decoder.decode() );
	}
}
for ( const label of [ 'utf-16le', 'big5', 'gbk', 'euc-kr' ] ) {
	const long = new TextDecoder( label );
	const text = long.decode( new Uint8Array( 300_001 ).fill( 0xb0 ), { stream: true } );
	print( 'long', label, text.length, text.includes( '\ufffd' ), long.decode( new Uint8Array( [ 0xb0 ] ) ).length );
}
const packed = new Uint8Array( await new Response( new Blob( [ 'content' ] ).stream().pipeThrough( new CompressionStream( 'gzip' ) ) ).arrayBuffer() );
const unpacked = new Blob( [ packed, 'more' ] ).stream().pipeThrough( new DecompressionStream( 'gzip' ) ).getReader();
print( 'content before the rest', new TextDecoder().decode( ( await unpacked.read() ).value ) );
await attempt( 'after the end', () => unpacked.read() );
await attempt( 'fatal', () => new TextDecoder( 'utf-8', { fatal: true } ).decode( new Uint8Array( [ 0xff ] ) ) );
await attempt( 'encoding', () => new TextDecoder( 'none' ) );
print( 'encodeInto', new TextEncoder().encodeInto( 'aä😀', new Uint8Array( 4 ) ) );
await attempt( 'base64', () => [ btoa( 'aÿ' ), atob( ' YQ = = ' ) ] );
await attempt( 'btoa', () => btoa( '€' ) );
await attempt( 'atob', () => atob( 'a' ) );

// Hashes, random numbers and times.
for ( const name of [ 'SHA-1', 'sha-256', { name: 'SHA-384' }, 'SHA-512' ] ) {
	print( `hash ${ name.name ?? name }`, hex( await crypto.subtle.digest( name, new TextEncoder().encode( 'abc' ) ) ) );
}
await attempt( 'unknown hash', () => crypto.subtle.digest( 'MD5', new Uint8Array() ) );
await attempt( 'random numbers', () => [ crypto.getRandomValues( new Uint16Array( 3 ) ).length, /^[\da-f]{8}-[\da-f]{4}-4[\da-f]{3}-[89ab][\da-f]{3}-[\da-f]{12}$/.test( crypto.randomUUID() ) ] );
await attempt( 'too many', () => crypto.getRandomValues( new Uint8Array( 65537 ) ) );
await attempt( 'no integers', () => crypto.getRandomValues( new Float32Array( 1 ) ) );
performance.mark( 'b', { startTime: 5 } );
performance.mark( 'a', { startTime: 2, detail: { c: 1 } } );
const measure = performance.measure( 'm', 'a', 'b' );
print( 'measure', measure.name, measure.entryType, measure.startTime, measure.duration, performance.measure( 'n', { start: 1, duration: 3 } ).duration, performance.getEntriesByType( 'mark' ).map( ( { name, detail } ) => [ name, detail ] ) );
performance.clearMarks( 'a' );
await attempt( 'unknown mark', () => performance.measure( 'm', 'a' ) );
print( 'time', Math.abs( performance.timeOrigin + performance.now() - Date.now() ) < 1000, performance.now() <= performance.now(), performance.getEntriesByName( 'a' ).length );

for ( const [ name, object ] of Object.entries( { url, query, headers, target, controller, blob: new Blob(), file: new File( [], 'a' ), form } ) ) {
	print( `members of ${ name }`, members( object ), Object.prototype.toString.call( object ) );
}
