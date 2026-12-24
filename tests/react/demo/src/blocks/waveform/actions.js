'use server';

import { __ } from '@wordpress/i18n';
import { peaks } from './peaks';

/** Returns the parts of a WAV file by their name. */
function readChunks( buffer ) {
	const data = new DataView( buffer );
	const name = ( offset ) => new TextDecoder( 'latin1' ).decode( new Uint8Array( buffer, offset, 4 ) );
	const chunks = {};
	if ( buffer.byteLength > 12 && name( 0 ) === 'RIFF' && name( 8 ) === 'WAVE' ) {
		for ( let offset = 12, size; offset + 8 <= buffer.byteLength; offset += 8 + size + ( size % 2 ) ) {
			size = Math.min( data.getUint32( offset + 4, true ), buffer.byteLength - offset - 8 );
			chunks[ name( offset ) ] = new DataView( buffer, offset + 8, size );
		}
	}
	return chunks;
}

/** Reads a WAV file. Everyone can call this, with any file. */
export async function readRecording( previous, form ) {
	const file = form.get( 'recording' );
	if ( ! ( file instanceof File ) || file.size > 5e6 ) {
		return { ...previous, error: __( 'Choose a file with up to 5 MB.' ) };
	}
	const { 'fmt ': format, data } = readChunks( await file.arrayBuffer() );
	if ( ! data || ! ( format?.byteLength >= 16 ) || format.getUint16( 14, true ) !== 16 ) {
		return { ...previous, error: __( 'Choose a WAV file with 16 bits per sample.' ) };
	}
	const samples = new Int16Array( data.buffer.slice( data.byteOffset, data.byteOffset + data.byteLength - ( data.byteLength % 2 ) ) );
	return { name: file.name, seconds: data.byteLength / format.getUint32( 8, true ), levels: peaks( samples ) };
}
