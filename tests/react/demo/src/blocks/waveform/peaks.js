/**
 * Returns how loud each part of a recording is.
 *
 * @param {Int16Array} samples
 * @param {number}     count
 * @return {Uint8Array} Numbers up to 255.
 */
export const peaks = ( samples, count = 72 ) =>
	Uint8Array.from( { length: count }, ( _, index ) => {
		const part = samples.subarray( ( index * samples.length ) / count, ( ( index + 1 ) * samples.length ) / count );
		return part.reduce( ( loudest, sample ) => Math.max( loudest, Math.abs( sample ) ), 0 ) / 128.5;
	} );
