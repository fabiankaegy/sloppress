/**
 * Options of synced patterns.
 */
export type Attributes = Record< string, unknown >;

export const isObject = ( value: unknown ): value is Attributes =>
	!! value && Object.getPrototypeOf( value ) === Object.prototype;

export const isEmpty = ( value: Attributes ) => ! Object.keys( value ).length;

/**
 * Applies the changes of a choice. Objects are merged, so that a choice which changes the
 * background does not hold on to the padding that the block had at the time.
 *
 * @param attributes Attributes of the block.
 * @param changes    Values to change. `null` removes one.
 *
 * @return Changed attributes.
 */
export function applyChanges( attributes: Attributes, changes: Attributes ) {
	const result = { ...attributes };
	for ( const [ key, change ] of Object.entries( changes ) ) {
		const current = result[ key ];
		const next = isObject( change )
			? applyChanges( isObject( current ) ? current : {}, change )
			: change;
		if ( next === null || ( isObject( next ) && isEmpty( next ) ) ) {
			delete result[ key ];
		} else {
			result[ key ] = next;
		}
	}
	return result;
}
