/** Tells primitives in client components about their block. */

import { createContext, createElement, use } from 'react';

const Context = createContext( null );
const Icons = createContext( null );

export const Attributes = Context;

/** The build puts this around the component of a block. `icons` has what only PHP knows. */
export const provide = ( Component ) =>
	function Block( { icons, ...props } ) {
		return createElement( Icons, { value: icons }, createElement( Context, { value: props.attributes }, createElement( Component, props ) ) );
	};

export function useAttributes() {
	const attributes = use( Context );
	if ( ! attributes ) {
		throw new Error( 'A client component in a server component does not know its block. Give the primitive a `value`, or pass it to the component as a prop.' );
	}
	return attributes;
}

/** Returns the SVG of an icon that is in the attributes of the block or its inner blocks. */
export const useIcon = ( name ) => use( Icons )?.[ name ];
