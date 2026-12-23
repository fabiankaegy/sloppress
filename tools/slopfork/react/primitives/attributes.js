/** Tells primitives in client components about their block. */

import { createContext, createElement, use } from 'react';

const Attributes = createContext( null );

/** The build puts this around the component of a block. */
export const provide = ( Component ) =>
	function Block( props ) {
		return createElement( Attributes, { value: props.attributes }, createElement( Component, props ) );
	};

export function useAttributes() {
	const attributes = use( Attributes );
	if ( ! attributes ) {
		throw new Error( 'A client component in a server component does not know its block. Give the primitive a `value`, or pass it to the component as a prop.' );
	}
	return attributes;
}
