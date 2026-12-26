import { useEffect, useRef, useState } from '@wordpress/element';

/**
 * Returns a value that changes not more often than once in a while, and has the last one in the
 * end.
 *
 * @param value The value.
 * @param delay The time between two changes, in milliseconds.
 * @return The value, or one from a moment ago.
 */
export function useThrottledValue< Value >( value: Value, delay: number ) {
	const [ throttled, setThrottled ] = useState( value );
	const changedAtRef = useRef( 0 );
	useEffect( () => {
		const timeout = window.setTimeout(
			() => {
				changedAtRef.current = window.performance.now();
				setThrottled( value );
			},
			changedAtRef.current + delay - window.performance.now()
		);
		return () => window.clearTimeout( timeout );
	}, [ value, delay ] );
	return throttled;
}
