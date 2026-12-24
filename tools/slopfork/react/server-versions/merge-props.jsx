import { mergeObjects } from '@base-ui/utils/mergeObjects';
import { mergeClassNames } from './mergeProps.mjs';

export { makeEventPreventable, mergeClassNames } from './mergeProps.mjs';

/*
 * The original wraps all event handlers, and combines those of the same event. None of them runs on the server,
 * so the last one is enough here.
 */

const EMPTY_PROPS = {};

const start = ( props ) => ( typeof props === 'function' ? { ...props( EMPTY_PROPS ) } : { ...props } );

function add( merged, props ) {
	if ( typeof props === 'function' ) {
		return props( merged );
	}
	for ( const name in props ) {
		const value = props[ name ];
		if ( name === 'className' ) {
			merged.className = mergeClassNames( merged.className, value );
		} else if ( name === 'style' ) {
			merged.style = mergeObjects( merged.style, value );
		} else if ( value !== undefined || ! /^on[A-Z]/.test( name ) ) {
			merged[ name ] = value;
		}
	}
	return merged;
}

export function mergeProps( a, b, c, d, e ) {
	let merged = start( a ?? b );
	if ( a && b ) {
		merged = add( merged, b );
	}
	if ( c ) {
		merged = add( merged, c );
	}
	if ( d ) {
		merged = add( merged, d );
	}
	return e ? add( merged, e ) : merged;
}

export function mergePropsN( list ) {
	let merged = start( list[ 0 ] );
	for ( let index = 1; index < list.length; index++ ) {
		merged = add( merged, list[ index ] );
	}
	return merged;
}
