/** Requests, whose results have to be the same as in Node.js. */

/* global PORT */

const origin = `http://127.0.0.1:${ PORT }`;
const other = `http://localhost:${ PORT }`;
const short = ( url ) => url.replace( origin, '' ).replace( other, 'other:' );

async function show( name, run ) {
	try {
		console.log( name, JSON.stringify( await run() ) );
	} catch ( error ) {
		console.log( name, 'failed', error?.name ?? error, /^fetch failed/.test( error?.message ) ? 'fetch failed' : '' );
	}
}
const echo = ( options, path = '/echo' ) => fetch( origin + path, options ).then( ( response ) => response.json() );
const describe = ( { ok, status, statusText, redirected, type, url } ) => ( { ok, status, statusText, redirected, type, url: short( url ) } );

await show( 'GET', () => echo() );
await show( 'a URL object', () => fetch( new URL( '/echo?a=1#hash', origin ) ).then( ( response ) => response.json() ) );
await show( 'a request', () => fetch( new Request( `${ origin }/echo`, { method: 'put', body: 'Text', headers: { 'X-Test': 'yes' } } ) ).then( ( response ) => response.json() ) );
await show( 'a request with options', () => fetch( new Request( `${ origin }/echo`, { method: 'POST', body: 'Text' } ), { headers: { 'X-Test': 'other' } } ).then( ( response ) => response.json() ) );
await show( 'text', () => echo( { method: 'POST', body: 'Grüße' } ) );
await show( 'no body', () => echo( { method: 'POST' } ) );
await show( 'patch', () => echo( { method: 'PATCH', body: '{}', headers: [ [ 'Content-Type', 'application/json' ] ] } ) );
await show( 'delete', () => echo( { method: 'delete' } ) );
await show( 'parameters', () => echo( { method: 'POST', body: new URLSearchParams( { a: '1 2', b: 'ü' } ) } ) );
await show( 'bytes', () => echo( { method: 'POST', body: new Uint8Array( [ 0, 1, 255 ] ) } ) );
await show( 'a file', () => echo( { method: 'POST', body: new Blob( [ 'Text' ], { type: 'text/csv' } ) } ) );
await show( 'a stream', () => echo( { method: 'POST', body: new Blob( [ 'Text from a stream' ] ).stream(), duplex: 'half', headers: { 'Content-Type': 'text/plain' } } ).then( ( { body } ) => body ) );
await show( 'a form', async () => {
	const form = new FormData();
	form.append( 'na"me', 'two\nlines' );
	form.append( 'file', new File( [ 'Content' ], 'ä.txt', { type: 'text/plain' } ) );
	const { headers, body } = await echo( { method: 'POST', body: form } );
	return [ headers[ 'content-type' ], body ];
} );
await show( 'headers', async () => {
	const { headers } = await fetch( `${ origin }/headers` );
	return [ headers.get( 'X-List' ), headers.get( 'x-latin' ), headers.getSetCookie(), headers.get( 'missing' ), headers.has( 'SET-COOKIE' ) ];
} );
await show( 'the type of a blob', async () => ( await ( await fetch( `${ origin }/headers` ) ).blob() ).type );
await show( 'fixed headers', async () => ( await fetch( `${ origin }/headers` ) ).headers.set( 'a', 'b' ) );
await show( 'status', async () => describe( await fetch( `${ origin }/status?code=404` ) ) );
await show( 'without content', async () => {
	const response = await fetch( `${ origin }/status?code=204` );
	return [ response.body, await response.text() ];
} );
await show( 'head', async () => {
	const response = await fetch( `${ origin }/gzip`, { method: 'HEAD' } );
	return [ response.status, await response.text() ];
} );
await show( 'gzip', async () => ( await ( await fetch( `${ origin }/gzip` ) ).text() ).length );
await show( 'early hints', async () => ( await fetch( `${ origin }/hints` ) ).text() );
await show( 'everything twice', async () => {
	const response = await fetch( `${ origin }/parts` );
	const copy = response.clone();
	return [ await response.text(), response.bodyUsed, copy.bodyUsed, await copy.text() ];
} );
await show( 'a used body', async () => {
	const response = await fetch( `${ origin }/slow` );
	await response.text();
	return response.text();
} );

// Redirects.
for ( const status of [ 301, 302, 303, 307, 308 ] ) {
	for ( const method of [ 'POST', 'PUT' ] ) {
		await show( `${ status } ${ method }`, () => echo( { method, body: 'Text' }, `/redirect?to=/echo&status=${ status }` ) );
	}
}
await show( 'the URL after a redirect', async () => describe( await fetch( `${ origin }/redirect?to=/status%3Fcode=200` ) ) );
await show( 'manual', async () => {
	const response = await fetch( `${ origin }/redirect?to=/echo`, { redirect: 'manual' } );
	return [ describe( response ), response.headers.get( 'location' ) ];
} );
await show( 'no redirects', () => fetch( `${ origin }/redirect?to=/echo`, { redirect: 'error' } ) );
await show( 'endless', () => fetch( `${ origin }/redirect?to=${ encodeURIComponent( '/redirect?to=' ) }` ) );
await show( 'private headers', () => echo( { headers: { Authorization: 'Secret', Cookie: 'a=1', 'X-Test': 'yes' } }, `/redirect?to=${ encodeURIComponent( `${ other }/echo` ) }` ) );
await show( 'private headers for the same server', () => echo( { headers: { Authorization: 'Secret' } }, '/redirect?to=/echo' ) );
await show( 'another protocol', () => fetch( `${ origin }/redirect?to=file:///etc/hosts` ) );

// Streams.
await show( 'parts', async () => {
	const parts = [];
	for await ( const part of ( await fetch( `${ origin }/parts` ) ).body.pipeThrough( new TextDecoderStream() ) ) {
		parts.push( part );
	}
	return parts;
} );
await show( 'the first part', async () => {
	const start = performance.now();
	const response = await fetch( `${ origin }/parts` );
	const reader = response.body.getReader();
	const { value } = await reader.read();
	await reader.cancel();
	return [ new TextDecoder().decode( value ), performance.now() - start < 140 ];
} );
await show( 'a broken response', async () => {
	const response = await fetch( `${ origin }/broken` );
	try {
		return await response.text();
	} catch ( error ) {
		return [ response.status, error.name, error.message ];
	}
} );

// Ending requests.
await show( 'aborted before', () => fetch( `${ origin }/slow`, { signal: AbortSignal.abort() } ) );
await show( 'aborted with a reason', () => fetch( `${ origin }/slow`, { signal: AbortSignal.abort( 'Reason' ) } ) );
await show( 'aborted', () => {
	const controller = new AbortController();
	setTimeout( () => controller.abort(), 20 );
	return fetch( `${ origin }/slow`, { signal: controller.signal } );
} );
await show( 'timeout', () => fetch( `${ origin }/slow`, { signal: AbortSignal.timeout( 20 ) } ) );
await show( 'any', () => fetch( `${ origin }/slow`, { signal: AbortSignal.any( [ new AbortController().signal, AbortSignal.timeout( 20 ) ] ) } ) );
await show( 'aborted in the body', async () => {
	const controller = new AbortController();
	const response = await fetch( `${ origin }/parts`, { signal: controller.signal } );
	setTimeout( () => controller.abort(), 20 );
	return response.text();
} );
await show( 'a late signal', async () => {
	const controller = new AbortController();
	const response = await fetch( `${ origin }/slow`, { signal: controller.signal } );
	const text = await response.text();
	controller.abort();
	return text;
} );

// At the same time.
await show( 'five at once', async () => {
	const start = performance.now();
	const texts = await Promise.all( Array.from( { length: 5 }, () => fetch( `${ origin }/slow` ).then( ( response ) => response.text() ) ) );
	return [ texts, performance.now() - start < 700 ];
} );

// Mistakes and other URLs.
await show( 'no server', () => fetch( 'http://127.0.0.1:1/' ) );
await show( 'no URL', () => fetch( 'nothing' ) );
await show( 'an unknown protocol', () => fetch( 'mailto:someone' ) );
await show( 'a user', () => fetch( 'http://a:b@127.0.0.1/' ) );
await show( 'a body with GET', () => fetch( origin, { body: 'Text' } ) );
await show( 'a wrong header', () => fetch( origin, { headers: { 'X-Test': 'a\r\nInjected: yes' } } ) );
await show( 'data', async () => {
	const response = await fetch( 'data:text/plain;charset=utf-8;base64,R3LDvMOfZQ==' );
	return [ await response.text(), response.headers.get( 'content-type' ), response.status ];
} );
await show( 'more data', async () => {
	const response = await fetch( 'data:,A%20B#hash' );
	return [ await response.text(), response.headers.get( 'content-type' ) ];
} );
await show( 'right integrity', async () => ( await fetch( `${ origin }/slow`, { integrity: 'sha256-SyvrvzOut66hHLq52VAZpkfKA4tjj5n1k6roW5hu0uI=' } ) ).text() );
await show( 'wrong integrity', () => fetch( `${ origin }/slow`, { integrity: 'sha256-AAAA' } ) );
await show( 'a form from a response', async () => {
	const form = new FormData();
	form.append( 'a', 'ü' );
	form.append( 'b', new File( [ 'Content' ], 'b.txt', { type: 'text/plain' } ) );
	const result = await new Response( form ).formData();
	const file = result.get( 'b' );
	return [ result.get( 'a' ), file.name, file.type, await file.text() ];
} );
