import { useRef } from '@wordpress/element';

/**
 * Returns the same array as long as its items are the same, for consumers
 * that make a new one with every render.
 *
 * @param value The array.
 * @return The array, or an earlier one with the same items.
 */
export default function useStableArray< T >( value: T[] ): T[] {
	const ref = useRef( value );
	// Reading and writing the ref is safe here, as the result always has the
	// items of `value`, also when React discards this render.
	/* eslint-disable react-hooks/refs */
	if (
		ref.current.length !== value.length ||
		ref.current.some( ( item, index ) => item !== value[ index ] )
	) {
		ref.current = value;
	}
	return ref.current;
	/* eslint-enable react-hooks/refs */
}
