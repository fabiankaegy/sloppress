/**
 * The streams of the web platform, for PHP. `build-web.js` compiles this file and the polyfill.
 *
 * PHP loads the result only when code uses a stream. The functions at the end are for `Streams.php`.
 */

import { ReadableStream, TransformStream } from 'web-streams-polyfill';
import { add, end, open } from 'wordpress:codec';

export * from 'web-streams-polyfill';

// Code can replace these later, but bodies still have to work.
const { cancel, getReader, tee: split } = ReadableStream.prototype;
const { read: next } = Object.getPrototypeOf( getReader.call( new ReadableStream() ) );
const call = Reflect.apply;

/** Describes a class as the web platform does. */
function describe( constructor, ...members ) {
	const { prototype } = constructor;
	for ( const member of members ) {
		Object.defineProperty( prototype, member, { enumerable: true } );
	}
	Object.defineProperty( prototype, Symbol.toStringTag, { value: constructor.name, configurable: true } );
}

export class TextDecoderStream {
	#decoder;
	#transform;

	constructor( label = 'utf-8', options = {} ) {
		const decoder = new TextDecoder( label, options );
		const enqueue = ( text, controller ) => text && controller.enqueue( text );
		this.#decoder = decoder;
		this.#transform = new TransformStream( {
			transform( chunk, controller ) {
				if ( ! ( chunk instanceof ArrayBuffer ) && ! ArrayBuffer.isView( chunk ) ) {
					throw new TypeError( 'The chunk has to be an ArrayBuffer or a view of one' );
				}
				enqueue( decoder.decode( chunk, { stream: true } ), controller );
			},
			flush: ( controller ) => enqueue( decoder.decode(), controller ),
		} );
	}
	get encoding() {
		return this.#decoder.encoding;
	}
	get fatal() {
		return this.#decoder.fatal;
	}
	get ignoreBOM() {
		return this.#decoder.ignoreBOM;
	}
	get readable() {
		return this.#transform.readable;
	}
	get writable() {
		return this.#transform.writable;
	}
}
describe( TextDecoderStream, 'encoding', 'fatal', 'ignoreBOM', 'readable', 'writable' );

const isFirstHalf = ( unit ) => unit >= 0xd800 && unit <= 0xdbff;

export class TextEncoderStream {
	#transform;

	constructor() {
		const encoder = new TextEncoder();
		// The first half of a character, whose other half can be in the next chunk.
		let half = '';
		this.#transform = new TransformStream( {
			transform( chunk, controller ) {
				const text = half + String( chunk );
				half = isFirstHalf( text.charCodeAt( text.length - 1 ) ) ? text.at( -1 ) : '';
				const bytes = encoder.encode( half ? text.slice( 0, -1 ) : text );
				if ( bytes.length ) {
					controller.enqueue( bytes );
				}
			},
			flush: ( controller ) => half && controller.enqueue( encoder.encode( half ) ),
		} );
	}
	get encoding() {
		return 'utf-8';
	}
	get readable() {
		return this.#transform.readable;
	}
	get writable() {
		return this.#transform.writable;
	}
}
describe( TextEncoderStream, 'encoding', 'readable', 'writable' );

/** Creates a stream for a `CompressionStream` or a `DecompressionStream`. */
function codecStream( format, isDecompressing ) {
	const codec = open( String( format ), isDecompressing );
	const enqueue = ( bytes, controller ) => bytes.length && controller.enqueue( bytes );
	return new TransformStream( {
		transform: ( chunk, controller ) => enqueue( add( codec, chunk ), controller ),
		flush: ( controller ) => enqueue( end( codec ), controller ),
	} );
}

export class CompressionStream {
	#transform;

	constructor( format ) {
		this.#transform = codecStream( format, false );
	}
	get readable() {
		return this.#transform.readable;
	}
	get writable() {
		return this.#transform.writable;
	}
}
describe( CompressionStream, 'readable', 'writable' );

export class DecompressionStream {
	#transform;

	constructor( format ) {
		this.#transform = codecStream( format, true );
	}
	get readable() {
		return this.#transform.readable;
	}
	get writable() {
		return this.#transform.writable;
	}
}
describe( DecompressionStream, 'readable', 'writable' );

/** Creates a stream of the bytes that `pull()` returns promises for. The last one is empty. */
export function create( pull, stop ) {
	return new ReadableStream( {
		type: 'bytes',
		pull: ( controller ) =>
			pull().then( ( bytes ) => {
				if ( bytes ) {
					controller.enqueue( bytes );
				} else {
					controller.close();
					controller.byobRequest?.respond( 0 );
				}
			} ),
		cancel: stop,
	} );
}

/** Gives all bytes of a stream to a function. */
export async function drain( stream, push ) {
	const reader = call( getReader, stream, [] );
	for ( ;; ) {
		const { done, value } = await call( next, reader, [] );
		if ( done ) {
			return;
		}
		if ( ! ( value instanceof Uint8Array ) ) {
			throw new TypeError( 'The chunks of a body have to be a Uint8Array' );
		}
		push( value );
	}
}

export const tee = ( stream ) => call( split, stream, [] );
export const stop = ( stream ) => call( cancel, stream, [] );

/** Returns a stream with the same content, after which nothing else can use this one. */
export const take = ( stream ) => stream.pipeThrough( new TransformStream() );

